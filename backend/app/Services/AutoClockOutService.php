<?php
namespace App\Services;

use App\Models\{Attendance, AttendanceLog, Employee, User};
use App\Notifications\AttendanceNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

class AutoClockOutService
{
    public function __construct(private AttendanceCalculationService $calculations) {}

    public function process(?Employee $employee = null): array
    {
        $now = CarbonImmutable::now('UTC')->microsecond(0);
        $today = $now->setTimezone(Attendance::CUTOFF_TIMEZONE)->toDateString();
        $processed = $failed = 0;
        Attendance::where('attendance_date', '<', $today)->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')->where('is_auto_clock_out', false)
            ->where(fn ($query) => $query->whereNull('scheduled_end_at')->orWhere('scheduled_end_at', '<=', $now))
            ->when($employee, fn ($query) => $query->where('employee_id', $employee->id))
            ->select(['id', 'employee_id'])->chunkById(100, function ($records) use ($now, &$processed, &$failed) {
                foreach ($records as $record) {
                    try {
                        $processed += (int) DB::transaction(function () use ($record, $now) {
                            Employee::lockForUpdate()->findOrFail($record->employee_id);
                            $locked = Attendance::lockForUpdate()->findOrFail($record->id);
                            return $this->close($locked, $now);
                        }, 3);
                    } catch (Throwable $error) {
                        report($error);
                        $failed++;
                    }
                }
            });
        return compact('processed', 'failed');
    }

    // The caller holds the employee lock followed by the attendance row lock.
    public function close(Attendance $record, CarbonImmutable $now): bool
    {
        if (!$record->clock_in_at || $record->clock_out_at || $record->is_auto_clock_out) {
            return false;
        }
        $midnight = CarbonImmutable::parse($record->attendance_date, Attendance::CUTOFF_TIMEZONE)->addDay()->utc();
        $cutoff = $record->scheduled_end_at?->max($midnight) ?? $midnight;
        if ($now->lt($cutoff) || $cutoff->lte($record->clock_in_at)) {
            return false;
        }

        $record->forceFill([
            'clock_out_at' => $cutoff, 'auto_clock_out_at' => $cutoff, 'is_auto_clock_out' => true,
            'is_missing_clock_out' => true, 'clock_out_method' => 'automatic',
            'auto_clock_out_reason' => 'Employee forgot to clock out.', 'status' => 'incomplete',
            'working_minutes' => $record->scheduled_end_at
                ? $this->calculations->netMinutes($record, $record->clock_in_at, $record->scheduled_end_at->min($cutoff)) : 0,
            'early_leave_minutes' => 0, 'overtime_minutes' => 0,
        ])->save();
        AttendanceLog::create([
            'attendance_id' => $record->id, 'event_type' => 'clock_out', 'source' => 'system', 'event_at' => $cutoff,
            'ip_address' => null, 'user_agent' => null, 'network_verified' => null, 'allowed_network_id' => null,
            'request_id' => "system:auto-clock-out:{$record->id}",
        ]);

        $record->loadMissing(['employee.user', 'employee.department', 'branch']);
        $employee = $record->employee;
        $date = CarbonImmutable::parse($record->attendance_date, Attendance::CUTOFF_TIMEZONE)->format('F j, Y');
        $recipients = User::where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['super_admin', 'hr_admin']))->get();
        foreach ($recipients as $recipient) {
            if (!$recipient->can('attendances.view') || !$recipient->can('view', $record)) {
                continue;
            }
            $recipient->notify(new AttendanceNotice('missed_clock_out', [
                'notification_type' => 'missed_clock_out', 'title' => 'Forgot to Clock Out',
                'message' => "{$employee->user->name} forgot to clock out on $date. The system automatically closed the attendance record.",
                'attendance_id' => $record->id, 'employee_id' => $employee->id,
                'employee_name' => $employee->user->name, 'employee_code' => $employee->employee_code,
                'department_name' => $employee->department->name, 'branch_name' => $record->branch->name,
                'attendance_date' => $record->attendance_date, 'clock_in_at' => $record->clock_in_at,
                'scheduled_end_at' => $record->scheduled_end_at, 'auto_clock_out_at' => $cutoff,
                'clock_out_method' => 'automatic',
            ]));
        }
        return true;
    }
}
