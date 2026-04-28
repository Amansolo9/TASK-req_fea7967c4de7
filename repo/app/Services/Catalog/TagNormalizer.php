<?php

namespace App\Services\Catalog;

use App\Models\CatalogTag;

class TagNormalizer
{
    public function normalize(array $rawTags): array
    {
        $min = (int) config('meridian.catalog.tag_min_chars');
        $max = (int) config('meridian.catalog.tag_max_chars');
        $cap = (int) config('meridian.catalog.tag_max_count');

        $clean = [];
        foreach ($rawTags as $raw) {
            if (!is_string($raw)) continue;
            $token = strtolower(trim($raw));
            $token = preg_replace('/[^a-z0-9_\-]/', '', $token);
            $len = strlen($token);
            if ($len < $min || $len > $max) continue;
            $clean[$token] = true;  // dedupe
        }
        $tokens = array_slice(array_keys($clean), 0, $cap);
        sort($tokens);
        return $tokens;
    }

    public function persist(array $tokens): array
    {
        $ids = [];
        foreach ($tokens as $tok) {
            $tag = CatalogTag::firstOrCreate(['token' => $tok]);
            $ids[] = $tag->id;
        }
        return $ids;
    }
}
