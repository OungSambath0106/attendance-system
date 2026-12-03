<?php
namespace App\Services;

use App\Models\Attendance;
use Carbon\CarbonInterface;

class AttendanceCalculationService
{
    public function calculate(Attendance $record): array
    {
        $in = $record->clock_in_at;
        $out = $record->clock_out_at;
        $start = $record->scheduled_start_at;
        $end = $record->scheduled_end_at;
        $late = 0;
        if ($in && $start && $end && $in->gt($start->addMinutes($record->grace_minutes))) {
            $late = $this->elapsedWorkMinutes($record, $start, $in->min($end));
        }
        $early = $out && $end ? $this->minutes($out, $end) : 0;
        $working = $in && $out ? $this->netMinutes($record, $in, $out) : 0;
        $scheduled = $start && $end ? $this->netMinutes($record, $start, $end) : 0;

        return [
            'working_minutes' => $working,
            'late_minutes' => $late,
            'early_leave_minutes' => $out && $end && $out->lt($end->subMinutes($record->early_leave_grace_minutes)) ? $early : 0,
            'overtime_minutes' => max(0, $working - $scheduled),
        ];
    }

    public function halfDayMinutes(Attendance $record): ?int
    {
        if (!$record->scheduled_start_at || !$record->scheduled_end_at) {
            return null;
        }
        $minutes = $this->netMinutes($record, $record->scheduled_start_at, $record->scheduled_end_at);
        return $minutes > 0 ? (int) ceil($minutes / 2) : null;
    }

    private function elapsedWorkMinutes(Attendance $record, CarbonInterface $start, CarbonInterface $end): int
    {
        if ($record->scheduled_break_start_at && $record->scheduled_break_end_at) {
            return $this->netMinutes($record, $start, $end);
        }
        // Without timed break boundaries, deduct the budget only from a fully missed shift.
        return $end->gte($record->scheduled_end_at)
            ? $this->netMinutes($record, $start, $end)
            : $this->minutes($start, $end);
    }

    public function netMinutes(Attendance $record, CarbonInterface $start, CarbonInterface $end): int
    {
        $break = $record->break_minutes;
        if ($record->scheduled_break_start_at && $record->scheduled_break_end_at) {
            $break = $this->minutes($start->max($record->scheduled_break_start_at), $end->min($record->scheduled_break_end_at));
        }
        return max(0, $this->minutes($start, $end) - $break);
    }

    private function minutes(CarbonInterface $start, CarbonInterface $end): int
    {
        return max(0, (int) $start->diffInMinutes($end));
    }
}
