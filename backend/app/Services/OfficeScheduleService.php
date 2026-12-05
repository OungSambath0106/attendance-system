<?php
namespace App\Services;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Setting;
use Carbon\CarbonImmutable;

class OfficeScheduleService
{
    private ?array $week = null;

    public function days(): array
    {
        return $this->week ??= array_column(
            json_decode(Setting::where('key', 'office_schedule')->value('value') ?? 'null', true) ?? self::defaults(),
            null,
            'day_of_week',
        );
    }

    public static function defaults(): array
    {
        return array_map(fn (int $day) => [
            'day_of_week' => $day, 'is_working_day' => $day < 7,
            'start_time' => $day < 7 ? '08:00' : null, 'end_time' => $day < 6 ? '17:00' : ($day === 6 ? '12:00' : null),
            'break_start' => $day < 6 ? '12:00' : null, 'break_end' => $day < 6 ? '13:00' : null,
            'break_minutes' => $day < 6 ? 60 : 0, 'grace_minutes' => $day < 6 ? 5 : 0, 'early_leave_grace_minutes' => 0,
        ], range(1, 7));
    }

    public function forDate(Employee $employee, string $date): ?array
    {
        $timezone = $employee->branch->timezone;
        $local = CarbonImmutable::parse($date, $timezone);
        $day = $this->days()[$local->dayOfWeekIso] ?? null;
        if (!($day['is_working_day'] ?? false) || $date < $employee->joining_date || ($employee->employment_end_date && $date > $employee->employment_end_date)) {
            return null;
        }
        $start = CarbonImmutable::parse("$date {$day['start_time']}", $timezone);
        $time = function (?string $value) use ($date, $timezone, $start) {
            if (!$value) {
                return null;
            }
            $at = CarbonImmutable::parse("$date $value", $timezone);
            return ($at->lt($start) ? $at->addDay() : $at)->utc();
        };
        $end = $time($day['end_time']);
        if (!$end || $end->lte($start)) {
            return null;
        }
        return [
            'employee_id' => $employee->id, 'branch_id' => $employee->branch_id,
            'attendance_date' => $date, 'timezone' => $timezone,
            'scheduled_start_at' => $start->utc(), 'scheduled_end_at' => $end,
            'scheduled_break_start_at' => $time($day['break_start']), 'scheduled_break_end_at' => $time($day['break_end']),
            'break_minutes' => $day['break_minutes'], 'grace_minutes' => $day['grace_minutes'],
            'early_leave_grace_minutes' => $day['early_leave_grace_minutes'],
        ];
    }

    public function isHoliday(Employee $employee, string $date): bool
    {
        return Holiday::where('holiday_date', $date)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $employee->branch_id))->exists();
    }

    public function excludedStatus(Employee $employee, string $date): string
    {
        return $this->isHoliday($employee, $date) ? 'holiday' : 'on_leave';
    }

    public function eligible(Employee $employee, array $schedule, ?bool $isHoliday = null): ?array
    {
        $date = $schedule['attendance_date'];
        $isHoliday ??= $this->isHoliday($employee, $date);
        if ($isHoliday) {
            return null;
        }
        $leave = $this->approvedLeave($employee, $date);
        if (!$leave) {
            return $schedule;
        }

        $portion = $leave->portionOn($date);
        if ($portion === 'full_day') {
            return null;
        }
        $start = $schedule['scheduled_start_at'];
        $end = $schedule['scheduled_end_at'];
        $midpoint = $start->addSeconds((int) ($start->diffInSeconds($end) / 2));
        if ($portion === 'morning') {
            $schedule['scheduled_start_at'] = $schedule['scheduled_break_end_at'] ?? $midpoint;
        } else {
            $schedule['scheduled_end_at'] = $schedule['scheduled_break_start_at'] ?? $midpoint;
        }
        $schedule['scheduled_break_start_at'] = null;
        $schedule['scheduled_break_end_at'] = null;
        $schedule['break_minutes'] = 0;
        return $schedule;
    }

    public function approvedLeave(Employee $employee, string $date): ?\App\Models\LeaveRequest
    {
        if ($employee->relationLoaded('leaveRequests')) {
            $employee->leaveRequests->loadMissing('dateCancellations');
            return $employee->leaveRequests->first(fn ($row) => $row->status === 'approved' && $row->start_date <= $date
                && $row->end_date >= $date && !$row->dateCancellations->contains('leave_date', $date));
        }
        return $employee->leaveRequests()->where('status', 'approved')
            ->where('start_date', '<=', $date)->where('end_date', '>=', $date)
            ->whereDoesntHave('dateCancellations', fn ($cancelled) => $cancelled->where('leave_date', $date))->first();
    }

    public function current(Employee $employee, CarbonImmutable $now): ?array
    {
        $local = $now->setTimezone($employee->branch->timezone);
        $previous = $this->forDate($employee, $local->subDay()->toDateString());
        if ($previous && $previous['scheduled_start_at']->lte($now) && $previous['scheduled_end_at']->gt($now)) {
            return $previous;
        }
        return $this->forDate($employee, $local->toDateString());
    }
}
