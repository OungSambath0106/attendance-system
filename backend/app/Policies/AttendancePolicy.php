<?php
namespace App\Policies;

use App\Models\{Attendance, User};

class AttendancePolicy
{
    public function view(User $user, Attendance $attendance): bool
    {
        return $user->can('attendances.view') || $user->employee?->id === $attendance->employee_id;
    }
}
