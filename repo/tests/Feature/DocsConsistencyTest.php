<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Lightweight drift detector for ASSUMPTIONS.md vs. authoritative implementation.
 *
 * The audit found two stale-doc classes that this test guards against recurring:
 *  1. observed_at-too-far-in-future is mapped to HTTP 422 (DomainValidationException),
 *     not 500 (InvalidArgumentException) as old assumptions claimed.
 *  2. The masked-fields list in ASSUMPTIONS.md must enumerate every field present
 *     in config/meridian.php (logging.masked_fields), so reviewers see the real
 *     masking surface area.
 *
 * Catalog metadata interpretation (Option B) is also asserted at the doc level so
 * a future refactor that drops the explicit aggregate-semantics callout fails loudly.
 */
class DocsConsistencyTest extends TestCase
{
    private function assumptions(): string
    {
        return file_get_contents(base_path('ASSUMPTIONS.md'));
    }

    public function test_assumptions_documents_observed_at_422_and_not_500(): void
    {
        $doc = $this->assumptions();
        $this->assertMatchesRegularExpression(
            '/observed_at[\s\S]{0,400}HTTP\s+422/i',
            $doc,
            'ASSUMPTIONS.md must state observed_at-too-far-in-future returns HTTP 422'
        );
        $this->assertStringContainsString('RESULT_OBSERVED_AT_TOO_FAR_IN_FUTURE', $doc);
        // Stale 500/InvalidArgumentException language for this rule must not return.
        $futureSection = '';
        if (preg_match('/(\*\*Future grace\*\*[\s\S]+?)(?:\n-\s|\n##\s)/', $doc, $m)) {
            $futureSection = $m[1];
        }
        $this->assertNotEmpty($futureSection, 'Future-grace bullet not found in ASSUMPTIONS.md');
        $this->assertStringNotContainsString('500', $futureSection);
        $this->assertStringNotContainsStringIgnoringCase('InvalidArgumentException', $futureSection);
    }

    public function test_assumptions_masked_fields_match_meridian_config(): void
    {
        $doc = $this->assumptions();
        $configured = (array) config('meridian.logging.masked_fields');
        $this->assertNotEmpty($configured, 'meridian.logging.masked_fields config is empty');
        foreach ($configured as $field) {
            $this->assertStringContainsString(
                "`{$field}`",
                $doc,
                "ASSUMPTIONS.md is missing masked field `{$field}` from config/meridian.php"
            );
        }
    }

    public function test_assumptions_documents_strict_catalog_metadata_parity(): void
    {
        $doc = $this->assumptions();
        $this->assertMatchesRegularExpression(
            '/strict parity across songs, albums, and playlists/i',
            $doc,
            'ASSUMPTIONS.md must document strict metadata parity across songs/albums/playlists'
        );
        // The audio-quality enum and duration bounds must be referenced at the
        // contract level, not just buried in the songs section.
        $this->assertStringContainsString('MP3_320', $doc);
        $this->assertStringContainsString('FLAC_24_96', $doc);
        $this->assertStringContainsString('1–7200', $doc);
    }
}
