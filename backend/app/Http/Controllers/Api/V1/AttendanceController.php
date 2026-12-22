<?php
namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\ClockRequest;
use App\Services\AttendanceService;
use App\Services\NetworkValidationService;
use App\Services\ReportService;
use App\Models\Attendance;
use Illuminate\Http\Request;

class AttendanceController
{
    public function __construct(private AttendanceService $attendance) {}

    public function today(Request $request)
    {
        return $this->ok($this->attendance->today($this->attendance->employee($request)));
    }

    public function network(Request $request, NetworkValidationService $service)
    {
        $employee = $this->attendance->employee($request);
        ['match' => $match, 'configured' => $configured, 'ip' => $ip] = $service->check($employee, $request);
        if (app()->environment('local') && config('attendance.network_diagnostics')) {
            \Illuminate\Support\Facades\Log::debug('Attendance network check', [
                'ip' => $ip,
                'remote_addr' => $request->server('REMOTE_ADDR'),
                'forwarded_for' => substr((string) $request->header('X-Forwarded-For'), 0, 200),
                'trusted_proxy' => $request->isFromTrustedProxy(),
                'branch_id' => $employee->branch_id,
                'branch_active' => $employee->branch->is_active,
                'development_cidr' => config('attendance.development_cidr'),
                'configured_networks' => $configured,
                'matched_network' => $match?->ip_address,
            ]);
        }
        return $this->ok([
            'network_verified' => (bool) $match, 'network_name' => $match?->name,
            'can_clock_in_on_network' => (bool) $match, 'requires_clock_out_network' => false,
        ]);
    }

    public function clockIn(ClockRequest $request)
    {
        return $this->ok($this->attendance->clock($request, $request->validated('request_id'), 'clock_in'));
    }

    public function clockOut(ClockRequest $request)
    {
        return $this->ok($this->attendance->clock($request, $request->validated('request_id'), 'clock_out'));
    }

    public function history(Request $request)
    {
        return $this->ok(ReportService::withOutsideCounts($this->historyQuery($request))->latest('attendance_date')->paginate(20));
    }

    public function summary(Request $request)
    {
        return $this->ok($this->historyQuery($request)->selectRaw(
            'status, count(*) as days, sum(case when late_minutes > 0 then 1 else 0 end) as late_days,
            sum(case when '.Attendance::PROVISIONAL_SQL.' then 0 else working_minutes end) as working_minutes,
            sum(case when '.Attendance::PROVISIONAL_SQL.' then working_minutes else 0 end) as provisional_working_minutes,
            sum(case when '.Attendance::MISSING_SQL.' then 1 else 0 end) as missing_clock_out_days,
            sum(case when '.Attendance::HISTORICAL_MISSING_SQL.' then 1 else 0 end) as historical_missing_clock_out_days',
            [...Attendance::missingBindings(), ...Attendance::missingBindings()],
        )->selectRaw(ReportService::OUTSIDE_COUNTS_SQL)->withCasts(ReportService::OUTSIDE_COUNT_CASTS)->groupBy('status')->get());
    }

    private function historyQuery(Request $request)
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', 'in:present,absent,on_leave,holiday,day_off,incomplete'],
            'clock_out_filter' => ReportService::CLOCK_OUT_FILTER,
            'clock_in_method' => ['nullable', 'in:office,outside'],
        ]);
        $query = $this->attendance->employee($request)->attendances();
        if (!empty($filters['month'])) {
            $query->where('attendance_date', 'like', $filters['month'].'-%');
        }
        foreach (['start_date' => '>=', 'end_date' => '<='] as $field => $operator) {
            if (!empty($filters[$field])) {
                $query->where('attendance_date', $operator, $filters[$field]);
            }
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['clock_in_method'])) {
            $query->where('clock_in_method', $filters['clock_in_method']);
        }
        ReportService::filterClockOut($query, $filters['clock_out_filter'] ?? null);
        return $query;
    }

    private function ok(mixed $data)
    {
        return response()->json(['success' => true, 'data' => $data])->header('Cache-Control', 'private, no-store');
    }
}
