<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutsidePurpose extends Model
{
    protected $fillable = ['name', 'name_kh', 'description', 'is_active', 'requires_remarks'];
    protected $casts = ['is_active' => 'boolean', 'requires_remarks' => 'boolean'];

    public function outsideAttendances()
    {
        return $this->hasMany(OutsideAttendance::class);
    }
}
