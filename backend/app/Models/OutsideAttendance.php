<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutsideAttendance extends Model
{
    public const CLOCK_IN = 'outside_clock_in';
    public const VISIT = 'outside_visit';

    protected $fillable = ['attendance_id', 'employee_id', 'outside_purpose_id', 'attendance_date', 'submitted_at',
        'submission_type', 'photo_path', 'latitude', 'longitude', 'accuracy_meters', 'location_captured_at',
        'remarks', 'ip_address', 'request_id'];
    protected $hidden = ['photo_path', 'request_id', 'ip_address'];
    protected $casts = ['submitted_at' => 'immutable_datetime', 'location_captured_at' => 'immutable_datetime',
        'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'accuracy_meters' => 'decimal:2'];

    public function attendance()
    {
        return $this->belongsTo(Attendance::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function purpose()
    {
        return $this->belongsTo(OutsidePurpose::class, 'outside_purpose_id');
    }
}
