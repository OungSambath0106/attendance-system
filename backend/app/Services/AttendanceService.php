<?php
namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Notifications\AttendanceNotice;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Exceptions\HttpResponseException;

class AttendanceService
{
    public function __construct(
        private OfficeScheduleService $officeSchedule,
        private NetworkValidationService $networks,
        private AttendanceCalculationService $calculations,
        private AutoClockOutService $automatic,
    ) {}

    public function employee(Request $request): Employee
    {
        $employee = $request->user()->employee()->with('branch')->first();
        abort_unless($employee?->status === 'active', 403, 'An active employee account is required.');
        return $employee;
    }

    public function open(Employee $employee)
    {
        return $employee->attendances()->whereNotNull('clock_in_at')->whereNull('clock_out_at')->latest('clock_in_at');
    }

    public function today(Employee $employee): array
    {
        $this->automatic->process($employee);
        $now = CarbonImmutable::now('UTC');
        $schedule = $this->officeSchedule->current($employee, $now);
        $date = $schedule['attendance_date'] ?? $now->setTimezone($employee->branch->timezone)->toDateString();
        $record = $this->open($employee)->first() ?? $employee->attendances()->where('attendance_date', $date)->first();
        $eligible = $schedule ? $this->officeSchedule->eligible($employee, $schedule) : null;
        $withinEligibleSchedule = $this->withinEligibleSchedule($schedule, $eligible, $now);
        $onApprovedLeave = !$withinEligibleSchedule && $this->officeSchedule->approvedLeave($employee, $date) !== null;
        $open = $record?->clock_in_at && !$record->clock_out_at;
        return [
            'server_time' => $now->toIso8601String(),
            'timezone' => $record?->clock_in_at ? $record->timezone : $employee->branch->timezone,
            'attendance_date' => $date,
            'schedule' => $record?->clock_in_at ? $record->only(['scheduled_start_at', 'scheduled_end_at', 'scheduled_break_start_at', 'scheduled_break_end_at']) : ($eligible ?? $schedule),
            'attendance' => $record,
            'can_clock_out' => (bool) $open,
            'can_clock_in' => $employee->branch->is_active && !$record?->clock_in_at && !$record?->clock_out_at && !$onApprovedLeave,
            'on_approved_leave' => $onApprovedLeave,
            'can_go_outside' => $employee->branch->is_active && !$record?->clock_in_at && !$record?->clock_out_at
                && $withinEligibleSchedule,
            'outside_purpose' => $record?->clock_in_method === 'outside'
                ? $record->outsideClockIn()->with('purpose')->first()?->purpose?->only(['name', 'name_kh']) : null,
            'half_day_minutes' => $record ? $this->calculations->halfDayMinutes($record) : null,
            'working_minutes' => $open ? $this->calculations->netMinutes($record, $record->clock_in_at, $now) : ($record?->working_minutes ?? 0),
        ];
    }

    public function clock(Request $request, string $requestId, string $event): Attendance
    {
        $employee = $this->employee($request);
        $requestId = strtolower($requestId);
        try {
            return DB::transaction(function () use ($request, $employee, $requestId, $event) {
                $employee = Employee::with('branch')->lockForUpdate()->findOrFail($employee->id);
                abort_unless($employee->status === 'active' && $employee->user->is_active, 403);
                if ($previous = $this->replay($employee, $requestId, $event)) {
                    return $previous;
                }

                $now = CarbonImmutable::now('UTC')->microsecond(0);
                $match = null;
                $ip = $request->ip();
                $open = $this->open($employee)->lockForUpdate()->first();
                if ($event === 'clock_in') {
                    if ($open && $this->automatic->close($open, $now)) {
                        $open = null;
                    }
                    abort_if($open, 409, 'You already have an open attendance record.');
                    abort_unless($employee->branch->is_active, 403, 'Your branch is inactive.');
                    $schedule = $this->officeSchedule->current($employee, $now);
                    $date = $schedule['attendance_date'] ?? $now->setTimezone($employee->branch->timezone)->toDateString();
                    $holiday = $this->officeSchedule->isHoliday($employee, $date);
                    $eligible = $schedule ? $this->officeSchedule->eligible($employee, $schedule, $holiday) : null;
                    abort_if(!$this->withinEligibleSchedule($schedule, $eligible, $now)
                        && $this->officeSchedule->approvedLeave($employee, $date), 409,
                        $request->header('Accept-Language') === 'km'
                            ? 'អ្នកមិនអាចចុះម៉ោងចូលក្នុងអំឡុងពេលឈប់សម្រាកដែលបានអនុម័តទេ។'
                            : 'You cannot clock in during approved leave.');
                    $schedule = $eligible;
                    $schedule ??= [
                        'employee_id' => $employee->id, 'branch_id' => $employee->branch_id,
                        'attendance_date' => $date, 'timezone' => $employee->branch->timezone,
                        'scheduled_start_at' => null, 'scheduled_end_at' => null,
                        'scheduled_break_start_at' => null, 'scheduled_break_end_at' => null,
                        'break_minutes' => 0, 'grace_minutes' => 0, 'early_leave_grace_minutes' => 0,
                    ];
                    ['match' => $match, 'configured' => $configured, 'ip' => $ip] = $this->networks->check($employee, $request);
                    if (!$match) {
                        $message = !$configured ? 'Your branch has no authorized networks. Contact HR.'
                            : ($request->header('Accept-Language') === 'km'
                                ? 'ážŸáž¼áž˜áž—áŸ’áž‡áž¶áž”áŸ‹áž‘áŸ…áž”ážŽáŸ’ážáž¶áž‰ Wi-Fi ážšáž”ážŸáŸ‹áž€áŸ’ážšáž»áž˜áž áŸŠáž»áž“ ážŠáž¾áž˜áŸ’áž”áž¸áž…áž»áŸ‡ážœážáŸ’ážáž˜áž¶áž“áž…áž¼áž›áž’áŸ’ážœáž¾áž€áž¶ážšáŸ”'
                                : 'Please connect to the company Wi-Fi network to clock in.');
                        throw new HttpResponseException(response()->json([
                            'success' => false, 'code' => $configured ? 'NETWORK_NOT_ALLOWED' : 'NO_AUTHORIZED_NETWORKS', 'message' => $message,
                        ], 403));
                    }
                    $record = $this->start($employee, $schedule, $now, 'office', $holiday);
                } else {
                    abort_unless($open && $now->gte($open->clock_in_at), 409, 'No open attendance record is available.');
                    $record = $open;
                    $record->clock_out_at = $now;
                    $record->forceFill(['clock_out_method' => 'manual']);
                }

                if ($event === 'clock_out') {
                    $record->fill(['status' => 'present', ...$this->calculations->calculate($record)])->save();
                }
                AttendanceLog::create([
                    'attendance_id' => $record->id, 'event_type' => $event, 'event_at' => $now,
                    'ip_address' => filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '',
                    'network_verified' => $match ? true : null, 'allowed_network_id' => $match?->id,
                    'matched_network_snapshot' => $match?->ip_address, 'user_agent' => substr((string) $request->userAgent(), 0, 1024),
                    'source' => 'web', 'request_id' => $requestId,
                ]);
                $employee->user->notify(new AttendanceNotice($event, ['attendance_date' => $record->attendance_date]));
                return $record;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            return $this->replay($employee, $requestId, $event) ?? throw $exception;
        }
    }

    public function startOutside(Employee $employee, CarbonImmutable $now): Attendance
    {
        $schedule = $this->officeSchedule->current($employee, $now);
        $eligible = $schedule ? $this->officeSchedule->eligible($employee, $schedule) : null;
        abort_unless($this->withinEligibleSchedule($schedule, $eligible, $now), 409, __('outside.ineligible'));
        return $this->start($employee, $eligible, $now, 'outside');
    }

    private function withinEligibleSchedule(?array $schedule, ?array $eligible, CarbonImmutable $now): bool
    {
        return $eligible && !(
            ($schedule['scheduled_start_at'] != $eligible['scheduled_start_at'] && $now->lt($eligible['scheduled_start_at']))
            || ($schedule['scheduled_end_at'] != $eligible['scheduled_end_at'] && $now->gte($eligible['scheduled_end_at']))
        );
    }

    private function start(Employee $employee, array $schedule, CarbonImmutable $now, string $method, bool $holiday = false): Attendance
    {
        $record = $employee->attendances()->where('attendance_date', $schedule['attendance_date'])->lockForUpdate()->first();
        abort_if($record?->clock_in_at || $record?->clock_out_at, 409, 'Attendance already exists.');
        $record ??= new Attendance;
        if ($record->status !== 'absent' || $holiday || $method === 'outside') {
            $record->fill($schedule);
        }
        $record->clock_in_at = $now;
        $record->clock_in_method = $method;
        $record->fill(['status' => 'present', ...$this->calculations->calculate($record)])->save();
        return $record;
    }

    private function replay(Employee $employee, string $requestId, string $event): ?Attendance
    {
        $previous = AttendanceLog::with('attendance')->where('request_id', $requestId)->first();
        if (!$previous) {
            return null;
        }
        abort_unless($previous->attendance->employee_id === $employee->id && $previous->event_type === $event, 409, 'Request ID conflict.');
        return $previous->attendance;
    }
}
