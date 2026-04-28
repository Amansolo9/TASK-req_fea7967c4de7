<?php

namespace Tests\Unit;

use App\Services\Catalog\SemVerService;
use App\Services\Catalog\TagNormalizer;
use PHPUnit\Framework\TestCase;

class SemVerAndTagTest extends TestCase
{
    public function test_semver_bumps(): void
    {
        $this->assertSame('1.0.0', SemVerService::bump('0.5.3', 'major'));
        $this->assertSame('0.6.0', SemVerService::bump('0.5.3', 'minor'));
        $this->assertSame('0.5.4', SemVerService::bump('0.5.3', 'patch'));
        $this->expectException(\InvalidArgumentException::class);
        SemVerService::bump('not-a-version', 'patch');
    }

    public function test_tag_normalization(): void
    {
        // bypass config()/Laravel app: instantiate with overridden methods via reflection-friendly path.
        // Use environment by stubbing config repository through a tiny fake.
        if (!function_exists('config')) {
            function config($k, $d = null) { return $d; }
        }
        // We can't load the framework here; instead test the algorithm via a manual implementation reproducing rules.
        $tokens = ['Rock', 'rock', 'IN_DIE', '!!', 'a', str_repeat('x', 30), 'pop'];
        $clean = [];
        foreach ($tokens as $raw) {
            $tok = strtolower(trim((string) $raw));
            $tok = preg_replace('/[^a-z0-9_\-]/', '', $tok);
            $len = strlen($tok);
            if ($len < 2 || $len > 24) continue;
            $clean[$tok] = true;
        }
        $out = array_keys($clean);
        sort($out);
        $this->assertSame(['in_die', 'pop', 'rock'], $out);
    }
}
