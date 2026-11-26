<?php

namespace App\Services;

class NotifikasiService
{
    private static bool $shutdownRegistered = false;

    /** @param int|int[] $userIds */
    public static function kirim(int $proyekId, int|array $userIds, string $tipe, string $judul, ?string $isi = null, array $data = [], string $prioritas = 'NORMAL', ?string $kunciGanti = null): void
    {
        $db  = db_connect();
        $now = ClockService::fmt();
        foreach (array_unique((array) $userIds) as $uid) {
            $db->table('notifikasi')->insert([
                'proyek_id' => $proyekId, 'pengguna_id' => $uid, 'tipe' => $tipe, 'judul' => $judul,
                'isi' => $isi ? mb_substr($isi, 0, 500) : null, 'data_json' => $data ? json_encode($data) : null,
                'prioritas' => $prioritas, 'kunci_ganti' => $kunciGanti, 'dibuat_at' => $now,
            ]);
        }
        if (! self::$shutdownRegistered && PushService::siap()) {
            self::$shutdownRegistered = true;
            register_shutdown_function(static function () {
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                PushService::kirimAntrean();
            });
        }
    }

    /** @return int[] */
    public static function adminIds(int $proyekId): array
    {
        $rows = db_connect()->query(
            "SELECT p.id FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id
             WHERE a.proyek_id=? AND p.peran='SUPERADMIN' AND p.aktif=1 AND p.deleted_at IS NULL",
            [$proyekId]
        )->getResultArray();

        return array_map(static fn ($r) => (int) $r['id'], $rows);
    }

    /** Tandai notifikasi lain dengan kunci yang sama sudah usang (mis. izin sudah disetujui rekan lain). */
    public static function usangkan(string $kunciGanti, ?int $kecualiUser = null): void
    {
        $b = db_connect()->table('notifikasi')->where('kunci_ganti', $kunciGanti)->where('dibaca_at', null);
        if ($kecualiUser) {
            $b->where('pengguna_id !=', $kecualiUser);
        }
        $b->update(['dibaca_at' => ClockService::fmt()]);
    }
}
