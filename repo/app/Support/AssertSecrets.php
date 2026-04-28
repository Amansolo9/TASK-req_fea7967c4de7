<?php

namespace App\Support;

class AssertSecrets
{
    /** Phrases that indicate a placeholder masquerading as a secret. */
    public const FORBIDDEN = [
        'REPLACE', 'replace_me', 'change-me', 'CHANGE_ME',
        'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA',
    ];

    /**
     * Assert that no production-critical secret contains a placeholder value.
     * Skipped automatically in `testing` and `local` environments to keep
     * the test suite deterministic without requiring a real APP_KEY.
     *
     * Throws RuntimeException with a redacted summary on failure.
     */
    public static function check(): void
    {
        $env = 'production';
        try {
            if (function_exists('config') && function_exists('app') && app()->bound('config')) {
                $env = (string) config('app.env');
            } else {
                $env = (string) (getenv('APP_ENV') ?: 'production');
            }
        } catch (\Throwable $e) {
            $env = (string) (getenv('APP_ENV') ?: 'production');
        }
        if (in_array($env, ['testing', 'local'], true)) return;

        $required = ['APP_KEY', 'LOG_MASK_KEY', 'SERVICE_ACCOUNT_CREDENTIAL_KEY'];
        foreach ($required as $name) {
            $val = (string) (getenv($name) ?: '');
            if ($val === '') {
                throw new \RuntimeException("missing required secret: $name");
            }
            foreach (self::FORBIDDEN as $needle) {
                if (str_contains($val, $needle)) {
                    throw new \RuntimeException("$name contains a placeholder value — refuse to start in $env");
                }
            }
        }
    }
}
