<?php
namespace App\Http\Controllers\Api\V1;

use App\Models\{Attendance, AttendanceCorrection, Employee, LeaveRequest, LeaveType, User};
use App\Notifications\AttendanceNotice;
use App\Services\{AttendanceCalculationService, AttendanceService, AuditLogService, LeaveService, OfficeScheduleService};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Notification, Storage};
use Illuminate\Validation\ValidationException;

class RequestWorkflowController
{
    private function model(Request $request): string
    {
        return $request->route('kind') === 'leave' ? LeaveRequest::class : AttendanceCorrection::class;
    }

    public function types()
    {
        return ['success' => true, 'data' => LeaveType::where('is_active', true)->orderBy('name')->get()];
    }

    public function index(Request $request, AttendanceService $attendance)
    {
        $query = $this->model($request)::query();
        if ($request->route('admin')) {
            $query->with('employee.user:id,name');
            if ($request->filled('employee_id')) {
                $query->where('employee_id', $request->integer('employee_id'));
            }
        } else {
            $query->where('employee_id', $attendance->employee($request)->id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->route('kind') === 'leave') {
            $query->with('leaveType:id,name');
        }
        return ['success' => true, 'data' => $query->latest('id')->paginate(20)];
    }

    public function store(Request $request, AttendanceService $attendance, LeaveService $leave)
    {
        $employee = $attendance->employee($request);
        $isLeave = $request->route('kind') === 'leave';
        $input = $request->validate($isLeave ? [
            'leave_type_id' => ['required', \Illuminate\Validation\Rule::exists('leave_types', 'id')->where('is_active', true)],
            'start_date' => 'required|date_format:Y-m-d', 'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'start_portion' => 'required|in:full_day,morning,afternoon', 'end_portion' => 'required|in:full_day,morning,afternoon',
            'reason' => 'required|string|max:4000', 'attachment' => 'nullable|file|mimes:pdf,jpeg,png|max:5120',
        ] : [
            'attendance_date' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:4000',
            'requested_clock_in_at' => 'nullable|required_without:requested_clock_out_at|date_format:Y-m-d\TH:i',
            'requested_clock_out_at' => 'nullable|required_without:requested_clock_in_at|date_format:Y-m-d\TH:i',
        ]);
        $path = $isLeave && $request->hasFile('attachment') ? $request->file('attachment')->store('leave-documents', 'local') : null;
        if ($request->hasFile('attachment') && !$path) {
            abort(500);
        }
        try {
            $record = DB::transaction(function () use ($request, $employee, $isLeave, $input, $leave, $path) {
                $employee = Employee::with('branch')->lockForUpdate()->findOrFail($employee->id);
                if ($isLeave) {
                    $input['total_days'] = $leave->calculate($employee, $input);
                    $input['attachment'] = $path;
                } else {
                    $date = $input['attendance_date'];
                    $timezone = $employee->branch->timezone;
                    if ($date > CarbonImmutable::now($timezone)->toDateString() || $date < $employee->joining_date) {
                        throw ValidationException::withMessages(['attendance_date' => ['Choose a past or current date within your employment.']]);
                    }
                    if ($employee->attendanceCorrections()->where('attendance_date', $date)->where('status', 'pending')->exists()) {
                        abort(409, 'There is already a pending correction for that date.');
                    }
                    $current = $employee->attendances()->where('attendance_date', $date)->first();
                    foreach (['requested_clock_in_at', 'requested_clock_out_at'] as $field) {
                        if (!empty($input[$field])) {
                            $input[$field] = CarbonImmutable::parse($input[$field], $current?->timezone ?? $timezone)->utc();
                        }
                    }
                    $input['attendance_id'] = $current?->id;
                }
                $record = $this->model($request)::create([...$input, 'employee_id' => $employee->id, 'status' => 'pending']);
                $reviewers = User::permission($isLeave ? 'leave.review' : 'corrections.review')->where('is_active', true)->get();
                Notification::send($reviewers, new AttendanceNotice($isLeave ? 'leave_submitted' : 'correction_submitted', ['id' => $record->id]));
                return $record;
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
        return response()->json(['success' => true, 'data' => $record], 201);
    }

    public function transition(Request $request, AuditLogService $audit, LeaveService $leave, OfficeScheduleService $officeSchedule, AttendanceCalculationService $calculations, int $id)
    {
        $status = $request->route('transition');
        $input = $request->validate(['review_note' => 'nullable|string|max:4000']);
        $class = $this->model($request);
        return DB::transaction(function () use ($request, $audit, $leave, $officeSchedule, $calculations, $id, $status, $input, $class) {
            $lookup = $class::findOrFail($id);
            $employee = Employee::with('branch', 'user')->lockForUpdate()->findOrFail($lookup->employee_id);
            $record = $class::lockForUpdate()->findOrFail($id);
            if ($status === 'cancelled') {
                abort_unless($employee->user_id === $request->user()->id, 404);
            } else {
                abort_if($employee->user_id === $request->user()->id, 403, 'You cannot review your own request.');
            }
            abort_unless($record->status === 'pending', 409, 'This request has already been processed.');
            $old = $record->attributesToArray();

            if ($status === 'approved' && $record instanceof AttendanceCorrection) {
                $date = $record->attendance_date;
                $daily = $employee->attendances()->where('attendance_date', $date)->lockForUpdate()->first();
                if (!$daily) {
                    $schedule = $officeSchedule->forDate($employee, $date);
                    abort_unless($schedule, 422, 'There is no schedule for that date.');
                    $daily = new Attendance($schedule);
                }
                $before = $daily->attributesToArray();
                $in = $record->requested_clock_in_at ?? $daily->clock_in_at;
                $out = $record->requested_clock_out_at ?? $daily->clock_out_at;
                $limit = CarbonImmutable::parse($date, $daily->timezone);
                if (!$in || $in->lt($limit) || $in->gte($limit->addDay()) || $in->isFuture()
                    || ($out && ($out->lte($in) || $out->isFuture() || $out->gt($in->addHours(36))))) {
                    throw ValidationException::withMessages(['requested_clock_in_at' => ['Check the shift date and clock times.']]);
                }
                $daily->fill(['clock_in_at' => $in, 'clock_out_at' => $out, 'status' => $out ? 'present' : 'incomplete']);
                $daily->fill($calculations->calculate($daily))->save();
                $record->attendance_id = $daily->id;
                $audit->record($request, 'attendance.corrected', $daily, $before);
            } elseif ($status === 'approved' && $record instanceof LeaveRequest) {
                $record->total_days = $leave->calculate($employee, $record->attributesToArray(), $record->id);
                $employee->attendances()->where('status', 'absent')->whereNull('clock_in_at')
                    ->whereBetween('attendance_date', [$record->start_date, $record->end_date])
                    ->get()->each(function (Attendance $daily) use ($record) {
                        $portion = $daily->attendance_date === $record->start_date ? $record->start_portion
                            : ($daily->attendance_date === $record->end_date ? $record->end_portion : 'full_day');
                        if ($portion === 'full_day') {
                            $daily->update(['status' => 'on_leave']);
                        }
                    });
            }

            $record->status = $status;
            if ($status !== 'cancelled') {
                $record->fill(['reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_note' => $input['review_note'] ?? null]);
            }
            $record->save();
            $kind = $record instanceof LeaveRequest ? 'leave' : 'correction';
            $audit->record($request, "$kind.$status", $record, $old);
            if ($status !== 'cancelled') {
                $employee->user->notify(new AttendanceNotice($kind.'_'.$status, ['id' => $record->id]));
            }
            return ['success' => true, 'data' => $record];
        }, 3);
    }

    public function showLeave(Request $request, int $id)
    {
        $leave = LeaveRequest::with(['employee.user:id,name', 'leaveType:id,name', 'reviewedBy:id,name'])->findOrFail($id);
        abort_unless(
            $request->user()->can('leave.review')
                || ($request->user()->can('leave.self') && $leave->employee->user_id === $request->user()->id),
            404,
        );

        return ['success' => true, 'data' => [
            ...$leave->only(['id', 'start_date', 'end_date', 'start_portion', 'end_portion', 'total_days', 'reason', 'status', 'review_note', 'reviewed_at', 'created_at', 'has_attachment']),
            'employee_name' => $leave->employee->user->name,
            'leave_type_name' => $leave->leaveType->name,
            'reviewer_name' => $leave->reviewedBy?->name,
        ]];
    }

    public function attachment(Request $request, int $id)
    {
        $leave = LeaveRequest::with('employee')->findOrFail($id);
        abort_unless($request->user()->can('leave.review') || $leave->employee->user_id === $request->user()->id, 404);
        abort_unless($leave->attachment && Storage::disk('local')->exists($leave->attachment), 404);
        return Storage::disk('local')->download($leave->attachment);
    }
}
