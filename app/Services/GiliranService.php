<?php

namespace App\Services;

/**
 * Giliran patroli (10 Des 2026) — dicek otomatis, satpam tidak perlu berkomunikasi:
 *  1. Hanya SATU satpam yang boleh patroli pada satu waktu (pos tidak pernah kosong bersamaan).
 *  2. Pada jam patroli yang sama, Pos 1 (urutan_patroli = 1) duluan; Pos 2 menunggu sampai Pos 1 selesai.
 * Pos 2 baru bisa patroli setelah Pos 1 SELESAI patroli (tanpa batas waktu tunggu). Pengaman agar tidak terkunci seharian:
 * petugas Pos 1 tidak sedang bertugas, patroli Pos 1 sudah lewat batas kirim (tercatat tidak dikirim), dan patroli
 * yang berjalan lebih dari patroli.maks_menit + 10 menit (HP mati/lupa ditutup) tidak lagi mengunci. Selama menunggu, batas kirim digeser (tidak dinilai terlambat).
 */
class GiliranService
{
    public static function aktif(int $pid): bool
    {
        return SettingService::int('patroli.giliran_aktif', 1, $pid) === 1;
    }

    /**
     * @param array $slot baris slot_laporan (minimal proyek_id, pengguna_id, pos_id, jam_lapor)
     * @return array|null null = boleh mulai; selain itu ['kode','pesan','buka_at']
     */
    public static function cek(array $slot, ?string $now = null): ?array
    {
        $pid = (int) $slot['proyek_id'];
        if (! self::aktif($pid)) {
            return null;
        }
        $now ??= ClockService::fmt();
        $db = db_connect();
        $macet = SettingService::int('patroli.maks_menit', 30, $pid) + 10;
        $r = $db->query(
            "SELECT pa.mulai_at, u.nama_lengkap AS nama, p.kode AS pos FROM patroli pa JOIN pengguna u ON u.id=pa.pengguna_id JOIN pos p ON p.id=pa.pos_id
             WHERE pa.proyek_id=? AND pa.status='BERJALAN' AND pa.pengguna_id<>? AND pa.mulai_at > ? - INTERVAL ? MINUTE ORDER BY pa.mulai_at LIMIT 1",
            [$pid, (int) $slot['pengguna_id'], $now, $macet]
        )->getRowArray();
        if ($r) {
            return ['kode' => 'REKAN_PATROLI', 'buka_at' => null,
                'pesan' => $r['nama'] . ' (' . NotifikasiService::pos($r['pos']) . ') sedang patroli sejak pukul ' . NotifikasiService::jam($r['mulai_at']) . '. Tunggu sampai selesai, nanti HP Anda berbunyi.'];
        }
        $urut = (int) ($db->query('SELECT urutan_patroli FROM pos WHERE id=?', [(int) $slot['pos_id']])->getRow()->urutan_patroli ?? 1);
        if ($urut > 1 && $db->query( // Pos 1 bertugas & patrolinya pada jam ini belum selesai (masih dalam batas kirim)
            "SELECT 1 FROM slot_laporan s JOIN pos p ON p.id=s.pos_id AND p.urutan_patroli < ? JOIN jadwal j ON j.id=s.jadwal_id AND j.status='BERTUGAS'
             WHERE s.proyek_id=? AND s.jam_lapor=? AND s.patroli=1 AND s.status='MENUNGGU' LIMIT 1",
            [$urut, $pid, $slot['jam_lapor']]
        )->getRow()) {
            return ['kode' => 'TUNGGU_POS1', 'buka_at' => null,
                'pesan' => 'Pos 1 patroli dulu. Tetap jaga pos, nanti HP Anda berbunyi saat Pos 1 selesai.'];
        }

        return null;
    }

    /** Patroli yang sudah waktunya tetapi belum dimulai (petugas bertugas). */
    private static function slotTerbuka(int $pid, string $now): array
    {
        return db_connect()->query(
            "SELECT s.* FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id AND j.status='BERTUGAS'
             WHERE s.proyek_id=? AND s.status='MENUNGGU' AND s.patroli=1 AND s.jam_lapor<=?
             AND NOT EXISTS (SELECT 1 FROM patroli pa WHERE pa.slot_laporan_id=s.id AND pa.status<>'DIBATALKAN')
             AND NOT EXISTS (SELECT 1 FROM patroli pb WHERE pb.pengguna_id=s.pengguna_id AND pb.status='BERJALAN')",
            [$pid, $now]
        )->getResultArray();
    }

    /**
     * Tiap menit (sebelum slot ditandai tidak dikirim): yang sedang menunggu giliran diberi batas kirim
     * minimal sekarang + laporan.batas_kirim_menit; yang baru mendapat giliran diberi tahu (sekali).
     */
    public static function tick(): array
    {
        $db  = db_connect();
        $now = ClockService::fmt();
        $r   = ['menunggu' => 0, 'giliran' => 0];
        foreach ($db->query('SELECT id FROM proyek')->getResultArray() as $pr) {
            $pid = (int) $pr['id'];
            if (! self::aktif($pid)) {
                continue;
            }
            $menit = SettingService::int('laporan.batas_kirim_menit', 60, $pid);
            foreach (self::slotTerbuka($pid, $now) as $s) {
                if (self::cek($s, $now)) {
                    PengingatService::catat('tunggu:' . $s['id'], (int) $s['pengguna_id']);
                    $baru = ClockService::plus($now, "+{$menit} minutes");
                    if ($baru > $s['batas_kirim_at']) {
                        $db->table('slot_laporan')->where('id', $s['id'])->update(['batas_kirim_at' => $baru]);
                    }
                    $r['menunggu']++;
                } else {
                    $r['giliran'] += self::beritahuSlot($pid, $s);
                }
            }
        }

        return $r;
    }

    /** Langsung setelah sebuah patroli selesai: beri tahu yang sedang menunggu bahwa sekarang gilirannya. */
    public static function beritahu(int $pid): int
    {
        if (! self::aktif($pid)) {
            return 0;
        }
        $now = ClockService::fmt();
        $n   = 0;
        foreach (self::slotTerbuka($pid, $now) as $s) {
            if (! self::cek($s, $now)) {
                $n += self::beritahuSlot($pid, $s);
            }
        }

        return $n;
    }

    private static function beritahuSlot(int $pid, array $s): int
    {
        if (! db_connect()->table('pengingat_terkirim')->where('kunci', 'tunggu:' . $s['id'])->countAllResults()) {
            return 0; // tidak pernah menunggu: tidak perlu pemberitahuan giliran
        }

        return PengingatService::kirim($pid, 'giliran:' . $s['id'], (int) $s['pengguna_id'], 'Sekarang giliran Anda patroli',
            'Patroli ' . NotifikasiService::jam($s['jam_lapor']) . ': tekan MULAI PATROLI. Batas kirim pukul ' . NotifikasiService::jam($s['batas_kirim_at']) . '.', 'TINGGI');
    }
}
