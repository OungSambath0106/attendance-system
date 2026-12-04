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
                for ($i = 0; $i < $days; $i++) {
                    $date = $local->subDays($i)->toDateString();
                    $schedule = $officeSchedule->forDate($employee, $date);
                    if (!$schedule || $schedule['scheduled_end_at']->gt($now)) {
                        continue;
                    }
                    $existing = $employee->attendances()->where('attendance_date', $date)->first();
                    if ($existing?->status === 'absent' && !$existing->clock_in_at && !$existing->clock_out_at
                        && $officeSchedule->isHoliday($employee, $date)) {
                        $existing->update(['status' => 'holiday']);
                    }
                    if (!$existing) {
                        $eligible = $officeSchedule->eligible($employee, $schedule);
                        Attendance::create([...($eligible ?? $schedule), 'status' => $eligible ? 'absent' : $officeSchedule->excludedStatus($employee, $date),
                        ]);
                    }
                }
            }, 3);
        }
    });
})->purpose('Record ended-shift absences');

Schedule::command('attendance:finalize')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('attendance:auto-clock-out {--check-database}', function (\App\Services\AutoClockOutService $service) {
    if ($this->option('check-database')) {
        if (DB::connection()->getDriverName() !== 'mysql'
            || !\Illuminate\Support\Facades\Schema::hasColumn('attendances', 'is_auto_clock_out')) {
            $this->error('Start MySQL and apply pending migrations before starting development services.');
            return 1;
        }
        return 0;
    }
    ['processed' => $processed, 'failed' => $failed] = $service->process();
    $this->info("Automatic clock-outs: $processed processed, $failed failed.");
    return $failed > 0 ? 1 : 0;
})->purpose('Close overdue attendance records and notify authorized administrators');

Schedule::command('attendance:auto-clock-out')->dailyAt('00:00')->timezone(Attendance::CUTOFF_TIMEZONE)
    ->withoutOverlapping(10)->createMutexNameUsing('attendance:auto-clock-out');
Schedule::command('attendance:auto-clock-out')->everyMinute()->timezone(Attendance::CUTOFF_TIMEZONE)
    ->skip(fn () => CarbonImmutable::now(Attendance::CUTOFF_TIMEZONE)->format('H:i') === '00:00')
    ->withoutOverlapping(10)->createMutexNameUsing('attendance:auto-clock-out')
    ->description('Recover overdue clock-outs and close ended overnight shifts');
