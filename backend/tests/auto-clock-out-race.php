<?php

use App\Models\{Attendance, Branch, Department, Employee, Position, User};
use App\Services\{AttendanceService, AutoClockOutService};
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::connection()->getDriverName() !== 'mysql' || !preg_match('/^attendance_system_(verification|auto_clockout_qa_[0-9]+)$/', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('This test requires a migrated, isolated attendance_system verification database.');
}

$day = CarbonImmutable::now(Attendance::CUTOFF_TIMEZONE)->addDays(2)->startOfDay();
CarbonImmutable::setTestNow($day->addDay()->utc());

if (isset($argv[1], $argv[2])) {
    $employee = Employee::with('user')->findOrFail($argv[2]);
    echo "ready\n";
    if (trim(fgets(STDIN)) !== 'go') {
        exit(2);
    }
    if ($argv[1] === 'auto') {
        echo json_encode(app(AutoClockOutService::class)->process($employee)), PHP_EOL;
    } else {
        $request = Request::create('/', 'POST', server: ['REMOTE_ADDR' => '203.0.113.10']);
        $request->setUserResolver(fn () => $employee->user);
        try {
            app(AttendanceService::class)->clock($request, (string) Str::uuid(), 'clock_out');
            echo "200\n";
        } catch (HttpExceptionInterface $error) {
            echo $error->getStatusCode(), PHP_EOL;
        }
    }
    exit;
}

$token = Str::random(10);
$branch = Branch::create(['name' => "Race $token", 'code' => $token, 'address' => 'Phnom Penh']);
$department = Department::create(['name' => "Race $token", 'code' => $token]);
$position = Position::create(['name' => 'Verifier', 'department_id' => $department->id]);
$user = User::create(['name' => 'Automatic clock-out race fixture', 'email' => "$token@example.test", 'password' => Str::random(40), 'is_active' => true]);
$employee = Employee::create(['user_id' => $user->id, 'employee_code' => $token, 'branch_id' => $branch->id, 'department_id' => $department->id,
    'position_id' => $position->id, 'joining_date' => $day->toDateString(), 'employment_type' => 'full_time', 'status' => 'active']);
$attendance = $employee->attendances()->create([
    'branch_id' => $branch->id, 'attendance_date' => $day->toDateString(), 'timezone' => Attendance::CUTOFF_TIMEZONE, 'status' => 'present',
    'clock_in_at' => $day->setHour(8)->utc(), 'scheduled_end_at' => $day->setHour(17)->utc(),
]);

$workers = [];
foreach (['auto', 'manual'] as $action) {
    $process = proc_open([PHP_BINARY, __FILE__, $action, (string) $employee->id],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException("Could not start $action worker.");
    }
    $workers[$action] = [$process, $pipes];
}
foreach ($workers as [, $pipes]) {
    if (trim(fgets($pipes[1])) !== 'ready') {
        throw new RuntimeException('Worker did not reach the barrier.');
    }
}
foreach ($workers as [, $pipes]) {
    fwrite($pipes[0], "go\n");
    fclose($pipes[0]);
}
foreach ($workers as $action => [$process, $pipes]) {
    $output[$action] = trim(stream_get_contents($pipes[1]));
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException("$action worker failed: $error");
    }
}
$attendance->refresh();
$expectedAuto = $attendance->clock_out_method === 'automatic';
if ($attendance->attendanceLogs()->where('event_type', 'clock_out')->count() !== 1
    || json_decode($output['auto'], true) !== ['processed' => (int) $expectedAuto, 'failed' => 0]
    || $output['manual'] !== ($expectedAuto ? '409' : '200')
    || $attendance->attendanceLogs()->sole()->source !== ($expectedAuto ? 'system' : 'web')) {
    throw new RuntimeException('Concurrent clock-outs did not produce exactly one matching event.');
}
echo "Concurrent MySQL clock-out passed. Winner: {$attendance->clock_out_method}. One immutable clock-out event.", PHP_EOL;
