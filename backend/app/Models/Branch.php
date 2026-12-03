<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    protected $fillable = ['name', 'code', 'address', 'timezone', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function employees()
    {
        return $this->hasMany(Employee::class, 'branch_id');
    }

    public function allowedNetworks()
    {
        return $this->hasMany(AllowedNetwork::class, 'branch_id');
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class, 'branch_id');
    }

    public function holidays()
    {
        return $this->hasMany(Holiday::class, 'branch_id');
    }
}
