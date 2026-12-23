<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use App\Support\Tx;

/**
 * Modul Riwayat (Superadmin): baca + CRUD DENGAN JEJAK.
 * - Tambah  : absen manual, laporan manual (slot terlewat), kendala — alasan opsional (kosong = "Tanpa catatan").
 * - Ubah    : koreksi kolom tertentu; nilai lama & baru disimpan di koreksi_riwayat (permanen).
 * - Hapus   : "dibatalkan" (dibatalkan_at) — hilang dari riwayat & temuan berpoin terkait dibatalkan; bisa dipulihkan.
 * Data bukti tetap dikunci trigger DB; UPDATE hanya lewat jalur ini (variabel sesi @ug_koreksi setelah jejak ditulis).
 */
class RiwayatService
{
    public const TABEL = ['absensi' => 'absensi', 'patroli' => 'patroli', 'laporan' => 'laporan', 'serah-terima' => 'serah_terima', 'kendala' => 'kendala'];

    /** Kolom yang boleh dikoreksi per jenis + aturan validasi sederhana. */
    private const KOREKSI = [
        'absensi'      => ['waktu_server' => 'waktu'],
        'patroli'      => ['kondisi' => 'kondisi', 'narasi' => 'teks'],
        'laporan'      => ['kondisi' => 'kondisi', 'narasi' => 'teks', 'paket_belum_diambil' => 'angka', 'dikirim_at' => 'waktu'],
        'serah-terima' => ['paket_masuk' => 'angka', 'paket_diambil' => 'angka', 'paket_sisa' => 'angka', 'pintu_kamar_dibukakan' => 'angka', 'jumlah_tamu' => 'angka', 'kejadian_teks' => 'teks', 'pesan_petugas_baru' => 'teks'],
        'kendala'      => ['jenis' => 'jenis_kendala', 'narasi' => 'teks_wajib'],
    ];

    private static function tabel(string $jenis): string
    {
        return self::TABEL[$jenis] ?? throw new BusinessException('JENIS', 'Jenis riwayat tidak dikenal.', 404);
    }

    /* ===================== baca ===================== */

    /** Rentang tanggal dari filter: hari | minggu | bulan | tanggal (+ ?tanggal=Y-m-d). */
    public static function rentang(array $in): array
    {
        $hari = ClockService::now()->format('Y-m-d');
        $mode = (string) ($in['rentang'] ?? (isset($in['tanggal']) ? 'tanggal' : 'hari'));
        $tgl  = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in['tanggal'] ?? '')) ? $in['tanggal'] : $hari;
        $d    = ClockService::parse($hari . ' 12:00:00');

        return match ($mode) {
            'minggu'  => [$d->modify('monday this week')->format('Y-m-d'), $d->modify('sunday this week')->format('Y-m-d'), 'Minggu ini'],
            'bulan'   => [$d->format('Y-m-01'), $d->format('Y-m-t'), 'Bulan ini'],
            'tanggal' => [$tgl, $tgl, 'Tanggal ' . $tgl],
            default   => [$hari, $hari, 'Hari ini'],
        };
    }

    public static function daftar(int $pid, string $jenis, array $in): array
    {
        self::tabel($jenis);
        [$dari, $sampai, $label] = self::rentang($in);
        $cari = trim((string) ($in['cari'] ?? ''));
        $semua = ! empty($in['batal']);
        $sql = [
            'absensi' => ['SELECT a.id,a.jadwal_id,a.jenis,a.waktu_server AS waktu,a.status_waktu,a.menit_terlambat,a.jarak_m,a.di_luar_area,a.tinjauan_status,a.berkas_id,a.manual,a.dikoreksi_at,a.dibatalkan_at,a.pengguna_id,u.nama_lengkap AS nama,p.kode AS pos
                           FROM absensi a JOIN pengguna u ON u.id=a.pengguna_id JOIN jadwal j ON j.id=a.jadwal_id JOIN pos p ON p.id=j.pos_id WHERE a.proyek_id=?', 'a.waktu_server', 'a.dibatalkan_at', 'u.nama_lengkap'],
            'patroli' => ['SELECT pa.id,pa.status,pa.mulai_at AS waktu,pa.selesai_at,pa.durasi_detik,(SELECT l2.tertunda FROM laporan l2 WHERE l2.patroli_id=pa.id LIMIT 1) AS tertunda,(SELECT TIMESTAMPDIFF(SECOND,l2.dikirim_at,l2.diterima_server_at) FROM laporan l2 WHERE l2.patroli_id=pa.id LIMIT 1) AS tertunda_detik,(SELECT COUNT(*) FROM foto_patroli f2 JOIN berkas b2 ON b2.id=f2.berkas_id WHERE f2.patroli_id=pa.id AND b2.tertunda=1) AS foto_tertunda,pa.kondisi,pa.narasi,pa.melebihi_batas,pa.terlalu_singkat,pa.manual,pa.dikoreksi_at,pa.dibatalkan_at,pa.pengguna_id,u.nama_lengkap AS nama,p.kode AS pos,s.jenis AS slot
                           FROM patroli pa JOIN pengguna u ON u.id=pa.pengguna_id JOIN pos p ON p.id=pa.pos_id JOIN slot_laporan s ON s.id=pa.slot_laporan_id WHERE pa.proyek_id=?', 'pa.mulai_at', 'pa.dibatalkan_at', 'u.nama_lengkap'],
            'laporan' => ['SELECT l.id,l.jenis,l.kondisi,l.status_waktu,l.menit_terlambat,l.dikirim_at AS waktu,l.tertunda,TIMESTAMPDIFF(SECOND,l.dikirim_at,l.diterima_server_at) AS tertunda_detik,l.narasi,l.paket_belum_diambil,l.manual,l.dikoreksi_at,l.dibatalkan_at,l.pengguna_id,u.nama_lengkap AS nama,p.kode AS pos,(SELECT COUNT(*) FROM catatan_tambahan c WHERE c.laporan_id=l.id) AS catatan
                           FROM laporan l JOIN pengguna u ON u.id=l.pengguna_id JOIN pos p ON p.id=l.pos_id WHERE l.proyek_id=?', 'l.dikirim_at', 'l.dibatalkan_at', 'u.nama_lengkap'],
            'serah-terima' => ['SELECT st.id,st.status,st.perlengkapan_json,st.dikirim_at AS waktu,st.dikonfirmasi_at,st.catatan_penerima,st.paket_masuk,st.paket_diambil,st.paket_sisa,st.pintu_kamar_dibukakan,st.jumlah_tamu,st.kejadian_teks,st.pesan_petugas_baru,st.foto_rak_berkas_id,st.manual,st.dikoreksi_at,st.dibatalkan_at,jl.pengguna_id,ul.nama_lengkap AS nama,ub.nama_lengkap AS ke,p.kode AS pos
                           FROM serah_terima st JOIN jadwal jl ON jl.id=st.jadwal_lama_id JOIN pengguna ul ON ul.id=jl.pengguna_id LEFT JOIN jadwal jb ON jb.id=st.jadwal_baru_id LEFT JOIN pengguna ub ON ub.id=jb.pengguna_id JOIN pos p ON p.id=st.pos_id WHERE st.proyek_id=?', 'st.dikirim_at', 'st.dibatalkan_at', "CONCAT(ul.nama_lengkap,' ',IFNULL(ub.nama_lengkap,''))"],
            'kendala' => ['SELECT k.id,k.jenis,k.narasi,k.dibuat_at AS waktu,k.tertunda,TIMESTAMPDIFF(SECOND,k.dibuat_at,k.diterima_server_at) AS tertunda_detik,k.manual,k.dikoreksi_at,k.dibatalkan_at,k.pengguna_id,u.nama_lengkap AS nama
                           FROM kendala k JOIN pengguna u ON u.id=k.pengguna_id WHERE k.proyek_id=?', 'k.dibuat_at', 'k.dibatalkan_at', 'u.nama_lengkap'],
        ][$jenis];
        [$q, $kolWaktu, $kolBatal, $kolNama] = $sql;
        $arg = [$pid];
        $q .= " AND {$kolWaktu} >= ? AND {$kolWaktu} < ? + INTERVAL 1 DAY";
        array_push($arg, $dari . ' 00:00:00', $sampai);
        if ($cari !== '') {
            $q .= " AND {$kolNama} LIKE ?";
            $arg[] = '%' . addcslashes($cari, '%_\\') . '%';
        }
        if (! $semua) {
            $q .= " AND {$kolBatal} IS NULL";
        }
        $q .= " ORDER BY {$kolWaktu} DESC LIMIT 500";
        $rows = db_connect()->query($q, $arg)->getResultArray();
        if ($jenis === 'serah-terima') { // ringkasan cek inventaris pos
            foreach ($rows as &$r) {
                $snap = json_decode($r['perlengkapan_json'] ?? 'null', true);
                $mas  = is_array($snap) ? InventarisService::masalah($snap) : [];
                $r['inventaris'] = ! is_array($snap) || ! $snap ? null : ($mas ? count($mas) . ' tidak sesuai: ' . InventarisService::teks($mas) : 'Lengkap');
                unset($r['perlengkapan_json']);
            }
            unset($r);
        }

        return ['dari' => $dari, 'sampai' => $sampai, 'label' => $label, 'jumlah' => count($rows), 'data' => $rows, 'boleh_tambah' => in_array($jenis, ['absensi', 'laporan', 'kendala'], true)];
    }

    /** Pilihan untuk form Tambah: jadwal & slot laporan yang belum terkirim milik satpam pada tanggal itu. */
    public static function opsi(int $pid, int $uid, string $tanggal): array
    {
        $db = db_connect();
        $jadwal = $db->query("SELECT j.id, j.kode_shift, j.status, j.mulai_at, j.selesai_at, p.kode AS pos,
                                  (SELECT COUNT(*) FROM absensi a WHERE a.jadwal_id=j.id AND a.jenis='MASUK' AND a.dibatalkan_at IS NULL) AS ada_masuk,
                                  (SELECT COUNT(*) FROM absensi a WHERE a.jadwal_id=j.id AND a.jenis='PULANG' AND a.dibatalkan_at IS NULL) AS ada_pulang
                              FROM jadwal j LEFT JOIN pos p ON p.id=j.pos_id
                              WHERE j.proyek_id=? AND j.pengguna_id=? AND j.kode_shift<>'OFF' AND j.status<>'DIBATALKAN' AND j.tanggal BETWEEN ? - INTERVAL 1 DAY AND ? ORDER BY j.mulai_at", [$pid, $uid, $tanggal, $tanggal])->getResultArray();
        $slot = $db->query("SELECT s.id, s.jenis, s.jam_lapor, s.batas_kirim_at, s.status, j.kode_shift FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id
                            WHERE s.proyek_id=? AND s.pengguna_id=? AND DATE(s.jam_lapor) BETWEEN ? - INTERVAL 1 DAY AND ? + INTERVAL 1 DAY
                              AND NOT EXISTS (SELECT 1 FROM laporan l WHERE l.slot_laporan_id=s.id AND l.dibatalkan_at IS NULL) ORDER BY s.jam_lapor", [$pid, $uid, $tanggal, $tanggal])->getResultArray();

        return ['jadwal' => $jadwal, 'slot' => $slot];
    }

    public static function jejak(int $pid, string $jenis, int $id): array
    {
        $rows = db_connect()->query(
            'SELECT k.aksi, k.sebelum_json, k.sesudah_json, k.alasan, k.dibuat_at, u.nama_lengkap AS oleh FROM koreksi_riwayat k JOIN pengguna u ON u.id=k.oleh
             WHERE k.proyek_id=? AND k.entitas=? AND k.entitas_id=? ORDER BY k.id',
            [$pid, self::tabel($jenis), $id]
        )->getResultArray();

        return array_map(static fn ($r) => ['aksi' => $r['aksi'], 'sebelum' => json_decode($r['sebelum_json'] ?? 'null', true), 'sesudah' => json_decode($r['sesudah_json'] ?? 'null', true), 'alasan' => $r['alasan'], 'oleh' => $r['oleh'], 'waktu' => $r['dibuat_at']], $rows);
    }

    /* ===================== tulis ===================== */

    private static function alasan(array $in): string
    {
        return \App\Support\Catatan::atau($in['alasan'] ?? ''); // opsional
    }

    private static function waktu(?string $v, string $label = 'Waktu'): string
    {
        $v = trim((string) $v);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $v)) {
            throw new BusinessException('WAKTU', "{$label} wajib diisi (tanggal & jam).", 422);
        }
        $v = str_replace('T', ' ', substr($v, 0, 16)) . ':00';
        if ($v > ClockService::fmt()) {
            throw new BusinessException('WAKTU', "{$label} tidak boleh di masa depan.", 422);
        }

        return $v;
    }

    /** Tulis jejak dulu, lalu buka gerbang trigger untuk koneksi ini. */
    private static function jejakDanBuka($db, int $pid, string $tabel, int $id, string $aksi, ?array $sebelum, ?array $sesudah, string $alasan): int
    {
        $db->table('koreksi_riwayat')->insert(['proyek_id' => $pid, 'entitas' => $tabel, 'entitas_id' => $id, 'aksi' => $aksi,
            'sebelum_json' => $sebelum === null ? null : json_encode($sebelum, JSON_UNESCAPED_UNICODE), 'sesudah_json' => $sesudah === null ? null : json_encode($sesudah, JSON_UNESCAPED_UNICODE),
            'alasan' => $alasan, 'oleh' => Ctx::uid(), 'dibuat_at' => ClockService::fmt()]);
        $kid = (int) $db->insertID();
        $db->query('SET @ug_koreksi = ?', [$kid]);
        AuditService::log('RIWAYAT_' . $aksi, $tabel, $id, $sebelum, $sesudah, $alasan, $pid);

        return $kid;
    }

    private static function tutupGerbang($db): void
    {
        $db->query('SET @ug_koreksi = NULL');
    }

    private static function jalan(callable $fn): mixed
    {
        $db = db_connect();
        try {
            return Tx::run($fn);
        } finally {
            self::tutupGerbang($db);
        }
    }

    /** Ubah (koreksi). */
    public static function ubah(int $pid, string $jenis, int $id, array $in): array
    {
        $tabel = self::tabel($jenis);
        $alasan = self::alasan($in);
        $izin = self::KOREKSI[$jenis];

        return self::jalan(function ($db) use ($pid, $jenis, $tabel, $id, $in, $alasan, $izin) {
            $r = $db->query("SELECT * FROM {$tabel} WHERE id=? AND proyek_id=? FOR UPDATE", [$id, $pid])->getRowArray() ?? throw new BusinessException('TIDAK_ADA', 'Data tidak ditemukan.', 404);
            if ($r['dibatalkan_at']) {
                throw new BusinessException('DIBATALKAN', 'Data ini dibatalkan. Pulihkan dulu bila ingin mengubah.', 409);
            }
            $baru = [];
            foreach ($izin as $kol => $tipe) {
                if (! array_key_exists($kol, $in)) {
                    continue;
                }
                $v = $in[$kol];
                $v = match ($tipe) {
                    'waktu' => self::waktu($v),
                    'kondisi' => in_array($v, ['AMAN', 'ADA_TEMUAN'], true) ? $v : throw new BusinessException('KONDISI', 'Kondisi: AMAN atau ADA_TEMUAN.', 422),
                    'angka' => $v === '' || $v === null ? null : (is_numeric($v) && (int) $v >= 0 && (int) $v <= 9999 ? (int) $v : throw new BusinessException('ANGKA', 'Isi angka 0–9999.', 422)),
                    'teks' => ($t = trim((string) $v)) === '' ? null : mb_substr($t, 0, 2000),
                    'teks_wajib' => mb_strlen($t = trim((string) $v)) >= 5 ? mb_substr($t, 0, 2000) : throw new BusinessException('NARASI', 'Uraian minimal 5 karakter.', 422),
                    'jenis_kendala' => in_array($v, ['HP_MATI', 'SINYAL', 'MENANGANI_KEJADIAN', 'SAKIT', 'LAINNYA'], true) ? $v : throw new BusinessException('JENIS_KENDALA', 'Jenis kendala tidak valid.', 422),
                };
                if ((string) ($r[$kol] ?? '') !== (string) ($v ?? '')) {
                    $baru[$kol] = $v;
                }
            }
            if (! $baru) {
                throw new BusinessException('KOSONG', 'Tidak ada perubahan.', 422);
            }
            // turunan: hitung ulang status waktu
            if ($jenis === 'absensi' && isset($baru['waktu_server']) && $r['jenis'] === 'MASUK') {
                $baru += self::statusMasuk((int) $r['jadwal_id'], $baru['waktu_server']);
            }
            if ($jenis === 'laporan' && isset($baru['dikirim_at'])) {
                $slot = $db->table('slot_laporan')->where('id', $r['slot_laporan_id'])->get()->getRowArray();
                $telat = ClockService::diffSeconds($baru['dikirim_at'], $slot['batas_kirim_at']);
                $baru += ['status_waktu' => $telat > 0 ? 'TERLAMBAT' : 'TEPAT_WAKTU', 'menit_terlambat' => max(0, (int) floor($telat / 60))];
            }
            $sebelum = array_intersect_key($r, $baru);
            $kid = self::jejakDanBuka($db, $pid, $tabel, $id, 'UBAH', $sebelum, $baru, $alasan);
            $db->table($tabel)->where('id', $id)->update($baru + ['dikoreksi_at' => ClockService::fmt()]);
            if ($jenis === 'patroli' && (isset($baru['kondisi']) || array_key_exists('narasi', $baru))) { // laporan patroli ikut disamakan
                $db->table('laporan')->where('patroli_id', $id)->update(array_intersect_key($baru, ['kondisi' => 1, 'narasi' => 1]) + ['dikoreksi_at' => ClockService::fmt()]);
            }
            if ($jenis === 'laporan' && isset($baru['status_waktu'])) {
                $db->table('slot_laporan')->where('id', $r['slot_laporan_id'])->update(['status' => $baru['status_waktu'], 'dikirim_at' => $baru['dikirim_at']]);
                self::sesuaikanTemuan($db, $pid, $kid, 'slot_laporan', (int) $r['slot_laporan_id'], ['T-05'], $alasan,
                    $baru['status_waktu'] === 'TERLAMBAT' ? ['T-05', $baru['dikirim_at'], (int) $r['pengguna_id'], (int) $r['jadwal_id'], 'Laporan ' . $r['jenis'] . ' terlambat ' . $baru['menit_terlambat'] . ' menit (dikoreksi).'] : null);
            }
            if ($jenis === 'absensi' && isset($baru['status_waktu'])) {
                $kode = $baru['status_waktu'] === 'TERLAMBAT' ? 'T-02' : ($baru['status_waktu'] === 'TERLAMBAT_RINGAN' ? 'T-01' : null);
                self::sesuaikanTemuan($db, $pid, $kid, 'absensi', $id, ['T-01', 'T-02'], $alasan,
                    $kode ? [$kode, $baru['waktu_server'], (int) $r['pengguna_id'], (int) $r['jadwal_id'], 'Absen masuk terlambat ' . $baru['menit_terlambat'] . ' menit (dikoreksi).'] : null);
            }

            return self::satu($pid, $jenis, $id);
        });
    }

    /** Batalkan ("hapus") atau pulihkan. */
    public static function batal(int $pid, string $jenis, int $id, array $in, bool $pulih = false): array
    {
        $tabel = self::tabel($jenis);
        $alasan = self::alasan($in);

        return self::jalan(function ($db) use ($pid, $jenis, $tabel, $id, $alasan, $pulih) {
            $r = $db->query("SELECT * FROM {$tabel} WHERE id=? AND proyek_id=? FOR UPDATE", [$id, $pid])->getRowArray() ?? throw new BusinessException('TIDAK_ADA', 'Data tidak ditemukan.', 404);
            if (! $pulih && $r['dibatalkan_at']) {
                throw new BusinessException('SUDAH_DIBATALKAN', 'Data ini sudah dibatalkan.', 409);
            }
            if ($pulih && ! $r['dibatalkan_at']) {
                throw new BusinessException('TIDAK_DIBATALKAN', 'Data ini tidak dalam status dibatalkan.', 409);
            }
            if ($jenis === 'patroli' && $r['status'] === 'BERJALAN') {
                throw new BusinessException('BERJALAN', 'Patroli masih berjalan.', 409);
            }
            $kid = self::jejakDanBuka($db, $pid, $tabel, $id, $pulih ? 'PULIH' : 'BATAL', ['dibatalkan_at' => $r['dibatalkan_at']], ['dibatalkan_at' => $pulih ? null : ClockService::fmt()], $alasan);
            $db->table($tabel)->where('id', $id)->update(['dibatalkan_at' => $pulih ? null : ClockService::fmt()]);
            foreach (self::rujukan($jenis, $r) as [$tipe, $rid]) {
                $pulih ? self::pulihkanTemuan($db, $pid, $kid, $tipe, $rid) : self::sesuaikanTemuan($db, $pid, $kid, $tipe, $rid, null, 'Data riwayat dibatalkan: ' . $alasan, null);
            }

            return self::satu($pid, $jenis, $id, true);
        });
    }

    /** Tambah manual: absensi | laporan | kendala. */
    public static function tambah(int $pid, string $jenis, array $in): array
    {
        self::tabel($jenis);
        $alasan = self::alasan($in);
        $uid = (int) ($in['pengguna_id'] ?? 0);
        $db0 = db_connect();
        $u = $db0->query("SELECT p.id FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.id=? AND p.peran='SATPAM' AND p.deleted_at IS NULL", [$pid, $uid])->getRowArray();
        if (! $u) {
            throw new BusinessException('SATPAM', 'Pilih satpam.', 422);
        }

        return self::jalan(function ($db) use ($pid, $jenis, $in, $alasan, $uid) {
            $now = ClockService::fmt();
            if ($jenis === 'kendala') {
                $jk = (string) ($in['jenis'] ?? '');
                $nar = trim((string) ($in['narasi'] ?? ''));
                if (! in_array($jk, ['HP_MATI', 'SINYAL', 'MENANGANI_KEJADIAN', 'SAKIT', 'LAINNYA'], true)) {
                    throw new BusinessException('JENIS_KENDALA', 'Pilih jenis kendala.', 422);
                }
                if (mb_strlen($nar) < 5) {
                    throw new BusinessException('NARASI', 'Uraian kendala minimal 5 karakter.', 422);
                }
                $w = self::waktu($in['waktu'] ?? null);
                $db->table('kendala')->insert(['proyek_id' => $pid, 'pengguna_id' => $uid, 'jenis' => $jk, 'narasi' => $nar, 'dibuat_at' => $w, 'manual' => 1]);
                $id = (int) $db->insertID();
                self::jejakDanBuka($db, $pid, 'kendala', $id, 'TAMBAH', null, ['pengguna_id' => $uid, 'jenis' => $jk, 'waktu' => $w], $alasan);

                return self::satu($pid, 'kendala', $id);
            }
            if ($jenis === 'laporan') {
                $slot = $db->query('SELECT * FROM slot_laporan WHERE id=? AND proyek_id=? AND pengguna_id=? FOR UPDATE', [(int) ($in['slot_id'] ?? 0), $pid, $uid])->getRowArray() ?? throw new BusinessException('SLOT', 'Pilih slot laporan milik satpam ini.', 422);
                if ($db->table('laporan')->where(['slot_laporan_id' => $slot['id'], 'dibatalkan_at' => null])->countAllResults()) {
                    throw new BusinessException('SUDAH_ADA', 'Slot ini sudah punya laporan.', 409);
                }
                if ($db->table('laporan')->where('slot_laporan_id', $slot['id'])->countAllResults()) {
                    throw new BusinessException('ADA_DIBATALKAN', 'Slot ini punya laporan yang dibatalkan — pulihkan laporan itu saja.', 409);
                }
                $kond = (string) ($in['kondisi'] ?? 'AMAN');
                if (! in_array($kond, ['AMAN', 'ADA_TEMUAN'], true)) {
                    throw new BusinessException('KONDISI', 'Kondisi: AMAN atau ADA_TEMUAN.', 422);
                }
                $w = self::waktu($in['waktu'] ?? null, 'Waktu laporan');
                if ($w < substr($slot['jam_lapor'], 0, 16) . ':00') {
                    throw new BusinessException('WAKTU', 'Waktu laporan tidak boleh sebelum jam lapor (' . substr($slot['jam_lapor'], 11, 5) . ').', 422);
                }
                $j = $db->table('jadwal')->where('id', $slot['jadwal_id'])->get()->getRowArray();
                $telat = ClockService::diffSeconds($w, $slot['batas_kirim_at']);
                $st = $telat > 0 ? 'TERLAMBAT' : 'TEPAT_WAKTU';
                $db->table('laporan')->insert([
                    'proyek_id' => $pid, 'slot_laporan_id' => $slot['id'], 'jenis' => $slot['jenis'], 'pengguna_id' => $uid, 'jadwal_id' => $slot['jadwal_id'], 'pos_id' => $j['pos_id'],
                    'kondisi' => $slot['jenis'] === 'AKHIR' ? null : $kond, 'narasi' => trim((string) ($in['narasi'] ?? '')) ?: null,
                    'paket_belum_diambil' => isset($in['paket_belum_diambil']) && $in['paket_belum_diambil'] !== '' ? max(0, (int) $in['paket_belum_diambil']) : null,
                    'status_waktu' => $st, 'menit_terlambat' => max(0, (int) floor($telat / 60)), 'dikirim_at' => $w, 'manual' => 1,
                ]);
                $id = (int) $db->insertID();
                $db->table('slot_laporan')->where('id', $slot['id'])->update(['status' => $st, 'dikirim_at' => $w]);
                $kid = self::jejakDanBuka($db, $pid, 'laporan', $id, 'TAMBAH', null, ['slot_id' => (int) $slot['id'], 'jenis' => $slot['jenis'], 'waktu' => $w, 'kondisi' => $kond], $alasan);
                self::sesuaikanTemuan($db, $pid, $kid, 'slot_laporan', (int) $slot['id'], ['T-06', 'T-05'], 'Laporan dicatat manual: ' . $alasan,
                    $st === 'TERLAMBAT' ? ['T-05', $w, $uid, (int) $slot['jadwal_id'], 'Laporan ' . $slot['jenis'] . ' (manual) terlambat ' . max(0, (int) floor($telat / 60)) . ' menit.'] : null);

                return self::satu($pid, 'laporan', $id);
            }
            // absensi manual
            $jk = (string) ($in['jenis'] ?? '');
            if (! in_array($jk, ['MASUK', 'PULANG'], true)) {
                throw new BusinessException('JENIS_ABSEN', 'Pilih absen MASUK atau PULANG.', 422);
            }
            $j = $db->query('SELECT * FROM jadwal WHERE id=? AND proyek_id=? AND pengguna_id=? FOR UPDATE', [(int) ($in['jadwal_id'] ?? 0), $pid, $uid])->getRowArray() ?? throw new BusinessException('JADWAL', 'Pilih jadwal shift satpam ini.', 422);
            if ($j['kode_shift'] === 'OFF' || $j['status'] === 'DIBATALKAN') {
                throw new BusinessException('JADWAL', 'Jadwal ini libur / dibatalkan.', 422);
            }
            $w = self::waktu($in['waktu'] ?? null, 'Waktu absen');
            if ($db->table('absensi')->where(['jadwal_id' => $j['id'], 'jenis' => $jk, 'dibatalkan_at' => null])->countAllResults()) {
                throw new BusinessException('SUDAH_ADA', "Absen {$jk} untuk shift ini sudah ada — gunakan Ubah.", 409);
            }
            $row = ['proyek_id' => $pid, 'jadwal_id' => $j['id'], 'pengguna_id' => $uid, 'jenis' => $jk, 'waktu_server' => $w, 'berkas_id' => null, 'manual' => 1, 'tinjauan_status' => 'TIDAK_PERLU'];
            if ($jk === 'MASUK') {
                if ($w < ClockService::plus($j['mulai_at'], '-' . SettingService::int('absen.buka_menit_sebelum', 60, $pid) . ' minutes') || $w >= $j['selesai_at']) {
                    throw new BusinessException('WAKTU', 'Waktu absen masuk harus dalam rentang shift (' . substr($j['mulai_at'], 0, 16) . ' – ' . substr($j['selesai_at'], 11, 5) . ').', 422);
                }
                $row += self::statusMasuk((int) $j['id'], $w);
            } elseif (! $db->table('absensi')->where(['jadwal_id' => $j['id'], 'jenis' => 'MASUK', 'dibatalkan_at' => null])->countAllResults()) {
                throw new BusinessException('BELUM_MASUK', 'Catat absen MASUK dulu untuk shift ini.', 409);
            }
            $db->table('absensi')->insert($row);
            $id = (int) $db->insertID();
            $kid = self::jejakDanBuka($db, $pid, 'absensi', $id, 'TAMBAH', null, ['jadwal_id' => (int) $j['id'], 'jenis' => $jk, 'waktu' => $w], $alasan);
            if ($jk === 'MASUK') {
                $selesai = ClockService::fmt() >= $j['selesai_at'];
                $db->table('jadwal')->where('id', $j['id'])->update(['status' => $selesai ? 'SELESAI' : 'BERTUGAS']);
                if (! $selesai && ! $db->table('status_petugas')->where('jadwal_id', $j['id'])->countAllResults()) {
                    $db->table('status_petugas')->insert(['jadwal_id' => $j['id'], 'proyek_id' => $pid, 'pengguna_id' => $uid, 'pos_id' => $j['pos_id'], 'status' => 'STANDBY']);
                }
                SlotGenerator::untukJadwal((int) $j['id']);
                self::sesuaikanTemuan($db, $pid, $kid, 'jadwal', (int) $j['id'], ['T-03'], 'Absen masuk dicatat manual: ' . $alasan, null); // bukan mangkir
                $kode = $row['status_waktu'] === 'TERLAMBAT' ? 'T-02' : ($row['status_waktu'] === 'TERLAMBAT_RINGAN' ? 'T-01' : null);
                if ($kode) {
                    self::sesuaikanTemuan($db, $pid, $kid, 'absensi', $id, [], $alasan, [$kode, $w, $uid, (int) $j['id'], 'Absen masuk (manual) terlambat ' . $row['menit_terlambat'] . ' menit.']);
                }
            } else {
                $db->table('jadwal')->where('id', $j['id'])->update(['status' => 'SELESAI']);
                $db->query("UPDATE cek_kehadiran SET status='DIBATALKAN' WHERE jadwal_id=? AND status='DIJADWALKAN'", [$j['id']]);
            }

            return self::satu($pid, 'absensi', $id);
        });
    }

    /* ===================== pembantu ===================== */

    private static function statusMasuk(int $jadwalId, string $w): array
    {
        $j = db_connect()->table('jadwal')->where('id', $jadwalId)->get()->getRowArray();
        $batas = ClockService::plus($j['mulai_at'], '-' . SettingService::int('absen.wajib_datang_menit', 0) . ' minutes');
        $telat = ClockService::diffSeconds($w, $batas);
        $ringan = SettingService::int('absen.terlambat_ringan_menit', 15) * 60;

        return ['status_waktu' => $telat <= 0 ? 'TEPAT_WAKTU' : ($telat <= $ringan ? 'TERLAMBAT_RINGAN' : 'TERLAMBAT'), 'menit_terlambat' => max(0, (int) floor($telat / 60))];
    }

    /** Rujukan temuan yang bergantung pada sebuah baris riwayat. */
    private static function rujukan(string $jenis, array $r): array
    {
        return match ($jenis) {
            'absensi' => [['absensi', (int) $r['id']]],
            'patroli' => [['patroli', (int) $r['id']]],
            'laporan' => [['slot_laporan', (int) $r['slot_laporan_id']]],
            'serah-terima' => [['serah_terima', (int) $r['id']]],
            default => [],
        };
    }

    /**
     * Batalkan temuan aktif yang merujuk (tipe,id) [opsional: hanya kode tertentu], lalu opsional catat temuan baru.
     * Periode yang sudah ditutup tidak diubah (dilewati).
     */
    private static function sesuaikanTemuan($db, int $pid, int $kid, string $tipe, int $rid, ?array $kode, string $alasan, ?array $baru): void
    {
        $q = $db->table('temuan')->where(['proyek_id' => $pid, 'rujukan_tipe' => $tipe, 'rujukan_id' => $rid])->whereIn('status', ['AKTIF', 'DIKURANGI']);
        if ($kode !== null && $kode !== []) {
            $q->whereIn('kode', $kode);
        }
        foreach (($kode === [] ? [] : $q->get()->getResultArray()) as $t) {
            if ($db->table('penilaian_bulanan')->where(['proyek_id' => $pid, 'pengguna_id' => $t['pengguna_id'], 'periode' => $t['periode'], 'status' => 'DITUTUP'])->countAllResults()) {
                continue;
            }
            $db->table('temuan')->where('id', $t['id'])->update(['status' => 'DIBATALKAN', 'poin_efektif' => 0]);
            $db->table('keputusan_temuan')->insert(['proyek_id' => $pid, 'temuan_id' => $t['id'], 'tipe' => 'KEPUTUSAN', 'aksi' => 'BATALKAN', 'poin_sebelum' => $t['poin_efektif'], 'poin_sesudah' => 0,
                'alasan' => mb_substr('Koreksi riwayat #' . $kid . ': ' . $alasan, 0, 1000), 'oleh' => Ctx::uid(), 'dibuat_at' => ClockService::fmt()]);
        }
        if ($baru) {
            [$k, $w, $uid, $jid, $nar] = $baru;
            PenilaianService::catat($pid, $uid, $k, $w, ['rujukan_tipe' => $tipe, 'rujukan_id' => $rid, 'jadwal_id' => $jid, 'narasi' => $nar, 'dedupe' => "koreksi:{$kid}:{$k}:{$tipe}:{$rid}"]);
        }
    }

    /** Saat dipulihkan: temuan yang dibatalkan karena pembatalan data ini dibuat ulang (salinan, poin semula). */
    private static function pulihkanTemuan($db, int $pid, int $kid, string $tipe, int $rid): void
    {
        $rows = $db->query("SELECT t.*, k.poin_sebelum FROM temuan t JOIN keputusan_temuan k ON k.temuan_id=t.id AND k.alasan LIKE 'Koreksi riwayat #%: Data riwayat dibatalkan:%'
                            WHERE t.proyek_id=? AND t.rujukan_tipe=? AND t.rujukan_id=? AND t.status='DIBATALKAN'", [$pid, $tipe, $rid])->getResultArray();
        foreach ($rows as $t) {
            if ($db->table('penilaian_bulanan')->where(['proyek_id' => $pid, 'pengguna_id' => $t['pengguna_id'], 'periode' => $t['periode'], 'status' => 'DITUTUP'])->countAllResults()) {
                continue;
            }
            $kunci = "pulih:{$kid}:{$t['id']}";
            if ($db->table('temuan')->where('dedupe_key', $kunci)->countAllResults()) {
                continue;
            }
            $salin = array_diff_key($t, ['id' => 1, 'poin_sebelum' => 1]);
            $db->table('temuan')->insert(array_merge($salin, ['status' => 'AKTIF', 'poin_efektif' => $t['poin_sebelum'], 'dedupe_key' => $kunci, 'dibuat_oleh' => Ctx::uid(), 'dibuat_at' => ClockService::fmt(),
                'narasi' => trim(($t['narasi'] ?? '') . ' (dipulihkan bersama data riwayat)')]));
        }
    }

    private static function satu(int $pid, string $jenis, int $id, bool $semua = true): array
    {
        $tabel = self::tabel($jenis);
        $r = db_connect()->table($tabel)->where(['id' => $id, 'proyek_id' => $pid])->get()->getRowArray();

        return ['id' => $id, 'jenis' => $jenis, 'manual' => (bool) ($r['manual'] ?? 0), 'dikoreksi_at' => $r['dikoreksi_at'] ?? null, 'dibatalkan_at' => $r['dibatalkan_at'] ?? null];
    }
}
