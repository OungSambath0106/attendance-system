<?php

namespace Tests\Feature;

use App\Models\{Branch, Department, Employee, Position, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class PersistentSessionTest extends TestCase
{
    private const PASSWORD = 'valid-test-password';
    private const ME = '/api/v1/auth/me';

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') === 'sqlite') {
            $this->artisan('migrate')->assertSuccessful();
        }
        DB::beginTransaction();
        config(['session.driver' => 'database', 'sanctum.stateful' => ['localhost:5173']]);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->withHeader('Origin', 'http://localhost:5173')->withCredentials();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-03 16:00:00 UTC'));
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::rollBack();
        parent::tearDown();
    }

    public function test_remembered_cookie_reopens_the_next_day_and_has_a_fixed_deadline(): void
    {
        $user = $this->user();
        $cookie = $this->login($user);
        $inactiveDevice = $this->login($user);
        $deadline = now()->addDays(30);
        $this->assertSame($deadline->timestamp, $cookie->getExpiresTime());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->travel(1)->day();
        $restored = $this->requestWithCookie($cookie)->getJson(self::ME)
            ->assertOk()->assertJsonPath('data.id', $user->id);
        $this->assertSame($deadline->timestamp, $this->sessionCookie($restored)->getExpiresTime());
        $this->travelTo($deadline->copy()->subSecond());
        $this->requestWithCookie($cookie)->getJson(self::ME)->assertOk();
        $this->travelTo($deadline);
        $this->requestWithCookie($cookie)->getJson(self::ME)->assertUnauthorized();
        $this->requestWithCookie($inactiveDevice)->getJson(self::ME)->assertUnauthorized();
    }

    public function test_unremembered_and_administrator_sessions_expire_after_two_idle_hours(): void
    {
        $employee = $this->login($this->user(), false);
        $hr = $this->user('hr_admin')->assignRole('employee');
        $admin = $this->login($hr);
        $this->assertSame(0, $employee->getExpiresTime());
        $this->assertSame(0, $admin->getExpiresTime());
        $this->travel(119)->minutes();
        $this->requestWithCookie($admin)->getJson('/api/v1/notifications?dropdown=1')->assertOk();
        $this->travel(1)->minute();
        $this->requestWithCookie($admin)->getJson('/api/v1/admin/dashboard')->assertUnauthorized();
        $this->requestWithCookie($employee)->getJson(self::ME)->assertUnauthorized();
    }

    public function test_remembered_session_cannot_be_used_after_permissions_become_administrative(): void
    {
        $employee = $this->user();
        $cookie = $this->login($employee);
        $employee->givePermissionTo('dashboard.view');
        $this->requestWithCookie($cookie)->getJson('/api/v1/admin/dashboard')->assertUnauthorized();
        $this->assertSame(0, $this->login($employee)->getExpiresTime());
    }

    public function test_logout_only_revokes_the_current_device_and_password_change_revokes_all_devices(): void
    {
        $user = $this->user();
        $first = $this->login($user);
        $second = $this->login($user);
        $this->requestWithCookie($first)->postJson('/api/v1/auth/logout')->assertOk();
        $this->requestWithCookie($first)->getJson(self::ME)->assertUnauthorized();
        $this->requestWithCookie($second)->getJson(self::ME)->assertOk();
        $third = $this->login($user);
        $this->requestWithCookie($second)->putJson('/api/v1/auth/change-password', [
            'current_password' => self::PASSWORD,
            'password' => 'updated-test-password',
            'password_confirmation' => 'updated-test-password',
        ])->assertOk();
        $this->requestWithCookie($second)->getJson(self::ME)->assertUnauthorized();
        $this->requestWithCookie($third)->getJson(self::ME)->assertUnauthorized();
        $this->login($user, password: 'updated-test-password');
    }

    public function test_disabled_and_administrator_revoked_accounts_cannot_restore_sessions(): void
    {
        $user = $this->user();
        $employee = $this->employee($user);
        $first = $this->login($user);
        $second = $this->login($user);
        $hr = $this->login($this->user('hr_admin'));
        $admin = $this->login($this->user('super_admin'));
        $path = "/api/v1/admin/employees/{$employee->id}/sessions";
        $this->requestWithCookie($hr)->deleteJson($path)->assertForbidden();
        $this->requestWithCookie($admin)->deleteJson($path)->assertOk();
        $this->requestWithCookie($first)->getJson(self::ME)->assertUnauthorized();
        $this->requestWithCookie($second)->getJson(self::ME)->assertUnauthorized();

        $cookie = $this->login($user);
        $user->update(['is_active' => false]);
        $this->requestWithCookie($cookie)->getJson(self::ME)->assertUnauthorized();
        $user->update(['is_active' => true]);
        $this->requestWithCookie($cookie)->getJson(self::ME)->assertUnauthorized();
    }

    public function test_midnight_clock_out_preserves_authentication(): void
    {
        $user = $this->user();
        $employee = $this->employee($user);
        $attendance = $employee->attendances()->create([
            'branch_id' => $employee->branch_id, 'timezone' => 'Asia/Phnom_Penh',
            'attendance_date' => '2026-12-03', 'status' => 'present',
            'clock_in_at' => '2026-12-03 01:10:00',
            'scheduled_start_at' => '2026-12-03 01:00:00', 'scheduled_end_at' => '2026-12-03 10:00:00',
        ]);
        $cookie = $this->login($user);
        $this->travel(1)->hour();
        $this->artisan('attendance:auto-clock-out')->assertSuccessful();
        $this->assertSame('automatic', $attendance->fresh()->clock_out_method);
        $this->requestWithCookie($cookie)->getJson(self::ME)->assertOk()->assertJsonPath('data.id', $user->id);
        $this->assertSame(1, $employee->attendances()->count());
    }

    public function test_manual_clock_out_preserves_a_remembered_session(): void
    {
        $user = $this->user();
        $employee = $this->employee($user);
        $cookie = $this->login($user);
        $this->requestWithCookie($cookie)->postJson('/api/v1/attendance/clock-in', [
            'request_id' => (string) Str::uuid(),
        ])->assertForbidden();
        $employee->attendances()->create([
            'branch_id' => $employee->branch_id, 'timezone' => 'Asia/Phnom_Penh',
            'attendance_date' => '2026-12-03', 'status' => 'present',
            'clock_in_at' => '2026-12-03 01:10:00',
            'scheduled_start_at' => '2026-12-03 01:00:00', 'scheduled_end_at' => '2026-12-03 10:00:00',
        ]);
        $this->requestWithCookie($cookie)->postJson('/api/v1/attendance/clock-out', [
            'request_id' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('data.clock_out_method', 'manual');
        $this->requestWithCookie($cookie)->getJson(self::ME)->assertOk();
    }

    public function test_persistent_session_keeps_csrf_protection_and_secure_cookie_flags(): void
    {
        $this->app->instance('env', 'local');
        config(['session.secure' => true]);
        $csrf = $this->requestWithCookie()->get('/sanctum/csrf-cookie')->assertNoContent();
        $anonymous = $this->sessionCookie($csrf);
        $user = $this->user();
        $credentials = ['email' => $user->email, 'password' => self::PASSWORD, 'remember' => true];
        $this->requestWithCookie($anonymous)->postJson('/api/v1/auth/login', $credentials)->assertStatus(419);
        $token = $csrf->getCookie('XSRF-TOKEN')->getValue();
        $response = $this->requestWithCookie($anonymous)->postJson('/api/v1/auth/login', $credentials, ['X-CSRF-TOKEN' => $token])->assertOk();
        $cookie = $this->sessionCookie($response);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertNotSame(
            $csrf->getCookie($anonymous->getName())->getValue(),
            $response->getCookie($cookie->getName())->getValue(),
        );
    }

    private function user(string $role = 'employee'): User
    {
        return User::create([
            'email' => Str::uuid().'@example.test', 'name' => 'Session test user', 'password' => self::PASSWORD,
        ])->assignRole($role);
    }

    private function employee(User $user): Employee
    {
        $code = Str::random(12);
        $branch = Branch::create(['name' => 'Session test branch', 'code' => $code, 'address' => 'Phnom Penh']);
        $dept = Department::create(['name' => $code, 'code' => $code]);
        $position = Position::create(['department_id' => $dept->id, 'name' => 'Associate']);

        return Employee::create([
            'user_id' => $user->id, 'employee_code' => $code, 'branch_id' => $branch->id,
            'department_id' => $dept->id, 'position_id' => $position->id, 'joining_date' => '2026-01-01',
            'employment_type' => 'full_time', 'status' => 'active',
        ]);
    }

    private function login(User $user, bool $remember = true, string $password = self::PASSWORD): Cookie
    {
        $response = $this->requestWithCookie()->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => $password, 'remember' => $remember,
        ])->assertOk();

        return $this->sessionCookie($response);
    }

    private function sessionCookie(TestResponse $response): Cookie
    {
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);

        return $cookie;
    }

    private function requestWithCookie(?Cookie $cookie = null): static
    {
        app('auth')->forgetGuards();
        app('auth')->shouldUse('web');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        $this->unencryptedCookies = $cookie ? [$cookie->getName() => $cookie->getValue()] : [];

        return $this;
    }
}
