<?php
namespace App\Http\Controllers\Api\V1;

use App\Models\{Branch, Department, Employee, Position, User};
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class OptionsController
{
    public function __invoke(Request $request, string $resource)
    {
        if ($resource === 'roles') {
            abort_unless($request->user()->hasRole('super_admin'), 403);
            return ['success' => true, 'data' => [
                'options' => Role::where('guard_name', 'web')->get(['id', 'name']),
                'assigned' => User::findOrFail($request->integer('id'))->getRoleNames(),
            ]];
        }
        [$class, $permissions] = match ($resource) {
            'branches' => [Branch::class, ['branches.manage', 'employees.manage', 'networks.view', 'networks.create', 'networks.update', 'holidays.manage', 'attendances.view', 'reports.view']],
            'departments' => [Department::class, ['positions.manage', 'departments.manage', 'employees.manage', 'attendances.view', 'reports.view']],
            'positions' => [Position::class, ['positions.manage', 'employees.manage', 'attendances.view', 'reports.view']],
            'employees' => [Employee::class, ['employees.manage', 'attendances.view', 'reports.view', 'leave.review']],
            default => abort(404),
        };
        abort_unless($request->user()->canAny($permissions), 403);
        $employee = $class === Employee::class;
        $inactivePermissions = $resource === 'branches' ? ['attendances.view', 'reports.view', 'networks.view'] : ['attendances.view', 'reports.view'];
        $includeInactive = $request->boolean('include_inactive') && $request->user()->canAny($inactivePermissions);
        $query = $class::query();
        if ($request->filled('id')) {
            $query->whereKey($request->integer('id'));
        } elseif ($employee) {
            if (!$includeInactive) $query->where('status', 'active');
        } else {
            if (!$includeInactive) $query->where('is_active', true);
            if ($class === Position::class && $request->filled('department_id')) {
                $query->where('department_id', $request->integer('department_id'));
            }
        }
        if ($request->filled('search')) {
            $search = '%'.substr($request->string('search'), 0, 100).'%';
            $employee ? $query->whereHas('user', fn ($q) => $q->where('name', 'like', $search))
                : $query->where('name', 'like', $search);
        }
        $items = $employee ? $query->with('user:id,name')->orderBy('employee_code')->limit(30)->get(['id', 'user_id'])
            ->map(fn (Employee $row) => ['id' => $row->id, 'name' => $row->user->name])
            : $query->orderBy('name')->limit(30)->get(['id', 'name']);
        return ['success' => true, 'data' => $items];
    }
}
