<?php

namespace Tests\Unit;

use App\Support\AssertSecrets;
use PHPUnit\Framework\TestCase;

class SecretHygieneTest extends TestCase
{
    public function test_docker_compose_does_not_contain_real_secret_values(): void
    {
        $compose = file_get_contents(__DIR__.'/../../docker-compose.yml');
        $this->assertNotFalse($compose);
        // No literal base64: secret should be committed in compose; values must be ${...}.
        $this->assertSame(0, preg_match('/APP_KEY:\s*"?base64:/m', $compose), 'APP_KEY must be ${APP_KEY}, not literal');
        $this->assertSame(0, preg_match('/LOG_MASK_KEY:\s*"?base64:/m', $compose));
        $this->assertSame(0, preg_match('/SERVICE_ACCOUNT_CREDENTIAL_KEY:\s*"?base64:/m', $compose));
        $this->assertStringContainsString('${APP_KEY}', $compose);
        $this->assertStringContainsString('${LOG_MASK_KEY}', $compose);
        $this->assertStringContainsString('${SERVICE_ACCOUNT_CREDENTIAL_KEY}', $compose);
    }

    public function test_env_example_is_placeholder_only(): void
    {
        $env = file_get_contents(__DIR__.'/../../.env.example');
        $this->assertNotFalse($env);
        $this->assertStringContainsString('REPLACE', $env, '.env.example must contain placeholders, not real secrets');
        // No base64-prefixed real values
        $this->assertSame(0, preg_match('/APP_KEY=base64:[A-Za-z0-9+\/=]{20,}/', $env));
    }

    public function test_assert_secrets_rejects_placeholder_in_production(): void
    {
        $prevEnv = getenv('APP_ENV');
        try {
            putenv('APP_ENV=production');
            putenv('APP_KEY=base64:REPLACE_WITH_SOMETHING');
            putenv('LOG_MASK_KEY=base64:REPLACE');
            putenv('SERVICE_ACCOUNT_CREDENTIAL_KEY=base64:REPLACE');

            $this->expectException(\RuntimeException::class);
            AssertSecrets::check();
        } finally {
            putenv($prevEnv === false ? 'APP_ENV' : 'APP_ENV='.$prevEnv);
            putenv('APP_KEY');
            putenv('LOG_MASK_KEY');
            putenv('SERVICE_ACCOUNT_CREDENTIAL_KEY');
        }
    }
}
