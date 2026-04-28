<?php

namespace App\Services\Auth;

use App\Models\AuthToken;
use App\Models\ServiceAccount;
use App\Models\User;
use Illuminate\Auth\GuardHelpers;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Http\Request;

class MeridianTokenGuard implements Guard
{
    use GuardHelpers;

    protected ?Request $request;
    protected ?string $cachedTokenHash = null;
    protected ?string $cachedSaSig = null;

    public function __construct(UserProvider $provider, ?Request $request)
    {
        $this->provider = $provider;
        $this->request = $request;
    }

    public function user()
    {
        // Always read from the current request — tests reuse the app across HTTP calls.
        $request = app('request');
        if (!$request) return null;

        $bearer = $request->bearerToken();
        if ($bearer) {
            $hash = hash('sha256', $bearer);
            // ALWAYS verify the token row in DB — revocation must take effect on
            // the very next request even if the prior request cached the user.
            $token = AuthToken::where('token_ref', $hash)->first();
            if (!$token || !$token->isActive()) {
                $this->user = null;
                $this->cachedTokenHash = null;
                return null;
            }
            if ($this->user && $this->cachedTokenHash === $hash) return $this->user;
            $this->cachedTokenHash = $hash;
            $this->cachedSaSig = null;
            if ($token->user_id) return $this->user = User::find($token->user_id);
            if ($token->service_account_id) return $this->user = ServiceAccount::find($token->service_account_id);
            return null;
        }

        // service-account auth via X-SA-Id and X-SA-Secret
        $saId = $request->header('X-SA-Id');
        $saSecret = $request->header('X-SA-Secret');
        if ($saId && $saSecret) {
            $sig = $saId.':'.hash('sha256', (string) $saSecret);
            if ($this->user && $this->cachedSaSig === $sig) return $this->user;
            $this->user = null;
            $this->cachedTokenHash = null;
            $this->cachedSaSig = $sig;

            $sa = ServiceAccount::find($saId);
            if ($sa && $sa->status === 'active' && app(ServiceAccountAuthenticator::class)->verify($sa, $saSecret)) {
                return $this->user = $sa;
            }
            return null;
        }

        // No credentials on this request — clear any cached principal.
        $this->user = null;
        $this->cachedTokenHash = null;
        $this->cachedSaSig = null;
        return null;
    }

    public function validate(array $credentials = []): bool
    {
        return false;
    }
}
