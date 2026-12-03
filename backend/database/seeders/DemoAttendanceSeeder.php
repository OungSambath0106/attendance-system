<?php
namespace Database\Seeders;

use App\Models\Employee;
use App\Services\{AttendanceCalculationService, OfficeScheduleService};
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class DemoAttendanceSeeder extends Seeder
{
    public function run(OfficeScheduleService $officeSchedule, AttendanceCalculationService $calculations): void
    {
        abort_unless(app()->environment('local'), 403, 'Demo data is local only.');
        $employee = Employee::where('employee_code', 'DEMO-001')->whereHas('user', fn ($query) =>
            $query->where('email', 'demo-employee@example.test'))->firstOrFail();
        $today = CarbonImmutable::now($employee->branch->timezone);
        for ($offset = 1; $offset <= 14; $offset++) {
            $schedule = $officeSchedule->forDate($employee, $today->subDays($offset)->toDateString());
            if (!$schedule) {
                continue;
            }
            $record = $employee->attendances()->firstOrNew(['attendance_date' => $schedule['attendance_date']]);
            if ($record->exists) {
                continue;
            }
            $record->fill([...$schedule, 'clock_in_at' => $schedule['scheduled_start_at']->addMinutes($offset % 3 === 0 ? 10 : 0),
                'clock_out_at' => $schedule['scheduled_end_at'], 'status' => 'present', 'remarks' => 'Development fixture']);
            $record->fill($calculations->calculate($record))->save();
        }
    }
}
