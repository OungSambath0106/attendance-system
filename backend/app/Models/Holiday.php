<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $fillable = ['branch_id', 'name', 'holiday_date', 'type', 'description'];
    protected $casts = ['is_cambodia_public' => 'boolean'];

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }
}
