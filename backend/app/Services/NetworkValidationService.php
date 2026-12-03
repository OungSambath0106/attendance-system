<?php
namespace App\Services;

use App\Models\AllowedNetwork;
use App\Models\Employee;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\IpUtils;

class NetworkValidationService
{
    public static function normalize(string $input): string
    {
        [$ip, $prefix] = array_pad(explode('/', trim($input), 2), 2, null);
        $packed = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : false;
        if ($packed === false) {
            throw new InvalidArgumentException('Enter an IPv4 or IPv6 address.');
        }
        $bits = 8 * strlen($packed);
        $minimum = $bits === 32 ? 16 : 48;
        if ($prefix === null) {
            return inet_ntop($packed);
        }
        if (!ctype_digit($prefix) || (int) $prefix < $minimum || (int) $prefix > $bits) {
            throw new InvalidArgumentException("Use a CIDR prefix from /$minimum to /$bits.");
        }
        $prefix = (int) $prefix;
        for ($i = 0; $i < strlen($packed); $i++) {
            $retained = max(0, min(8, $prefix - 8 * $i));
            $packed[$i] = chr(ord($packed[$i]) & (255 << (8 - $retained)));
        }
        $network = inet_ntop($packed);
        return $prefix === $bits ? $network : "$network/$prefix";
    }

    public function check(Employee $employee, Request $request): array
    {
        $ip = $request->ip();
        $developmentCidr = app()->environment('local') ? config('attendance.development_cidr') : null;
        $networks = AllowedNetwork::where('branch_id', $employee->branch_id)->where('is_active', true)
            ->where(function ($query) use ($developmentCidr) {
                $query->where('is_development_only', false);
                if ($developmentCidr) {
                    $query->orWhere(fn ($local) => $local->where('is_development_only', true)->where('ip_address', $developmentCidr));
                }
            })
            ->orderBy('id')->get();
        $match = null;
        $resolved = filter_var($ip, FILTER_VALIDATE_IP)
            && (!$request->isFromTrustedProxy() || !IpUtils::checkIp($ip, Request::getTrustedProxies()));
        if ($employee->branch->is_active && $resolved) {
            $match = $networks->first(function (AllowedNetwork $network) use ($ip) {
                try {
                    return IpUtils::checkIp($ip, self::normalize($network->ip_address));
                } catch (InvalidArgumentException) {
                    return false;
                }
            });
        }
        return ['match' => $match, 'configured' => $networks->isNotEmpty(), 'ip' => $ip];
    }
}
