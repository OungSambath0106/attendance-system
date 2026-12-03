<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $fillable = ['employee_id', 'branch_id', 'attendance_date', 'timezone', 'scheduled_start_at', 'scheduled_end_at', 'scheduled_break_start_at', 'scheduled_break_end_at', 'clock_in_at', 'clock_out_at', 'break_minutes', 'grace_minutes', 'early_leave_grace_minutes', 'working_minutes', 'late_minutes', 'early_leave_minutes', 'overtime_minutes', 'status', 'remarks'];
    protected $casts = ['scheduled_start_at' => 'immutable_datetime', 'scheduled_end_at' => 'immutable_datetime', 'scheduled_break_start_at' => 'immutable_datetime', 'scheduled_break_end_at' => 'immutable_datetime', 'clock_in_at' => 'immutable_datetime', 'clock_out_at' => 'immutable_datetime'];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }


    public function attendanceLogs()
    {
        return $this->hasMany(AttendanceLog::class, 'attendance_id');
    }

    public function attendanceCorrections()
    {
        return $this->hasMany(AttendanceCorrection::class, 'attendance_id');
    }
}
