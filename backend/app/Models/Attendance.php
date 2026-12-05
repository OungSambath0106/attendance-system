<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    public const CUTOFF_TIMEZONE = 'Asia/Phnom_Penh';
    public const MISSING_SQL = "(coalesce(clock_out_method, '') = 'automatic' or (clock_in_at is not null and clock_out_at is null and (scheduled_end_at <= ? or (scheduled_end_at is null and attendance_date < ?))))";
    public const HISTORICAL_MISSING_SQL = "(is_missing_clock_out = 1 or ".self::MISSING_SQL.")";
    public const PROVISIONAL_SQL = "clock_out_method = 'automatic'";

    protected $appends = ['missing_clock_out'];

    public static function missingBindings(): array
    {
        $now = \Carbon\CarbonImmutable::now('UTC');
        return [$now, $now->setTimezone(self::CUTOFF_TIMEZONE)->toDateString()];
    }

    public function getMissingClockOutAttribute(): bool
    {
        [$now, $today] = self::missingBindings();
        return $this->clock_out_method === 'automatic' || ($this->clock_in_at && !$this->clock_out_at
            && ($this->scheduled_end_at ? $this->scheduled_end_at->lte($now) : $this->attendance_date < $today));
    }

    protected $fillable = ['employee_id', 'branch_id', 'attendance_date', 'timezone', 'scheduled_start_at', 'scheduled_end_at', 'scheduled_break_start_at', 'scheduled_break_end_at', 'clock_in_at', 'clock_out_at', 'break_minutes', 'grace_minutes', 'early_leave_grace_minutes', 'working_minutes', 'late_minutes', 'early_leave_minutes', 'overtime_minutes', 'status', 'remarks'];
    protected $casts = ['scheduled_start_at' => 'immutable_datetime', 'scheduled_end_at' => 'immutable_datetime', 'scheduled_break_start_at' => 'immutable_datetime', 'scheduled_break_end_at' => 'immutable_datetime', 'clock_in_at' => 'immutable_datetime', 'clock_out_at' => 'immutable_datetime'];

    protected function casts(): array
    {
        return ['is_auto_clock_out' => 'boolean', 'is_missing_clock_out' => 'boolean', 'auto_clock_out_at' => 'immutable_datetime'];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }


    public function attendanceLogs()
    {
        return $this->hasMany(AttendanceLog::class, 'attendance_id');
    }

    public function outsideAttendances()
    {
        return $this->hasMany(OutsideAttendance::class);
    }

    public function outsideClockIn()
    {
        return $this->hasOne(OutsideAttendance::class)->where('submission_type', OutsideAttendance::CLOCK_IN);
    }

}
