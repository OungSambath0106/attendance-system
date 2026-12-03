<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CookieAuthenticationOnly
{
    public function handle(Request $request, Closure $next)
    {
        abort_if($request->bearerToken(), 401, 'A session cookie is required.');
        return $next($request);
    }
}
