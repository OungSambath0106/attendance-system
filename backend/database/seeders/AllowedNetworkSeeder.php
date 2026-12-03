<?php
namespace Database\Seeders;

use App\Models\{AllowedNetwork, Branch, Setting, User};
use App\Services\NetworkValidationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AllowedNetworkSeeder extends Seeder
{
    public function run(Branch $branch, User $admin): void
    {
        DB::transaction(function () use ($branch, $admin) {
            $marker = Setting::firstOrCreate(['key' => 'initial_network_id'], ['type' => 'integer']);
            $marker = Setting::lockForUpdate()->findOrFail($marker->id);
            if ($marker->value !== null) {
                return;
            }
            $network = AllowedNetwork::firstOrCreate(
                ['branch_id' => $branch->id, 'ip_address' => NetworkValidationService::normalize(config('attendance.initial_network'))],
                ['name' => 'Company Wi-Fi', 'created_by' => $admin->id, 'is_active' => true],
            );
            $marker->update(['value' => (string) $network->id]);
        });
    }
}
