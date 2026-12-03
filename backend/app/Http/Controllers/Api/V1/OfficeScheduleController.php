<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Setting;
use App\Services\{AuditLogService, OfficeScheduleService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OfficeScheduleController
{
    public function show(OfficeScheduleService $schedule): array
    {
        return ['success' => true, 'data' => array_values($schedule->days())];
    }

    public function update(Request $request, AuditLogService $audit): array
    {
        $input = $request->validate([
            'days' => 'required|array|size:7',
            'days.*' => 'array:day_of_week,is_working_day,start_time,end_time,break_start,break_end,grace_minutes,early_leave_grace_minutes',
            'days.*.day_of_week' => 'required|integer|between:1,7|distinct',
            'days.*.is_working_day' => 'required|boolean',
            'days.*.start_time' => 'nullable|date_format:H:i',
            'days.*.end_time' => 'nullable|date_format:H:i',
            'days.*.break_start' => 'nullable|date_format:H:i',
            'days.*.break_end' => 'nullable|date_format:H:i',
            'days.*.grace_minutes' => 'required|integer|between:0,180',
            'days.*.early_leave_grace_minutes' => 'required|integer|between:0,180',
        ]);
        $days = [];
        foreach ($input['days'] as $index => $day) {
            $working = (bool) $day['is_working_day'];
            $start = $working ? ($day['start_time'] ?? null) : null;
            $end = $working ? ($day['end_time'] ?? null) : null;
            $breakStart = $working ? ($day['break_start'] ?? null) : null;
            $breakEnd = $working ? ($day['break_end'] ?? null) : null;
            $offset = fn (string $value) => strtotime('1970-01-01 '.$value.' UTC') + ($value < $start ? 86400 : 0);
            if ($working && (!$start || !$end || $start === $end || (bool) $breakStart !== (bool) $breakEnd
                || ($breakStart && ($offset($breakStart) >= $offset($breakEnd) || $offset($breakEnd) > $offset($end))))) {
                throw ValidationException::withMessages(["days.$index.start_time" => ['Enter work hours and a break within those hours.']]);
            }
            $days[(int) $day['day_of_week']] = [
                'day_of_week' => (int) $day['day_of_week'], 'is_working_day' => $working,
                'start_time' => $start, 'end_time' => $end, 'break_start' => $breakStart, 'break_end' => $breakEnd,
                'break_minutes' => $breakStart ? intdiv($offset($breakEnd) - $offset($breakStart), 60) : 0,
                'grace_minutes' => $working ? (int) $day['grace_minutes'] : 0,
                'early_leave_grace_minutes' => $working ? (int) $day['early_leave_grace_minutes'] : 0,
            ];
        }
        ksort($days);
        $days = array_values($days);
        DB::transaction(function () use ($request, $audit, $days) {
            $setting = Setting::where('key', 'office_schedule')->lockForUpdate()->firstOrFail();
            $old = $setting->attributesToArray();
            $setting->update(['value' => json_encode($days, JSON_THROW_ON_ERROR), 'updated_by' => $request->user()->id]);
            $audit->record($request, 'setting.office_schedule_updated', $setting, $old);
        });

        return ['success' => true, 'data' => $days];
    }
}
