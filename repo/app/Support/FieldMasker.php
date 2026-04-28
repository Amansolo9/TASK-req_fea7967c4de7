<?php

namespace App\Support;

class FieldMasker
{
    protected array $maskedFields;
    protected string $key;

    public function __construct()
    {
        $this->maskedFields = (array) config('meridian.logging.masked_fields', []);
        $this->key = (string) config('meridian.logging.mask_key', '');
    }

    public function maskValue($value): string
    {
        $h = hash_hmac('sha256', (string) $value, $this->key ?: 'meridian-default');
        return 'MASK:'.substr($h, 0, 16);
    }

    public function isMaskedField(string $key): bool
    {
        return in_array($key, $this->maskedFields, true);
    }

    public function maskArray(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->maskArray($v);
                continue;
            }
            // mask any scalar (string|int|float|bool) when its key is sensitive
            if ($v !== null && (is_string($v) || is_int($v) || is_float($v) || is_bool($v)) && is_string($k) && $this->isMaskedField($k)) {
                $data[$k] = $this->maskValue($v);
            }
        }
        return $data;
    }
}
