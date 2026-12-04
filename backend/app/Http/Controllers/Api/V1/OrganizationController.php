<?php
namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\OrganizationRequest;
use App\Models\{Branch, Department, Holiday, LeaveType, Position};
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrganizationController
{
    private const MODELS = [
        'branches' => Branch::class, 'departments' => Department::class, 'positions' => Position::class,
        'holidays' => Holiday::class, 'leave-types' => LeaveType::class,
    ];

    public function index(Request $request)
    {
        $module = $request->route('module');
        $query = self::MODELS[$module]::query();
        if ($module === 'positions') {
            $query->with('department:id,name');
        }
        if ($module === 'holidays') {
            $query->where('is_cambodia_public', false);
            if ($request->filled('year')) {
                $query->whereYear('holiday_date', $request->integer('year'));
            }
        }
        if ($request->filled('search')) {
            $query->where('name', 'like', '%'.substr($request->string('search'), 0, 100).'%');
        }
        return ['success' => true, 'data' => $query->latest('id')->paginate(20)];
    }

    public function calendar(Request $request)
    {
        return $this->holidayCalendar($request);
    }

    public function employeeCalendar(Request $request)
    {
        $employee = $request->user()->employee;
        abort_unless($employee?->status === 'active', 403);

        return $this->holidayCalendar($request, employeeOnly: true, branchId: $employee->branch_id);
    }

    private function holidayCalendar(Request $request, bool $employeeOnly = false, ?int $branchId = null): array
    {
        $month = $request->validate(['month' => 'required|date_format:Y-m'])['month'];
        $date = \Carbon\CarbonImmutable::parse($month.'-01');
        $holidays = Holiday::with('branch:id,name')
            ->whereBetween('holiday_date', [$date->toDateString(), $date->endOfMonth()->toDateString()]);
        if ($employeeOnly) {
            $holidays->where(fn ($query) => $query->whereNull('branch_id')
                ->when($branchId !== null, fn ($query) => $query->orWhere('branch_id', $branchId)));
        }
        return ['success' => true, 'data' => $holidays->orderBy('holiday_date')->orderBy('name')->get()];
    }

    public function show(Request $request)
    {
        $module = $request->route('module');
        $item = self::MODELS[$module]::findOrFail($request->route('id'));
        abort_if($module === 'holidays' && $item->is_cambodia_public, 404);
        return ['success' => true, 'data' => $item];
    }

    public function save(OrganizationRequest $request, AuditLogService $audit)
    {
        $module = $request->route('module');
        $id = $request->route('id');
        $input = $request->validated();
        $result = DB::transaction(function () use ($request, $audit, $module, $id, $input) {
            $class = self::MODELS[$module];
            $previous = $id ? $class::lockForUpdate()->findOrFail($id) : null;
            abort_if($module === 'holidays' && $previous?->is_cambodia_public, 404);
            $model = $previous ?? new $class;
            $old = $model->attributesToArray();
            if ($module === 'positions' && $previous && $previous->department_id !== (int) $input['department_id'] && $previous->employees()->exists()) {
                throw ValidationException::withMessages(['department_id' => ['This position is assigned to employees.']]);
            }
            $model->fill($input)->save();
            $audit->record($request, $id ? 'updated' : 'created', $model, $old);
            return $model;
        }, 3);
        return response()->json(['success' => true, 'data' => $result], $id ? 200 : 201);
    }

    public function deleteHoliday(Request $request, AuditLogService $audit)
    {
        DB::transaction(function () use ($request, $audit) {
            $holiday = Holiday::where('is_cambodia_public', false)->lockForUpdate()->findOrFail($request->route('id'));
            $audit->record($request, 'deleted', $holiday, $holiday->attributesToArray());
            $holiday->delete();
        }, 3);

        return response()->noContent();
    }
}
