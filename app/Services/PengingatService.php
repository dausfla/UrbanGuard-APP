<?php

namespace App\Services;

/**
 * Pengingat ke HP satpam (dipanggil tiap menit oleh TickService). Setiap pengingat dikirim SEKALI
 * (dicatat di tabel pengingat_terkirim, tidak bergantung pada notifikasi yang bisa dihapus satpam).
 *  - Absen masuk  : N menit sebelum shift mulai bila belum absen.
 *  - Patroli      : N menit sebelum jam patroli; belum dimulai X menit setelah jam patroli; hampir lewat batas kirim.
 *  - Laporan akhir: N menit sebelum dibuka; hampir habis shift tetapi belum dikirim.
 *  - Cek kehadiran: separuh waktu respons lewat tetapi belum swafoto.
 */
class PengingatService
{
    public static function tick(): int
    {
        $db  = db_connect();
        $now = ClockService::fmt();
        $n   = 0;

        foreach ($db->query('SELECT id FROM proyek')->getResultArray() as $pr) {
            $pid      = (int) $pr['id'];
            $sebelum  = SettingService::int('pengingat.sebelum_menit', 10, $pid);
            $hampir   = SettingService::int('pengingat.hampir_telat_menit', 10, $pid);
            $belumMulai = SettingService::int('pengingat.patroli_belum_mulai_menit', 15, $pid);
            if ($sebelum <= 0 && $hampir <= 0) {
                continue; // pengingat dimatikan
            }

            // 1) ABSEN MASUK: N menit sebelum shift mulai, belum absen
            if ($sebelum > 0) {
                foreach ($db->query("SELECT j.id, j.pengguna_id, j.kode_shift, j.mulai_at, p.nama AS pos FROM jadwal j JOIN pos p ON p.id=j.pos_id
                                     WHERE j.proyek_id=? AND j.status='TERJADWAL' AND j.kode_shift<>'OFF' AND j.mulai_at - INTERVAL ? MINUTE <= ? AND j.mulai_at > ?", [$pid, $sebelum, $now, $now])->getResultArray() as $j) {
                    $n += self::kirim($pid, 'masuk:' . $j['id'], (int) $j['pengguna_id'], 'Segera absen masuk',
                        'Shift ' . NotifikasiService::shift($j['kode_shift']) . ' di ' . $j['pos'] . ' mulai pukul ' . NotifikasiService::jam($j['mulai_at']) . '. Absen sebelum jam itu agar tidak terlambat.', 'TINGGI');
                }
            }

            // 2) PATROLI
            $slot = "FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id AND j.status='BERTUGAS' JOIN pos ps ON ps.id=s.pos_id WHERE s.proyek_id=? AND s.status='MENUNGGU' AND s.patroli=1";
            $giliran = GiliranService::aktif($pid);
            if ($sebelum > 0) { // sebelum jam patroli
                foreach ($db->query("SELECT s.id, s.pengguna_id, s.jam_lapor, ps.urutan_patroli $slot AND s.jam_lapor - INTERVAL ? MINUTE <= ? AND s.jam_lapor > ?", [$pid, $sebelum, $now, $now])->getResultArray() as $s) {
                    $db->table('slot_laporan')->where('id', $s['id'])->update(['pengingat_at' => $now]);
                    $n += self::kirim($pid, 'patroli:' . $s['id'], (int) $s['pengguna_id'], 'Patroli ' . NotifikasiService::jam($s['jam_lapor']) . ' sebentar lagi',
                        $giliran && (int) $s['urutan_patroli'] > 1 ? 'Pos 1 patroli dulu. HP Anda akan berbunyi saat giliran Anda.'
                            : 'Tombol MULAI PATROLI aktif pukul ' . NotifikasiService::jam($s['jam_lapor']) . '. Siapkan diri.');
                }
            }
            if ($belumMulai > 0) { // sudah lewat jam patroli, belum dimulai (yang sedang/pernah menunggu giliran diberi tahu GiliranService)
                foreach ($db->query("SELECT s.*, ps.urutan_patroli $slot AND s.jam_lapor + INTERVAL ? MINUTE <= ? AND s.batas_kirim_at > ?
                                     AND NOT EXISTS (SELECT 1 FROM patroli pa WHERE pa.slot_laporan_id=s.id AND pa.status<>'DIBATALKAN')
                                     AND NOT EXISTS (SELECT 1 FROM pengingat_terkirim pt WHERE pt.kunci=CONCAT('tunggu:', s.id))", [$pid, $belumMulai, $now, $now])->getResultArray() as $s) {
                    if ($giliran && GiliranService::cek($s, $now)) {
                        continue;
                    }
                    $n += self::kirim($pid, 'patroli-mulai:' . $s['id'], (int) $s['pengguna_id'], 'Patroli ' . NotifikasiService::jam($s['jam_lapor']) . ' belum dimulai',
                        'Tekan MULAI PATROLI sekarang. Batas kirim pukul ' . NotifikasiService::jam($s['batas_kirim_at']) . '.' . ($giliran && (int) $s['urutan_patroli'] === 1 ? ' Pos 2 menunggu giliran Anda.' : ''), 'TINGGI');
                }
            }
            if ($hampir > 0) { // hampir lewat batas kirim
                foreach ($db->query("SELECT s.*, ps.urutan_patroli $slot AND s.batas_kirim_at - INTERVAL ? MINUTE <= ? AND s.batas_kirim_at > ?", [$pid, $hampir, $now, $now])->getResultArray() as $s) {
                    $n += self::kirim($pid, 'patroli-telat:' . $s['id'], (int) $s['pengguna_id'], 'Patroli ' . NotifikasiService::jam($s['jam_lapor']) . ' hampir terlambat',
                        'Kirim laporan patroli sebelum pukul ' . NotifikasiService::jam($s['batas_kirim_at']) . ' agar tidak tercatat terlambat.', 'TINGGI');
                }
            }

            // 3) LAPORAN AKHIR
            $bukaMenit = SettingService::int('laporan.akhir_buka_menit_sebelum', 60, $pid);
            $akhir = "FROM jadwal j WHERE j.proyek_id=? AND j.status='BERTUGAS' AND NOT EXISTS (SELECT 1 FROM serah_terima st WHERE st.jadwal_lama_id=j.id)";
            if ($sebelum > 0) {
                foreach ($db->query("SELECT j.id, j.pengguna_id, j.selesai_at $akhir AND j.selesai_at - INTERVAL ? MINUTE <= ? AND j.selesai_at - INTERVAL ? MINUTE > ?", [$pid, $bukaMenit + $sebelum, $now, $bukaMenit, $now])->getResultArray() as $j) {
                    $buka = ClockService::plus($j['selesai_at'], "-{$bukaMenit} minutes");
                    $n += self::kirim($pid, 'akhir:' . $j['id'], (int) $j['pengguna_id'], 'Laporan akhir dibuka pukul ' . NotifikasiService::jam($buka),
                        'Siapkan: hitung paket, foto rak paket, dan cek inventaris pos.');
                }
            }
            if ($hampir > 0) {
                foreach ($db->query("SELECT j.id, j.pengguna_id, j.selesai_at $akhir AND j.selesai_at - INTERVAL ? MINUTE <= ? AND j.selesai_at + INTERVAL 60 MINUTE > ?", [$pid, $hampir, $now, $now])->getResultArray() as $j) {
                    $n += self::kirim($pid, 'akhir-telat:' . $j['id'], (int) $j['pengguna_id'], 'Laporan akhir belum dikirim',
                        'Shift selesai pukul ' . NotifikasiService::jam($j['selesai_at']) . '. Tekan KIRIM LAPORAN AKHIR, lalu absen pulang.', 'TINGGI');
                }
            }

            // 4) CEK KEHADIRAN: separuh waktu respons lewat, belum swafoto
            foreach ($db->query("SELECT t.*, u.nama_lengkap, u.no_hp FROM cek_kehadiran_target t JOIN pengguna u ON u.id=t.pengguna_id WHERE t.proyek_id=? AND t.status='MENUNGGU' AND t.batas_at > ?
                                 AND t.dikirim_at + INTERVAL (TIMESTAMPDIFF(SECOND, t.dikirim_at, t.batas_at) / 2) SECOND <= ?", [$pid, $now, $now])->getResultArray() as $t) {
                $sisa = max(1, (int) ceil(ClockService::diffSeconds($t['batas_at'], $now) / 60));
                $n += self::kirim($pid, 'cek:' . $t['id'], (int) $t['pengguna_id'], 'Cek kehadiran: sisa ' . $sisa . ' menit',
                    'Buka aplikasi dan ambil swafoto sebelum pukul ' . NotifikasiService::jam($t['batas_at']) . '.', 'TINGGI', ['cek_target' => (int) $t['id']]);
                if (! CekKehadiranService::terbuktiSampai($t) && self::catat('cek-telepon:' . $t['id'], (int) $t['pengguna_id'])) {
                    NotifikasiService::kirim($pid, NotifikasiService::adminIds($pid), 'CEK_BELUM_SAMPAI', 'Telepon ' . $t['nama_lengkap'],
                        'Notifikasi cek kehadiran belum terbukti sampai di HP-nya. Sisa ' . $sisa . ' menit.' . ($t['no_hp'] ? ' Nomor: ' . $t['no_hp'] . '.' : ''), ['url' => '/admin#cek'], 'TINGGI', 'cek-telepon:' . $t['id']);
                }
            }
        }
        $db->query('DELETE FROM pengingat_terkirim WHERE dibuat_at < ? - INTERVAL 14 DAY', [$now]);

        return $n;
    }

    /** Catat kunci sekali; true bila baru tercatat. */
    public static function catat(string $kunci, int $uid): bool
    {
        $db = db_connect();
        $db->query('INSERT IGNORE INTO pengingat_terkirim (kunci, pengguna_id, dibuat_at) VALUES (?, ?, ?)', [$kunci, $uid, ClockService::fmt()]);

        return $db->affectedRows() > 0;
    }

    /** Kirim sekali per kunci. */
    public static function kirim(int $pid, string $kunci, int $uid, string $judul, string $isi, string $prioritas = 'NORMAL', array $data = []): int
    {
        if (! self::catat($kunci, $uid)) {
            return 0;
        }
        NotifikasiService::kirim($pid, $uid, 'PENGINGAT', $judul, $isi, ['url' => '/'] + $data, $prioritas, 'ingat:' . $kunci);

        return 1;
    }
}
