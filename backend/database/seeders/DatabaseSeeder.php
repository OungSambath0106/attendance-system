<?php
namespace Database\Seeders;

use App\Models\{Branch, Department, LeaveType, Position, Setting, User};
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolePermissionSeeder::class, AdminSeeder::class, CambodiaPublicHolidaySeeder::class]);
        $branch = Branch::firstOrCreate(['code' => 'HQ'], ['name' => 'Head Office', 'address' => 'Phnom Penh']);
        $admin = User::where('email', config('attendance.admin_email'))->first();
        if ($admin?->hasRole('super_admin')) {
            $this->callWith(AllowedNetworkSeeder::class, ['branch' => $branch, 'admin' => $admin]);
        }
        foreach (['IT', 'HR', 'Accounting', 'Valuation', 'Marketing', 'Administration'] as $name) {
            $department = Department::firstOrCreate(['code' => strtoupper($name)], ['name' => $name]);
            Position::firstOrCreate(['department_id' => $department->id, 'name' => $name.' Associate']);
        }
        foreach (['Annual', 'Sick', 'Personal', 'Unpaid', 'Special'] as $name) {
            LeaveType::firstOrCreate(['name' => $name.' Leave'], ['is_paid' => $name !== 'Unpaid']);
        }
        foreach ([
            'company_name' => 'Cambodia Angkor Real Estate', 'company_logo' => null,
            'company_timezone' => 'Asia/Phnom_Penh', 'require_clock_in_ip' => 'true', 'require_clock_out_ip' => 'false',
            'date_format' => 'DD/MM/YYYY', 'time_format' => '12h', 'default_language' => 'en', 'allow_overtime' => 'false',
        ] as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value, 'type' => in_array($key, ['require_clock_in_ip', 'require_clock_out_ip', 'allow_overtime']) ? 'boolean' : 'string']);
        }
    }
}
