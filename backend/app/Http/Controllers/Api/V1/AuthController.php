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
        $input = $request->validate([
            'email' => 'required|email|max:191',
            'password' => 'required|string|max:255',
            'remember' => 'sometimes|boolean',
        ]);
        $auth->login($request, ['email' => $input['email'], 'password' => $input['password']], $request->boolean('remember'));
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
        return response()->json(['success' => true, 'data' => [
            ...$user->only('id', 'name', 'email'),
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
        ]])->header('Cache-Control', 'no-store');
    }

    public function password(Request $request, AuthService $auth)
    {
        $input = $request->validate([
            'current_password' => 'required|current_password:web',
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)],
        ]);
        DB::transaction(function () use ($request, $input, $auth) {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            if (!hash_equals($request->user()->getAuthPassword(), $user->getAuthPassword())) {
                abort(401, 'Your session has expired.');
            }
            $user->update(['password' => $input['password']]);
            $auth->revokeSessions($user);
        });
        $auth->logout($request);
        return ['success' => true, 'data' => null];
    }
}
