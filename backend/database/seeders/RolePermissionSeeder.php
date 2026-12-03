<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $employee = ['attendance.self', 'profile.self', 'leave.self', 'corrections.self'];
        $hr = ['dashboard.view', 'employees.manage', 'departments.manage', 'positions.manage', 'office-schedule.manage',
            'attendances.view', 'corrections.review', 'leave.review', 'holidays.manage', 'reports.view', 'reports.export'];
        $security = ['branches.manage', 'leave-types.manage', 'networks.view', 'networks.create', 'networks.update',
            'networks.change_status', 'roles.manage', 'settings.manage', 'audit.view'];
        foreach ([...$employee, ...$hr, ...$security] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (['employee' => $employee, 'hr_admin' => $hr, 'super_admin' => [...$employee, ...$hr, ...$security]] as $name => $permissions) {
            $role = Role::findOrCreate($name, 'web');
            $role->givePermissionTo($permissions);
        }
    }
}
