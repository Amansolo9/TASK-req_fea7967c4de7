<?php

namespace App\Services\Auth;

use App\Models\ServiceAccount;
use App\Models\ServiceAccountRotation;
use Illuminate\Support\Str;

/**
 * Service-account credentials are encrypted with the dedicated
 * SERVICE_ACCOUNT_CREDENTIAL_KEY (NOT Laravel's APP_KEY) so that operators
 * can rotate the SA key independently of the application key. The
 * ciphertext format is opaque: base64( iv || tag || ciphertext )
 * using AES-256-GCM. Authenticated-encryption defends against tampering.
 */
class ServiceAccountAuthenticator
{
    private const CIPHER = 'aes-256-gcm';

    public function verify(ServiceAccount $sa, string $providedSecret): bool
    {
        try {
            $stored = $this->decrypt($sa->credential_ref_encrypted);
        } catch (\Throwable $e) {
            return false;
        }
        return hash_equals($stored, $providedSecret);
    }

    public function rotate(ServiceAccount $sa, ?int $actorId, string $reason = 'rotation'): string
    {
        $newSecret = Str::random(64);
        $sa->credential_ref_encrypted = $this->encrypt($newSecret);
        $sa->last_rotated_at = now();
        $sa->save();

        ServiceAccountRotation::create([
            'service_account_id' => $sa->id,
            'rotated_by' => $actorId,
            'rotated_at' => now(),
            'reason' => $reason,
        ]);
        return $newSecret;
    }

    public function encrypt(string $plain): string
    {
        $key = $this->key();
        $iv = random_bytes(12);  // GCM nonce
        $tag = '';
        $ct = openssl_encrypt($plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ct === false) {
            throw new \RuntimeException('service-account encryption failed');
        }
        return base64_encode($iv.$tag.$ct);
    }

    public function decrypt(string $stored): string
    {
        $key = $this->key();
        $raw = base64_decode($stored, true);
        if ($raw === false || strlen($raw) < 28) {
            throw new \RuntimeException('service-account ciphertext is malformed');
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ct = substr($raw, 28);
        $pt = openssl_decrypt($ct, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($pt === false) {
            throw new \RuntimeException('service-account decryption failed');
        }
        return $pt;
    }

    private function key(): string
    {
        $raw = (string) config('meridian.service_accounts.credential_key');
        if (str_starts_with($raw, 'base64:')) {
            $raw = base64_decode(substr($raw, 7), true) ?: '';
        }
        // pad/hash to a deterministic 32-byte key
        if (strlen($raw) !== 32) {
            $raw = hash('sha256', $raw, true);
        }
        return $raw;
    }
}
