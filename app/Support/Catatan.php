<?php

namespace App\Support;

/**
 * Catatan/alasan dari Superadmin bersifat OPSIONAL (keputusan PO 29 Nov 2026, mengubah BR-18).
 * Bila kosong, jejak tetap ditulis dengan teks baku agar audit (siapa, kapan, apa) tetap lengkap.
 */
final class Catatan
{
    public const KOSONG = 'Tanpa catatan';

    /** Teks catatan, atau "Tanpa catatan" bila kosong. */
    public static function atau(mixed $v, int $maks = 1000): string
    {
        $t = trim((string) $v);

        return $t === '' ? self::KOSONG : mb_substr($t, 0, $maks);
    }

    /** Teks catatan, atau null bila kosong (untuk kolom yang boleh NULL). */
    public static function atauNull(mixed $v, int $maks = 1000): ?string
    {
        $t = trim((string) $v);

        return $t === '' ? null : mb_substr($t, 0, $maks);
    }
}
