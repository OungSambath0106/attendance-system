<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveDateCancellation extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['leave_date', 'cancelled_by', 'reason'];

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
