<?php

use App\Models\{AllowedNetwork, Attendance, Branch, Employee, Holiday, Position, Setting, User};
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{Artisan, Notification};

require __DIR__.'/../backend/vendor/autoload.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$qa = realpath(__DIR__.'/../.local-qa');
$db = realpath(config('database.connections.sqlite.database') ?? '');
if (!$qa || !$db || dirname($db) !== $qa || !preg_match('/^care-v2-[a-f0-9]+\.sqlite$/', basename($db))
    || config('database.default') !== 'sqlite' || filesize($db) !== 0) {
    throw new RuntimeException('Use a new empty SQLite database named .local-qa/care-v2-<hex>.sqlite.');
}

$password = bin2hex(random_bytes(16));
$adminEmail = 'qa-v2-admin@example.test';
config(['attendance.admin_email' => $adminEmail, 'attendance.admin_password' => $password,
    'attendance.initial_network' => '127.0.0.1']);
Artisan::call('migrate', ['--force' => true]);
app(Database\Seeders\DatabaseSeeder::class)->run();
app(Database\Seeders\OutsidePurposeSeeder::class)->run();
$admin = User::where('email', $adminEmail)->firstOrFail();
$admin->forceFill(['must_change_password' => false])->save();
$office = Branch::where('code', 'HQ')->firstOrFail();
$remote = Branch::create(['code' => 'QA', 'name' => 'QA Field Office', 'address' => 'QA location', 'timezone' => 'Asia/Phnom_Penh', 'is_active' => true]);
$position = Position::query()->firstOrFail();
$employees = [];
foreach (['office' => $office, 'outside' => $remote] as $kind => $branch) {
    $email = "qa-v2-$kind@example.test";
    $user = User::create(['name' => 'QA Employee', 'email' => $email, 'password' => $password]);
    $user->forceFill(['must_change_password' => false])->save();
    $user->assignRole('employee');
    $employees[$kind] = Employee::create(['user_id' => $user->id, 'branch_id' => $branch->id,
        'department_id' => $position->department_id, 'position_id' => $position->id, 'employee_code' => 'QA-'.strtoupper($kind),
        'joining_date' => '2020-01-01', 'employment_type' => 'full_time', 'status' => 'active']);
}
$today = CarbonImmutable::now('Asia/Phnom_Penh')->startOfDay();
$yesterday = $today->subDay();
Holiday::where('holiday_date', $today->toDateString())->delete();
Holiday::firstOrCreate(['name' => 'QA Company Holiday', 'holiday_date' => $today->addDay()->toDateString(),
    'type' => 'company']);
Setting::updateOrCreate(['key' => 'office_schedule'], ['value' => json_encode(array_map(fn ($day) => [
    ...$day, 'is_working_day' => true, 'start_time' => '00:00', 'end_time' => '23:59',
], App\Services\OfficeScheduleService::defaults()), JSON_THROW_ON_ERROR), 'type' => 'json']);
$closed = Attendance::create([
    'employee_id' => $employees['office']->id, 'branch_id' => $office->id, 'attendance_date' => $yesterday->toDateString(),
    'timezone' => 'Asia/Phnom_Penh', 'clock_in_at' => $yesterday->setTime(8, 0)->utc(), 'status' => 'present',
    'scheduled_start_at' => $yesterday->setTime(8, 0)->utc(), 'scheduled_end_at' => $yesterday->setTime(17, 0)->utc(),
    'break_minutes' => 60,
]);
app(App\Services\AutoClockOutService::class)->process($employees['office']);
Notification::send($employees['office']->user, new App\Notifications\AttendanceNotice('leave_approved', []));

file_put_contents($qa.'/'.basename($db, '.sqlite').'.json', json_encode([
    'admin' => $adminEmail, 'office' => 'qa-v2-office@example.test', 'outside' => 'qa-v2-outside@example.test',
    'password' => $password, 'attendanceId' => $closed->id, 'attendanceDate' => $yesterday->toDateString(),
    'networkId' => AllowedNetwork::where('branch_id', $office->id)->where('ip_address', '127.0.0.1')->value('id'),
], JSON_THROW_ON_ERROR));
