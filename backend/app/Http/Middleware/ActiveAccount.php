<?php
namespace App\Http\Middleware;

use App\Services\AuthService;
use Closure;
use Illuminate\Http\Request;

class ActiveAccount
{
    public function __construct(private AuthService $auth) {}

    public function handle(Request $request, Closure $next)
    {
        if (!$request->user()?->is_active) {
            if ($request->hasSession()) {
                $this->auth->logout($request);
            }
            abort(401, 'This account is inactive.');
        }

        if ($request->hasSession() && !$this->auth->currentSessionIsValid($request)) {
            $this->auth->logout($request);
            abort(401, 'Your session has expired.');
        }

        return $next($request);
    }
}
