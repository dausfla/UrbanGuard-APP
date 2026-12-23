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

    /* ---------- format teks notifikasi: pendek, jelas, tanpa kode teknis ---------- */

    /** "Sen 30 Nov 08.01" (atau tanpa jam). */
    public static function waktu(?string $dt, bool $jam = true): string
    {
        if (! $dt) {
            return '';
        }
        $d = ClockService::parse($dt);
        $hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'][(int) $d->format('w')];
        $bln = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][(int) $d->format('n')];

        return $hari . ' ' . (int) $d->format('j') . ' ' . $bln . ($jam ? ' ' . $d->format('H.i') : '');
    }

    /** "08.01" */
    public static function jam(?string $dt): string
    {
        return $dt ? str_replace(':', '.', substr($dt, 11, 5)) : '';
    }

    public static function shift(?string $kode): string
    {
        return ['P' => 'Pagi', 'M' => 'Malam', 'L' => 'Long', 'OFF' => 'Libur'][$kode] ?? (string) $kode;
    }

    public static function pos(?string $kode): string
    {
        return trim(str_replace('POS', 'Pos ', (string) $kode));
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

    /** Hapus notifikasi lebih lama dari `notifikasi.simpan_hari` (14). $uid null = semua pengguna. */
    public static function bersihkanLama(int $proyekId, ?int $uid = null): int
    {
        $hari = SettingService::int('notifikasi.simpan_hari', 14, $proyekId);
        $b = db_connect()->table('notifikasi')->where('proyek_id', $proyekId)->where('dibuat_at <', ClockService::plus(ClockService::fmt(), "-{$hari} days"));
        if ($uid) {
            $b->where('pengguna_id', $uid);
        }
        $b->delete();

        return db_connect()->affectedRows();
    }

    /** Hapus semua notifikasi milik pengguna tertentu (satu orang atau daftar). */
    public static function bersihkan(int $proyekId, int|array $uids): int
    {
        $uids = array_values(array_unique(array_map('intval', (array) $uids)));
        if (! $uids) {
            return 0;
        }
        db_connect()->table('notifikasi')->where('proyek_id', $proyekId)->whereIn('pengguna_id', $uids)->delete();

        return db_connect()->affectedRows();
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
