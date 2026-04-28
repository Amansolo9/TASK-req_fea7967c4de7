<?php

namespace App\Services\Auth;

use App\Models\AuthToken;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthService
{
    public function login(string $username, string $password, ?string $sso = null): array
    {
        $user = User::where('username', $username)->first();
        if (!$user) {
            // SSO fallback: optional offline LDAP/Kerberos handled via SsoConnector resolver, not here.
            throw new AuthenticationException('invalid credentials');
        }

        if ($user->status !== 'active') {
            throw new AuthenticationException('account not active');
        }
        if ($user->lockout_until && $user->lockout_until->isFuture()) {
            throw new AuthenticationException('account locked');
        }

        if (!Hash::check($password, $user->password_hash)) {
            $this->registerFailedAttempt($user);
            throw new AuthenticationException('invalid credentials');
        }

        $user->failed_login_count = 0;
        $user->lockout_until = null;
        $user->last_login_at = now();
        $user->save();

        return $this->issueToken($user);
    }

    public function issueToken(User $user): array
    {
        $plain = Str::random(64);
        $ttl = (int) config('meridian.auth.token_ttl_minutes');
        AuthToken::create([
            'user_id' => $user->id,
            'token_ref' => hash('sha256', $plain),
            'expires_at' => now()->addMinutes($ttl),
        ]);
        return [
            'access_token' => $plain,
            'expires_in_minutes' => $ttl,
            'user' => [
                'id' => $user->id,
                'username' => $user->username,
                'role_id' => $user->role_id,
            ],
        ];
    }

    public function registerFailedAttempt(User $user): void
    {
        $threshold = (int) config('meridian.auth.lockout_threshold');
        $window = (int) config('meridian.auth.lockout_window_minutes');

        DB::transaction(function () use ($user, $threshold, $window) {
            $user->refresh();
            if ($user->lockout_until && $user->lockout_until->lt(now())) {
                $user->failed_login_count = 0;
            }
            $user->failed_login_count = (int) $user->failed_login_count + 1;
            if ($user->failed_login_count >= $threshold) {
                $user->lockout_until = now()->addMinutes($window);
                $user->failed_login_count = 0;
            }
            $user->save();
        });
    }

    public function revokeToken(string $plainToken): void
    {
        $hash = hash('sha256', $plainToken);
        AuthToken::where('token_ref', $hash)->update(['revoked_at' => now()]);
    }

    public function revokeAllForUser(int $userId): void
    {
        AuthToken::where('user_id', $userId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }
}
