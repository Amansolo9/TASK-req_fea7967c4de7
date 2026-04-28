<?php

namespace App\Services\Catalog;

class SemVerService
{
    public static function parse(string $v): array
    {
        if (!preg_match('/^(\d+)\.(\d+)\.(\d+)$/', $v, $m)) {
            throw new \InvalidArgumentException("invalid semantic version: $v");
        }
        return [(int) $m[1], (int) $m[2], (int) $m[3]];
    }

    public static function bump(string $v, string $part): string
    {
        [$maj, $min, $patch] = self::parse($v);
        return match ($part) {
            'major' => ($maj + 1).'.0.0',
            'minor' => "$maj.".($min + 1).".0",
            'patch' => "$maj.$min.".($patch + 1),
            default => throw new \InvalidArgumentException("invalid bump: $part"),
        };
    }

    public static function gt(string $a, string $b): bool
    {
        return version_compare($a, $b, '>');
    }
}
