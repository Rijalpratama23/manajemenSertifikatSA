<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class SubotV2Timestamp
{
    public const UTC_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z$/';

    public static function parseUtc(?string $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match(self::UTC_PATTERN, $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->timezone('UTC');
        } catch (\Throwable) {
            return null;
        }
    }

    public static function formatUtc(?CarbonImmutable $value): ?string
    {
        return $value?->timezone('UTC')->format('Y-m-d\TH:i:s\Z');
    }

    public static function dateOnly(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return substr((string) $value, 0, 10);
    }

    public static function hashJson(array $value): string
    {
        ksort($value);
        return hash('sha256', json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
