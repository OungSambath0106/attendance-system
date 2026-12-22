<?php
namespace Tests\Feature;

use App\Models\{AllowedNetwork, AttendanceLog, Branch, Department, Employee, Position, Setting, User};
use App\Services\{AttendanceService, OfficeScheduleService};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AttendancePolicyTest extends TestCase
{
    private Employee $employee;
    private AttendanceService $service;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') === 'sqlite') {
            $this->artisan('migrate')->assertSuccessful();
        }
        DB::beginTransaction();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 01:15:00 UTC'));
        $days = array_map(fn ($day) => [...$day, 'is_working_day' => $day['day_of_week'] === 3], OfficeScheduleService::defaults());
        Setting::where('key', 'office_schedule')->update(['value' => json_encode($days, JSON_THROW_ON_ERROR)]);
        $this->service = app(AttendanceService::class);
        $this->employee = $this->makeEmployee();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        DB::rollBack();
        parent::tearDown();
    }

    private function makeEmployee(): Employee
    {
        $token = Str::random(12);
        $branch = Branch::create(['name' => 'Testing branch', 'code' => $token, 'address' => 'Phnom Penh']);
        $department = Department::create(['name' => $token, 'code' => $token]);
        $position = Position::create(['department_id' => $department->id, 'name' => 'Associate']);
        $user = User::create(['name' => 'Test employee', 'email' => "$token@example.test", 'password' => Str::random(25)]);
        $employee = Employee::create(['user_id' => $user->id, 'employee_code' => $token, 'department_id' => $department->id,
            'position_id' => $position->id, 'branch_id' => $branch->id, 'joining_date' => '2026-01-01', 'employment_type' => 'full_time', 'status' => 'active']);
        return $employee->refresh();
    }

    private function network(string $ip, ?Employee $employee = null, bool $active = true): AllowedNetwork
    {
        $employee ??= $this->employee;
        return AllowedNetwork::create(['name' => 'Company Wi-Fi', 'ip_address' => $ip, 'branch_id' => $employee->branch_id,
            'created_by' => $employee->user_id, 'is_active' => $active]);
    }

    private function outsidePayload(array $overrides = []): array
    {
        return array_replace([
            'outside_purpose_id' => \App\Models\OutsidePurpose::where('name', 'Valuation Site Visit')->value('id'),
            'photo' => \Illuminate\Http\UploadedFile::fake()->image('evidence.jpg', 320, 240),
            'latitude' => '11.5564000', 'longitude' => '104.9282000', 'accuracy_meters' => 18.5,
            'location_captured_at' => CarbonImmutable::now('UTC')->subSeconds(5)->format('Y-m-d\TH:i:s.v\Z'),
            'request_id' => (string) Str::uuid(), 'remarks' => 'Inspected the work location.',
        ], $overrides);
    }

    public function test_outside_clock_in_is_private_idempotent_and_reported_once(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $disk = \Illuminate\Support\Facades\Storage::fake('local');
        $hr = $this->makeEmployee()->user->assignRole('hr_admin');
        $unauthorizedAdmin = $this->makeEmployee()->user->assignRole('hr_admin');
        $unauthorizedAdmin->is_active = false;
        $unauthorizedAdmin->save();
        $this->network('45.119.135.61');
        $this->loginForApi($this->employee->user->assignRole('employee'));
        $path = '/api/v1/outside-attendances';
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.12']);
        $this->postJson('/api/v1/attendance/clock-in', ['request_id' => (string) Str::uuid()])->assertForbidden();
        $this->getJson('/api/v1/attendance/today')->assertJsonPath('data.can_go_outside', true);

        $payload = $this->outsidePayload();
        $outsideId = $this->post($path, $payload, ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.submission_type', 'outside_clock_in')->assertJsonPath('data.attendance_date', '2026-12-02')
            ->assertJsonPath('data.latitude', '11.5564000')->assertJsonMissingPath('data.photo_path')->json('data.id');
        $outside = \App\Models\OutsideAttendance::findOrFail($outsideId);
        $this->assertSame('outside', $outside->attendance->clock_in_method);
        $this->assertSame('present', $outside->attendance->status);
        $this->assertSame('2026-12-02 01:15:00', $outside->attendance->clock_in_at->toDateTimeString());
        $this->assertSame(15, $outside->attendance->late_minutes);
        $this->assertSame('198.51.100.12', $outside->ip_address);
        $disk->assertExists($outside->photo_path);
        $this->assertMatchesRegularExpression('~^outside-attendance/[0-9a-f-]+\.jpg$~', $outside->photo_path);
        $this->getJson('/storage/'.$outside->photo_path)->assertForbidden();
        $event = $outside->attendance->attendanceLogs()->firstOrFail();
        $this->assertSame('clock_in', $event->event_type);
        $this->assertNull($event->network_verified);
        $this->assertNull($event->allowed_network_id);
        $this->assertSame($outsideId, $event->outside_attendance_id);
        $this->getJson($path.'/'.$outsideId)->assertOk();
        $this->get($path.'/'.$outsideId.'/photo')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->post($path, $payload, ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.id', $outsideId);
        $this->assertSame(1, $hr->notifications()->count());
        $this->assertSame(0, $unauthorizedAdmin->notifications()->count());
        $notice = $hr->notifications()->firstOrFail()->data;
        $this->assertSame($outsideId, $notice['outside_attendance_id']);
        $this->assertSame('2026-12-02', $notice['attendance_date']);
        $this->assertArrayNotHasKey('photo_path', $notice);

        $this->post($path, $this->outsidePayload(), ['Accept' => 'application/json'])->assertConflict();
        $this->getJson('/api/v1/attendance/today')->assertJsonPath('data.can_go_outside', false);
        $this->assertSame(1, $hr->notifications()->count());
        $this->assertSame(1, $this->employee->attendances()->count());
        $this->getJson($path)->assertJsonPath('data.total', 1);
        $this->getJson('/api/v1/attendance/summary?month=2026-12')->assertOk()
            ->assertJsonPath('data.0.days', fn ($days) => (int) $days === 1)
            ->assertJsonPath('data.0.outside_attendance_count', 1)->assertJsonPath('data.0.outside_visit_count', 0);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 09:00:00 UTC'));
        $this->postJson('/api/v1/attendance/clock-out', ['request_id' => (string) Str::uuid()])->assertOk()->assertJsonPath('data.clock_out_method', 'manual');
        $this->post($path, $this->outsidePayload(), ['Accept' => 'application/json'])->assertConflict();
        $this->getJson('/api/v1/attendance/today')->assertJsonPath('data.can_go_outside', false);
        $this->assertSame(1, count($disk->allFiles('outside-attendance')));

        $this->loginForApi($this->makeEmployee()->user->assignRole('employee'));
        $this->getJson($path.'/'.$outsideId)->assertForbidden();
        $this->getJson($path.'/'.$outsideId.'/photo')->assertForbidden();
        $this->getJson('/api/v1/admin/outside-attendances')->assertForbidden();
        $this->getJson($path)->assertJsonPath('data.total', 0);
        $this->loginForApi($hr);
        $this->getJson('/api/v1/admin/outside-attendances/'.$outsideId)->assertOk()->assertJsonPath('data.employee.name', 'Test employee');
        $this->get('/api/v1/admin/outside-attendances/'.$outsideId.'/photo')->assertOk();
        $this->getJson('/api/v1/admin/outside-attendances?start_date=2026-12-02&end_date=2026-12-02&submission_type=outside_visit')
            ->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/v1/admin/outside-attendances/summary')->assertOk()->assertJsonPath('data.outside_today', 1)
            ->assertJsonPath('data.employees_outside_today', 1)->assertJsonPath('data.outside_visits_today', 0);
        $this->getJson('/api/v1/admin/reports/monthly?month=12&year=2026&clock_in_method=outside')->assertOk()
            ->assertJsonPath('data.data.0.present_days', fn ($days) => (int) $days === 1)->assertJsonPath('data.data.0.outside_visit_count', 0);
        $this->get('/api/v1/admin/outside-attendances/export/excel')->assertOk()->assertDownload('outside-attendance.xlsx');
    }

    public function test_office_clock_in_disables_go_outside_and_allows_remote_clock_out(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->network('45.119.135.61');
        $this->loginForApi($this->employee->user->assignRole('employee'));
        $this->withServerVariables(['REMOTE_ADDR' => '45.119.135.61']);
        $attendanceId = $this->postJson('/api/v1/attendance/clock-in', ['request_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('data.clock_in_method', 'office')->json('data.id');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 03:00:00 UTC'));
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.12']);
        $this->post('/api/v1/outside-attendances', $this->outsidePayload(), ['Accept' => 'application/json'])->assertConflict();
        $this->getJson('/api/v1/attendance/today')->assertJsonPath('data.can_go_outside', false)
            ->assertJsonPath('data.attendance.clock_in_method', 'office')
            ->assertJsonPath('data.attendance.clock_in_at', '2026-12-02T01:15:00.000000Z');
        $this->postJson('/api/v1/attendance/clock-out', ['request_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('data.id', $attendanceId);
    }

    public function test_outside_clock_in_on_company_network_still_uses_the_midnight_scheduler(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->network('45.119.135.61');
        $this->loginForApi($this->employee->user->assignRole('employee'));
        $this->withServerVariables(['REMOTE_ADDR' => '45.119.135.61']);
        $this->post('/api/v1/outside-attendances', $this->outsidePayload(), ['Accept' => 'application/json'])->assertCreated();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 17:00:30 UTC'));
        $this->assertSame(['processed' => 1, 'failed' => 0], app(\App\Services\AutoClockOutService::class)->process());
        $attendance = $this->employee->attendances()->firstOrFail();
        $this->assertSame('2026-12-02', $attendance->attendance_date);
        $this->assertSame('2026-12-02 17:00:00', $attendance->clock_out_at->toDateTimeString());
        $this->assertTrue($attendance->missing_clock_out);
        $this->assertSame('outside', $attendance->clock_in_method);
        $this->assertSame(0, $attendance->overtime_minutes);
    }

    public function test_outside_submission_rejects_invalid_evidence_and_inactive_purposes(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->loginForApi($this->employee->user->assignRole('employee'));
        $path = '/api/v1/outside-attendances';
        $cases = [
            ['photo', null], ['latitude', null], ['longitude', null], ['latitude', 91], ['longitude', -181],
            ['accuracy_meters', 101], ['accuracy_meters', -1],
            ['location_captured_at', '2026-12-02T01:13:00.000Z'],
            ['photo', \Illuminate\Http\UploadedFile::fake()->createWithContent('fake.jpg', 'text')],
            ['photo', \Illuminate\Http\UploadedFile::fake()->image('oversized.jpg')->size(501)],
            ['photo', \Illuminate\Http\UploadedFile::fake()->image('too-wide.jpg', 1601, 100)],
        ];
        foreach ($cases as [$field, $value]) {
            $this->post($path, $this->outsidePayload([$field => $value]), ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $other = \App\Models\OutsidePurpose::where('name', 'Other')->firstOrFail();
        $this->post($path, $this->outsidePayload(['outside_purpose_id' => $other->id, 'remarks' => ' ']), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('remarks');
        $other->update(['is_active' => false]);
        $this->post($path, $this->outsidePayload(['outside_purpose_id' => $other->id]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('outside_purpose_id');
        $this->assertSame(0, $this->employee->attendances()->count());
    }

    public function test_outside_clock_in_notifications_keep_the_overnight_attendance_date(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        \Illuminate\Support\Facades\Storage::fake('local');
        $hr = $this->makeEmployee()->user->assignRole('hr_admin');
        $days = array_map(fn ($day) => $day['day_of_week'] === 3
            ? [...$day, 'start_time' => '22:00', 'end_time' => '06:00', 'break_start' => null, 'break_end' => null, 'break_minutes' => 0, 'is_working_day' => true]
            : $day, OfficeScheduleService::defaults());
        Setting::updateOrCreate(['key' => 'office_schedule'], ['value' => json_encode($days, JSON_THROW_ON_ERROR)]);
        $this->loginForApi($this->employee->user->assignRole('employee'));
        $path = '/api/v1/outside-attendances';
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 19:00:00 UTC'));
        $outsideId = $this->post($path, $this->outsidePayload(), ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.attendance_date', '2026-12-02')->assertJsonPath('data.submission_type', 'outside_clock_in')->json('data.id');
        $data = $hr->notifications()->get()->firstWhere('data.outside_attendance_id', $outsideId)->data;
        $this->assertSame('2026-12-02', $data['attendance_date']);
        $this->assertSame('2026-12-03', CarbonImmutable::parse($data['submitted_at'])->setTimezone('Asia/Phnom_Penh')->toDateString());
    }

    public function test_admin_purpose_changes_are_permissioned_and_audited(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $path = '/api/v1/admin/outside-purposes';
        $this->loginForApi($this->makeEmployee()->user->assignRole('hr_admin'));
        $this->postJson($path, ['name' => 'Site Research'])->assertForbidden();
        $this->loginForApi($this->makeEmployee()->user->assignRole('super_admin'));
        $purpose = $this->postJson($path, ['name' => 'Site Research', 'name_kh' => 'ស្រាវជ្រាវទីតាំង'])
            ->assertCreated()->assertJsonPath('data.is_active', true)->json('data.id');
        $this->putJson($path.'/'.$purpose, ['name' => 'Site Survey'])->assertOk()->assertJsonPath('data.name', 'Site Survey');
        $this->patchJson($path.'/'.$purpose.'/status', ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->getJson($path.'/'.$purpose)->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'OutsidePurpose', 'subject_id' => $purpose, 'action' => 'outside_purpose.status_changed']);
        $this->loginForApi($this->employee->user->assignRole('employee'));
        $this->getJson('/api/v1/outside-purposes')->assertOk()->assertJsonMissing(['id' => $purpose]);
    }

    public function test_mysql_serializes_competing_office_clock_in_and_outside_retries(): void
    {
        if (config('database.default') !== 'mysql' || !preg_match('/^attendance_outside_test_[a-f0-9]+$/', DB::getDatabaseName())) {
            $this->markTestSkipped('Run this test against a dedicated attendance_outside_test_* MySQL database.');
        }
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->employee->user->assignRole('employee');
        $this->network('45.119.135.61');
        $outsideId = (string) Str::uuid();
        $purpose = $this->outsidePayload()['outside_purpose_id'];
        $worker = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            Carbon\CarbonImmutable::setTestNow('2026-12-02 01:15:00 UTC');
            $user = App\Models\User::findOrFail($argv[2]);
            $ip = $argv[1] === 'office' ? '45.119.135.61' : '198.51.100.12';
            $request = Illuminate\Http\Request::create('/', 'POST', [], [], [], ['REMOTE_ADDR' => $ip]);
            $request->setUserResolver(fn () => $user);
            echo "ready\n";
            try {
                if ($argv[1] === 'office') {
                    $record = $app->make(App\Services\AttendanceService::class)->clock($request, $argv[3], 'clock_in');
                } else {
                    $record = $app->make(App\Services\OutsideAttendanceService::class)->submit($request, [
                        'request_id' => $argv[3], 'outside_purpose_id' => $argv[4],
                        'photo' => Illuminate\Http\UploadedFile::fake()->image('evidence.jpg', 320, 240),
                        'latitude' => 11.55, 'longitude' => 104.92, 'accuracy_meters' => 10,
                        'location_captured_at' => '2026-12-02T01:14:55.000Z',
                    ]);
                }
                echo $record->id;
            } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $conflict) {
                if ($conflict->getStatusCode() !== 409) {
                    throw $conflict;
                }
                echo 'conflict';
            }
            PHP;
        DB::commit();
        DB::beginTransaction();
        $workers = [];
        try {
            Employee::whereKey($this->employee->id)->lockForUpdate()->firstOrFail();
            foreach ([['office', (string) Str::uuid()], ['outside', $outsideId], ['outside', $outsideId]] as [$kind, $uuid]) {
                $process = new \Symfony\Component\Process\Process([PHP_BINARY, '-r', $worker, $kind,
                    (string) $this->employee->user_id, $uuid, (string) $purpose], base_path(), timeout: 20);
                $process->start();
                $workers[$kind][] = $process;
            }
            foreach ([...$workers['office'], ...$workers['outside']] as $process) {
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')));
            }
            DB::commit();
            foreach ([...$workers['office'], ...$workers['outside']] as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput());
            }
            $this->assertSame($workers['outside'][0]->getOutput(), $workers['outside'][1]->getOutput());
            $this->assertSame(1, $this->employee->attendances()->count());
            $record = $this->employee->attendances()->firstOrFail();
            if ($record->clock_in_method === 'office') {
                $this->assertStringContainsString('conflict', $workers['outside'][0]->getOutput());
                $this->assertSame(0, $record->outsideAttendances()->count());
            } else {
                $this->assertStringContainsString('conflict', $workers['office'][0]->getOutput());
                $this->assertSame('outside_clock_in', $record->outsideAttendances()->sole()->submission_type);
            }
            $this->assertSame(1, $record->attendanceLogs()->where('event_type', 'clock_in')->count());
        } finally {
            foreach ($workers as $group) {
                foreach ($group as $process) {
                    $process->stop(0);
                }
            }
            if (DB::transactionLevel() === 0) {
                DB::beginTransaction();
            }
            // Subsequent cases share the isolated schema but expect a clean attendance fixture.
            foreach ($this->employee->attendances as $record) {
                $record->attendanceLogs()->delete();
                $record->outsideAttendances()->delete();
                $record->delete();
            }
            $this->employee->update(['status' => 'inactive']);
            DB::commit();
            DB::beginTransaction();
        }
    }

    private function request(string $ip, ?Employee $employee = null, array $headers = []): Request
    {
        $request = Request::create('/', 'POST', [], [], [], ['REMOTE_ADDR' => $ip, ...$headers]);
        $request->setUserResolver(fn () => ($employee ?? $this->employee)->user);
        return $request;
    }

    public static function addresses(): array
    {
        return [
            ['45.119.135.61', '45.119.135.61', '198.51.100.12'],
            ['45.119.135.0/24', '45.119.135.63', '203.0.113.4'],
            ['2001:db8:1234::/48', '2001:db8:1234::42', '2001:db8:5678::50'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_network_clock_in_and_remote_clock_out(string $range, string $office, string $remote): void
    {
        $network = $this->network($range);
        $request = (string) Str::uuid();
        $record = $this->service->clock($this->request($office), $request, 'clock_in');
        $this->assertSame(15, $record->late_minutes);
        $this->assertSame($record->id, $this->service->clock($this->request($remote), $request, 'clock_in')->id);
        $in = AttendanceLog::where('request_id', $request)->firstOrFail();
        $this->assertTrue($in->network_verified);
        $this->assertSame($office, $in->ip_address);
        $this->assertSame($range, $in->matched_network_snapshot);
        $network->update(['is_active' => false, 'ip_address' => '192.0.2.99']);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 09:00:00 UTC'));
        $request = (string) Str::uuid();
        $out = $this->service->clock($this->request($remote), $request, 'clock_out');
        $this->assertSame(405, $out->working_minutes);
        $this->assertSame(60, $out->early_leave_minutes);
        $this->assertSame($out->id, $this->service->clock($this->request($remote), $request, 'clock_out')->id);
        $log = AttendanceLog::where('request_id', $request)->firstOrFail();
        $this->assertNull($log->network_verified);
        $this->assertNull($log->allowed_network_id);
        $this->assertSame($remote, $log->ip_address);
        $this->assertSame($range, $in->fresh()->matched_network_snapshot);
    }

    public function test_header_from_untrusted_client_cannot_authorize(): void
    {
        $this->network('45.119.135.61');
        try {
            $this->service->clock($this->request('198.51.100.4', headers: ['HTTP_X_FORWARDED_FOR' => '45.119.135.61']), (string) Str::uuid(), 'clock_in');
            $this->fail('Clock-in must be denied.');
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $exception) {
            $this->assertSame(403, $exception->getResponse()->getStatusCode());
            $this->assertSame('NETWORK_NOT_ALLOWED', $exception->getResponse()->getData()->code);
        }
    }

    public function test_only_configured_active_branch_networks_can_authorize(): void
    {
        $this->network('45.119.135.61', $this->makeEmployee());
        $this->network('45.119.135.61', active: false);
        try {
            $this->service->clock($this->request('45.119.135.61'), (string) Str::uuid(), 'clock_in');
            $this->fail('Clock-in must be denied.');
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $exception) {
            $this->assertSame('NO_AUTHORIZED_NETWORKS', $exception->getResponse()->getData()->code);
        }
    }

    public function test_request_id_collision_cannot_return_another_employees_record(): void
    {
        $this->network('45.119.135.61');
        $id = (string) Str::uuid();
        $this->service->clock($this->request('45.119.135.61'), $id, 'clock_in');
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Request ID conflict.');
        $this->service->clock($this->request('45.119.135.61', $this->makeEmployee()), $id, 'clock_in');
    }

    public function test_trusted_proxy_can_supply_client_address(): void
    {
        $this->network('45.119.135.61');
        config(['attendance.trusted_proxies' => ['192.0.2.1']]);
        $request = $this->request('192.0.2.1', headers: ['HTTP_X_FORWARDED_FOR' => '45.119.135.61']);
        $middleware = app(\App\Http\Middleware\TrustedProxies::class);
        try {
            $record = $middleware->handle($request, fn ($request) => $this->service->clock($request, (string) Str::uuid(), 'clock_in'));
            $this->assertSame('45.119.135.61', $record->attendanceLogs()->firstOrFail()->ip_address);
        } finally {
            Request::setTrustedProxies([], 0);
        }
    }

    public function test_overnight_shift_keeps_the_local_starting_date(): void
    {
        $this->network('45.119.135.61');
        $days = array_values(app(OfficeScheduleService::class)->days());
        $days[2] = [...$days[2],
            'start_time' => '22:00', 'end_time' => '06:00', 'break_start' => '01:00', 'break_end' => '02:00',
        ];
        Setting::where('key', 'office_schedule')->update(['value' => json_encode($days, JSON_THROW_ON_ERROR)]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 17:10:00 UTC'));
        $record = $this->service->clock($this->request('45.119.135.61'), (string) Str::uuid(), 'clock_in');
        $this->assertSame('2026-12-02', $record->attendance_date);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 23:00:00 UTC'));
        $closed = $this->service->clock($this->request('203.0.113.9'), (string) Str::uuid(), 'clock_out');
        $this->assertSame($record->id, $closed->id);
        $this->assertSame(290, $closed->working_minutes);
    }

    public function test_scheduler_is_idempotent_and_waits_until_shift_end(): void
    {
        $this->artisan('attendance:finalize')->assertSuccessful();
        $this->assertSame(0, $this->employee->attendances()->count());
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 11:00:00 UTC'));
        $this->artisan('attendance:finalize')->assertSuccessful();
        $this->artisan('attendance:finalize')->assertSuccessful();
        $this->assertSame(['absent'], $this->employee->attendances()->pluck('status')->all());
    }

    public function test_automatic_clock_out_preserves_original_date_and_remains_missing(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $employee = $this->employee->user->assignRole('employee');
        $hr = $this->makeEmployee()->user->assignRole('hr_admin');
        $super = $this->makeEmployee()->user->assignRole('super_admin');
        $inactive = $this->makeEmployee()->user->assignRole('hr_admin');
        $inactive->update(['is_active' => false]);
        $other = $this->makeEmployee();
        $date = '2026-12-03';
        $attendance = $this->employee->attendances()->create([
            'branch_id' => $this->employee->branch_id, 'timezone' => 'Asia/Phnom_Penh', 'attendance_date' => $date,
            'status' => 'present', 'scheduled_start_at' => "$date 01:00:00", 'scheduled_end_at' => "$date 10:00:00",
            'scheduled_break_start_at' => "$date 05:00:00", 'scheduled_break_end_at' => "$date 06:00:00",
            'clock_in_at' => "$date 01:10:00", 'late_minutes' => 10,
        ]);
        $overnight = $other->attendances()->create([
            'branch_id' => $other->branch_id, 'timezone' => 'Asia/Phnom_Penh', 'attendance_date' => $date,
            'status' => 'present', 'clock_in_at' => "$date 14:00:00", 'scheduled_end_at' => "$date 23:00:00",
        ]);
        $manual = $other->attendances()->create([
            'branch_id' => $other->branch_id, 'timezone' => 'Asia/Phnom_Penh', 'attendance_date' => '2026-12-02',
            'status' => 'present', 'clock_in_at' => '2026-12-02 01:00:00', 'clock_out_at' => '2026-12-02 10:00:00',
        ]);
        $manual->forceFill(['clock_out_method' => 'manual'])->save();
        $absent = $this->employee->attendances()->create([
            'branch_id' => $this->employee->branch_id, 'timezone' => 'Asia/Phnom_Penh',
            'attendance_date' => '2026-12-01', 'status' => 'absent',
        ]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse("$date 16:59:59 UTC"));
        $this->artisan('attendance:auto-clock-out')->expectsOutput('Automatic clock-outs: 0 processed, 0 failed.')->assertSuccessful();
        $this->assertTrue($attendance->refresh()->missing_clock_out);
        $this->assertFalse($overnight->refresh()->missing_clock_out);
        CarbonImmutable::setTestNow(CarbonImmutable::parse("$date 17:00:00 UTC"));
        $this->artisan('attendance:auto-clock-out')->expectsOutput('Automatic clock-outs: 1 processed, 0 failed.')->assertSuccessful();
        $this->artisan('attendance:auto-clock-out')->expectsOutput('Automatic clock-outs: 0 processed, 0 failed.')->assertSuccessful();
        $attendance->refresh();
        $this->assertSame($date, $attendance->attendance_date);
        $this->assertSame('2026-12-04 00:00:00', $attendance->clock_out_at->setTimezone('Asia/Phnom_Penh')->toDateTimeString());
        $this->assertSame('automatic', $attendance->clock_out_method);
        $this->assertTrue($attendance->is_missing_clock_out && $attendance->is_auto_clock_out);
        $this->assertSame([470, 10, 0], [$attendance->working_minutes, $attendance->late_minutes, $attendance->overtime_minutes]);
        $this->assertNull($overnight->refresh()->clock_out_at);
        $this->assertNull($absent->refresh()->clock_out_at);
        $this->assertSame('manual', $manual->refresh()->clock_out_method);
        $log = $attendance->attendanceLogs()->sole();
        $this->assertSame('system', $log->source);
        $this->assertNull($log->ip_address);
        $this->assertSame($attendance->auto_clock_out_at->toISOString(), $log->event_at->toISOString());
        foreach ([$hr, $super] as $reviewer) {
            $notice = $reviewer->notifications()->sole();
            $this->assertSame($date, $notice->data['attendance_date']);
            $this->assertSame($attendance->id, $notice->data['attendance_id']);
            $this->assertStringContainsString('December 3, 2026', $notice->data['message']);
            $this->assertSame('2026-12-03 17:00:00', $notice->created_at->toDateTimeString());
        }
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame(0, $employee->notifications()->count());

        $range = "?start_date=$date&end_date=$date";
        $this->loginForApi($hr);
        $this->getJson("/api/v1/admin/dashboard$range")->assertOk()
            ->assertJsonPath('data.cards.missing_clock_out', 1)->assertJsonPath('data.cards.automatic_clock_out', 1);
        $this->getJson("/api/v1/admin/reports/daily$range")->assertOk()->assertJsonFragment(['missing_clock_out' => true]);
        $this->getJson("/api/v1/admin/reports/missing-clock-out$range")->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson("/api/v1/admin/reports/monthly$range")->assertOk()
            ->assertJsonPath('data.data.0.missing_clock_out_days', fn ($count) => (int) $count === 1)
            ->assertJsonPath('data.data.0.working_minutes', fn ($minutes) => (int) $minutes === 0)
            ->assertJsonPath('data.data.0.provisional_working_minutes', fn ($minutes) => (int) $minutes === 470);
        $this->getJson('/api/v1/admin/attendances/'.$attendance->id)->assertOk()->assertJsonPath('data.id', $attendance->id);
        $excel = new \App\Exports\AttendanceExport(null, 'CARE', $date, false);
        $mapped = array_combine($excel->headings()[4], $excel->map($attendance));
        $this->assertSame('2026-12-04 12:00 AM', $mapped['Clock-Out Date and Time']);
        $this->assertSame('Missing Clock-Out', $mapped['Attendance Status']);
        $this->assertNull($mapped['Confirmed Working Hours']);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-04 01:00:00 UTC'));
        $this->artisan('attendance:auto-clock-out')->expectsOutput('Automatic clock-outs: 1 processed, 0 failed.')->assertSuccessful();
        $this->assertSame("$date 23:00:00", $overnight->refresh()->auto_clock_out_at->toDateTimeString());
        $this->assertSame('2026-12-04 01:00:00', $overnight->attendanceLogs()->sole()->created_at->toDateTimeString());
        $this->assertSame('2026-12-04 01:00:00', $hr->notifications()->get()->firstWhere('data.attendance_id', $overnight->id)->created_at->toDateTimeString());
        $this->loginForApi($employee);
        $this->getJson('/api/v1/admin/attendances/'.$overnight->id)->assertForbidden();
        $this->network('45.119.135.61');
        $next = $this->service->clock($this->request('45.119.135.61'), (string) Str::uuid(), 'clock_in');
        $this->assertSame('2026-12-04', $next->attendance_date);
        $summary = $this->getJson('/api/v1/attendance/summary?month=2026-12')->assertOk()->json('data');
        $this->assertSame(1, (int) collect($summary)->firstWhere('status', 'incomplete')['missing_clock_out_days']);
        $this->loginForApi($hr);
        $noticeId = $hr->notifications()->get()->firstWhere('data.attendance_id', $attendance->id)->id;
        $this->patchJson("/api/v1/notifications/$noticeId/read")->assertOk();
        $this->assertTrue($attendance->refresh()->missing_clock_out);
        $this->assertSame($log->id, $attendance->attendanceLogs()->sole()->id);
        $this->getJson("/api/v1/admin/dashboard$range")->assertOk()
            ->assertJsonPath('data.cards.missing_clock_out', 2)->assertJsonPath('data.cards.historical_missing_clock_out_days', 2);
        $this->patchJson("/api/v1/notifications/$noticeId/dismiss")->assertNoContent();
        $this->patchJson("/api/v1/notifications/$noticeId/dismiss")->assertNoContent();
        $this->getJson('/api/v1/notifications?dropdown=1')->assertOk()->assertJsonMissing(['id' => $noticeId]);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonFragment(['id' => $noticeId]);
        $this->loginForApi($super);
        $this->patchJson("/api/v1/notifications/$noticeId/dismiss")->assertNotFound();
        $hr->syncRoles([]);
        $this->loginForApi($hr);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonMissing(['event' => 'missed_clock_out']);
        $this->patchJson("/api/v1/notifications/$noticeId/read")->assertNotFound();
    }

    public function test_network_status_never_returns_the_whitelist(): void
    {
        $this->network('45.119.135.61');
        $request = $this->request('45.119.135.61');
        $controller = app(\App\Http\Controllers\Api\V1\AttendanceController::class);
        $response = $controller->network($request, app(\App\Services\NetworkValidationService::class));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame([
            'network_verified' => true, 'network_name' => 'Company Wi-Fi',
            'can_clock_in_on_network' => true, 'requires_clock_out_network' => false,
        ], $response->getData(true)['data']);
    }

    public function test_dashboard_counts_absences_for_today_and_selected_dates(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->loginForApi($this->employee->user->assignRole('hr_admin'));
        $absent = $this->makeEmployee();
        $schedule = app(OfficeScheduleService::class);
        $previous = '2026-11-18';
        $today = '2026-12-02';
        $absent->attendances()->create([...$schedule->forDate($absent, $previous), 'status' => 'absent']);
        $this->employee->attendances()->create([
            ...$schedule->forDate($this->employee, $today), 'status' => 'present',
            'clock_in_at' => CarbonImmutable::now('UTC'),
        ]);

        $path = '/api/v1/admin/dashboard';
        $this->getJson($path)->assertOk()->assertJsonPath('data.cards.absent', 0);
        $this->getJson("$path?start_date=$previous&end_date=$previous")->assertOk()->assertJsonPath('data.cards.absent', 1);
        CarbonImmutable::setTestNow(CarbonImmutable::parse("$today 18:00", 'Asia/Phnom_Penh'));
        $this->getJson($path)->assertOk()->assertJsonPath('data.cards.absent', 1)->assertJsonPath('data.cards.not_clocked_in', 0);
        $this->assertFalse($absent->attendances()->where('attendance_date', $today)->exists());
        $this->getJson("$path?start_date=$previous&end_date=$today")->assertOk()->assertJsonPath('data.cards.absent', 2);
    }

    public function test_admin_attendance_and_recent_attendance_paginate_ten_rows(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->loginForApi($this->employee->user->assignRole('hr_admin'));
        $now = CarbonImmutable::now('UTC');
        foreach (range(0, 10) as $offset) {
            $clockIn = $now->subDays($offset);
            $this->employee->attendances()->create([
                'branch_id' => $this->employee->branch_id, 'attendance_date' => $clockIn->toDateString(),
                'timezone' => 'Asia/Phnom_Penh', 'clock_in_at' => $clockIn, 'status' => 'present',
            ]);
        }

        $attendance = '/api/v1/admin/attendances?start_date=2026-11-01&end_date=2026-12-02';
        $this->getJson($attendance)->assertOk()->assertJsonCount(10, 'data.data')->assertJsonPath('data.last_page', 2);
        $this->getJson("$attendance&page=2")->assertOk()->assertJsonCount(1, 'data.data');
        $dashboard = '/api/v1/admin/dashboard';
        $this->getJson($dashboard)->assertOk()->assertJsonCount(10, 'data.recent')->assertJsonPath('data.recent_pagination.last_page', 2);
        $this->getJson("$dashboard?recent_page=2")->assertOk()->assertJsonCount(1, 'data.recent');
    }

    private function loginForApi(User $user): void
    {
        app('auth')->forgetGuards();
        $this->actingAs($user, 'web');
    }

    public function test_cambodia_public_holiday_excludes_absence_and_counts_completed_work_as_overtime(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->seed(\Database\Seeders\CambodiaPublicHolidaySeeder::class);
        $day = '2026-04-15';
        $stayedOff = $this->makeEmployee();
        $schedule = app(OfficeScheduleService::class);
        foreach ([$this->employee, $stayedOff] as $employee) {
            $employee->attendances()->create([...$schedule->forDate($employee, $day), 'status' => 'absent']);
        }

        CarbonImmutable::setTestNow(CarbonImmutable::parse("$day 08:00", 'Asia/Phnom_Penh'));
        $this->network('45.119.135.61');
        $record = $this->service->clock($this->request('45.119.135.61'), (string) Str::uuid(), 'clock_in');
        $this->assertNull($record->scheduled_end_at);
        $this->assertSame(0, $record->late_minutes);
        CarbonImmutable::setTestNow(CarbonImmutable::parse("$day 17:00", 'Asia/Phnom_Penh'));
        $record = $this->service->clock($this->request('203.0.113.30'), (string) Str::uuid(), 'clock_out');
        $this->assertSame([540, 540, 0], [$record->working_minutes, $record->overtime_minutes, $record->early_leave_minutes]);
        $this->artisan('attendance:finalize')->assertSuccessful();
        $this->assertSame('holiday', $stayedOff->attendances()->where('attendance_date', $day)->sole()->status);

        $this->loginForApi($this->makeEmployee()->user->assignRole('hr_admin'));
        $this->getJson("/api/v1/admin/reports/absence?start_date=$day&end_date=$day")->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonPath('data.cards.absent', 0);
    }

    public function test_holiday_calendars_show_public_and_applicable_admin_added_holidays(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->seed(\Database\Seeders\CambodiaPublicHolidaySeeder::class);
        $this->seed(\Database\Seeders\CambodiaPublicHolidaySeeder::class);
        $employee = $this->employee->user->assignRole('employee');
        $admin = $this->makeEmployee();
        $payload = ['name' => 'Company closure', 'holiday_date' => '2027-01-04', 'type' => 'company'];

        $this->loginForApi($admin->user->assignRole('hr_admin'));
        $closureId = $this->postJson('/api/v1/admin/holidays', $payload)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/holidays', ['branch_id' => $this->employee->branch_id, ...$payload, 'name' => 'Employee branch closure'])->assertCreated();
        $this->postJson('/api/v1/admin/holidays', ['branch_id' => $admin->branch_id, ...$payload, 'name' => 'Other branch closure'])->assertCreated();
        $this->getJson('/api/v1/admin/holidays?year=2027')->assertOk()->assertJsonCount(3, 'data.data');
        $publicId = $this->getJson('/api/v1/admin/holidays/calendar?month=2027-01')
            ->assertOk()->assertJsonCount(5, 'data')->json('data.0.id');
        $this->deleteJson("/api/v1/admin/holidays/$publicId")->assertNotFound();

        $employee->syncRoles([]);
        $this->loginForApi($employee);
        $this->postJson('/api/v1/admin/holidays', $payload)->assertForbidden();
        $this->deleteJson("/api/v1/admin/holidays/$closureId")->assertForbidden();
        $this->getJson('/api/v1/my-holidays/calendar?month=2027-01')
            ->assertOk()->assertJsonCount(4, 'data')
            ->assertJsonFragment(['holiday_date' => '2027-01-01', 'type' => 'public'])
            ->assertJsonFragment(['name' => 'Company closure'])
            ->assertJsonFragment(['name' => 'Employee branch closure'])
            ->assertJsonMissing(['name' => 'Other branch closure']);

        $this->loginForApi($admin->user);
        $this->deleteJson("/api/v1/admin/holidays/$closureId")->assertNoContent();
        $this->assertDatabaseHas('activity_logs', ['action' => 'deleted', 'subject_type' => 'Holiday', 'subject_id' => $closureId]);
        $this->loginForApi($employee);
        $this->getJson('/api/v1/my-holidays/calendar?month=2027-01')
            ->assertOk()->assertJsonCount(3, 'data')->assertJsonMissing(['name' => 'Company closure']);
    }

    public function test_permission_and_leave_review_http_routes(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $employee = $this->employee->user->assignRole('employee');
        $reviewer = $this->makeEmployee()->user->assignRole('hr_admin');
        $type = \App\Models\LeaveType::firstOrCreate(['name' => 'Test Leave']);
        $this->loginForApi($employee);
        $this->getJson('/api/v1/admin/allowed-networks')->assertForbidden();
        $this->getJson('/api/v1/admin/employees/'.$this->employee->id)->assertForbidden();
        $payload = ['leave_type_id' => $type->id, 'start_date' => '2026-12-02', 'end_date' => '2026-12-02',
            'start_portion' => 'morning', 'end_portion' => 'morning', 'reason' => 'An appointment'];
        $id = $this->postJson('/api/v1/leave-requests', $payload)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/leave-requests', $payload)->assertUnprocessable();
        $this->postJson("/api/v1/admin/leave-requests/$id/approve")->assertForbidden();
        $this->getJson("/api/v1/leave-requests/$id")->assertOk()->assertJsonPath('data.reason', $payload['reason']);
        $this->loginForApi($this->makeEmployee()->user->assignRole('employee'));
        $this->getJson("/api/v1/leave-requests/$id")->assertNotFound();
        $this->loginForApi($reviewer);
        $this->getJson('/api/v1/admin/allowed-networks')->assertForbidden();
        $this->postJson("/api/v1/admin/leave-requests/$id/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson("/api/v1/admin/leave-requests/$id/reject")->assertConflict();
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'total_days' => 0.5]);
        $this->loginForApi($employee);
        $this->getJson('/api/v1/attendance/today')->assertOk()
            ->assertJsonPath('data.schedule.scheduled_start_at', '2026-12-02T06:00:00.000000Z')
            ->assertJsonPath('data.can_clock_in', false);
        $this->network('45.119.135.61');
        $this->withServerVariables(['REMOTE_ADDR' => '45.119.135.61']);
        $this->postJson('/api/v1/attendance/clock-in', ['request_id' => (string) Str::uuid()])->assertConflict();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 06:00:00 UTC'));
        $this->getJson('/api/v1/attendance/today')->assertJsonPath('data.can_clock_in', true);
        $this->postJson('/api/v1/attendance/clock-in', ['request_id' => (string) Str::uuid()])->assertOk();
    }

    public function test_office_clock_in_is_blocked_by_approved_full_day_leave(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->network('45.119.135.61');
        $employee = $this->employee->user->assignRole('employee');
        $reviewer = $this->makeEmployee()->user->assignRole('hr_admin');
        $type = \App\Models\LeaveType::firstOrCreate(['name' => 'Full Day Test Leave']);
        $this->loginForApi($employee);
        $id = $this->postJson('/api/v1/leave-requests', [
            'leave_type_id' => $type->id, 'start_date' => '2026-12-02', 'end_date' => '2026-12-02',
            'start_portion' => 'full_day', 'end_portion' => 'full_day', 'reason' => 'Approved leave fixture',
        ])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/attendance/today')->assertJsonPath('data.can_clock_in', true);
        $this->loginForApi($reviewer);
        $this->postJson("/api/v1/admin/leave-requests/$id/approve")->assertOk();
        $this->loginForApi($employee);
        $this->withServerVariables(['REMOTE_ADDR' => '45.119.135.61']);
        $this->getJson('/api/v1/attendance/today')->assertJsonPath('data.can_clock_in', false)
            ->assertJsonPath('data.on_approved_leave', true)->assertJsonPath('data.can_go_outside', false);
        $this->postJson('/api/v1/attendance/clock-in', ['request_id' => (string) Str::uuid()])->assertConflict();
        $this->assertSame(0, $this->employee->attendances()->whereNotNull('clock_in_at')->count());
        $cancel = "/api/v1/admin/leave-requests/$id/cancel-approved-date";
        $payload = ['leave_date' => '2026-12-02', 'reason' => 'Employee returned to work.'];
        $this->postJson($cancel, $payload)->assertForbidden();
        $this->loginForApi($reviewer);
        $this->postJson($cancel, ['leave_date' => $payload['leave_date']])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($cancel, $payload)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson($cancel, $payload)->assertConflict();
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'total_days' => 0, 'reviewed_by' => $reviewer->id]);
        $this->assertDatabaseHas('activity_logs', ['subject_id' => $id, 'action' => 'leave.approved_date_cancelled']);
        $this->assertSame(1, $employee->notifications()->where('data->event', 'leave_approved_date_cancelled')->count());
        $this->loginForApi($employee);
        $this->getJson("/api/v1/leave-requests/$id")->assertJsonPath('data.date_cancellations.0.reason', $payload['reason']);
        $this->getJson('/api/v1/attendance/today')->assertJsonPath('data.can_clock_in', true)->assertJsonPath('data.can_go_outside', true);
        $this->postJson('/api/v1/attendance/clock-in', ['request_id' => (string) Str::uuid()])->assertOk()
            ->assertJsonPath('data.clock_in_at', '2026-12-02T01:15:00.000000Z');
    }

    public function test_cancelling_middle_leave_date_preserves_approval_on_other_dates(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        Setting::updateOrCreate(['key' => 'office_schedule'], ['value' => json_encode(OfficeScheduleService::defaults(), JSON_THROW_ON_ERROR)]);
        $employee = $this->employee->user->assignRole('employee');
        $reviewer = $this->makeEmployee()->user->assignRole('hr_admin');
        $type = \App\Models\LeaveType::firstOrCreate(['name' => 'Multi Day Test Leave']);
        $this->loginForApi($employee);
        $id = $this->postJson('/api/v1/leave-requests', [
            'leave_type_id' => $type->id, 'start_date' => '2026-12-02', 'end_date' => '2026-12-04',
            'start_portion' => 'morning', 'end_portion' => 'afternoon', 'reason' => 'Three dates with half-day ends',
        ])->assertCreated()->json('data.id');
        $this->loginForApi($reviewer);
        $this->postJson("/api/v1/admin/leave-requests/$id/approve")->assertOk();
        $cancel = "/api/v1/admin/leave-requests/$id/cancel-approved-date";
        $options = "/api/v1/admin/leave-requests/$id/cancellation-dates";
        $this->getJson($options)->assertOk()->assertJsonPath('data.0.portion', 'morning')
            ->assertJsonPath('data.1.leave_date', '2026-12-03')->assertJsonPath('data.1.portion', 'full_day')
            ->assertJsonPath('data.2.portion', 'afternoon');
        $this->postJson($cancel, ['leave_date' => '2026-12-05', 'reason' => 'Out of range'])->assertUnprocessable();
        $this->postJson($cancel, ['leave_date' => '2026-12-03', 'reason' => 'Working the middle date'])->assertOk()
            ->assertJsonPath('data.status', 'approved')->assertJsonPath('data.date_cancellations.0.leave_date', '2026-12-03');
        $this->getJson($options)->assertJsonPath('data.1.can_cancel', false)->assertJsonPath('data.1.cancelled', true);
        $this->postJson($cancel, ['leave_date' => '2026-12-03', 'reason' => 'Duplicate'])->assertConflict();
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'total_days' => 1, 'start_portion' => 'morning', 'end_portion' => 'afternoon']);
        $schedule = app(OfficeScheduleService::class);
        $this->assertSame($id, $schedule->approvedLeave($this->employee, '2026-12-02')->id);
        $this->assertNull($schedule->approvedLeave($this->employee, '2026-12-03'));
        $this->assertSame($id, $schedule->approvedLeave($this->employee, '2026-12-04')->id);
        $this->employee->load('leaveRequests.dateCancellations');
        $this->assertNull($schedule->approvedLeave($this->employee, '2026-12-03'));
        $this->loginForApi($employee);
        $this->postJson('/api/v1/leave-requests', [
            'leave_type_id' => $type->id, 'start_date' => '2026-12-03', 'end_date' => '2026-12-03',
            'start_portion' => 'full_day', 'end_portion' => 'full_day', 'reason' => 'Reapplied on the released date',
        ])->assertCreated();
        $this->loginForApi($reviewer);
        $this->postJson($cancel, ['leave_dates' => ['2026-12-02', '2026-12-05'], 'reason' => 'Invalid batch'])->assertUnprocessable();
        $this->assertDatabaseMissing('leave_date_cancellations', ['leave_request_id' => $id, 'leave_date' => '2026-12-02']);
        $this->postJson($cancel, ['leave_dates' => ['2026-12-02', '2026-12-04'], 'reason' => 'Working both remaining dates'])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')->assertJsonCount(3, 'data.date_cancellations');
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'total_days' => 0]);
        $this->assertSame(1, $employee->notifications()->where('data->event', 'leave_approved_dates_cancelled')->count());
    }

    public function test_correction_endpoints_are_retired_and_historical_attendance_is_retained(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $employee = $this->employee->user->assignRole('employee');
        $reviewer = $this->makeEmployee()->user->assignRole('hr_admin');
        $this->network('45.119.135.61');
        $record = $this->service->clock($this->request('45.119.135.61'), (string) Str::uuid(), 'clock_in');
        $record->forceFill(['clock_out_at' => '2026-12-02 10:00:00', 'clock_out_method' => 'corrected', 'working_minutes' => 465])->save();
        $id = DB::table('attendance_corrections')->insertGetId(['employee_id' => $this->employee->id,
            'attendance_id' => $record->id, 'attendance_date' => '2026-12-02', 'reason' => 'Historical request',
            'requested_clock_out_at' => '2026-12-02 10:00:00', 'status' => 'approved', 'reviewed_by' => $reviewer->id]);
        $employee->notify(new \App\Notifications\AttendanceNotice('correction_approved', ['id' => $id]));
        $notice = $employee->notifications()->where('data->event', 'correction_approved')->sole();
        $this->loginForApi($employee);
        $this->getJson('/api/v1/attendance-corrections')->assertNotFound();
        $this->postJson('/api/v1/attendance-corrections')->assertNotFound();
        $this->postJson("/api/v1/attendance-corrections/$id/cancel")->assertNotFound();
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonMissing(['id' => $notice->id]);
        $this->loginForApi($reviewer);
        $this->getJson('/api/v1/admin/attendance-corrections')->assertNotFound();
        $this->postJson("/api/v1/admin/attendance-corrections/$id/approve")->assertNotFound();
        $this->postJson("/api/v1/admin/attendance-corrections/$id/reject")->assertNotFound();
        $this->assertDatabaseHas('attendance_corrections', ['id' => $id, 'status' => 'approved']);
        $this->assertDatabaseHas('notifications', ['id' => $notice->id]);
        $this->assertDatabaseMissing('permissions', ['name' => 'corrections.self']);
        $this->assertDatabaseMissing('permissions', ['name' => 'corrections.review']);
        $this->assertSame(1, $record->attendanceLogs()->count());
        $this->getJson('/api/v1/admin/attendances/'.$record->id)->assertOk()
            ->assertJsonPath('data.clock_out_method', 'corrected')->assertJsonPath('data.working_minutes', 465)
            ->assertJsonPath('data.missing_clock_out', false)->assertJsonMissingPath('data.events');
    }

    public function test_admin_setup_seeds_network_once(): void
    {
        $password = Str::random(8);
        $email = Str::random(14).'@example.test';
        $this->artisan('attendance:setup-admin')
            ->expectsQuestion('Administrator email', $email)
            ->expectsQuestion('Temporary password (8 characters minimum)', $password)
            ->expectsQuestion('Confirm temporary password', $password)
            ->expectsOutput('Administrator setup complete.')
            ->assertSuccessful();
        $admin = User::where('email', $email)->firstOrFail();
        $this->assertTrue($admin->hasRole('super_admin'));
        $this->assertFalse($admin->must_change_password);
        $id = (int) \App\Models\Setting::where('key', 'initial_network_id')->value('value');
        $network = AllowedNetwork::findOrFail($id);
        $this->assertSame('45.119.135.61', $network->ip_address);
        $network->update(['name' => 'Updated office connection', 'ip_address' => '192.0.2.111', 'is_active' => false]);
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->assertSame('192.0.2.111', $network->fresh()->ip_address);
        $this->assertFalse($network->fresh()->is_active);
    }

    public function test_development_network_requires_local_environment_and_current_subnet(): void
    {
        $network = $this->network('192.168.0.0/24');
        $network->update(['is_development_only' => true]);
        $matcher = app(\App\Services\NetworkValidationService::class);
        $request = $this->request('192.168.0.110');
        config(['attendance.development_cidr' => '192.168.0.0/24']);

        $this->app->detectEnvironment(fn () => 'production');
        $this->assertNull($matcher->check($this->employee, $request)['match']);

        $this->app->detectEnvironment(fn () => 'local');
        $this->assertSame($network->id, $matcher->check($this->employee, $request)['match']?->id);

        config(['attendance.development_cidr' => '192.168.1.0/24']);
        $this->assertNull($matcher->check($this->employee, $request)['match']);
    }

    public function test_local_proxy_requires_the_key_and_the_loopback_peer(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $key = str_repeat('test', 10);
        config(['attendance.local_proxy_key' => $key, 'attendance.trusted_proxies' => ['127.0.0.1']]);
        $middleware = app(\App\Http\Middleware\TrustedProxies::class);
        foreach ([
            ['127.0.0.1', '', '127.0.0.1'],
            ['127.0.0.1', $key, '192.168.0.110'],
            ['192.168.0.44', $key, '192.168.0.44'],
        ] as [$peer, $provided, $expected]) {
            $request = Request::create('/', 'GET', server: [
                'REMOTE_ADDR' => $peer, 'HTTP_X_FORWARDED_FOR' => '192.168.0.110',
                'HTTP_X_ATTENDANCE_LOCAL_PROXY' => $provided,
            ]);
            $this->assertSame($expected, $middleware->handle($request, fn (Request $request) => $request->ip()));
        }
    }

    public static function lateArrivals(): array
    {
        return [
            '9 AM' => ['02:00:00', 60],
            '2 PM after lunch' => ['07:00:00', 300],
            'after shift end' => ['11:00:00', 480],
        ];
    }

    #[DataProvider('lateArrivals')]
    public function test_clock_in_uses_the_office_schedule(string $utcTime, int $lateMinutes): void
    {
        $this->network('45.119.135.61');
        CarbonImmutable::setTestNow(CarbonImmutable::parse("2026-12-02 $utcTime UTC"));

        $this->assertTrue($this->service->today($this->employee)['can_clock_in']);
        $record = $this->service->clock($this->request('45.119.135.61'), (string) Str::uuid(), 'clock_in');
        $this->assertSame('01:00', $record->scheduled_start_at->format('H:i'));
        $this->assertSame($lateMinutes, $record->late_minutes);
        $this->assertSame(240, $this->service->today($this->employee)['half_day_minutes']);
    }

    public function test_clock_in_on_a_day_without_a_schedule_has_no_lateness(): void
    {
        $this->network('45.119.135.61');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 08:00:00 UTC'));
        $this->assertTrue($this->service->today($this->employee)['can_clock_in']);
        $record = $this->service->clock($this->request('45.119.135.61'), (string) Str::uuid(), 'clock_in');
        $this->assertNull($record->scheduled_start_at);
        $this->assertSame(0, $record->late_minutes);
    }

    public function test_admin_can_upload_branding_icons_and_public_manifest_uses_them(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        \Illuminate\Support\Facades\Storage::fake('local');
        $image = \Illuminate\Http\UploadedFile::fake()->image('logo.png', 240, 100);

        $this->loginForApi($this->employee->user->assignRole('employee'));
        $this->postJson('/api/v1/admin/settings/logo', ['logo' => $image])->assertForbidden();

        $this->loginForApi($this->makeEmployee()->user->assignRole('super_admin'));
        $url = $this->postJson('/api/v1/admin/settings/logo', ['logo' => $image])
            ->assertOk()->json('data.company_logo');
        Setting::firstOrCreate(['key' => 'company_name'], ['value' => 'Original Company', 'type' => 'string']);
        $this->putJson('/api/v1/admin/settings', ['company_name' => 'Updated Company'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $branding = $this->getJson('/api/v1/branding')->assertOk()
            ->assertJsonPath('data.company_logo', $url)
            ->assertJsonPath('data.company_name', 'Updated Company')
            ->assertJsonPath('data.app_name', config('app.name'));
        $this->assertStringContainsString('no-store', $branding->headers->get('Cache-Control'));
        $this->assertEmpty(array_diff(array_keys($branding->json('data')), [
            'company_logo', 'company_name', 'app_name', 'company_timezone', 'default_language', 'date_format', 'time_format',
        ]));
        $this->get('/api/v1/branding/favicon')->assertStatus(302)->assertHeader('Location', $url);
        $this->getJson('/api/v1/branding/manifest')->assertOk()->assertJsonPath('icons.0.src', $url)
            ->assertJsonPath('icons.1.sizes', '512x512');
        $response = $this->get(substr($url, 0, -3).'180')->assertOk()->assertHeader('Content-Type', 'image/png');
        $size = getimagesizefromstring($response->streamedContent());
        $this->assertSame([180, 180], array_slice($size, 0, 2));
    }

    public function test_employee_can_update_their_own_contact_information(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $user = $this->employee->user->assignRole('employee');
        $other = $this->makeEmployee();
        $this->loginForApi($user);

        $this->putJson('/api/v1/my-profile', [
            'name' => 'Updated employee', 'email' => 'updated@example.test', 'phone' => '012345678',
            'branch_id' => $other->branch_id, 'user_id' => $other->user_id,
        ])->assertOk()->assertJsonPath('data.user.name', 'Updated employee')
            ->assertJsonPath('data.user.email', 'updated@example.test')
            ->assertJsonPath('data.phone', '012345678')
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.branch_id', $this->employee->branch_id);

        $this->putJson('/api/v1/my-profile', ['name' => 'Rejected name', 'email' => $other->user->email, 'phone' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame('Updated employee', $user->fresh()->name);
        $this->assertSame('012345678', $this->employee->fresh()->phone);
        $this->putJson('/api/v1/my-profile', ['phone' => null])
            ->assertOk()->assertJsonPath('data.user.email', 'updated@example.test')->assertJsonPath('data.phone', null);
    }

    public function test_employee_can_replace_their_own_profile_photo(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $disk = \Illuminate\Support\Facades\Storage::fake('local');
        $this->loginForApi($this->employee->user->assignRole('employee'));
        $upload = fn () => \Illuminate\Http\UploadedFile::fake()->image('photo.png', 100, 100);
        $url = '/api/v1/employees/'.$this->employee->id.'/avatar';

        $this->postJson('/api/v1/my-profile/avatar', ['avatar' => $upload()])->assertOk();
        $first = $this->employee->fresh()->avatar;
        $disk->assertExists($first);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->postJson('/api/v1/my-profile/avatar', ['avatar' => $upload()])->assertOk();
        $disk->assertMissing($first);
        $disk->assertExists($this->employee->fresh()->avatar);

        $this->loginForApi($this->makeEmployee()->user->assignRole('employee'));
        $this->get($url)->assertNotFound();
        $this->postJson('/api/v1/admin/employees/'.$this->employee->id.'/avatar', ['avatar' => $upload()])->assertForbidden();
    }

    public function test_hr_can_update_the_company_schedule_and_employees_can_only_read(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $employee = $this->employee->user->assignRole('employee');
        $hr = $this->makeEmployee()->user->assignRole('hr_admin');
        $payload = array_values(app(OfficeScheduleService::class)->days());
        $payload = array_map(fn ($day) => \Illuminate\Support\Arr::except($day, 'break_minutes'), $payload);
        $payload[2]['start_time'] = '09:00';

        $this->network('45.119.135.61');
        $priorPunch = $this->service->clock($this->request('45.119.135.61'), (string) Str::uuid(), 'clock_in');

        $this->loginForApi($employee);
        $this->getJson('/api/v1/my-schedule')->assertOk()->assertJsonPath('data.2.start_time', '08:00');
        $this->putJson('/api/v1/admin/settings/office-schedule', ['days' => $payload])->assertForbidden();

        $this->loginForApi($hr);
        $this->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->putJson('/api/v1/admin/settings/office-schedule', ['days' => $payload])->assertOk()
            ->assertJsonPath('data.2.start_time', '09:00')->assertJsonPath('data.2.break_minutes', 60);
        $this->loginForApi($employee);
        $this->getJson('/api/v1/my-schedule')->assertOk()->assertJsonPath('data.2.start_time', '09:00');
        $this->assertSame('01:00', $priorPunch->fresh()->scheduled_start_at->format('H:i'));
        $this->assertSame(15, $priorPunch->fresh()->late_minutes);
    }

    public function test_attendance_filters_can_search_historical_employee_names(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->employee->update(['status' => 'resigned']);
        $this->employee->user->update(['name' => 'Historical Employee '.Str::random(8)]);
        $path = '/api/v1/admin/options/employees?search='.urlencode($this->employee->user->name);

        $this->loginForApi($this->makeEmployee()->user->assignRole('hr_admin'));
        $this->getJson($path)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($path.'&include_inactive=1')->assertOk()->assertJsonPath('data.0.id', $this->employee->id);

        $this->loginForApi($this->makeEmployee()->user->assignRole('employee'));
        $this->getJson($path.'&include_inactive=1')->assertForbidden();
    }

    public function test_clock_out_without_clock_in_conflicts(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('No open attendance record');
        $this->service->clock($this->request('198.51.100.2'), (string) Str::uuid(), 'clock_out');
    }
}
