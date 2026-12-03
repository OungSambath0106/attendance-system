<?php
namespace App\Services;

use App\Models\{Attendance, Setting};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class ReportService
{
    public const RELATIONS = ['employee.user:id,name', 'employee.department:id,name', 'employee.position:id,name', 'branch:id,name'];

    public function query(Request $request, ?string $report = null, ?int $id = null)
    {
        $input = $request->validate([
            'start_date' => 'nullable|date_format:Y-m-d', 'end_date' => 'nullable|date_format:Y-m-d',
            'employee_id' => 'nullable|integer', 'department_id' => 'nullable|integer', 'position_id' => 'nullable|integer', 'branch_id' => 'nullable|integer',
            'status' => 'nullable|in:present,absent,on_leave,holiday,day_off,incomplete',
            'month' => 'nullable|integer|between:1,12', 'year' => 'nullable|integer|between:1900,2100',
            'late' => 'nullable|boolean', 'early' => 'nullable|boolean', 'missing' => 'nullable|boolean',
        ]);
        $today = CarbonImmutable::now(Setting::where('key', 'company_timezone')->value('value') ?? config('attendance.timezone'));
        $period = !empty($input['month']) || !empty($input['year'])
            ? $today->setDate($input['year'] ?? $today->year, $input['month'] ?? $today->month, 1)
            : $today;
        [$start, $end] = match ($report) {
            'daily' => [$period, $period],
            'weekly' => [$period->startOfWeek(), $period->endOfWeek()],
            default => [$period->startOfMonth(), $period->endOfMonth()],
        };
        $start = $input['start_date'] ?? $start->toDateString();
        $end = $input['end_date'] ?? $end->toDateString();
        abort_if($end < $start || CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) > 366, 422, 'Choose a date range of at most one year.');
        if ($id && in_array($report, ['employee', 'department', 'branch'], true)) {
            $input[$report.'_id'] = $id;
        }
        $query = Attendance::whereBetween('attendance_date', [$start, $end]);
        foreach (['employee_id', 'branch_id', 'status'] as $field) {
            if (!empty($input[$field])) {
                $query->where($field, $input[$field]);
            }
        }
        foreach (['department_id', 'position_id'] as $field) {
            if (!empty($input[$field])) {
                $query->whereHas('employee', fn ($q) => $q->where($field, $input[$field]));
            }
        }
        if (!empty($input['late']) || $report === 'late') {
            $query->where('late_minutes', '>', 0);
        }
        if (!empty($input['early'])) {
            $query->where('early_leave_minutes', '>', 0);
        }
        if (!empty($input['missing']) || $report === 'missing-clock-out') {
            $query->where('status', 'incomplete')->whereNotNull('clock_in_at')->whereNull('clock_out_at');
        }
        if ($report === 'absence') {
            $query->where('status', 'absent');
        }
        if ($report === 'leave') {
            $query->where('status', 'on_leave');
        }
        return [$query, $start, $end];
    }

    public function monthly($query)
    {
        return $query->select('employee_id')
            ->selectRaw("sum(scheduled_start_at is not null and status not in ('holiday','day_off')) as scheduled_days, sum(status in ('present','incomplete')) as present_days, sum(status = 'absent') as absent_days,
                sum(status = 'on_leave') as leave_days, sum(late_minutes > 0) as late_days,
                sum(late_minutes) as late_minutes, sum(early_leave_minutes) as early_leave_minutes,
                sum(working_minutes) as working_minutes, sum(overtime_minutes) as overtime_minutes,
                sum(status = 'incomplete' and clock_in_at is not null and clock_out_at is null) as missing_clock_out_days")
            ->groupBy('employee_id')->with(array_slice(self::RELATIONS, 0, 3))->orderBy('employee_id');
    }
}
