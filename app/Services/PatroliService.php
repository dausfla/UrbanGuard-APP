<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use App\Support\Tx;
use CodeIgniter\HTTP\Files\UploadedFile;

/** FR-17/18, BR-09. Checklist = baris foto_patroli yang dibuat saat mulai (snapshot titik_foto). */
class PatroliService
{
    /**
     * Alur sederhana: satpam langsung MULAI PATROLI pada slot yang sudah waktunya.
     * Tidak perlu izin/persetujuan rekan; rekan yang bertugas hanya diberi tahu.
     */
    public static function mulai(int $slotId): array
    {
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;

        return Tx::run(function ($db) use ($slotId, $uid, $pid) {
            $bertugas = PresenceService::bertugas($pid, true);
            $j = PresenceService::jadwalBertugas($uid) ?? throw new BusinessException('TIDAK_BERTUGAS', 'Anda belum absen masuk.', 409);
            $jalan = $db->table('patroli')->where(['pengguna_id' => $uid, 'status' => 'BERJALAN'])->get()->getRowArray();
            if ($jalan) { // idempoten: lanjutkan patroli yang sedang berjalan
                return self::detail((int) $jalan['id']);
            }
            // Diperiksa ulang di dalam kunci: cek kehadiran yang dipicu bersamaan tidak boleh bertabrakan dengan patroli baru
            if ($cek = CekKehadiranService::targetAktif($uid)) {
                throw new BusinessException('CEK_KEHADIRAN_AKTIF', 'Cek kehadiran sedang berlangsung. Ambil swafoto sekarang.', 423, ['target_id' => (int) $cek['id'], 'batas_at' => $cek['batas_at']]);
            }
            $slot = $slotId ? $db->query('SELECT * FROM slot_laporan WHERE id=? FOR UPDATE', [$slotId])->getRowArray() : null;
            if (! $slot || (int) $slot['jadwal_id'] !== (int) $j['id'] || ! (int) $slot['patroli']) {
                throw new BusinessException('SLOT_TIDAK_VALID', 'Jadwal patroli tidak ditemukan.', 422);
            }
            $now = ClockService::fmt();
            if (! SlotGenerator::bisaDikerjakan($slot, $now)) {
                throw new BusinessException('SLOT_SELESAI', 'Patroli ini sudah selesai atau melewati batas waktu.', 409);
            }
            if ($now < $slot['jam_lapor']) {
                throw new BusinessException('BELUM_WAKTUNYA', 'Belum waktunya patroli.', 409, ['buka_at' => $slot['jam_lapor']]);
            }
            if ($db->table('patroli')->where('slot_laporan_id', $slot['id'])->where('status !=', 'DIBATALKAN')->countAllResults()) {
                throw new BusinessException('PATROLI_ADA', 'Patroli untuk jam ini sudah dikerjakan.', 409);
            }
            // Giliran patroli: satu per satu, Pos 1 duluan (kunci baris proyek agar dua satpam tidak mulai bersamaan)
            $db->query('SELECT id FROM proyek WHERE id=? FOR UPDATE', [$pid]);
            if ($g = GiliranService::cek($slot, $now)) {
                throw new BusinessException($g['kode'], $g['pesan'], 409, ['buka_at' => $g['buka_at']]);
            }
            $titik = $db->table('titik_foto')->where(['pos_id' => $j['pos_id'], 'aktif' => 1])->orderBy('urutan_rute')->get()->getResultArray();
            if (! $titik) {
                throw new BusinessException('TITIK_KOSONG', 'Titik foto patroli belum diatur untuk pos ini.', 500);
            }
            $maks = SettingService::int('patroli.maks_menit', 30);
            $db->table('patroli')->insert([
                'proyek_id' => $pid, 'slot_laporan_id' => $slot['id'], 'jadwal_id' => $j['id'], 'pengguna_id' => $uid,
                'pos_id' => $j['pos_id'], 'izin_keluar_id' => null, 'status' => 'BERJALAN', 'mulai_at' => $now,
                'batas_selesai_at' => ClockService::plus($now, "+{$maks} minutes"),
            ]);
            $pid2 = (int) $db->insertID();
            foreach ($titik as $t) {
                $db->table('foto_patroli')->insert([
                    'proyek_id' => $pid, 'patroli_id' => $pid2, 'jenis' => 'TITIK', 'titik_foto_id' => $t['id'],
                    'nama_titik' => $t['nama'], 'urutan_rute' => $t['urutan_rute'], 'unit_id' => $t['unit_id'],
                ]);
            }
            $db->query("UPDATE status_petugas SET status='PATROLI', versi=versi+1 WHERE jadwal_id=?", [$j['id']]);
            $rekan = [];
            foreach ($bertugas as $b) {
                if ((int) $b['pengguna_id'] !== $uid) {
                    $rekan[] = (int) $b['pengguna_id'];
                }
            }
            if ($rekan) {
                NotifikasiService::kirim($pid, $rekan, 'REKAN_PATROLI', Ctx::$user['nama_lengkap'] . ' sedang patroli', 'Tolong jaga pos sampai ia kembali.', ['url' => '/']);
            }

            return self::detail($pid2);
        });
    }

    public static function detail(int $patroliId, bool $admin = false): array
    {
        $db = db_connect();
        $p  = $db->table('patroli')->where('id', $patroliId)->get()->getRowArray();
        if (! $p || (! $admin && (int) $p['pengguna_id'] !== Ctx::uid())) {
            throw new BusinessException('PATROLI_TIDAK_ADA', 'Patroli tidak ditemukan.', 404);
        }
        $rows = $db->query(
            "SELECT f.id, f.jenis, f.nama_titik, f.urutan_rute, f.unit_id, u.kode AS unit_kode, f.berkas_id, f.diambil_at, f.percobaan, b.dihapus_at IS NOT NULL AS diarsipkan
             FROM foto_patroli f LEFT JOIN unit u ON u.id=f.unit_id LEFT JOIN berkas b ON b.id=f.berkas_id WHERE f.patroli_id=? ORDER BY f.jenis='TEMUAN', f.urutan_rute, f.id",
            [$patroliId]
        )->getResultArray();
        $titik = [];
        $temuan = [];
        $terisi = 0;
        foreach ($rows as $r) {
            $r['id'] = (int) $r['id'];
            $r['terfoto'] = $r['berkas_id'] !== null;
            $r['diarsipkan'] = (bool) $r['diarsipkan']; // file sudah dihapus dari server setelah diarsipkan
            if ($r['diarsipkan']) {
                $r['berkas_id'] = null;
            }
            if ($r['jenis'] === 'TITIK') {
                $terisi += $r['terfoto'] ? 1 : 0;
                $titik[] = $r;
            } else {
                $temuan[] = $r;
            }
        }
        $now = ClockService::fmt();
        $slot = $db->table('slot_laporan')->select('jam_lapor')->where('id', $p['slot_laporan_id'])->get()->getRowArray();

        return [
            'id' => (int) $p['id'], 'status' => $p['status'], 'pos_id' => (int) $p['pos_id'], 'slot_laporan_id' => (int) $p['slot_laporan_id'],
            'jam_lapor' => $slot['jam_lapor'] ?? null, 'pengingat' => self::pengingat($p, $slot['jam_lapor'] ?? null),
            'mulai_at' => $p['mulai_at'], 'batas_selesai_at' => $p['batas_selesai_at'], 'selesai_at' => $p['selesai_at'],
            'sisa_detik' => $p['status'] === 'BERJALAN' ? ClockService::diffSeconds($p['batas_selesai_at'], $now) : null,
            'kondisi' => $p['kondisi'], 'narasi' => $p['narasi'], 'durasi_detik' => $p['durasi_detik'] !== null ? (int) $p['durasi_detik'] : null,
            'titik' => $titik, 'foto_temuan' => $temuan, 'terisi' => $terisi, 'total' => count($titik),
            'siap_selesai' => $terisi === count($titik) && count($titik) > 0,
            'melebihi_batas' => (bool) $p['melebihi_batas'], 'terlalu_singkat' => (bool) $p['terlalu_singkat'],
        ];
    }

    /**
     * FR-20: pengingat yang tampil di layar patroli. Tutup gerbang: patroli Pos 1 (urutan_patroli = 1)
     * pada jam lapor yang ada di pengaturan `patroli.pengingat_tutup_gerbang` (bawaan 14:00 & 02:00).
     */
    public static function pengingat(array $p, ?string $jamLapor): array
    {
        if (! $jamLapor) {
            return [];
        }
        $pos = db_connect()->table('pos')->select('urutan_patroli')->where('id', $p['pos_id'])->get()->getRowArray();
        if ((int) ($pos['urutan_patroli'] ?? 0) !== 1) {
            return [];
        }
        $jam = SettingService::get('patroli.pengingat_tutup_gerbang', ['14:00', '02:00'], (int) $p['proyek_id']);
        $jam = is_array($jam) ? $jam : preg_split('/[\s,;]+/', (string) $jam);
        $jam = array_map(static fn ($j) => substr(str_replace('.', ':', trim((string) $j)), 0, 5), $jam);
        $hm = substr($jamLapor, 11, 5);

        return in_array($hm, $jam, true)
            ? [['kode' => 'TUTUP_GERBANG', 'judul' => 'Tutup gerbang', 'isi' => 'Patroli pukul ' . str_replace(':', '.', $hm) . ': pastikan gerbang utama ditutup sebelum berkeliling. Buka hanya untuk penghuni/tamu yang sudah dicek.']]
            : [];
    }

    /** $rowId = foto_patroli.id (checklist) atau null + $temuan=true utk foto tambahan. */
    public static function foto(int $patroliId, ?int $rowId, bool $temuan, ?UploadedFile $file, array $meta): array
    {
        $db = db_connect();
        $p  = $db->table('patroli')->where(['id' => $patroliId, 'pengguna_id' => Ctx::uid()])->get()->getRowArray();
        if (! $p) {
            throw new BusinessException('PATROLI_TIDAK_ADA', 'Patroli tidak ditemukan.', 404);
        }
        if ($p['status'] !== 'BERJALAN') {
            throw new BusinessException('PATROLI_SELESAI', 'Patroli sudah selesai.', 409);
        }
        $row = null;
        if (! $temuan) {
            $row = $db->table('foto_patroli')->where(['id' => $rowId, 'patroli_id' => $patroliId, 'jenis' => 'TITIK'])->get()->getRowArray();
            if (! $row) {
                throw new BusinessException('TITIK_TIDAK_ADA', 'Titik foto tidak ditemukan.', 404);
            }
        }
        $meta['unit'] = $row && $row['unit_id'];
        $now = TertundaService::waktu($meta, $p['mulai_at'])['waktu']; // FR-49: foto dari antrean HP memakai waktu diambil
        $berkasId = FotoService::simpan($file, $temuan ? 'PATROLI_TEMUAN' : 'PATROLI', $meta);
        if ($temuan) {
            if ($db->table('foto_patroli')->where(['patroli_id' => $patroliId, 'berkas_id' => $berkasId])->countAllResults()) {
                return self::detail($patroliId); // kiriman ulang (antrean HP / jaringan putus setelah server menerima)
            }
            $db->table('foto_patroli')->insert([
                'proyek_id' => $p['proyek_id'], 'patroli_id' => $patroliId, 'jenis' => 'TEMUAN', 'nama_titik' => 'Foto temuan',
                'berkas_id' => $berkasId, 'diambil_at' => $now, 'percobaan' => 1,
            ]);
        } else {
            $db->query('UPDATE foto_patroli SET berkas_id=?, diambil_at=?, percobaan=percobaan+1 WHERE id=?', [$berkasId, $now, $row['id']]);
        }

        return self::detail($patroliId);
    }

    public static function selesai(int $patroliId, array $in): array
    {
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;
        $db0 = db_connect();
        $kondisi = $in['kondisi'] ?? '';
        if (! in_array($kondisi, ['AMAN', 'ADA_TEMUAN'], true)) {
            throw new BusinessException('KONDISI_WAJIB', 'Pilih AMAN atau ADA TEMUAN.', 422);
        }
        $narasi = trim((string) ($in['narasi'] ?? ''));

        $hasil = Tx::run(function ($db) use ($patroliId, $uid, $pid, $kondisi, $narasi, $in) {
            PresenceService::bertugas($pid, true);
            $p = $db->query('SELECT * FROM patroli WHERE id=? AND pengguna_id=? FOR UPDATE', [$patroliId, $uid])->getRowArray();
            if (! $p) {
                throw new BusinessException('PATROLI_TIDAK_ADA', 'Patroli tidak ditemukan.', 404);
            }
            if ($p['status'] !== 'BERJALAN') {
                $l = $db->table('laporan')->where('slot_laporan_id', $p['slot_laporan_id'])->get()->getRowArray();
                if ($l) { // idempoten
                    return self::hasil($l);
                }
                throw new BusinessException('PATROLI_SELESAI', 'Patroli sudah selesai.', 409);
            }
            $belum = $db->query("SELECT nama_titik FROM foto_patroli WHERE patroli_id=? AND jenis='TITIK' AND berkas_id IS NULL ORDER BY urutan_rute", [$patroliId])->getResultArray();
            if ($belum) { // TC-04
                throw new BusinessException('TITIK_BELUM_LENGKAP', 'Masih ada ' . count($belum) . ' titik foto yang belum diambil.', 422, ['belum' => array_column($belum, 'nama_titik')]);
            }
            if ($kondisi === 'ADA_TEMUAN') { // TC-06
                if (mb_strlen($narasi) < 20) {
                    throw new BusinessException('NARASI_WAJIB', 'Narasi temuan wajib diisi (minimal 20 karakter): apa, di mana, dan tindakan yang sudah diambil.', 422);
                }
                if (! $db->table('foto_patroli')->where(['patroli_id' => $patroliId, 'jenis' => 'TEMUAN'])->countAllResults()) {
                    throw new BusinessException('FOTO_TEMUAN_WAJIB', 'Tambahkan minimal 1 foto temuan.', 422);
                }
            }
            $pos = $db->table('pos')->where('id', $p['pos_id'])->get()->getRowArray();
            $paket = isset($in['paket_belum_diambil']) && $in['paket_belum_diambil'] !== '' ? (int) $in['paket_belum_diambil'] : null;
            if ($paket === null) { // keranjang paket ada di Pos 1 & Pos 2 (6 Des 2026)
                throw new BusinessException('PAKET_WAJIB', 'Isi jumlah paket yang belum diambil (angka).', 422);
            }
            $slot = $db->query('SELECT * FROM slot_laporan WHERE id=? FOR UPDATE', [$p['slot_laporan_id']])->getRowArray();
            // FR-49: dikirim dari antrean HP -> waktu kejadian = waktu di HP (tidak sebelum foto terakhir)
            $fotoAkhir = $db->query('SELECT MAX(diambil_at) w FROM foto_patroli WHERE patroli_id=?', [$patroliId])->getRow()->w;
            $tt   = TertundaService::waktu($in, max($p['mulai_at'], (string) $fotoAkhir));
            $now  = $tt['waktu'];
            $dur  = ClockService::diffSeconds($now, $p['mulai_at']);
            $maks = SettingService::int('patroli.maks_menit', 30) * 60;
            $min  = SettingService::int('patroli.min_menit_tinjau', 10) * 60;
            $telat = ClockService::diffSeconds($now, $slot['batas_kirim_at']);
            // Celah FR-49: jam HP bisa dimundurkan. Bila menurut jam server terlambat tetapi menurut jam HP tepat waktu,
            // laporan tetap dicatat tepat waktu namun patrolinya masuk antrean tinjauan Superadmin.
            $tinjauTunda = $tt['tertunda'] && $telat <= 0 && ClockService::diffSeconds($tt['diterima'], $slot['batas_kirim_at']) > 0;
            $isi = ['perlengkapan' => is_array($in['perlengkapan'] ?? null) ? $in['perlengkapan'] : null];

            $db->table('laporan')->insert([
                'proyek_id' => $pid, 'slot_laporan_id' => $slot['id'], 'jenis' => $slot['jenis'], 'pengguna_id' => $uid, 'jadwal_id' => $p['jadwal_id'],
                'pos_id' => $p['pos_id'], 'patroli_id' => $patroliId, 'kondisi' => $kondisi, 'narasi' => $kondisi === 'ADA_TEMUAN' ? $narasi : null,
                'lampu_mati_jumlah' => isset($in['lampu_mati_jumlah']) && $in['lampu_mati_jumlah'] !== '' ? (int) $in['lampu_mati_jumlah'] : null,
                'paket_belum_diambil' => $paket, 'isi_json' => json_encode($isi),
                'status_waktu' => $telat > 0 ? 'TERLAMBAT' : 'TEPAT_WAKTU', 'menit_terlambat' => max(0, (int) floor($telat / 60)),
                'dikirim_at' => $now, 'tertunda' => $tt['tertunda'] ? 1 : 0, 'diterima_server_at' => $tt['tertunda'] ? $tt['diterima'] : null,
                'klien_uuid' => $in['klien_uuid'] ?? null,
            ]);
            $lid = (int) $db->insertID();
            if ($tt['tertunda']) { // tick sempat mencatat T-06 "tidak dikirim" padahal laporan dibuat tepat waktu di HP
                self::batalkanT06Tertunda($db, $pid, (int) $slot['id'], $now, $tt['selisih_detik']);
            }
            $db->table('slot_laporan')->where('id', $slot['id'])->update(['status' => $telat > 0 ? 'TERLAMBAT' : 'TEPAT_WAKTU', 'dikirim_at' => $now]);
            $db->table('patroli')->where('id', $patroliId)->update([
                'status' => 'SELESAI', 'selesai_at' => $now, 'durasi_detik' => $dur, 'kondisi' => $kondisi,
                'narasi' => $kondisi === 'ADA_TEMUAN' ? $narasi : null, 'melebihi_batas' => $dur > $maks ? 1 : 0,
                'terlalu_singkat' => $dur < $min ? 1 : 0, 'tinjauan_status' => $dur < $min || $tinjauTunda ? 'MENUNGGU' : 'TIDAK_PERLU',
            ]);
            $db->query("UPDATE status_petugas SET status='STANDBY', versi=versi+1 WHERE jadwal_id=? AND status='PATROLI'", [$p['jadwal_id']]);
            $izin = $p['izin_keluar_id'] ? $db->table('izin_keluar_pos')->where('id', $p['izin_keluar_id'])->get()->getRowArray() : null;
            if ($izin && $izin['status'] === 'BERLANGSUNG') { // data lama (alur izin sebelum disederhanakan)
                IzinService::lepas($izin, 'SELESAI');
            }
            if ($telat > 0) { // T-05 laporan terlambat (lewat batas kirim = jam lapor + 60 mnt)
                PenilaianService::catat($pid, $uid, 'T-05', $now, ['rujukan_tipe' => 'slot_laporan', 'rujukan_id' => (int) $slot['id'], 'jadwal_id' => (int) $p['jadwal_id'], 'narasi' => 'Laporan ' . $slot['jenis'] . ' pukul ' . substr($slot['jam_lapor'], 11, 5) . ' terlambat ' . (int) floor($telat / 60) . ' menit.', 'dedupe' => 'T-05:slot:' . $slot['id']]);
            }
            if ($dur > $maks) { // T-07 patroli lebih dari 30 menit
                PenilaianService::catat($pid, $uid, 'T-07', $now, ['rujukan_tipe' => 'patroli', 'rujukan_id' => $patroliId, 'jadwal_id' => (int) $p['jadwal_id'], 'narasi' => 'Patroli berlangsung ' . (int) round($dur / 60) . ' menit.', 'dedupe' => 'T-07:patroli:' . $patroliId]);
            }
            $nama = Ctx::$user['nama_lengkap'];
            if ($kondisi === 'ADA_TEMUAN') {
                NotifikasiService::kirim($pid, NotifikasiService::adminIds($pid), 'PATROLI_ADA_TEMUAN', 'Ada temuan saat patroli ' . NotifikasiService::pos($pos['kode']), "$nama: " . mb_substr($narasi, 0, 140), ['url' => '/admin#riwayat', 'patroli_id' => $patroliId], 'TINGGI');
            }
            if ($tinjauTunda) {
                NotifikasiService::kirim($pid, NotifikasiService::adminIds($pid), 'LAPORAN_TERTUNDA', 'Laporan tanpa sinyal perlu dicek', "$nama, patroli " . NotifikasiService::jam($slot['jam_lapor']) . ': ditulis ' . NotifikasiService::jam($now) . ' di HP, baru masuk ' . NotifikasiService::jam($tt['diterima']) . '.', ['url' => '/admin#tinjauan']);
            }
            if ($dur < $min) {
                NotifikasiService::kirim($pid, NotifikasiService::adminIds($pid), 'PATROLI_SINGKAT', 'Patroli terlalu singkat', "$nama selesai patroli " . NotifikasiService::pos($pos['kode']) . ' dalam ' . max(1, (int) round($dur / 60)) . ' menit.', ['url' => '/admin#tinjauan']);
            }
            AuditService::log('LAPORAN_TERKIRIM', 'laporan', $lid, null, ['jenis' => $slot['jenis'], 'kondisi' => $kondisi] + ($tt['tertunda'] ? ['tertunda_detik' => $tt['selisih_detik']] : []), null, $pid);

            return self::hasil($db->table('laporan')->where('id', $lid)->get()->getRowArray());
        });
        GiliranService::beritahu($pid); // yang menunggu giliran langsung diberi tahu

        return $hasil;
    }

    private static function hasil(array $l): array
    {
        return ['laporan_id' => (int) $l['id'], 'jenis' => $l['jenis'], 'status_waktu' => $l['status_waktu'], 'menit_terlambat' => (int) $l['menit_terlambat'], 'dikirim_at' => $l['dikirim_at'],
            'tertunda' => (bool) ($l['tertunda'] ?? 0), 'diterima_server_at' => $l['diterima_server_at'] ?? null];
    }

    /** T-06 dari tick dibatalkan bila laporan tertunda ternyata dibuat sebelum batas akhir (periode tertutup tidak diubah). */
    private static function batalkanT06Tertunda($db, int $pid, int $slotId, string $dibuat, int $selisih): void
    {
        foreach ($db->query("SELECT * FROM temuan WHERE proyek_id=? AND kode='T-06' AND rujukan_tipe='slot_laporan' AND rujukan_id=? AND status IN ('AKTIF','DIKURANGI')", [$pid, $slotId])->getResultArray() as $t) {
            if ($dibuat > $t['tanggal_kejadian']) {
                continue; // memang lewat batas akhir
            }
            if ($db->table('penilaian_bulanan')->where(['proyek_id' => $pid, 'pengguna_id' => $t['pengguna_id'], 'periode' => $t['periode'], 'status' => 'DITUTUP'])->countAllResults()) {
                continue; // periode sudah ditutup: tidak diubah
            }
            $db->table('temuan')->where('id', $t['id'])->update(['status' => 'DIBATALKAN', 'poin_efektif' => 0]);
            $db->table('keputusan_temuan')->insert(['proyek_id' => $pid, 'temuan_id' => $t['id'], 'tipe' => 'KEPUTUSAN', 'aksi' => 'BATALKAN', 'poin_sebelum' => $t['poin_efektif'], 'poin_sesudah' => 0,
                'alasan' => 'Otomatis: laporan dibuat di HP pukul ' . substr($dibuat, 11, 5) . ' tanpa sinyal dan baru terkirim ' . TertundaService::teksSelisih($selisih) . ' kemudian (mode sinyal lemah).', 'oleh' => Ctx::uid(), 'dibuat_at' => ClockService::fmt()]);
        }
    }
}
