<?php

namespace App\Policies;

use App\Models\{OutsideAttendance, User};

class OutsideAttendancePolicy
{
    public function viewOwn(User $user, OutsideAttendance $outside): bool
    {
        return $user->can('outside_attendance.view_own')
            && $user->employee?->status === 'active' && $user->employee->id === $outside->employee_id;
    }

    public function view(User $user, OutsideAttendance $outside): bool
    {
        return $user->can('outside_attendance.view_all') && $user->can('attendances.view')
            && $user->can('view', $outside->attendance);
    }
}
