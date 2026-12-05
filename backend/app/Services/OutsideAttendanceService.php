<?php

namespace App\Services;

use App\Models\{AttendanceLog, Employee, OutsideAttendance, OutsidePurpose, User};
use App\Notifications\OutsideAttendanceNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class OutsideAttendanceService
{
    public function __construct(private AttendanceService $attendance, private AutoClockOutService $automatic) {}

    public function submit(Request $request, array $input): OutsideAttendance
    {
        $employee = $this->attendance->employee($request);
        $requestId = strtolower($input['request_id']);
        $photo = $input['photo'];
        $extension = $photo->getMimeType() === 'image/webp' ? 'webp' : 'jpg';
        $path = 'outside-attendance/'.Str::uuid().'.'.$extension;

        try {
            $result = DB::transaction(function () use ($employee, $request, $input, $requestId, $photo, $path) {
                $employee = Employee::with('branch')->lockForUpdate()->findOrFail($employee->id);
                abort_unless($employee->status === 'active' && $employee->user->is_active && $employee->user->can('outside_attendance.submit'), 403);
                if ($previous = $this->replay($employee, $requestId)) {
                    return $previous;
                }
                abort_unless($employee->branch->is_active, 403, __('outside.ineligible'));
                $now = CarbonImmutable::now('UTC');
                $captured = CarbonImmutable::parse($input['location_captured_at'])->utc();
                if ($captured->lt($now->subSeconds(config('outside_attendance.max_location_age_seconds'))) || $captured->gt($now->addSeconds(5))) {
                    throw ValidationException::withMessages(['location_captured_at' => __('outside.stale')]);
                }
                $purpose = OutsidePurpose::whereKey($input['outside_purpose_id'])->where('is_active', true)->sharedLock()->first();
                if (!$purpose) {
                    throw ValidationException::withMessages(['outside_purpose_id' => __('outside.purpose_invalid')]);
                }
                if ($purpose->requires_remarks && !trim($input['remarks'] ?? '')) {
                    throw ValidationException::withMessages(['remarks' => __('outside.remarks_required')]);
                }
                $record = $this->attendance->open($employee)->lockForUpdate()->first();
                abort_if($record && !$this->automatic->close($record, $now), 409, __('outside.already_clocked_in'));
                $record = $this->attendance->startOutside($employee, $now->microsecond(0));
                abort_unless(Storage::disk('local')->putFileAs(dirname($path), $photo, basename($path), 'private'), 500, __('outside.storage'));
                $ip = filter_var($request->ip(), FILTER_VALIDATE_IP) ?: null;
                $outside = OutsideAttendance::create([
                    ...collect($input)->only(['latitude', 'longitude', 'accuracy_meters', 'remarks'])->all(),
                    'attendance_id' => $record->id, 'employee_id' => $employee->id,
                    'outside_purpose_id' => $purpose->id, 'attendance_date' => $record->attendance_date,
                    'submitted_at' => $now, 'submission_type' => OutsideAttendance::CLOCK_IN, 'photo_path' => $path,
                    'ip_address' => $ip, 'request_id' => $requestId, 'location_captured_at' => $captured,
                ])->setRelation('employee', $employee)->setRelation('purpose', $purpose)->setRelation('attendance', $record);
                $log = new AttendanceLog([
                    'attendance_id' => $record->id, 'event_type' => 'clock_in',
                    'event_at' => $now, 'ip_address' => $ip ?? '', 'user_agent' => substr((string) $request->userAgent(), 0, 1024),
                    'source' => 'outside', 'request_id' => 'outside:'.$requestId,
                ]);
                $log->outsideAttendance()->associate($outside);
                $log->save();
                $this->notify($outside);
                return $outside;
            }, 3);
            if ($result->photo_path !== $path) {
                Storage::disk('local')->delete($path);
            }
            return $result;
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            if ($error instanceof UniqueConstraintViolationException && ($previous = $this->replay($employee, $requestId))) {
                return $previous;
            }
            throw $error;
        }
    }

    private function replay(Employee $employee, string $requestId): ?OutsideAttendance
    {
        $previous = OutsideAttendance::where('request_id', $requestId)->first();
        abort_if($previous && $previous->employee_id !== $employee->id, 409, 'Request ID conflict.');
        return $previous;
    }

    private function notify(OutsideAttendance $outside): void
    {
        $outside->loadMissing(['employee.user', 'employee.department', 'employee.position', 'attendance.branch']);
        $admins = User::where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['super_admin', 'hr_admin']))->get();
        foreach ($admins as $admin) {
            if ($admin->can('view', $outside)) {
                $admin->notify(new OutsideAttendanceNotification($outside));
            }
        }
    }
}
