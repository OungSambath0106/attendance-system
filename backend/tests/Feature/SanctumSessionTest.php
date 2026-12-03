<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SanctumSessionTest extends TestCase
{
    public function test_session_login_role_permissions_and_logout(): void
    {
        if (!class_exists(\Laravel\Sanctum\Sanctum::class)) {
            $this->markTestSkipped('Sanctum 4 is unavailable in this installation.');
        }
        if (config('database.default') === 'sqlite') {
            $this->artisan('migrate')->assertSuccessful();
        }
        config(['sanctum.stateful' => ['localhost:5173']]);
        DB::beginTransaction();
        try {
            $this->seed(\Database\Seeders\RolePermissionSeeder::class);
            $password = Str::random(25);
            $email = Str::random(15).'@example.test';
            User::create(['email' => $email, 'name' => 'Employee', 'password' => $password, 'must_change_password' => true])->assignRole('employee');
            $this->withHeader('Origin', 'http://localhost:5173');
            $this->get('/sanctum/csrf-cookie')->assertNoContent();
            $this->getJson('/api/v1/auth/me')->assertUnauthorized();
            $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'wrong'])->assertUnprocessable();
            $this->postJson('/api/v1/auth/login', compact('email', 'password'))->assertOk();
            $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', $email);
            $this->getJson('/api/v1/notifications')->assertOk();
            $this->getJson('/api/v1/admin/allowed-networks')->assertForbidden();
            $this->postJson('/api/v1/auth/logout')->assertOk();
            app('auth')->forgetGuards();
            $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        } finally {
            DB::rollBack();
        }
    }
}
