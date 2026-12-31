<?php

namespace App\Support;

final class FailureTypeCode
{
    private const LEGACY_CODES = [
        'slow' => 'slow_internet',
        'slows' => 'slow_internet',
        'slow_speed' => 'slow_internet',
        'unstable' => 'unstable_connection',
        'password' => 'password_issue',
        'equipment' => 'equipment_failure',
    ];

    public static function canonical(string $code): string
    {
        return self::LEGACY_CODES[$code] ?? $code;
    }
}
