<?php
namespace App\Http\Controllers\Api\V1;

use App\Exports\AttendanceExport;
use App\Http\Resources\AttendanceResource;
use App\Models\{Attendance, Setting};
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;

class ReportController
{
    public function index(Request $request, ReportService $reports)
    {
        $report = $request->route('report');
        [$query, $start, $end] = $reports->query($request, $report, $request->route('id') ? (int) $request->route('id') : null);
        $data = $report === 'monthly' ? $reports->monthly($query)->paginate(20)
            : ReportService::withOutsideCounts($query)->with(ReportService::RELATIONS)->latest('attendance_date')->latest('id')->paginate(20);
        return ['success' => true, 'data' => $data, 'period' => [$start, $end]];
    }

    public function show(Request $request, int $id)
    {
        $record = ReportService::withOutsideCounts(Attendance::with(ReportService::RELATIONS))->findOrFail($id);
        Gate::authorize('view', $record);
        if ($request->user()->can('audit.view')) {
            $record->load('attendanceLogs');
        }
        return ['success' => true, 'data' => new AttendanceResource($record)];
    }

    public function export(Request $request, ReportService $reports)
    {
        $report = $request->validate(['report' => 'nullable|in:daily,weekly,monthly,employee,department,branch,late,absence,leave,missing-clock-out'])['report'] ?? 'monthly';
        [$query, $start, $end] = $reports->query($request, $report);
        $monthly = $report === 'monthly';
        $query = $monthly ? $reports->monthly($query) : ReportService::withOutsideCounts($query)->with(ReportService::RELATIONS)->orderBy('id');
        return Excel::download(new AttendanceExport($query, Setting::where('key', 'company_name')->value('value') ?? config('app.name'), "$start to $end", $monthly), 'attendance.xlsx');
    }
}
