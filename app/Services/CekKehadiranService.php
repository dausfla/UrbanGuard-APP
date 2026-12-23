<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use App\Support\Tx;
use CodeIgniter\HTTP\Files\UploadedFile;

/** FR-52..54, BR-23. waktu_dijadwalkan RAHASIA: tidak pernah masuk respons API satpam. */
class CekKehadiranService
{
    public static function targetAktif(int $uid): ?array
    {
        return db_connect()->query("SELECT * FROM cek_kehadiran_target WHERE pengguna_id=? AND status='MENUNGGU' AND batas_at>? ORDER BY batas_at LIMIT 1", [$uid, ClockService::fmt()])->getRowArray() ?: null;
    }

    /** Bukti notifikasi / layar cek benar-benar muncul di HP satpam. */
    public static function terbuktiSampai(array $t): bool
    {
        return ! empty($t['tampil_at']) || ! empty($t['dibuka_at']) || ! empty($t['layar_at']);
    }

    /** Jejak notifikasi satu cek, untuk narasi temuan & klarifikasi. */
    public static function jejak(array $t): string
    {
        $j = static fn (string $k): string => NotifikasiService::jam($t[$k]);
        $x = ['Dikirim ' . $j('dikirim_at')];
        foreach (['tampil_at' => 'tampil di HP', 'dibuka_at' => 'notifikasi dibuka', 'layar_at' => 'layar cek tampil'] as $k => $label) {
            if (! empty($t[$k])) {
                $x[] = $label . ' ' . $j($k);
            }
        }

        return implode(', ', $x) . '.';
    }

    /**
     * Alasan petugas TIDAK boleh dicek sekarang: masih ada cek berjalan, atau sedang patroli (sampai batas waktu patroli;
     * patroli yang dibiarkan terbuka melewati batas tidak bisa dipakai menghindari cek). null = boleh dicek.
     */
    public static function sibuk(int $uid): ?array
    {
        if ($t = self::targetAktif($uid)) {
            return ['kode' => 'CEK_BERJALAN', 'alasan' => 'cek kehadiran masih berjalan', 'sampai_at' => $t['batas_at']];
        }
        $p = db_connect()->query("SELECT batas_selesai_at FROM patroli WHERE pengguna_id=? AND status='BERJALAN' AND batas_selesai_at>? ORDER BY id DESC LIMIT 1", [$uid, ClockService::fmt()])->getRowArray();

        return $p ? ['kode' => 'PATROLI', 'alasan' => 'sedang patroli', 'sampai_at' => $p['batas_selesai_at']] : null;
    }

    /** Kesiapan tiap satpam: bisa dicek sekarang atau tidak, dan apakah notifikasi HP-nya aktif. */
    public static function kesiapan(int $pid): array
    {
        $on = array_map(static fn ($o) => (int) $o['pengguna_id'], PresenceService::bertugas($pid));
        $rows = db_connect()->query(
            "SELECT u.id AS pengguna_id, u.nama_lengkap AS nama, u.no_hp, u.notif_dikecualikan,
                    (SELECT COUNT(*) FROM push_subscription s WHERE s.pengguna_id=u.id AND s.aktif=1) AS langganan,
                    (SELECT MAX(s.terakhir_tampil_at) FROM push_subscription s WHERE s.pengguna_id=u.id) AS terakhir_tampil_at
             FROM pengguna u JOIN akses_proyek a ON a.pengguna_id=u.id AND a.proyek_id=?
             WHERE u.peran='SATPAM' AND u.aktif=1 AND u.deleted_at IS NULL ORDER BY u.nama_lengkap",
            [$pid]
        )->getResultArray();

        usort($rows, static fn ($a, $b) => in_array((int) $b['pengguna_id'], $on, true) <=> in_array((int) $a['pengguna_id'], $on, true)); // yang bertugas di atas

        return array_map(static function ($r) use ($on) {
            $uid = (int) $r['pengguna_id'];
            $bertugas = in_array($uid, $on, true);
            $s = $bertugas ? self::sibuk($uid) : null;

            return ['pengguna_id' => $uid, 'nama' => $r['nama'], 'no_hp' => $r['no_hp'], 'bertugas' => $bertugas, 'bisa_dicek' => $bertugas && ! $s, 'sibuk' => $s,
                'notif_aktif' => (int) $r['langganan'] > 0, 'dikecualikan' => (bool) $r['notif_dikecualikan'], 'terakhir_tampil_at' => $r['terakhir_tampil_at']];
        }, $rows);
    }

    /** HP melapor: layar cek kehadiran sudah tampil di aplikasi. */
    public static function layarTampil(int $targetId): array
    {
        $now = ClockService::fmt();
        db_connect()->query("UPDATE cek_kehadiran_target SET layar_at=COALESCE(layar_at, ?) WHERE id=? AND pengguna_id=? AND status='MENUNGGU' AND batas_at>?", [$now, $targetId, Ctx::uid(), $now]);

        return ['ok' => true];
    }

    /** Dipanggil saat absen masuk: bangkitkan jam acak untuk shift ini. */
    public static function jadwalkanUntukJadwal(int $jadwalId, string $kode, string $mulai, string $selesai): int
    {
        $db = db_connect();
        $j  = $db->table('jadwal')->where('id', $jadwalId)->get()->getRowArray();
        $a  = $db->table('cek_kehadiran_aturan')->where(['proyek_id' => $j['proyek_id'], 'kode_shift' => $kode, 'aktif' => 1])->get()->getRowArray();
        if (! $a || $db->table('cek_kehadiran')->where(['jadwal_id' => $jadwalId, 'pemicu' => 'ACAK'])->countAllResults()) {
            return 0;
        }
        $now   = ClockService::now()->getTimestamp();
        $awal  = max(strtotime($mulai) + (int) $a['mulai_offset_menit'] * 60, $now + 300);
        $akhir = min(strtotime($mulai) + (int) $a['selesai_offset_menit'] * 60, strtotime($selesai) - 900);
        if ($akhir <= $awal) {
            return 0;
        }
        $n     = (int) $a['maks_per_shift'];
        $jarak = (int) $a['jarak_minimal_menit'] * 60;
        $waktu = self::acak($awal, $akhir, $n, $jarak);
        foreach ($waktu as $t) {
            $db->table('cek_kehadiran')->insert([
                'proyek_id' => $j['proyek_id'], 'pemicu' => 'ACAK', 'aturan_id' => $a['id'], 'jadwal_id' => $jadwalId, 'status' => 'DIJADWALKAN',
                'waktu_dijadwalkan' => date('Y-m-d H:i:s', $t), 'batas_respons_menit' => SettingService::int('cek_kehadiran.batas_respons_menit', 10, (int) $j['proyek_id']),
            ]);
        }

        return count($waktu);
    }

    /** @return int[] n timestamp acak terurut dengan jarak minimal; mundur ke pembagian rata bila ruang sempit. */
    public static function acak(int $awal, int $akhir, int $n, int $jarakMin): array
    {
        for ($coba = 0; $coba < 60; $coba++) {
            $t = [];
            for ($i = 0; $i < $n; $i++) {
                $t[] = random_int($awal, $akhir);
            }
            sort($t);
            $ok = true;
            for ($i = 1; $i < $n; $i++) {
                if ($t[$i] - $t[$i - 1] < $jarakMin) {
                    $ok = false;
                }
            }
            if ($ok) {
                return $t;
            }
        }
        $t = [];
        $langkah = intdiv($akhir - $awal, $n + 1);
        for ($i = 1; $i <= $n; $i++) {
            $t[] = $awal + $langkah * $i + random_int(0, max(0, intdiv($langkah, 4)));
        }

        return $t;
    }

    /** Admin memicu manual untuk petugas bertugas (semua bila $userIds kosong). */
    public static function manual(?array $userIds, ?string $catatan): array
    {
        $pid = (int) Ctx::$proyekId;

        return Tx::run(function ($db) use ($userIds, $catatan, $pid) {
            $ons = PresenceService::bertugas($pid, true); // kunci yang sama dengan mulai patroli
            if ($userIds) {
                $ons = array_values(array_filter($ons, static fn ($o) => in_array((int) $o['pengguna_id'], array_map('intval', $userIds), true)));
            }
            if (! $ons) {
                throw new BusinessException('TIDAK_ADA_PETUGAS', 'Tidak ada petugas yang sedang bertugas untuk dicek.', 409);
            }
            $dilewati = [];
            $siap = [];
            foreach ($ons as $o) {
                if ($s = self::sibuk((int) $o['pengguna_id'])) {
                    $dilewati[] = ['pengguna_id' => (int) $o['pengguna_id'], 'nama' => $o['nama']] + $s;
                } else {
                    $siap[] = $o;
                }
            }
            if (! $siap) {
                throw new BusinessException('SEMUA_SIBUK', 'Cek kehadiran belum bisa dipicu: ' . implode('; ', array_map(static fn ($d) => $d['nama'] . ' ' . $d['alasan'], $dilewati)) . '.', 409, ['dilewati' => $dilewati]);
            }
            $ons = $siap;
            $now = ClockService::fmt();
            $mnt = SettingService::int('cek_kehadiran.batas_respons_menit', 10);
            $db->table('cek_kehadiran')->insert(['proyek_id' => $pid, 'pemicu' => 'MANUAL', 'dipicu_oleh' => Ctx::uid(), 'status' => 'AKTIF', 'dikirim_at' => $now, 'batas_respons_menit' => $mnt, 'catatan' => $catatan ? mb_substr($catatan, 0, 255) : null]);
            $cid = (int) $db->insertID();
            foreach ($ons as $o) {
                self::buatTarget($cid, $pid, $o, $now, $mnt);
            }
            AuditService::log('CEK_KEHADIRAN_MANUAL', 'cek_kehadiran', $cid, null, ['target' => count($ons), 'dilewati' => array_column($dilewati, 'nama')]);

            return ['id' => $cid, 'target' => count($ons), 'dilewati' => $dilewati, 'batas_at' => ClockService::plus($now, "+{$mnt} minutes")];
        });
    }

    /** Urungkan cek kehadiran MANUAL: target yang belum dijawab dihapus beserta notifikasinya (yang sudah dijawab tetap tercatat). */
    public static function batalManual(int $cekId): array
    {
        $pid = (int) Ctx::$proyekId;

        return Tx::run(function ($db) use ($cekId, $pid) {
            $c = $db->query('SELECT * FROM cek_kehadiran WHERE id=? AND proyek_id=? FOR UPDATE', [$cekId, $pid])->getRowArray()
                ?? throw new BusinessException('TIDAK_ADA', 'Cek kehadiran tidak ditemukan.', 404);
            if ($c['pemicu'] !== 'MANUAL') {
                throw new BusinessException('BUKAN_MANUAL', 'Hanya cek kehadiran manual yang bisa diurungkan.', 409);
            }
            $db->table('cek_kehadiran_target')->where(['cek_id' => $cekId, 'status' => 'MENUNGGU'])->delete();
            $n = $db->affectedRows();
            $sisa = $db->table('cek_kehadiran_target')->where('cek_id', $cekId)->countAllResults();
            $db->table('cek_kehadiran')->where('id', $cekId)->update(['status' => $sisa ? 'SELESAI' : 'DIBATALKAN']);
            $db->table('notifikasi')->where('kunci_ganti', 'cek:' . $cekId)->delete();
            AuditService::log('CEK_KEHADIRAN_DIURUNGKAN', 'cek_kehadiran', $cekId, null, ['target_dibatalkan' => $n], null, $pid);

            return ['id' => $cekId, 'dibatalkan' => $n];
        });
    }

    private static function buatTarget(int $cekId, int $pid, array $o, string $now, int $mnt): void
    {
        $db = db_connect();
        // idempoten: cek yang dipicu ulang tidak boleh membuat target ganda (uq_cekt) / notifikasi dobel
        if ($db->table('cek_kehadiran_target')->where(['cek_id' => $cekId, 'pengguna_id' => $o['pengguna_id']])->countAllResults()) {
            return;
        }
        $db->table('cek_kehadiran_target')->insert([
            'proyek_id' => $pid, 'cek_id' => $cekId, 'pengguna_id' => $o['pengguna_id'], 'jadwal_id' => $o['jadwal_id'], 'pos_id' => $o['pos_id'],
            'status' => 'MENUNGGU', 'dikirim_at' => $now, 'batas_at' => ClockService::plus($now, "+{$mnt} minutes"), 'push_antre_at' => $now,
        ]);
        $tid = (int) $db->insertID();
        self::kirimNotif($pid, (int) $o['pengguna_id'], $cekId, $tid, ClockService::plus($now, "+{$mnt} minutes"));
    }

    private static function kirimNotif(int $pid, int $uid, int $cekId, int $tid, string $batas): void
    {
        NotifikasiService::kirim($pid, $uid, 'CEK_KEHADIRAN', 'Cek kehadiran', 'Ambil swafoto di aplikasi sebelum ' . NotifikasiService::jam($batas) . '.', ['url' => '/', 'cek_target' => $tid], 'TINGGI', 'cek:' . $cekId);
    }

    /** Kirim ulang push tiap menit selama belum ada bukti sampai di HP (baris notifikasi yang sama diantrekan lagi, tidak menumpuk). */
    private static function kirimUlang(string $now): int
    {
        $db = db_connect();
        $n  = 0;
        foreach ($db->query("SELECT * FROM cek_kehadiran_target WHERE status='MENUNGGU' AND batas_at>? AND tampil_at IS NULL AND dibuka_at IS NULL AND layar_at IS NULL AND push_antre_at<=?", [$now, ClockService::plus($now, '-50 seconds')])->getResultArray() as $t) {
            $kunci = ['kunci_ganti' => 'cek:' . $t['cek_id'], 'pengguna_id' => $t['pengguna_id']];
            if ($db->table('notifikasi')->where($kunci)->countAllResults()) {
                $db->table('notifikasi')->where($kunci)->update(['push_status' => 'ANTRE']);
            } else { // satpam sempat membersihkan daftar notifikasinya
                self::kirimNotif((int) $t['proyek_id'], (int) $t['pengguna_id'], (int) $t['cek_id'], (int) $t['id'], $t['batas_at']);
            }
            $db->table('cek_kehadiran_target')->where('id', $t['id'])->update(['push_antre_at' => $now]);
            $n++;
        }

        return $n;
    }

    public static function respons(int $targetId, ?UploadedFile $foto, array $meta): array
    {
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;
        $db0 = db_connect();
        if (! empty($meta['klien_uuid']) && ($e = $db0->table('cek_kehadiran_target')->where('klien_uuid', $meta['klien_uuid'])->get()->getRowArray())) {
            return self::ringkas($e);
        }
        $t = $db0->table('cek_kehadiran_target')->where(['id' => $targetId, 'pengguna_id' => $uid])->get()->getRowArray();
        if (! $t) {
            throw new BusinessException('CEK_TIDAK_ADA', 'Cek kehadiran tidak ditemukan.', 404);
        }
        if ($t['status'] !== 'MENUNGGU') {
            throw new BusinessException('CEK_SUDAH_SELESAI', 'Cek kehadiran ini sudah selesai.', 409, ['status' => $t['status']]);
        }
        if (ClockService::fmt() > $t['batas_at']) {
            throw new BusinessException('CEK_LEWAT_BATAS', 'Batas waktu cek kehadiran sudah lewat.', 410);
        }
        $fotoId = FotoService::simpan($foto, 'CEK_KEHADIRAN', $meta);

        return Tx::run(function ($db) use ($targetId, $uid, $pid, $fotoId, $meta) {
            $t = $db->query('SELECT * FROM cek_kehadiran_target WHERE id=? AND pengguna_id=? FOR UPDATE', [$targetId, $uid])->getRowArray();
            $now = ClockService::fmt();
            if ($t['status'] !== 'MENUNGGU' || $now > $t['batas_at']) {
                throw new BusinessException('CEK_LEWAT_BATAS', 'Batas waktu cek kehadiran sudah lewat.', 410);
            }
            $sp  = $db->table('status_petugas')->where('jadwal_id', $t['jadwal_id'])->get()->getRowArray();
            $geo = GeoService::evaluasi($meta['lat'] ?? null, $meta['lng'] ?? null, $pid);
            $db->table('cek_kehadiran_target')->where('id', $targetId)->update([
                'status' => 'DIRESPONS', 'respons_at' => $now, 'lama_respons_detik' => ClockService::diffSeconds($now, $t['dikirim_at']),
                'status_petugas_saat_respons' => $sp['status'] ?? null, 'berkas_id' => $fotoId, 'lat' => $meta['lat'] ?? null, 'lng' => $meta['lng'] ?? null,
                'akurasi_m' => $meta['akurasi'] ?? null, 'jarak_m' => $geo['jarak'], 'di_luar_area' => $geo['di_luar'] ? 1 : 0,
                'tinjauan_status' => $geo['di_luar'] ? 'MENUNGGU' : 'TIDAK_PERLU', 'klien_uuid' => $meta['klien_uuid'] ?? null,
            ]);
            self::tutupBilaSelesai((int) $t['cek_id']);
            if ($geo['di_luar']) {
                NotifikasiService::kirim($pid, NotifikasiService::adminIds($pid), 'CEK_DI_LUAR_AREA', 'Cek kehadiran di luar area: ' . Ctx::$user['nama_lengkap'], $geo['jarak'] !== null ? 'Swafoto diambil ' . $geo['jarak'] . ' m dari pos.' : 'Swafoto tanpa lokasi GPS.', ['url' => '/admin#tinjauan']);
            }

            return self::ringkas($db->table('cek_kehadiran_target')->where('id', $targetId)->get()->getRowArray());
        });
    }

    private static function tutupBilaSelesai(int $cekId): void
    {
        $db = db_connect();
        if (! $db->table('cek_kehadiran_target')->where(['cek_id' => $cekId, 'status' => 'MENUNGGU'])->countAllResults()) {
            $db->table('cek_kehadiran')->where('id', $cekId)->update(['status' => 'SELESAI']);
        }
    }

    public static function ringkas(array $t): array
    {
        return ['id' => (int) $t['id'], 'status' => $t['status'], 'dikirim_at' => $t['dikirim_at'], 'batas_at' => $t['batas_at'], 'respons_at' => $t['respons_at'] ?? null,
            'lama_respons_detik' => isset($t['lama_respons_detik']) ? (int) $t['lama_respons_detik'] : null, 'di_luar_area' => (bool) ($t['di_luar_area'] ?? 0)];
    }

    /**
     * FR-55: statistik cek kehadiran per satpam pada rentang tanggal (tanggal kirim, WIB).
     * Hanya target yang sudah selesai (DIRESPONS/TERLEWAT) yang dihitung ke persentase; MENUNGGU dihitung terpisah.
     */
    public static function statistik(int $pid, string $dari, string $sampai): array
    {
        foreach ([$dari, $sampai] as $t) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) {
                throw new BusinessException('TANGGAL', 'Format tanggal YYYY-MM-DD.', 422);
            }
        }
        if ($dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        $rows = db_connect()->query(
            "SELECT u.id AS pengguna_id, u.nama_lengkap AS nama,
                    COUNT(*) AS jumlah,
                    SUM(t.status='DIRESPONS') AS direspons,
                    SUM(t.status='TERLEWAT') AS terlewat,
                    SUM(t.status='MENUNGGU') AS menunggu,
                    ROUND(AVG(CASE WHEN t.status='DIRESPONS' THEN t.lama_respons_detik END)) AS rata_detik,
                    MIN(CASE WHEN t.status='DIRESPONS' THEN t.lama_respons_detik END) AS tercepat_detik,
                    MAX(CASE WHEN t.status='DIRESPONS' THEN t.lama_respons_detik END) AS terlama_detik,
                    SUM(t.status='DIRESPONS' AND t.di_luar_area=1) AS di_luar_area,
                    SUM(t.status='DIRESPONS' AND t.status_petugas_saat_respons='PATROLI') AS saat_patroli,
                    MAX(t.dikirim_at) AS terakhir_at
             FROM cek_kehadiran_target t JOIN pengguna u ON u.id=t.pengguna_id
             WHERE t.proyek_id=? AND t.dikirim_at >= ? AND t.dikirim_at < ? + INTERVAL 1 DAY
             GROUP BY u.id, u.nama_lengkap ORDER BY u.nama_lengkap",
            [$pid, $dari . ' 00:00:00', $sampai]
        )->getResultArray();
        $tot = ['jumlah' => 0, 'direspons' => 0, 'terlewat' => 0, 'menunggu' => 0, 'di_luar_area' => 0, 'detik' => 0];
        foreach ($rows as &$r) {
            foreach (['pengguna_id', 'jumlah', 'direspons', 'terlewat', 'menunggu', 'di_luar_area', 'saat_patroli'] as $k) {
                $r[$k] = (int) $r[$k];
            }
            foreach (['rata_detik', 'tercepat_detik', 'terlama_detik'] as $k) {
                $r[$k] = $r[$k] === null ? null : (int) $r[$k];
            }
            $selesai = $r['direspons'] + $r['terlewat'];
            $r['persen_respons'] = $selesai ? round(100 * $r['direspons'] / $selesai, 1) : null;
            foreach (['jumlah', 'direspons', 'terlewat', 'menunggu', 'di_luar_area'] as $k) {
                $tot[$k] += $r[$k];
            }
            $tot['detik'] += ($r['rata_detik'] ?? 0) * $r['direspons'];
        }
        unset($r);
        $selesai = $tot['direspons'] + $tot['terlewat'];

        return ['dari' => $dari, 'sampai' => $sampai, 'satpam' => $rows, 'total' => [
            'jumlah' => $tot['jumlah'], 'direspons' => $tot['direspons'], 'terlewat' => $tot['terlewat'], 'menunggu' => $tot['menunggu'], 'di_luar_area' => $tot['di_luar_area'],
            'rata_detik' => $tot['direspons'] ? (int) round($tot['detik'] / $tot['direspons']) : null,
            'persen_respons' => $selesai ? round(100 * $tot['direspons'] / $selesai, 1) : null,
        ]];
    }

    /** Tick: picu cek acak yang jatuh tempo, tandai TERLEWAT. */
    public static function tick(): array
    {
        $db  = db_connect();
        $now = ClockService::fmt();
        $fire = 0;
        $lewat = 0;
        $tunda = 0;
        foreach ($db->query("SELECT * FROM cek_kehadiran WHERE status='DIJADWALKAN' AND waktu_dijadwalkan<=?", [$now])->getResultArray() as $c) {
            Tx::run(function ($db) use ($c, $now, &$fire, &$tunda) {
                PresenceService::bertugas((int) $c['proyek_id'], true);
                $cur = $db->query('SELECT * FROM cek_kehadiran WHERE id=? FOR UPDATE', [$c['id']])->getRowArray();
                if ($cur['status'] !== 'DIJADWALKAN') {
                    return;
                }
                $o = $db->query("SELECT sp.pengguna_id, sp.jadwal_id, sp.pos_id, j.selesai_at FROM status_petugas sp JOIN jadwal j ON j.id=sp.jadwal_id AND j.status='BERTUGAS' WHERE sp.jadwal_id=?", [$c['jadwal_id']])->getRowArray();
                if (! $o || $now >= $o['selesai_at']) {
                    $db->table('cek_kehadiran')->where('id', $c['id'])->update(['status' => 'DIBATALKAN']);

                    return;
                }
                if (self::sibuk((int) $o['pengguna_id'])) { // sedang patroli / dicek: ditunda, dicoba lagi menit berikutnya
                    $tunda++;

                    return;
                }
                $db->table('cek_kehadiran')->where('id', $c['id'])->update(['status' => 'AKTIF', 'dikirim_at' => $now]);
                // batas dibaca SAAT DIPICU dari Pengaturan (bukan snapshot saat dijadwalkan) -> perubahan Pengaturan langsung berlaku
                self::buatTarget((int) $c['id'], (int) $c['proyek_id'], $o, $now, SettingService::int('cek_kehadiran.batas_respons_menit', 10, (int) $c['proyek_id']));
                $fire++;
            });
        }
        foreach ($db->query("SELECT t.*, u.nama_lengkap FROM cek_kehadiran_target t JOIN pengguna u ON u.id=t.pengguna_id WHERE t.status='MENUNGGU' AND t.batas_at<=?", [$now])->getResultArray() as $t) {
            // Tanpa bukti notifikasi sampai: bukan temuan otomatis, Superadmin yang memutuskan lewat antrean tinjauan
            $sampai = self::terbuktiSampai($t);
            $db->query("UPDATE cek_kehadiran_target SET status='TERLEWAT', tinjauan_status=? WHERE id=? AND status='MENUNGGU'", [$sampai ? 'TIDAK_PERLU' : 'MENUNGGU', $t['id']]);
            if (! $db->affectedRows()) {
                continue; // dijawab tepat pada saat yang sama
            }
            if ($sampai) {
                PenilaianService::catat((int) $t['proyek_id'], (int) $t['pengguna_id'], 'T-20', $t['batas_at'], ['rujukan_tipe' => 'cek_kehadiran_target', 'rujukan_id' => (int) $t['id'], 'jadwal_id' => $t['jadwal_id'] ? (int) $t['jadwal_id'] : null, 'narasi' => 'Tidak merespons cek kehadiran sampai batas ' . substr($t['batas_at'], 11, 5) . '. ' . self::jejak($t), 'dedupe' => 'T-20:cek:' . $t['id']]);
            }
            self::tutupBilaSelesai((int) $t['cek_id']);
            NotifikasiService::usangkan('cek:' . $t['cek_id']);
            NotifikasiService::kirim((int) $t['proyek_id'], NotifikasiService::adminIds((int) $t['proyek_id']), 'CEK_TERLEWAT', 'Cek kehadiran tidak dijawab', $t['nama_lengkap'] . ' tidak swafoto sampai ' . NotifikasiService::jam($t['batas_at']) . '.' . ($sampai ? '' : ' Notifikasi tidak terbukti sampai di HP; putuskan di Tinjauan.'), ['url' => $sampai ? '/admin#cek' : '/admin#tinjauan'], 'TINGGI');
            $lewat++;
        }

        return ['dipicu' => $fire, 'ditunda' => $tunda, 'dikirim_ulang' => self::kirimUlang($now), 'terlewat' => $lewat];
    }
}
