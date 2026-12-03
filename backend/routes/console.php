<?php
use App\Models\{Attendance, Employee};
use App\Services\OfficeScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Artisan, DB, Schedule};

Artisan::command('attendance:setup-admin', function () {
    $email = $this->ask('Administrator email');
    $password = $this->secret('Temporary password (8 characters minimum)');
    if (!$email || $password !== $this->secret('Confirm temporary password')) {
        $this->error('The credentials did not match.');
        return 1;
    }
    config(['attendance.admin_email' => $email, 'attendance.admin_password' => $password]);
    app(\Database\Seeders\DatabaseSeeder::class)->run();
    $this->info('Administrator setup complete.');
    return 0;
});

Artisan::command('attendance:finalize {--days=2}', function (OfficeScheduleService $officeSchedule) {
    $now = CarbonImmutable::now('UTC');
    $days = max(1, min(31, (int) $this->option('days')));
    Employee::with('branch')->whereIn('status', ['active', 'resigned'])->chunkById(100, function ($employees) use ($officeSchedule, $now, $days) {
        foreach ($employees as $employee) {
            $local = $now->setTimezone($employee->branch->timezone);
            DB::transaction(function () use ($employee, $officeSchedule, $now, $local, $days) {
                Employee::lockForUpdate()->findOrFail($employee->id);
                $employee->attendances()->where('status', 'present')->whereNotNull('clock_in_at')
                    ->whereNull('clock_out_at')->where('scheduled_end_at', '<=', $now->subHours(8))
                    ->update(['status' => 'incomplete']);
                for ($i = 0; $i < $days; $i++) {
                    $date = $local->subDays($i)->toDateString();
                    $schedule = $officeSchedule->forDate($employee, $date);
                    if (!$schedule || $schedule['scheduled_end_at']->gt($now)) {
                        continue;
                    }
                    $existing = $employee->attendances()->where('attendance_date', $date)->first();
                    if (!$existing) {
                        $eligible = $officeSchedule->eligible($employee, $schedule);
                        Attendance::create([...($eligible ?? $schedule), 'status' => $eligible ? 'absent' : $officeSchedule->excludedStatus($employee, $date),
                        ]);
                    }
                }
            }, 3);
        }
    });
})->purpose('Record ended-shift absences and flag missing clock-outs after eight hours');

Schedule::command('attendance:finalize')->everyFifteenMinutes()->withoutOverlapping();
