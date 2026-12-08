<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuthService
{
    private const STANDARD_IDLE_SECONDS = 120 * 60;
    private const REMEMBER_SECONDS = 30 * 86400;
    private const EMPLOYEE_PERMISSIONS = [
        'attendance.self', 'profile.self', 'leave.self',
        'outside_attendance.submit', 'outside_attendance.view_own',
    ];

    public function login(Request $request, array $credentials, bool $remember): void
    {
        $guard = Auth::guard('web');
        if (!$guard->attempt([...$credentials, 'is_active' => true])) {
            throw ValidationException::withMessages(['email' => ['Invalid email address or password.']]);
        }

        $user = $guard->user();
        $employeeOnly = $this->employeeOnly($user);
        $now = now()->timestamp;
        $request->session()->regenerate(true);
        $request->session()->put([
            'auth.employee_only' => $employeeOnly,
            'auth.last_seen' => $now,
            'auth.remember_until' => $remember && $employeeOnly ? $now + self::REMEMBER_SECONDS : 0,
            'auth.password_fingerprint' => $guard->hashPasswordForCookie($user->getAuthPassword()),
        ]);
        $user->update(['last_login_at' => now()]);
    }

    public function currentSessionIsValid(Request $request): bool
    {
        $session = $request->session();
        $user = $request->user();
        $guard = Auth::guard('web');
        $now = now()->timestamp;
        $expires = $session->get('auth.remember_until', 0);
        $idleLimit = $expires ? self::REMEMBER_SECONDS : self::STANDARD_IDLE_SECONDS;

        if ($guard->viaRemember() ||
            $session->get('auth.employee_only') !== $this->employeeOnly($user) ||
            $now - $session->get('auth.last_seen', 0) >= $idleLimit ||
            ($expires && $now >= $expires) ||
            !hash_equals($guard->hashPasswordForCookie($user->getAuthPassword()), $session->get('auth.password_fingerprint', ''))) {
            return false;
        }

        // The open portal polls notification previews and the employee attendance summary.
        if (!($request->routeIs('notifications.index') && $request->boolean('dropdown')) &&
            !$request->routeIs('attendance.today')) {
            $session->put('auth.last_seen', $now);
        }

        return true;
    }

    public function revokeSessions(User $user): void
    {
        $user->setRememberToken(null);
        $user->save();
        DB::connection(config('session.connection'))->table(config('session.table'))
            ->where('user_id', $user->id)->delete();
    }

    public function logout(Request $request): void
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function employeeOnly(User $user): bool
    {
        return $user->getRoleNames()->all() === ['employee'] &&
            $user->getAllPermissions()->pluck('name')->diff(self::EMPLOYEE_PERMISSIONS)->isEmpty();
    }
}
