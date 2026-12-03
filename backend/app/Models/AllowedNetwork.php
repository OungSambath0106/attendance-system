<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AllowedNetwork extends Model
{
    protected $fillable = ['branch_id', 'name', 'ip_address', 'description', 'is_active', 'is_development_only', 'created_by'];
    protected $casts = ['is_active' => 'boolean', 'is_development_only' => 'boolean'];

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attendanceLogs()
    {
        return $this->hasMany(AttendanceLog::class, 'allowed_network_id');
    }
}
