<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceCorrection extends Model
{
    protected $fillable = ['employee_id', 'attendance_id', 'attendance_date', 'requested_clock_in_at', 'requested_clock_out_at', 'reason', 'status', 'reviewed_by', 'reviewed_at', 'review_note'];
    protected $casts = ['requested_clock_in_at' => 'immutable_datetime', 'requested_clock_out_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime'];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function attendance()
    {
        return $this->belongsTo(Attendance::class, 'attendance_id');
    }

    public function reviewedBy()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
