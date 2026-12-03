<?php
namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use \Illuminate\Notifications\Notifiable, \Spatie\Permission\Traits\HasRoles;

    protected $guard_name = 'web';
    protected $hidden = ['password', 'remember_token'];
    protected $fillable = ['name', 'email', 'password', 'is_active', 'email_verified_at', 'remember_token', 'last_login_at', 'must_change_password'];
    protected $casts = ['is_active' => 'boolean', 'email_verified_at' => 'immutable_datetime', 'last_login_at' => 'immutable_datetime', 'must_change_password' => 'boolean', 'password' => 'hashed'];

    public function employee()
    {
        return $this->hasOne(Employee::class, 'user_id');
    }

    public function allowedNetworks()
    {
        return $this->hasMany(AllowedNetwork::class, 'created_by');
    }


    public function attendanceCorrections()
    {
        return $this->hasMany(AttendanceCorrection::class, 'reviewed_by');
    }

    public function leaveRequests()
    {
        return $this->hasMany(LeaveRequest::class, 'reviewed_by');
    }

    public function settings()
    {
        return $this->hasMany(Setting::class, 'updated_by');
    }

    public function activityLogs()
    {
        return $this->hasMany(ActivityLog::class, 'user_id');
    }
}
