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
        if ($module === 'holidays' && $request->filled('year')) {
            $query->whereYear('holiday_date', $request->integer('year'));
        }
        if ($request->filled('search')) {
            $query->where('name', 'like', '%'.substr($request->string('search'), 0, 100).'%');
        }
        return ['success' => true, 'data' => $query->latest('id')->paginate(20)];
    }

    public function calendar(Request $request)
    {
        $month = $request->validate(['month' => 'required|date_format:Y-m'])['month'];
        $date = \Carbon\CarbonImmutable::parse($month.'-01');
        $holidays = Holiday::with('branch:id,name')->whereBetween('holiday_date', [$date->toDateString(), $date->endOfMonth()->toDateString()])
            ->orderBy('holiday_date')->orderBy('name')->get();
        return ['success' => true, 'data' => $holidays];
    }

    public function show(Request $request)
    {
        $module = $request->route('module');
        $item = self::MODELS[$module]::findOrFail($request->route('id'));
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
}
