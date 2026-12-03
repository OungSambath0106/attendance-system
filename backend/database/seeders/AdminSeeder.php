<?php
namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('attendance.admin_email');
        if (!$email) {
            return;
        }
        $password = config('attendance.admin_password');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !is_string($password) || mb_strlen($password) < 8) {
            throw new \RuntimeException('Provide a valid administrator email and a password of at least 8 characters.');
        }
        $existing = User::where('email', $email)->first();
        if ($existing) {
            if (!$existing->hasRole('super_admin')) {
                throw new \RuntimeException('The configured administrator email is already assigned to a different role.');
            }
            return;
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($email, $password) {
            User::create(['email' => $email, 'name' => 'System Administrator', 'password' => $password])->assignRole('super_admin');
        });
    }
}
