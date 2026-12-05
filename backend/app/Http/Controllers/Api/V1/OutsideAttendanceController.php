<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\OutsideAttendanceExport;
use App\Http\Requests\StoreOutsideAttendanceRequest;
use App\Http\Resources\OutsideAttendanceResource;
use App\Models\{Attendance, OutsideAttendance};
use App\Services\{AttendanceService, OutsideAttendanceService};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Gate, Storage};
use Maatwebsite\Excel\Facades\Excel;

class OutsideAttendanceController
{
    private const RELATIONS = ['employee.user', 'employee.department', 'employee.position', 'purpose', 'attendance.branch'];

    public function __construct(private AttendanceService $attendance) {}

    public function store(StoreOutsideAttendanceRequest $request, OutsideAttendanceService $service)
    {
        $outside = $service->submit($request, $request->validated());
        return $this->json(new OutsideAttendanceResource($outside->loadMissing(self::RELATIONS)), $outside->wasRecentlyCreated ? 201 : 200);
    }

    public function index(Request $request)
    {
        $page = $this->query($request)->paginate(20);
        $page->through(fn ($row) => (new OutsideAttendanceResource($row))->resolve($request));
        return $this->json($page);
    }

    public function show(Request $request, OutsideAttendance $outside)
    {
        $this->authorize($request, $outside);
        return $this->json(new OutsideAttendanceResource($outside->loadMissing(self::RELATIONS)));
    }

    public function photo(Request $request, OutsideAttendance $outside)
    {
        $this->authorize($request, $outside);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($outside->photo_path), 404);
        return $disk->response($outside->photo_path, null, [
            'Content-Type' => str_ends_with($outside->photo_path, '.webp') ? 'image/webp' : 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function summary()
    {
        $today = CarbonImmutable::now(Attendance::CUTOFF_TIMEZONE)->startOfDay();
        $rows = OutsideAttendance::where('submitted_at', '>=', $today->utc())->where('submitted_at', '<', $today->addDay()->utc());
        return $this->json([
            'outside_today' => (clone $rows)->count(),
            'employees_outside_today' => (clone $rows)->where('submission_type', OutsideAttendance::CLOCK_IN)->distinct()->count('employee_id'),
            'outside_visits_today' => $rows->where('submission_type', OutsideAttendance::VISIT)->count(),
        ]);
    }

    public function export(Request $request)
    {
        return Excel::download(new OutsideAttendanceExport($this->query($request)), 'outside-attendance.xlsx',
            headers: ['Cache-Control' => 'private, no-store']);
    }

    private function query(Request $request)
    {
        $admin = $request->route('admin');
        $input = $request->validate([
            'start_date' => 'nullable|date_format:Y-m-d', 'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'employee_id' => 'nullable|integer', 'department_id' => 'nullable|integer', 'branch_id' => 'nullable|integer',
            'outside_purpose_id' => 'nullable|integer', 'submission_type' => 'nullable|in:outside_clock_in,outside_visit',
            'search' => 'nullable|string|max:150', 'sort' => 'nullable|in:newest,oldest',
        ]);
        $query = OutsideAttendance::with(self::RELATIONS);
        if (!$admin) {
            $query->where('employee_id', $this->attendance->employee($request)->id);
        }
        foreach (['employee_id', 'outside_purpose_id', 'submission_type'] as $key) {
            if ((!$admin && $key === 'employee_id') || empty($input[$key])) {
                continue;
            }
            $query->where($key, $input[$key]);
        }
        foreach (['start_date' => '>=', 'end_date' => '<='] as $key => $operator) {
            if (isset($input[$key])) {
                $query->where('attendance_date', $operator, $input[$key]);
            }
        }
        if ($admin && isset($input['department_id'])) {
            $query->whereRelation('employee', 'department_id', $input['department_id']);
        }
        if ($admin && isset($input['branch_id'])) {
            $query->whereRelation('attendance', 'branch_id', $input['branch_id']);
        }
        if ($admin && ($search = $input['search'] ?? null)) {
            $query->whereHas('employee', fn ($employee) => $employee->where(fn ($fields) => $fields
                ->where('employee_code', 'like', "%$search%")->orWhereRelation('user', 'name', 'like', "%$search%")));
        }
        $direction = ($input['sort'] ?? null) === 'oldest' ? 'asc' : 'desc';
        return $query->orderBy('submitted_at', $direction)->orderBy('id', $direction);
    }

    private function authorize(Request $request, OutsideAttendance $outside): void
    {
        Gate::authorize($request->route('admin') ? 'view' : 'viewOwn', $outside);
    }

    private function json(mixed $data, int $status = 200)
    {
        return response()->json(['success' => true, 'data' => $data], $status)->header('Cache-Control', 'private, no-store');
    }
}
