<?php

namespace App\Services\Results;

class UnitNormalizer
{
    // Minimal canonical conversion table; extend per deployment.
    private const TABLE = [
        // mass
        'mg' => ['canonical' => 'g', 'factor' => 0.001],
        'kg' => ['canonical' => 'g', 'factor' => 1000.0],
        'g' => ['canonical' => 'g', 'factor' => 1.0],
        // volume
        'ml' => ['canonical' => 'l', 'factor' => 0.001],
        'l' => ['canonical' => 'l', 'factor' => 1.0],
        // concentration
        'mg/dl' => ['canonical' => 'mg/dl', 'factor' => 1.0],
        'mmol/l' => ['canonical' => 'mmol/l', 'factor' => 1.0],
        // count
        '%' => ['canonical' => '%', 'factor' => 1.0],
    ];

    public function normalize(?string $unit, $value): array
    {
        if ($unit === null || $unit === '') {
            return ['unit' => null, 'value' => is_numeric($value) ? (float) $value : null];
        }
        $key = strtolower(trim($unit));
        if (!isset(self::TABLE[$key])) {
            // Pass through unknown units as-is, but flag in caller via reference_range mismatch.
            return ['unit' => $key, 'value' => is_numeric($value) ? (float) $value : null];
        }
        $entry = self::TABLE[$key];
        $val = is_numeric($value) ? (float) $value * $entry['factor'] : null;
        return ['unit' => $entry['canonical'], 'value' => $val];
    }
}
