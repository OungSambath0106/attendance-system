<?php
namespace App\Services;

use App\Models\{Employee, Holiday, LeaveRequest};
use Carbon\CarbonImmutable;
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
        $overlap = LeaveRequest::where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])
            ->where('id', '<>', $except ?? 0)->where('start_date', '<=', $input['end_date'])
            ->where('end_date', '>=', $input['start_date'])->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => ['This date range overlaps another pending or approved request.']]);
        }
        $holidays = Holiday::whereBetween('holiday_date', [$input['start_date'], $input['end_date']])
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $employee->branch_id))->pluck('holiday_date')->all();
        $days = 0.0;
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            if (in_array($date, $holidays, true) || !$this->officeSchedule->forDate($employee, $date)) {
                continue;
            }
            $portion = $day->eq($start) ? $input['start_portion'] : ($day->eq($end) ? $input['end_portion'] : 'full_day');
            $days += $portion === 'full_day' ? 1 : 0.5;
        }
        if ($days === 0.0) {
            throw ValidationException::withMessages(['start_date' => ['Select at least one scheduled workday.']]);
        }
        return $days;
    }
}
