<?php

namespace App\Notifications;

use App\Models\OutsideAttendance;

class OutsideAttendanceNotification extends AttendanceNotice
{
    public function __construct(OutsideAttendance $outside)
    {
        $employee = $outside->employee;
        $name = $employee->user->name;
        $purpose = $outside->purpose->name;
        parent::__construct('outside_attendance', [
            'notification_type' => 'outside_attendance', 'title' => 'Go Outside',
            'message' => "$name submitted outside attendance for $purpose.",
            'outside_attendance_id' => $outside->id, 'attendance_id' => $outside->attendance_id,
            'employee_id' => $employee->id, 'employee_name' => $name, 'employee_code' => $employee->employee_code,
            'department_name' => $employee->department->name, 'position_name' => $employee->position->name,
            'branch_name' => $outside->attendance->branch->name, 'attendance_date' => $outside->attendance_date,
            'submitted_at' => $outside->submitted_at, 'outside_purpose' => $purpose,
            'outside_purpose_kh' => $outside->purpose->name_kh, 'submission_type' => $outside->submission_type,
        ]);
    }
}
