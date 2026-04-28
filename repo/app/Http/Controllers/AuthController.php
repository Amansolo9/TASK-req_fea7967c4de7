<?php

namespace App\Http\Controllers;

use App\Services\Auth\AuthService;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(protected AuthService $auth) {}

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string|max:64',
            'password' => 'required|string',
        ]);
        $result = $this->auth->login($data['username'], $data['password']);
        return $this->envelope($request, $result);
    }

    public function logout(Request $request)
    {
        $token = $request->bearerToken();
        if ($token) $this->auth->revokeToken($token);
        return $this->envelope($request, ['ok' => true]);
    }

    public function logoutAll(Request $request)
    {
        $user = $request->user();
        if ($user && !$user->isServiceAccount()) {
            $this->auth->revokeAllForUser($user->id);
        }
        return $this->envelope($request, ['ok' => true]);
    }

    public function me(Request $request)
    {
        $u = $request->user();
        return $this->envelope($request, [
            'id' => $u->getKey(),
            'principal_type' => $u->isServiceAccount() ? 'service_account' : 'user',
            'role_id' => $u->role_id,
            'scopes' => $request->attributes->get('data_scope'),
        ]);
    }
}
