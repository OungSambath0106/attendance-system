<?php

namespace App\Console\Commands;

use App\Models\{AllowedNetwork, Branch, User};
use App\Services\NetworkValidationService;
use Illuminate\Console\Command;
use Symfony\Component\HttpFoundation\IpUtils;

class AuthorizeLocalNetwork extends Command
{
    protected $signature = 'attendance:authorize-local-network {cidr} {--branch=HQ}';
    protected $description = 'Authorize a private IPv4 subnet for a branch in the local environment';

    public function handle(): int
    {
        if (!app()->environment('local')) {
            $this->error('This command is available only in APP_ENV=local.');
            return self::FAILURE;
        }

        try {
            $cidr = NetworkValidationService::normalize($this->argument('cidr'));
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }

        [$address, $prefix] = array_pad(explode('/', $cidr, 2), 2, 32);
        $ranges = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'];
        if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || (int) $prefix < 16 || !IpUtils::checkIp($address, $ranges)) {
            $this->error('Enter a private IPv4 subnet or address.');
            return self::FAILURE;
        }

        $branch = Branch::where('code', $this->option('branch'))->where('is_active', true)->first();
        $admin = User::role('super_admin')->where('is_active', true)->oldest('id')->first();
        if (!$branch || !$admin) {
            $this->error('An active branch and super administrator are required.');
            return self::FAILURE;
        }

        $network = AllowedNetwork::firstOrCreate(['branch_id' => $branch->id, 'ip_address' => $cidr], [
            'name' => 'Local LAN (development only)', 'is_active' => true,
            'is_development_only' => true, 'created_by' => $admin->id,
        ]);
        if (!$network->is_development_only || !$network->is_active) {
            $this->error('An existing entry for this subnet requires administrator review.');
            return self::FAILURE;
        }

        $this->info("Local-only clock-in network: {$branch->code} {$cidr}");
        return self::SUCCESS;
    }
}
