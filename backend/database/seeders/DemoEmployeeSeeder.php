<?php
namespace Database\Seeders;

use App\Models\{Branch, Department, Employee, Position, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoEmployeeSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local'), 403, 'Demo data is local only.');
        $password = $this->command?->secret('Demo employee temporary password (8 characters minimum)');
        if (!is_string($password) || mb_strlen($password) < 8) {
            throw new \RuntimeException('A demo password of at least 8 characters is required.');
        }
        DB::transaction(function () use ($password) {
            $user = User::firstOrCreate(['email' => 'demo-employee@example.test'], [
                'name' => 'Demo Employee', 'password' => $password,
            ]);
            $user->assignRole('employee');
            $department = Department::where('code', 'IT')->firstOrFail();
            $branch = Branch::where('code', 'HQ')->firstOrFail();
            $position = Position::where('department_id', $department->id)->firstOrFail();
            Employee::firstOrCreate(['user_id' => $user->id], [
                'employee_code' => 'DEMO-001', 'department_id' => $department->id,
                'position_id' => $position->id, 'branch_id' => $branch->id,
                'joining_date' => now()->subMonth()->toDateString(), 'employment_type' => 'full_time', 'status' => 'active',
            ]);
        });
    }
}
