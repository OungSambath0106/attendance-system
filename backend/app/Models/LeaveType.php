<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    protected $fillable = ['name', 'default_days_per_year', 'is_paid', 'is_active', 'description'];
    protected $casts = ['is_paid' => 'boolean', 'is_active' => 'boolean'];

    public function leaveRequests()
    {
        return $this->hasMany(LeaveRequest::class, 'leave_type_id');
    }
}
