<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $employee = ['attendance.self', 'profile.self', 'leave.self'];
        $hr = ['dashboard.view', 'employees.manage', 'departments.manage', 'positions.manage', 'office-schedule.manage',
            'attendances.view', 'leave.review', 'holidays.manage', 'reports.view', 'reports.export'];
        $security = ['branches.manage', 'leave-types.manage', 'networks.view', 'networks.create', 'networks.update',
            'networks.change_status', 'roles.manage', 'settings.manage', 'audit.view'];
        foreach ([...$employee, ...$hr, ...$security] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (['employee' => $employee, 'hr_admin' => $hr, 'super_admin' => [...$employee, ...$hr, ...$security]] as $name => $permissions) {
            $role = Role::findOrCreate($name, 'web');
            $role->givePermissionTo($permissions);
        }
        $this->grantOutsideAttendance();
    }

    public function grantOutsideAttendance(): void
    {
        $employee = ['outside_attendance.submit', 'outside_attendance.view_own'];
        $review = ['outside_attendance.view_all', 'outside_attendance.export'];
        $manage = ['outside_purposes.view', 'outside_purposes.create', 'outside_purposes.update', 'outside_purposes.change_status'];
        foreach ([...$employee, ...$review, ...$manage] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (['employee' => $employee, 'hr_admin' => $review, 'super_admin' => [...$employee, ...$review, ...$manage]] as $role => $abilities) {
            Role::findOrCreate($role, 'web')->givePermissionTo($abilities);
        }
    }
}
