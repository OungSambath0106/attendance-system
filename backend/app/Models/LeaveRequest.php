<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveRequest extends Model
{
    protected $appends = ['has_attachment'];

    public function getHasAttachmentAttribute(): bool
    {
        return (bool) $this->attachment;
    }

    protected $hidden = ['attachment'];
    protected $fillable = ['employee_id', 'leave_type_id', 'start_date', 'end_date', 'start_portion', 'end_portion', 'total_days', 'reason', 'attachment', 'status', 'reviewed_by', 'reviewed_at', 'review_note'];
    protected $casts = ['reviewed_at' => 'immutable_datetime'];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function reviewedBy()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function dateCancellations()
    {
        return $this->hasMany(LeaveDateCancellation::class);
    }

    public function portionOn(string $date): string
    {
        return match ($date) {
            $this->start_date => $this->start_portion,
            $this->end_date => $this->end_portion,
            default => 'full_day',
        };
    }
}
