<?php
namespace App\Services;

use App\Models\{Employee, Holiday, LeaveRequest};
use App\Notifications\AttendanceNotice;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    public function __construct(private OfficeScheduleService $officeSchedule) {}

    public function calculate(Employee $employee, array $input, ?int $except = null): float
    {
        $start = CarbonImmutable::parse($input['start_date']);
        $end = CarbonImmutable::parse($input['end_date']);
        if ($start->diffInDays($end) > 366 || ($start->eq($end) && $input['start_portion'] !== $input['end_portion'])) {
            throw ValidationException::withMessages(['end_date' => ['Use matching portions for a single day and a range of at most one year.']]);
        }
        $overlap = LeaveRequest::with('dateCancellations')->where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])
            ->where('id', '<>', $except ?? 0)->where('start_date', '<=', $input['end_date'])
            ->where('end_date', '>=', $input['start_date'])->get()->contains(function (LeaveRequest $request) use ($input) {
                $from = max($request->start_date, $input['start_date']);
                $to = min($request->end_date, $input['end_date']);
                $days = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
                return $request->dateCancellations->whereBetween('leave_date', [$from, $to])->count() < $days;
            });
        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => ['This date range overlaps another pending or approved request.']]);
        }
        $days = 0.0;
        foreach ($this->scheduledDates($employee, $input['start_date'], $input['end_date']) as $date) {
            $portion = $date === $input['start_date'] ? $input['start_portion'] : ($date === $input['end_date'] ? $input['end_portion'] : 'full_day');
            $days += $portion === 'full_day' ? 1 : 0.5;
        }
        if ($days === 0.0) {
            throw ValidationException::withMessages(['start_date' => ['Select at least one scheduled workday.']]);
        }
        return $days;
    }

    public function cancellationDates(LeaveRequest $leave, int $reviewerId): array
    {
        $leave->loadMissing(['employee.branch', 'dateCancellations']);
        $employee = $leave->employee;
        abort_if($employee->user_id === $reviewerId, 403, __('leave.cancel_own_approved'));
        abort_unless($leave->status === 'approved', 409, __('leave.cancel_only_approved'));
        $today = CarbonImmutable::now($employee->branch->timezone)->toDateString();
        $dates = [];
        foreach ($this->scheduledDates($employee, $leave->start_date, $leave->end_date) as $date) {
            $cancelled = $leave->dateCancellations->contains('leave_date', $date);
            $portion = $leave->portionOn($date);
            $dates[] = ['leave_date' => $date, 'portion' => $portion, 'cancelled' => $cancelled,
                'can_cancel' => !$cancelled && $date >= $today && (float) $leave->total_days >= ($portion === 'full_day' ? 1 : .5)];
        }
        return $dates;
    }

    private function scheduledDates(Employee $employee, string $start, string $end): iterable
    {
        $holidays = Holiday::whereBetween('holiday_date', [$start, $end])
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $employee->branch_id))->pluck('holiday_date')->all();
        for ($day = CarbonImmutable::parse($start); $day->toDateString() <= $end; $day = $day->addDay()) {
            $date = $day->toDateString();
            if (!in_array($date, $holidays, true) && $this->officeSchedule->forDate($employee, $date)) {
                yield $date;
            }
        }
    }

    public function cancelApprovedDates(Request $request, int $id, array $dates, string $reason, AuditLogService $audit): LeaveRequest
    {
        $employeeId = LeaveRequest::findOrFail($id)->employee_id;
        return DB::transaction(function () use ($request, $id, $dates, $reason, $audit, $employeeId) {
            $employee = Employee::with('branch', 'user')->lockForUpdate()->findOrFail($employeeId);
            $leave = LeaveRequest::lockForUpdate()->findOrFail($id);
            abort_if($employee->user_id === $request->user()->id, 403, __('leave.cancel_own_approved'));
            abort_unless($leave->status === 'approved', 409, __('leave.cancel_only_approved'));
            abort_if($leave->dateCancellations()->whereIn('leave_date', $dates)->exists(), 409, __('leave.date_already_cancelled'));
            $today = CarbonImmutable::now($employee->branch->timezone)->toDateString();
            if (min($dates) < max($today, $leave->start_date) || max($dates) > $leave->end_date) {
                throw ValidationException::withMessages(['leave_dates' => __('leave.cancel_date_range')]);
            }
            $workdays = iterator_to_array($this->scheduledDates($employee, min($dates), max($dates)));
            if (array_diff($dates, $workdays)) {
                throw ValidationException::withMessages(['leave_dates' => __('leave.cancel_workday')]);
            }
            $old = $leave->getAttributes();
            $cancelledDays = array_sum(array_map(fn ($date) => $leave->portionOn($date) === 'full_day' ? 1 : .5, $dates));
            $remaining = (float) $leave->total_days - $cancelledDays;
            abort_if($remaining < 0, 409, __('leave.cancel_workday'));
            $leave->dateCancellations()->createMany(array_map(fn ($date) => [
                'leave_date' => $date, 'cancelled_by' => $request->user()->id, 'reason' => $reason,
            ], $dates));
            $leave->update(['total_days' => $remaining, 'status' => $remaining > 0 ? 'approved' : 'cancelled']);

            $placeholders = $employee->attendances()->whereIn('attendance_date', $dates)->whereIn('status', ['absent', 'on_leave'])
                ->whereNull('clock_in_at')->whereNull('clock_out_at')->lockForUpdate()->get();
            foreach ($placeholders as $placeholder) {
                $schedule = $this->officeSchedule->forDate($employee, $placeholder->attendance_date);
                $placeholder->update([...$schedule, 'status' => 'absent']);
            }
            $details = count($dates) === 1 ? ['leave_date' => reset($dates)] : ['leave_dates' => array_values($dates)];
            $audit->record($request, 'leave.approved_date_cancelled', $leave, $old, [...$details, 'cancellation_reason' => $reason]);
            $event = count($dates) === 1 ? 'leave_approved_date_cancelled' : 'leave_approved_dates_cancelled';
            $employee->user->notify(new AttendanceNotice($event, ['id' => $leave->id, ...$details]));
            return $leave->load('dateCancellations');
        }, 3);
    }
}
