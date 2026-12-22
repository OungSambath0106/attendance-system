<?php
namespace App\Http\Controllers\Api\V1;

use App\Models\{Attendance, Employee, Holiday, LeaveRequest, Setting};
use App\Services\{ReportService, OfficeScheduleService};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class DashboardController
{
    public function __invoke(Request $request, OfficeScheduleService $officeSchedule, ReportService $reports)
    {
        $now = CarbonImmutable::now('UTC');
        $date = $now->setTimezone(Setting::where('key', 'company_timezone')->value('value') ?? config('attendance.timezone'))->toDateString();
        [$period, $start, $end] = $reports->query($request, 'daily');
        $recordedAbsences = fn ($query) => $query->where('status', 'absent')->whereNotExists(fn ($holidays) =>
            $holidays->selectRaw('1')->from('holidays')->whereColumn('holidays.holiday_date', 'attendances.attendance_date')
                ->where(fn ($branch) => $branch->whereNull('holidays.branch_id')->orWhereColumn('holidays.branch_id', 'attendances.branch_id')));
        $cards = [
            'active_employees' => 0, 'scheduled' => 0, 'present' => 0, 'working' => 0, 'clocked_out' => 0,
            'late' => 0, 'absent' => $recordedAbsences(clone $period)->count(), 'on_leave' => 0, 'not_clocked_in' => 0, 'missing_clock_out' => 0,
            'pending_leave' => LeaveRequest::where('status', 'pending')->count(),
        ];
        $first = $now->subDays(2)->toDateString();
        $last = $now->addDay()->toDateString();
        $holidays = Holiday::whereBetween('holiday_date', [$first, $last])->get()->groupBy('holiday_date');
        $employees = Employee::where('status', 'active')->with([
            'branch',
            'attendances' => fn ($query) => $query->whereBetween('attendance_date', [$first, $last]),
            'leaveRequests' => fn ($query) => $query->with('dateCancellations')->where('status', 'approved')->where('start_date', '<=', $last)->where('end_date', '>=', $first),
        ]);
        $employees->chunkById(100, function ($employees) use (&$cards, $officeSchedule, $now, $holidays, $start, $end) {
            foreach ($employees as $employee) {
                $cards['active_employees']++;
                $schedule = $officeSchedule->current($employee, $now);
                $day = $schedule['attendance_date'] ?? $now->setTimezone($employee->branch->timezone)->toDateString();
                $record = $employee->attendances->firstWhere('attendance_date', $day);
                $holiday = $holidays->get($day)?->contains(fn ($item) => !$item->branch_id || $item->branch_id === $employee->branch_id) ?? false;
                $eligible = $schedule && $employee->branch->is_active ? $officeSchedule->eligible($employee, $schedule, $holiday) : null;
                $endedWithoutAttendance = !$record && $eligible && $schedule['scheduled_end_at']->lte($now);
                $cards['scheduled'] += (int) (bool) $eligible;
                $cards['present'] += (int) (bool) $record?->clock_in_at;
                $cards['working'] += (int) ($record?->clock_in_at && !$record->clock_out_at && !$record->missing_clock_out);
                $cards['late'] += (int) ($record?->late_minutes > 0);
                $cards['absent'] += (int) ($endedWithoutAttendance && $day >= $start && $day <= $end);
                $cards['not_clocked_in'] += (int) ($eligible && !$endedWithoutAttendance && !$record?->clock_in_at && $record?->status !== 'absent');
                $cards['on_leave'] += (int) (bool) $officeSchedule->approvedLeave($employee, $day);
            }
        });
        $cards['clocked_out'] = (clone $period)->where('clock_out_method', 'manual')->count();
        $cards['outside_attendance_count'] = (clone $period)->where('clock_in_method', 'outside')->count();
        $cards['outside_visit_count'] = \App\Models\OutsideAttendance::where('submission_type', 'outside_visit')
            ->whereIn('attendance_id', (clone $period)->select('id'))->count();
        $cards['missing_clock_out'] = (clone $period)->whereRaw(Attendance::MISSING_SQL, Attendance::missingBindings())->count();
        $cards['automatic_clock_out'] = (clone $period)->where('is_auto_clock_out', true)->count();
        $cards['historical_missing_clock_out_days'] = (clone $period)->whereRaw(Attendance::HISTORICAL_MISSING_SQL, Attendance::missingBindings())->count();
        $calendarDay = CarbonImmutable::parse($date);
        $daily = Attendance::whereBetween('attendance_date', [$calendarDay->subDays(29)->toDateString(), $date])
            ->select('attendance_date')->selectRaw("sum(clock_in_at is not null) as present, sum(status = 'absent') as absent, sum(late_minutes > 0) as late")
            ->groupBy('attendance_date')->get()->keyBy('attendance_date');
        $trend = collect(range(29, 0))->map(function (int $offset) use ($calendarDay, $daily) {
            $day = $calendarDay->subDays($offset)->toDateString();
            return $daily->get($day) ?? ['attendance_date' => $day, 'present' => 0, 'absent' => 0, 'late' => 0];
        });
        $breakdown = fn ($column, $table) => Attendance::query()->join('employees', 'employees.id', '=', 'attendances.employee_id')
            ->join($table, "$table.id", '=', $column)->where('attendance_date', $date)
            ->select("$table.name")->selectRaw("count(*) as total, sum(clock_in_at is not null) as present")->groupBy("$table.name")->get();
        $recent = Attendance::whereNotNull('clock_in_at')->with(ReportService::RELATIONS)
            ->withExists(['attendanceLogs as network_verified' => fn ($query) => $query->where('network_verified', true)])
            ->latest('clock_in_at')->latest('id')->paginate(10, ['*'], 'recent_page');
        return ['success' => true, 'data' => ['cards' => $cards, 'clock_out_period' => [$start, $end], 'trend' => $trend, 'recent' => $recent->items(),
            'recent_pagination' => ['current_page' => $recent->currentPage(), 'last_page' => $recent->lastPage()],
            'departments' => $breakdown('employees.department_id', 'departments'), 'branches' => $breakdown('attendances.branch_id', 'branches')]];
    }
}
