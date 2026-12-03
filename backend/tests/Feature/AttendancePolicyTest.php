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

    private function loginForApi(User $user): void
    {
        app('auth')->forgetGuards();
        $this->actingAs($user, 'web');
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
            ->assertJsonPath('data.schedule.scheduled_start_at', '2026-12-02T06:00:00.000000Z');
    }

    public function test_correction_preserves_original_events_and_reports_updated_record(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $employee = $this->employee->user->assignRole('employee');
        $reviewer = $this->makeEmployee()->user->assignRole('hr_admin');
        $this->network('45.119.135.61');
        $record = $this->service->clock($this->request('45.119.135.61'), (string) Str::uuid(), 'clock_in');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 11:00:00 UTC'));
        $this->loginForApi($employee);
        $id = $this->postJson('/api/v1/attendance-corrections', [
            'attendance_date' => '2026-12-02', 'reason' => 'Forgot to clock out',
            'requested_clock_out_at' => '2026-12-02T17:00',
        ])->assertCreated()->json('data.id');
        $employee->givePermissionTo('corrections.review');
        $this->postJson("/api/v1/admin/attendance-corrections/$id/approve")->assertForbidden();
        $this->loginForApi($reviewer);
        $this->postJson("/api/v1/admin/attendance-corrections/$id/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson("/api/v1/admin/attendance-corrections/$id/approve")->assertConflict();
        $this->assertSame(1, $record->attendanceLogs()->count());
        $this->assertSame(465, $record->fresh()->working_minutes);
        $this->getJson('/api/v1/admin/reports/monthly?start_date=2026-12-02&end_date=2026-12-02&employee_id='.$this->employee->id)
            ->assertOk()->assertJsonPath('data.data.0.employee_id', $this->employee->id);
        $this->getJson('/api/v1/admin/attendances/'.$record->id)->assertOk()->assertJsonMissingPath('data.events');
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonStructure(['data' => ['cards', 'trend', 'departments', 'branches', 'recent']]);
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
        $this->getJson('/api/v1/branding')->assertJsonPath('data.company_logo', $url);
        $this->get('/api/v1/branding/favicon')->assertStatus(302)->assertHeader('Location', $url);
        $this->getJson('/api/v1/branding/manifest')->assertOk()->assertJsonPath('icons.0.src', $url)
            ->assertJsonPath('icons.1.sizes', '512x512');
        $response = $this->get(substr($url, 0, -3).'180')->assertOk()->assertHeader('Content-Type', 'image/png');
        $size = getimagesizefromstring($response->streamedContent());
        $this->assertSame([180, 180], array_slice($size, 0, 2));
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
