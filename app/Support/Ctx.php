<?php

namespace App\Support;

/** Konteks request aktif (diisi AuthFilter). Satu proses PHP = satu request. */
final class Ctx
{
    public static ?array $user = null;      // baris pengguna
    public static ?array $sesi = null;      // baris sesi_login
    public static ?int $proyekId = null;
    public static ?string $ip = null;

    public static function reset(): void
    {
        self::$user = self::$sesi = self::$proyekId = self::$ip = null;
    }

    public static function uid(): int
    {
        return (int) (self::$user['id'] ?? 0);
    }

    public static function peran(): ?string
    {
        return self::$user['peran'] ?? null;
    }
}
