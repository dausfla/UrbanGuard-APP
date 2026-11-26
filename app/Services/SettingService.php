<?php

namespace App\Services;

use App\Support\Ctx;

class SettingService
{
    private static array $cache = [];

    public static function all(int $proyekId): array
    {
        if (! isset(self::$cache[$proyekId])) {
            $rows = db_connect()->table('pengaturan')->where('proyek_id', $proyekId)->get()->getResultArray();
            $out  = [];
            foreach ($rows as $r) {
                $out[$r['kunci']] = json_decode($r['nilai'], true);
            }
            self::$cache[$proyekId] = $out;
        }

        return self::$cache[$proyekId];
    }

    public static function get(string $kunci, mixed $default = null, ?int $proyekId = null): mixed
    {
        $all = self::all($proyekId ?? Ctx::$proyekId ?? 1);

        return array_key_exists($kunci, $all) && $all[$kunci] !== null ? $all[$kunci] : $default;
    }

    public static function int(string $kunci, int $default, ?int $proyekId = null): int
    {
        return (int) self::get($kunci, $default, $proyekId);
    }

    public static function set(int $proyekId, string $kunci, mixed $nilai, int $oleh): void
    {
        $db = db_connect();
        $db->query(
            'INSERT INTO pengaturan (proyek_id,kunci,nilai,diubah_oleh) VALUES (?,?,?,?)
             ON DUPLICATE KEY UPDATE nilai=VALUES(nilai), diubah_oleh=VALUES(diubah_oleh)',
            [$proyekId, $kunci, json_encode($nilai), $oleh]
        );
        unset(self::$cache[$proyekId]);
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
