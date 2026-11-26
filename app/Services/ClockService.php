<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/**
 * SATU-SATUNYA sumber "sekarang". Zona Asia/Jakarta, format DATETIME MySQL.
 * Header X-UG-Now hanya dihormati di luar production (untuk uji E2E).
 */
class ClockService
{
    private static ?DateTimeImmutable $override = null;

    public static function tz(): DateTimeZone
    {
        return new DateTimeZone('Asia/Jakarta');
    }

    public static function now(): DateTimeImmutable
    {
        return self::$override ?? new DateTimeImmutable('now', self::tz());
    }

    public static function setOverride(?string $dt): void
    {
        self::$override = $dt ? new DateTimeImmutable($dt, self::tz()) : null;
    }

    public static function fmt(?DateTimeImmutable $d = null): string
    {
        return ($d ?? self::now())->format('Y-m-d H:i:s');
    }

    public static function parse(string $dt): DateTimeImmutable
    {
        return new DateTimeImmutable($dt, self::tz());
    }

    public static function plus(string $dt, string $interval): string
    {
        return self::parse($dt)->modify($interval)->format('Y-m-d H:i:s');
    }

    public static function diffSeconds(string $a, string $b): int
    {
        return self::parse($a)->getTimestamp() - self::parse($b)->getTimestamp();
    }
}
