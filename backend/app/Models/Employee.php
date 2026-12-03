<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    protected $fillable = ['user_id', 'employee_code', 'department_id', 'position_id', 'branch_id', 'full_name_kh', 'phone', 'avatar', 'joining_date', 'employment_end_date', 'employment_type', 'status'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function position()
    {
        return $this->belongsTo(Position::class, 'position_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }


    public function attendances()
    {
        return $this->hasMany(Attendance::class, 'employee_id');
    }

    public function attendanceCorrections()
    {
        return $this->hasMany(AttendanceCorrection::class, 'employee_id');
    }

    public function leaveRequests()
    {
        return $this->hasMany(LeaveRequest::class, 'employee_id');
    }
}
