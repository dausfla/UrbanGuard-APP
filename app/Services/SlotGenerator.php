<?php

namespace App\Services;

/** FR-21: slot laporan otomatis dari template_slot (P=3, M=3, L=5). Idempoten. */
class SlotGenerator
{
    /**
     * Slot masih boleh dikerjakan (hasilnya TEPAT_WAKTU/TERLAMBAT) selama belum melewati
     * jam lapor + laporan.maks_terlambat_menit. TIDAK_DIKIRIM hanyalah penanda "belum masuk"
     * (dasar T-06) dan berubah menjadi TERLAMBAT bila laporan akhirnya terkirim (TC-07 vs TC-08).
     */
    public static function bisaDikerjakan(array $slot, ?string $now = null): bool
    {
        $now ??= ClockService::fmt();
        if (! in_array($slot['status'], ['MENUNGGU', 'TIDAK_DIKIRIM'], true)) {
            return false;
        }
        $maks = SettingService::int('laporan.maks_terlambat_menit', 180, (int) $slot['proyek_id']);

        return $now < ClockService::plus($slot['jam_lapor'], "+{$maks} minutes");
    }

    public static function untukJadwal(int $jadwalId): int
    {
        $db = db_connect();
        $j  = $db->table('jadwal')->where('id', $jadwalId)->get()->getRowArray();
        if (! $j || $j['kode_shift'] === 'OFF' || ! $j['pos_id']) {
            return 0;
        }
        $tpl = $db->table('template_slot')->where(['proyek_id' => $j['proyek_id'], 'kode_shift' => $j['kode_shift']])->orderBy('hari_offset')->orderBy('jam')->get()->getResultArray();
        $n   = 0;
        foreach ($tpl as $t) {
            $jam   = ClockService::parse($j['tanggal'] . ' ' . $t['jam'])->modify('+' . (int) $t['hari_offset'] . ' day')->format('Y-m-d H:i:s');
            // Shift yang jam mulainya digeser: jangan buat slot sebelum shift mulai, dan jangan
            // ada dua slot di jam yang sama (dulu muncul 2 tombol patroli 20.00, 2 Des 2026).
            if (($j['mulai_at'] && $jam < $j['mulai_at'])
                || $db->table('slot_laporan')->where(['jadwal_id' => $j['id'], 'jam_lapor' => $jam])->countAllResults()) {
                continue;
            }
            $batas = ClockService::plus($jam, '+' . (int) $t['batas_kirim_menit'] . ' minutes');
            $db->query(
                'INSERT IGNORE INTO slot_laporan (proyek_id,jadwal_id,pengguna_id,pos_id,jenis,patroli,pos1_dulu,jam_lapor,batas_kirim_at)
                 VALUES (?,?,?,?,?,?,?,?,?)',
                [$j['proyek_id'], $j['id'], $j['pengguna_id'], $j['pos_id'], $t['jenis'], $t['patroli'], $t['pos1_dulu'], $jam, $batas]
            );
            $n += $db->affectedRows();
        }

        return $n;
    }

    /** Backfill untuk jadwal mendatang yang belum punya slot (dipanggil tick). */
    public static function backfill(): int
    {
        $db   = db_connect();
        $rows = $db->query(
            "SELECT j.id FROM jadwal j LEFT JOIN slot_laporan s ON s.jadwal_id=j.id
             WHERE j.kode_shift<>'OFF' AND j.status IN ('TERJADWAL','BERTUGAS') AND j.tanggal >= CURDATE() - INTERVAL 1 DAY
             GROUP BY j.id HAVING COUNT(s.id)=0"
        )->getResultArray();
        $n = 0;
        foreach ($rows as $r) {
            $n += self::untukJadwal((int) $r['id']);
        }

        return $n;
    }
}
