<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceLog extends Model
{
    public const UPDATED_AT = null;
    protected $fillable = ['attendance_id', 'allowed_network_id', 'matched_network_snapshot', 'event_type', 'event_at', 'ip_address', 'network_verified', 'user_agent', 'source', 'request_id'];
    protected $casts = ['event_at' => 'immutable_datetime', 'network_verified' => 'boolean'];

    public function attendance()
    {
        return $this->belongsTo(Attendance::class, 'attendance_id');
    }

    public function allowedNetwork()
    {
        return $this->belongsTo(AllowedNetwork::class, 'allowed_network_id');
    }

    public function outsideAttendance()
    {
        return $this->belongsTo(OutsideAttendance::class);
    }
}
