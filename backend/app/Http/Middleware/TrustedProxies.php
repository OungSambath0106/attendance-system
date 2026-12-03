<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

class TrustedProxies
{
    public function handle(Request $request, Closure $next)
    {
        $proxies = array_values(array_filter(config('attendance.trusted_proxies', []), function (string $entry) {
            [$ip, $prefix] = array_pad(explode('/', $entry, 2), 2, null);
            return filter_var($ip, FILTER_VALIDATE_IP)
                && ($prefix === null || ctype_digit($prefix) && (int) $prefix > 0 && IpUtils::checkIp($ip, $entry));
        }));

        $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO;
        if (app()->environment('local')) {
            $proxies = array_values(array_filter($proxies, fn ($entry) => !IpUtils::checkIp('127.0.0.1', $entry)));
            $key = (string) config('attendance.local_proxy_key');
            if ($request->server('REMOTE_ADDR') === '127.0.0.1'
                && strlen($key) >= 32
                && hash_equals($key, (string) $request->header('X-Attendance-Local-Proxy'))) {
                $proxies[] = '127.0.0.1';
                $headers = Request::HEADER_X_FORWARDED_FOR;
            }
        }
        $request->headers->remove('X-Attendance-Local-Proxy');
        $request->server->remove('HTTP_X_ATTENDANCE_LOCAL_PROXY');

        Request::setTrustedProxies($proxies, $headers);
        return $next($request);
    }
}
