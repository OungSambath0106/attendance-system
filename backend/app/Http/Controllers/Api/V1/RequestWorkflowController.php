<?php
namespace App\Http\Controllers\Api\V1;

use App\Models\{Attendance, Employee, LeaveRequest, LeaveType, User};
use App\Notifications\AttendanceNotice;
use App\Services\{AttendanceService, AuditLogService, LeaveService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Notification, Storage};

class RequestWorkflowController
{
    public function types()
    {
        return ['success' => true, 'data' => LeaveType::where('is_active', true)->orderBy('name')->get()];
    }

    public function index(Request $request, AttendanceService $attendance)
    {
        $query = LeaveRequest::with('leaveType:id,name');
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
        return ['success' => true, 'data' => $query->latest('id')->paginate(20)];
    }

    public function store(Request $request, AttendanceService $attendance, LeaveService $leave)
    {
        $employee = $attendance->employee($request);
        $input = $request->validate([
            'leave_type_id' => ['required', \Illuminate\Validation\Rule::exists('leave_types', 'id')->where('is_active', true)],
            'start_date' => 'required|date_format:Y-m-d', 'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'start_portion' => 'required|in:full_day,morning,afternoon', 'end_portion' => 'required|in:full_day,morning,afternoon',
            'reason' => 'required|string|max:4000', 'attachment' => 'nullable|file|mimes:pdf,jpeg,png|max:5120',
        ]);
        $path = $request->hasFile('attachment') ? $request->file('attachment')->store('leave-documents', 'local') : null;
        if ($request->hasFile('attachment') && !$path) {
            abort(500);
        }
        try {
            $record = DB::transaction(function () use ($employee, $input, $leave, $path) {
                $employee = Employee::with('branch')->lockForUpdate()->findOrFail($employee->id);
                $input['total_days'] = $leave->calculate($employee, $input);
                $input['attachment'] = $path;
                $record = LeaveRequest::create([...$input, 'employee_id' => $employee->id, 'status' => 'pending']);
                $reviewers = User::permission('leave.review')->where('is_active', true)->get();
                Notification::send($reviewers, new AttendanceNotice('leave_submitted', ['id' => $record->id]));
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

    public function transition(Request $request, AuditLogService $audit, LeaveService $leave, int $id)
    {
        $status = $request->route('transition');
        $input = $request->validate(['review_note' => 'nullable|string|max:4000']);
        return DB::transaction(function () use ($request, $audit, $leave, $id, $status, $input) {
            $lookup = LeaveRequest::findOrFail($id);
            $employee = Employee::with('branch', 'user')->lockForUpdate()->findOrFail($lookup->employee_id);
            $record = LeaveRequest::lockForUpdate()->findOrFail($id);
            if ($status === 'cancelled') {
                abort_unless($employee->user_id === $request->user()->id, 404);
            } else {
                abort_if($employee->user_id === $request->user()->id, 403, 'You cannot review your own request.');
            }
            abort_unless($record->status === 'pending', 409, 'This request has already been processed.');
            $old = $record->attributesToArray();

            if ($status === 'approved') {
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
            $audit->record($request, "leave.$status", $record, $old);
            if ($status !== 'cancelled') {
                $employee->user->notify(new AttendanceNotice('leave_'.$status, ['id' => $record->id]));
            }
            return ['success' => true, 'data' => $record];
        }, 3);
    }

    public function showLeave(Request $request, int $id)
    {
        $leave = LeaveRequest::with(['employee.user:id,name', 'leaveType:id,name', 'reviewedBy:id,name', 'dateCancellations.cancelledBy:id,name'])->findOrFail($id);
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
            'date_cancellations' => $leave->dateCancellations->sortBy('leave_date')->values()->map(fn ($row) => [
                ...$row->only(['leave_date', 'reason', 'created_at']), 'cancelled_by' => $row->cancelledBy?->name,
            ]),
        ]];
    }

    public function cancellationDates(Request $request, LeaveService $leave, int $id)
    {
        return ['success' => true, 'data' => $leave->cancellationDates(LeaveRequest::findOrFail($id), $request->user()->id)];
    }

    public function cancelApprovedDate(Request $request, LeaveService $leave, AuditLogService $audit, int $id)
    {
        app()->setLocale(str_starts_with($request->header('Accept-Language', ''), 'km') ? 'km' : 'en');
        $input = $request->validate([
            'leave_date' => 'required_without:leave_dates|prohibits:leave_dates|date_format:Y-m-d',
            'leave_dates' => 'required_without:leave_date|array|list|min:1|max:367',
            'leave_dates.*' => 'required|date_format:Y-m-d|distinct:strict',
            'reason' => 'required|string|max:4000',
        ]);
        $record = $leave->cancelApprovedDates($request, $id, $input['leave_dates'] ?? [$input['leave_date']], $input['reason'], $audit);
        return ['success' => true, 'data' => $record];
    }

    public function attachment(Request $request, int $id)
    {
        $leave = LeaveRequest::with('employee')->findOrFail($id);
        abort_unless($request->user()->can('leave.review') || $leave->employee->user_id === $request->user()->id, 404);
        abort_unless($leave->attachment && Storage::disk('local')->exists($leave->attachment), 404);
        return Storage::disk('local')->download($leave->attachment);
    }
}
