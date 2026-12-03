<?php
namespace App\Http\Controllers\Api\V1;

use App\Services\AuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class AuthController
{
    public function login(Request $request, AuthService $auth)
    {
        abort_unless($request->hasSession(), 419, 'Begin a same-origin session before signing in.');
        $auth->login($request, $request->validate(['email' => 'required|email|max:191', 'password' => 'required|string|max:255']));
        return $this->me($request);
    }

    public function logout(Request $request, AuthService $auth)
    {
        $auth->logout($request);
        return ['success' => true, 'data' => null];
    }

    public function me(Request $request)
    {
        $user = $request->user();
        return ['success' => true, 'data' => [
            ...$user->only('id', 'name', 'email'),
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
        ]];
    }

    public function password(Request $request)
    {
        $input = $request->validate([
            'current_password' => 'required|current_password:web',
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)],
        ]);
        DB::transaction(function () use ($request, $input) {
            $request->user()->update(['password' => $input['password']]);
            DB::table('sessions')->where('user_id', $request->user()->id)
                ->where('id', '<>', $request->session()->getId())->delete();
        });
        $guard = \Illuminate\Support\Facades\Auth::guard('web');
        $guard->setUser($request->user());
        $request->session()->put('password_hash_web', $guard->hashPasswordForCookie($request->user()->getAuthPassword()));
        $request->session()->regenerate(true);
        return $this->me($request);
    }
}
