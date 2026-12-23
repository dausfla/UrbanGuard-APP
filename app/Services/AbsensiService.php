<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use App\Support\Tx;
use CodeIgniter\HTTP\Files\UploadedFile;

/** FR-08..11, BR-02/03/05/13. */
class AbsensiService
{
    public static function masuk(int $jadwalId, ?UploadedFile $foto, array $meta): array
    {
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;
        $db  = db_connect();
        // Idempotensi (klik ganda / ulang kirim)
        if (! empty($meta['klien_uuid']) && ($a = $db->table('absensi')->where('klien_uuid', $meta['klien_uuid'])->get()->getRowArray())) {
            return self::ringkas($a);
        }
        $hp = PushService::statusHp($uid, isset(Ctx::$sesi['perangkat_id']) ? (int) Ctx::$sesi['perangkat_id'] : null, $pid);
        if ($hp['wajib'] && ! $hp['aktif']) {
            throw new BusinessException('NOTIFIKASI_WAJIB', 'Aktifkan notifikasi HP dulu, baru absen masuk. Bila HP bermasalah, hubungi Superadmin.', 409);
        }
        $fotoId = FotoService::simpan($foto, 'ABSEN', $meta);

        return Tx::run(function ($db) use ($jadwalId, $uid, $pid, $fotoId, $meta) {
            $j = $db->query('SELECT * FROM jadwal WHERE id=? AND pengguna_id=? FOR UPDATE', [$jadwalId, $uid])->getRowArray();
            if (! $j || $j['kode_shift'] === 'OFF') {
                throw new BusinessException('JADWAL_TIDAK_ADA', 'Jadwal tidak ditemukan.', 404);
            }
            if ($j['status'] !== 'TERJADWAL') {
                throw new BusinessException('SUDAH_ABSEN', 'Anda sudah absen masuk untuk shift ini.', 409);
            }
            $now   = ClockService::fmt();
            $buka  = SettingService::int('absen.buka_menit_sebelum', 60);
            $wajib = SettingService::int('absen.wajib_datang_menit', 0); // 0 = tepat waktu s.d. jam mulai shift (keputusan PO 3 Des 2026)
            if ($now < ClockService::plus($j['mulai_at'], "-{$buka} minutes")) {
                throw new BusinessException('BELUM_DIBUKA', 'Absen masuk belum dibuka.', 409, ['buka_at' => ClockService::plus($j['mulai_at'], "-{$buka} minutes")]);
            }
            if ($now >= $j['selesai_at']) {
                throw new BusinessException('SHIFT_LEWAT', 'Shift ini sudah berakhir.', 409);
            }
            $batasWajib = ClockService::plus($j['mulai_at'], "-{$wajib} minutes");
            $telat      = ClockService::diffSeconds($now, $batasWajib);
            $ringan     = SettingService::int('absen.terlambat_ringan_menit', 15) * 60;
            $statusW    = $telat <= 0 ? 'TEPAT_WAKTU' : ($telat <= $ringan ? 'TERLAMBAT_RINGAN' : 'TERLAMBAT');
            $geo        = GeoService::evaluasi($meta['lat'] ?? null, $meta['lng'] ?? null, $pid);

            $db->table('absensi')->insert([
                'proyek_id' => $pid, 'jadwal_id' => $jadwalId, 'pengguna_id' => $uid, 'jenis' => 'MASUK', 'waktu_server' => $now,
                'berkas_id' => $fotoId, 'lat' => $meta['lat'] ?? null, 'lng' => $meta['lng'] ?? null, 'akurasi_m' => $meta['akurasi'] ?? null,
                'jarak_m' => $geo['jarak'], 'di_luar_area' => $geo['di_luar'] ? 1 : 0, 'status_waktu' => $statusW,
                'menit_terlambat' => max(0, (int) floor($telat / 60)),
                'tinjauan_status' => $geo['di_luar'] ? 'MENUNGGU' : 'TIDAK_PERLU', 'klien_uuid' => $meta['klien_uuid'] ?? null,
            ]);
            $absenId = (int) $db->insertID();
            $db->table('jadwal')->where('id', $jadwalId)->update(['status' => 'BERTUGAS']);
            $db->table('status_petugas')->insert(['jadwal_id' => $jadwalId, 'proyek_id' => $pid, 'pengguna_id' => $uid, 'pos_id' => $j['pos_id'], 'status' => 'STANDBY']);
            SlotGenerator::untukJadwal($jadwalId);
            CekKehadiranService::jadwalkanUntukJadwal($j['id'], $j['kode_shift'], $j['mulai_at'], $j['selesai_at']);

            if ($statusW !== 'TEPAT_WAKTU') { // T-01 (≤15 mnt, dicatat 0 poin) / T-02 (> 15 mnt)
                PenilaianService::catat($pid, $uid, $statusW === 'TERLAMBAT' ? 'T-02' : 'T-01', $now, ['rujukan_tipe' => 'absensi', 'rujukan_id' => $absenId, 'jadwal_id' => $jadwalId, 'narasi' => 'Absen masuk terlambat ' . max(0, (int) floor($telat / 60)) . ' menit dari jam mulai shift.', 'dedupe' => 'T-0x:absen:' . $absenId]);
            }
            $pend = PresenceService::pendahulu($j);
            if ($pend && $pend['status'] === 'BERTUGAS') {
                NotifikasiService::kirim($pid, (int) $pend['pengguna_id'], 'PENGGANTI_TIBA', 'Pengganti sudah datang', Ctx::$user['nama_lengkap'] . ' sudah absen masuk. Kirim laporan akhir, lalu absen pulang.', ['url' => '/'], 'TINGGI', 'pengganti:' . $j['id']);
            }
            if ($geo['di_luar']) {
                $u = Ctx::$user['nama_lengkap'];
                NotifikasiService::kirim($pid, NotifikasiService::adminIds($pid), 'ABSEN_DI_LUAR_AREA', 'Absen di luar area: ' . $u, $geo['jarak'] !== null ? "Absen masuk {$geo['jarak']} m dari pos." : 'Absen masuk tanpa lokasi GPS.', ['url' => '/admin#tinjauan']);
            }

            return self::ringkas($db->table('absensi')->where('id', $absenId)->get()->getRowArray());
        });
    }

    public static function pulang(?UploadedFile $foto, array $meta): array
    {
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;
        $db  = db_connect();
        if (! empty($meta['klien_uuid']) && ($a = $db->table('absensi')->where('klien_uuid', $meta['klien_uuid'])->get()->getRowArray())) {
            return self::ringkas($a);
        }
        // Validasi dulu sebelum menyimpan foto (hindari berkas yatim saat ditolak)
        $j0 = PresenceService::jadwalBertugas($uid) ?? throw new BusinessException('TIDAK_BERTUGAS', 'Anda tidak sedang bertugas.', 409);
        [$boleh, $alasan] = SerahTerimaService::bolehPulang($j0);
        if (! $boleh) {
            throw new BusinessException('PULANG_TERKUNCI', $alasan, 409);
        }
        $fotoId = FotoService::simpan($foto, 'ABSEN', $meta);

        return Tx::run(function ($db) use ($uid, $pid, $fotoId, $meta, $j0) {
            $j = $db->query('SELECT * FROM jadwal WHERE id=? FOR UPDATE', [$j0['id']])->getRowArray();
            PresenceService::bertugas($pid, true);
            if ($j['status'] !== 'BERTUGAS') {
                throw new BusinessException('SUDAH_PULANG', 'Anda sudah absen pulang.', 409);
            }
            [$boleh, $alasan] = SerahTerimaService::bolehPulang($j);
            if (! $boleh) {
                throw new BusinessException('PULANG_TERKUNCI', $alasan, 409);
            }
            $sp = $db->table('status_petugas')->where('jadwal_id', $j['id'])->get()->getRowArray();
            if ($sp['status'] !== 'STANDBY') {
                throw new BusinessException('MASIH_DI_LUAR', 'Selesaikan patroli Anda dulu.', 409);
            }
            $now = ClockService::fmt();
            $geo = GeoService::evaluasi($meta['lat'] ?? null, $meta['lng'] ?? null, $pid);
            $db->table('absensi')->insert([
                'proyek_id' => $pid, 'jadwal_id' => $j['id'], 'pengguna_id' => $uid, 'jenis' => 'PULANG', 'waktu_server' => $now,
                'berkas_id' => $fotoId, 'lat' => $meta['lat'] ?? null, 'lng' => $meta['lng'] ?? null, 'akurasi_m' => $meta['akurasi'] ?? null,
                'jarak_m' => $geo['jarak'], 'di_luar_area' => $geo['di_luar'] ? 1 : 0,
                'tinjauan_status' => $geo['di_luar'] ? 'MENUNGGU' : 'TIDAK_PERLU', 'klien_uuid' => $meta['klien_uuid'] ?? null,
            ]);
            $id = (int) $db->insertID();
            $db->table('jadwal')->where('id', $j['id'])->update(['status' => 'SELESAI']);
            // cek acak yang belum jatuh tempo tidak relevan lagi
            $db->query("UPDATE cek_kehadiran SET status='DIBATALKAN' WHERE jadwal_id=? AND status='DIJADWALKAN'", [$j['id']]);

            return self::ringkas($db->table('absensi')->where('id', $id)->get()->getRowArray());
        });
    }

    private static function ringkas(array $a): array
    {
        return [
            'id' => (int) $a['id'], 'jenis' => $a['jenis'], 'waktu' => $a['waktu_server'], 'status_waktu' => $a['status_waktu'],
            'menit_terlambat' => (int) $a['menit_terlambat'], 'jarak_m' => $a['jarak_m'] !== null ? (int) $a['jarak_m'] : null,
            'di_luar_area' => (bool) $a['di_luar_area'],
        ];
    }
}
