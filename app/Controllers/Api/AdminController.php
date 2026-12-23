<?php

namespace App\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Services\AuditService;
use App\Services\CekKehadiranService;
use App\Services\EksporAbsensiService;
use App\Services\EksporPenilaianService;
use App\Services\ClockService;
use App\Services\JadwalService;
use App\Services\PatroliService;
use App\Services\PenilaianService;
use App\Services\PresenceService;
use App\Services\RiwayatService;
use App\Services\SanksiService;
use App\Services\SerahTerimaService;
use App\Support\Ctx;
use App\Support\Tx;

class AdminController extends ApiController
{
    /** FR-43 */
    public function dashboard()
    {
        return $this->run(function () {
            $db  = db_connect();
            $pid = $this->proyek();
            $now = ClockService::fmt();
            $pos = [];
            foreach ($db->table('pos')->where('proyek_id', $pid)->orderBy('urutan_patroli')->get()->getResultArray() as $p) {
                $pos[$p['id']] = ['kode' => $p['kode'], 'nama' => $p['nama'], 'petugas' => [], 'menunggu_masuk' => null];
            }
            foreach (PresenceService::bertugas($pid) as $b) {
                $abs = $db->table('absensi')->select('waktu_server,di_luar_area,status_waktu')->where(['jadwal_id' => $b['jadwal_id'], 'jenis' => 'MASUK'])->get()->getRowArray();
                $pos[$b['pos_id']]['petugas'][] = ['jadwal_id' => (int) $b['jadwal_id'], 'pengguna_id' => (int) $b['pengguna_id'], 'nama' => $b['nama'], 'shift' => $b['kode_shift'], 'status' => $b['status'], 'selesai_at' => $b['selesai_at'], 'masuk_at' => $abs['waktu_server'] ?? null, 'di_luar_area' => (bool) ($abs['di_luar_area'] ?? 0), 'status_waktu' => $abs['status_waktu'] ?? null];
            }
            foreach ($db->query("SELECT j.id, j.pos_id, j.pengguna_id, j.kode_shift, j.mulai_at, u.nama_lengkap AS nama FROM jadwal j JOIN pengguna u ON u.id=j.pengguna_id WHERE j.proyek_id=? AND j.status='TERJADWAL' AND j.kode_shift<>'OFF' AND ? >= j.mulai_at - INTERVAL 60 MINUTE AND ? < j.selesai_at", [$pid, $now, $now])->getResultArray() as $m) {
                $pos[$m['pos_id']]['menunggu_masuk'][] = ['jadwal_id' => (int) $m['id'], 'pengguna_id' => (int) $m['pengguna_id'], 'nama' => $m['nama'], 'shift' => $m['kode_shift'], 'mulai_at' => $m['mulai_at'], 'terlambat' => $now > $m['mulai_at']];
            }
            $slot = $db->query(
                "SELECT s.id, s.jenis, s.jam_lapor, s.batas_kirim_at, s.status, s.dikirim_at, p.kode AS pos, u.nama_lengkap AS nama, l.kondisi, l.status_waktu
                 FROM slot_laporan s JOIN pos p ON p.id=s.pos_id JOIN pengguna u ON u.id=s.pengguna_id LEFT JOIN laporan l ON l.slot_laporan_id=s.id
                 WHERE s.proyek_id=? AND s.jam_lapor BETWEEN ? - INTERVAL 18 HOUR AND ? + INTERVAL 8 HOUR ORDER BY s.jam_lapor, p.urutan_patroli",
                [$pid, $now, $now]
            )->getResultArray();
            $cek = $db->query("SELECT t.id,t.cek_id,t.dikirim_at,t.batas_at,t.push_percobaan,(t.tampil_at IS NOT NULL OR t.dibuka_at IS NOT NULL OR t.layar_at IS NOT NULL) AS sampai,u.no_hp,u.nama_lengkap AS nama FROM cek_kehadiran_target t JOIN pengguna u ON u.id=t.pengguna_id WHERE t.proyek_id=? AND t.status='MENUNGGU' AND t.batas_at>? ORDER BY t.batas_at", [$pid, $now])->getResultArray();
            $antrean = [
                'absen_di_luar_area' => $db->table('absensi')->where(['proyek_id' => $pid, 'tinjauan_status' => 'MENUNGGU', 'dibatalkan_at' => null])->countAllResults(),
                'patroli_singkat'    => $db->table('patroli')->where(['proyek_id' => $pid, 'tinjauan_status' => 'MENUNGGU', 'dibatalkan_at' => null])->countAllResults(),
                'cek_di_luar_area'   => $db->table('cek_kehadiran_target')->where(['proyek_id' => $pid, 'tinjauan_status' => 'MENUNGGU'])->countAllResults(),
            ];

            $per = PenilaianService::periodeDari($now);
            [$pAwal, $pAkhir] = PenilaianService::rentang($per);
            $lap = [];
            foreach ($db->query("SELECT s.pengguna_id, COUNT(*) n, SUM(s.status='TEPAT_WAKTU') tepat FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id AND j.status NOT IN ('DIBATALKAN')
                                 WHERE s.proyek_id=? AND s.jam_lapor BETWEEN ? AND ? AND s.batas_kirim_at <= ? GROUP BY s.pengguna_id", [$pid, $pAwal, $pAkhir, $now])->getResultArray() as $r) {
                $lap[(int) $r['pengguna_id']] = $r;
            }
            $nilai = array_map(fn ($r) => ['pengguna_id' => $r['pengguna_id'], 'nama' => $r['nama'], 'total' => $r['total'], 'kategori' => $r['kategori'], 'jumlah_temuan' => $r['jumlah_temuan'], 'klarifikasi_menunggu' => $r['klarifikasi_menunggu'],
                'aspek' => array_map(fn ($a) => ['kode' => $a['kode'], 'skor' => $a['skor'], 'bobot' => $a['bobot']], $r['aspek']),
                'laporan_total' => (int) ($lap[$r['pengguna_id']]['n'] ?? 0), 'laporan_tepat' => (int) ($lap[$r['pengguna_id']]['tepat'] ?? 0)], PenilaianService::rekap($pid, $per));
            $perLalu = ClockService::parse($per . '-01 00:00:00')->modify('-1 month')->format('Y-m');
            $lalu = $perLalu >= PenilaianService::periodeDari(PenilaianService::periodePertama($pid))
                && ! $db->table('penilaian_bulanan')->where(['proyek_id' => $pid, 'periode' => $perLalu, 'status' => 'DITUTUP'])->countAllResults()
                ? ['periode' => $perLalu, 'label' => PenilaianService::label($perLalu)] : null;

            $foto = [];
            foreach ($db->query('SELECT p.id, p.foto_profil FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.foto_profil IS NOT NULL AND p.deleted_at IS NULL', [$pid])->getResultArray() as $f) {
                $foto[(int) $f['id']] = $f['foto_profil'];
            }

            return $this->ok(['waktu_server' => $now, 'foto' => (object) $foto, 'nilai' => ['periode' => $per, 'label' => PenilaianService::label($per), 'berakhir' => substr($pAkhir, 0, 10), 'periode_lalu_terbuka' => $lalu, 'satpam' => $nilai],
                'pos' => array_values($pos), 'slot' => $slot, 'cek_berjalan' => $cek, 'cek_siap' => CekKehadiranService::kesiapan($pid), 'antrean' => $antrean,
                'inbox' => $this->inbox($pid, $now), 'minggu' => $this->kehadiranMinggu($pid, $now), 'hari_ini' => $this->hariIni($pid, $now)]);
        });
    }

    /** Kotak masuk "Perlu tindakan" untuk Beranda: tinjauan, klarifikasi, rekomendasi SP, kendala 48 jam. (Absen pulang terbuka otomatis sesuai jadwal.) */
    private function inbox(int $pid, string $now): array
    {
        $db = db_connect();
        $out = [];
        foreach ($db->query("SELECT a.id,a.pengguna_id,a.jenis,a.waktu_server,a.jarak_m,a.berkas_id,u.nama_lengkap AS nama FROM absensi a JOIN pengguna u ON u.id=a.pengguna_id WHERE a.proyek_id=? AND a.tinjauan_status='MENUNGGU' AND a.dibatalkan_at IS NULL ORDER BY a.id", [$pid])->getResultArray() as $r) {
            $out[] = ['kunci' => 'absensi:' . $r['id'], 'tipe' => 'tinjau', 'sub' => 'absensi', 'id' => (int) $r['id'], 'pengguna_id' => (int) $r['pengguna_id'], 'nama' => $r['nama'], 'judul' => 'absen ' . strtolower($r['jenis']) . ' di luar area' . ($r['jarak_m'] !== null ? ' (' . $r['jarak_m'] . ' m)' : ''),
                'detail' => ($r['jarak_m'] === null ? 'GPS tidak tersedia · ' : '') . substr($r['waktu_server'], 11, 5), 'waktu' => $r['waktu_server'], 'jarak_m' => $r['jarak_m'] !== null ? (int) $r['jarak_m'] : null, 'berkas_id' => $r['berkas_id'] ? (int) $r['berkas_id'] : null];
        }
        foreach ($db->query("SELECT t.id,t.pengguna_id,t.status,t.dikirim_at,t.batas_at,t.push_percobaan,t.respons_at,t.jarak_m,t.berkas_id,u.nama_lengkap AS nama,u.no_hp FROM cek_kehadiran_target t JOIN pengguna u ON u.id=t.pengguna_id WHERE t.proyek_id=? AND t.tinjauan_status='MENUNGGU' ORDER BY t.id", [$pid])->getResultArray() as $r) {
            if ($r['status'] === 'TERLEWAT') {
                $out[] = ['kunci' => 'cek:' . $r['id'], 'tipe' => 'tinjau', 'sub' => 'cek', 'id' => (int) $r['id'], 'pengguna_id' => (int) $r['pengguna_id'], 'nama' => $r['nama'], 'judul' => 'cek kehadiran tidak dijawab',
                    'detail' => 'Dikirim ' . substr($r['dikirim_at'], 11, 5) . ', notifikasi tidak terbukti sampai di HP', 'waktu' => $r['batas_at'], 'jarak_m' => null, 'berkas_id' => null, 'kode' => 'T-20'];

                continue;
            }
            $out[] = ['kunci' => 'cek:' . $r['id'], 'tipe' => 'tinjau', 'sub' => 'cek', 'id' => (int) $r['id'], 'pengguna_id' => (int) $r['pengguna_id'], 'nama' => $r['nama'], 'judul' => 'cek kehadiran di luar area' . ($r['jarak_m'] !== null ? ' (' . $r['jarak_m'] . ' m)' : ''),
                'detail' => 'Respons ' . substr((string) $r['respons_at'], 11, 5), 'waktu' => $r['respons_at'], 'jarak_m' => $r['jarak_m'] !== null ? (int) $r['jarak_m'] : null, 'berkas_id' => $r['berkas_id'] ? (int) $r['berkas_id'] : null];
        }
        foreach ($db->query("SELECT pa.id,pa.pengguna_id,pa.mulai_at,pa.durasi_detik,pa.terlalu_singkat,u.nama_lengkap AS nama,p.kode AS pos,l.tertunda,l.dikirim_at,l.diterima_server_at FROM patroli pa JOIN pengguna u ON u.id=pa.pengguna_id JOIN pos p ON p.id=pa.pos_id
                             LEFT JOIN laporan l ON l.patroli_id=pa.id WHERE pa.proyek_id=? AND pa.tinjauan_status='MENUNGGU' AND pa.dibatalkan_at IS NULL ORDER BY pa.id", [$pid])->getResultArray() as $r) {
            $singkat = (bool) $r['terlalu_singkat'];
            $out[] = ['kunci' => 'patroli:' . $r['id'], 'tipe' => 'tinjau', 'sub' => 'patroli', 'id' => (int) $r['id'], 'pengguna_id' => (int) $r['pengguna_id'], 'nama' => $r['nama'], 'mulai_at' => $r['mulai_at'],
                'judul' => $singkat ? 'patroli ' . round($r['durasi_detik'] / 60) . ' menit' : 'laporan tanpa sinyal, lewat batas',
                'detail' => str_replace('POS', 'Pos ', $r['pos']) . ', ' . substr($r['mulai_at'], 11, 5) . ($singkat ? '' : ' · dibuat ' . substr((string) $r['dikirim_at'], 11, 5) . ', diterima ' . substr((string) $r['diterima_server_at'], 11, 5)),
                'kode' => $singkat ? 'T-06' : 'T-05', 'waktu' => $r['mulai_at']];
        }
        foreach (PenilaianService::antreanKlarifikasi($pid) as $k) {
            $out[] = ['kunci' => 'klar:' . $k['id'], 'tipe' => 'klar', 'id' => (int) $k['temuan_id'], 'nama' => $k['satpam'], 'judul' => $k['kode'] . ' · ' . $k['nama'], 'detail' => '“' . mb_substr($k['narasi'], 0, 140) . '”',
                'poin' => (float) $k['poin_efektif'], 'kode' => $k['kode'], 'waktu' => $k['diajukan_at']];
        }
        foreach (SanksiService::ringkasan($pid)['rekomendasi'] as $r) {
            $out[] = ['kunci' => 'sp:' . $r['pengguna_id'] . ':' . $r['tingkat'] . ':' . implode('-', $r['temuan_ids']) . ':' . ($r['periode_penilaian'] ?? ''), 'tipe' => 'sp', 'id' => $r['pengguna_id'], 'nama' => $r['nama'],
                'judul' => $r['label'] . ($r['potongan_gaji_persen'] ? ' + potong gaji ' . $r['potongan_gaji_persen'] . '%' : ''), 'detail' => implode(' · ', array_filter([$r['rincian']['ringkas'] ?: implode(' · ', $r['rincian']['kenapa']), $r['rincian']['poin'] > 0 ? '−' . \App\Services\RincianSanksiService::angka($r['rincian']['poin']) . ' poin' : null, $r['rincian']['terakhir'] ? 'terakhir ' . $r['rincian']['terakhir'] : null])), 'rek' => $r, 'waktu' => $now];
        }
        foreach ($db->query("SELECT k.id,k.jenis,k.narasi,k.dibuat_at,k.tertunda,u.nama_lengkap AS nama FROM kendala k JOIN pengguna u ON u.id=k.pengguna_id WHERE k.proyek_id=? AND k.dibatalkan_at IS NULL AND k.manual=0 AND k.dibuat_at >= ? ORDER BY k.id DESC LIMIT 20",
            [$pid, ClockService::plus($now, '-48 hours')])->getResultArray() as $k) {
            $out[] = ['kunci' => 'kendala:' . $k['id'], 'tipe' => 'kendala', 'id' => (int) $k['id'], 'nama' => $k['nama'], 'judul' => mb_substr($k['narasi'], 0, 80),
                'detail' => ['HP_MATI' => 'HP mati', 'SINYAL' => 'Sinyal', 'MENANGANI_KEJADIAN' => 'Menangani kejadian', 'SAKIT' => 'Sakit', 'LAINNYA' => 'Lainnya'][$k['jenis']] . ' · ' . substr($k['dibuat_at'], 5, 11) . ($k['tertunda'] ? ' · tertunda' : ''), 'waktu' => $k['dibuat_at']];
        }

        return $out;
    }

    /** Kehadiran 7 hari terakhir (tanggal mulai shift): tepat waktu, terlambat, mangkir + perbandingan 7 hari sebelumnya. */
    private function kehadiranMinggu(int $pid, string $now): array
    {
        $hari = ClockService::parse(substr($now, 0, 10) . ' 12:00:00');
        $hit = function (string $a, string $b) use ($pid, $now) {
            return db_connect()->query(
                "SELECT j.tanggal, SUM(am.status_waktu='TEPAT_WAKTU') tepat, SUM(am.status_waktu IN ('TERLAMBAT','TERLAMBAT_RINGAN')) telat, SUM(j.status='MANGKIR') mangkir
                 FROM jadwal j LEFT JOIN absensi am ON am.jadwal_id=j.id AND am.jenis='MASUK' AND am.dibatalkan_at IS NULL
                 WHERE j.proyek_id=? AND j.kode_shift<>'OFF' AND j.status<>'DIBATALKAN' AND j.tanggal BETWEEN ? AND ? AND j.mulai_at <= ? GROUP BY j.tanggal",
                [$pid, $a, $b, $now]
            )->getResultArray();
        };
        $dari = $hari->modify('-6 days')->format('Y-m-d');
        $per = array_column($hit($dari, $hari->format('Y-m-d')), null, 'tanggal');
        $nama = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        $hasil = [];
        $tot = ['tepat' => 0, 'n' => 0];
        for ($i = 6; $i >= 0; $i--) {
            $d = $hari->modify("-{$i} days");
            $r = $per[$d->format('Y-m-d')] ?? [];
            $x = ['tanggal' => $d->format('Y-m-d'), 'hari' => $nama[(int) $d->format('w')], 'tepat' => (int) ($r['tepat'] ?? 0), 'telat' => (int) ($r['telat'] ?? 0), 'mangkir' => (int) ($r['mangkir'] ?? 0)];
            $hasil[] = $x;
            $tot['tepat'] += $x['tepat'];
            $tot['n'] += $x['tepat'] + $x['telat'] + $x['mangkir'];
        }
        $lalu = $hit($hari->modify('-13 days')->format('Y-m-d'), $hari->modify('-7 days')->format('Y-m-d'));
        $lt = array_sum(array_column($lalu, 'tepat'));
        $ln = $lt + array_sum(array_column($lalu, 'telat')) + array_sum(array_column($lalu, 'mangkir'));
        $persen = $tot['n'] ? round(100 * $tot['tepat'] / $tot['n']) : null;

        return ['hari' => $hasil, 'persen' => $persen, 'delta' => $persen !== null && $ln ? $persen - (int) round(100 * $lt / $ln) : null];
    }

    /** Ringkasan hari ini (tanggal WIB): laporan masuk, cek kehadiran direspons, data tertunda. */
    private function hariIni(int $pid, string $now): array
    {
        $db = db_connect();
        $tgl = substr($now, 0, 10);
        $s = $db->query("SELECT SUM(status IN ('TEPAT_WAKTU','TERLAMBAT')) masuk, SUM(status<>'MENUNGGU' OR batas_kirim_at <= ?) jatuh_tempo FROM slot_laporan WHERE proyek_id=? AND DATE(jam_lapor)=?", [$now, $pid, $tgl])->getRowArray();
        $c = $db->query("SELECT SUM(status='DIRESPONS') ok, SUM(status IN ('DIRESPONS','TERLEWAT')) n FROM cek_kehadiran_target WHERE proyek_id=? AND DATE(dikirim_at)=?", [$pid, $tgl])->getRowArray();
        $t = (int) $db->query('SELECT (SELECT COUNT(*) FROM laporan WHERE proyek_id=? AND tertunda=1 AND DATE(diterima_server_at)=?) + (SELECT COUNT(*) FROM kendala WHERE proyek_id=? AND tertunda=1 AND DATE(diterima_server_at)=?) n', [$pid, $tgl, $pid, $tgl])->getRow()->n;

        return ['laporan_masuk' => (int) ($s['masuk'] ?? 0), 'laporan_jatuh_tempo' => (int) ($s['jatuh_tempo'] ?? 0), 'cek_ok' => (int) ($c['ok'] ?? 0), 'cek_n' => (int) ($c['n'] ?? 0), 'tertunda' => $t];
    }

    /** Detail absensi satu shift: foto absen masuk & pulang, jam, status, lokasi (jarak dari Pos 1, Google Maps), cek kehadiran. */
    public function absensiDetail(int $jadwalId)
    {
        return $this->run(function () use ($jadwalId) {
            $db = db_connect();
            $pid = $this->proyek();
            $j = $db->query("SELECT j.id, j.tanggal, j.kode_shift, j.status, j.mulai_at, j.selesai_at, u.id AS pengguna_id, u.nama_lengkap AS nama, p.kode AS pos_kode, p.nama AS pos_nama
                             FROM jadwal j JOIN pengguna u ON u.id=j.pengguna_id LEFT JOIN pos p ON p.id=j.pos_id WHERE j.id=? AND j.proyek_id=?", [$jadwalId, $pid])->getRowArray()
                ?? throw new BusinessException('TIDAK_ADA', 'Jadwal tidak ditemukan.', 404);
            $pr = $db->table('proyek')->select('pusat_lat,pusat_lng,radius_m')->where('id', $pid)->get()->getRowArray();
            $absen = [];
            foreach ($db->query("SELECT a.id, a.jenis, a.waktu_server, a.status_waktu, a.menit_terlambat, a.berkas_id, a.lat, a.lng, a.akurasi_m, a.jarak_m, a.manual, a.dikoreksi_at,
                                        b.klien_diambil_at, b.tertunda, b.dihapus_at AS berkas_dihapus
                                 FROM absensi a LEFT JOIN berkas b ON b.id=a.berkas_id WHERE a.jadwal_id=? AND a.dibatalkan_at IS NULL ORDER BY a.waktu_server", [$jadwalId])->getResultArray() as $a) {
                $absen[strtolower($a['jenis'])] = [
                    'id' => (int) $a['id'], 'waktu' => $a['waktu_server'], 'status_waktu' => $a['status_waktu'], 'menit_terlambat' => (int) $a['menit_terlambat'],
                    'berkas_id' => $a['berkas_id'] && ! $a['berkas_dihapus'] ? (int) $a['berkas_id'] : null, 'manual' => (bool) $a['manual'], 'dikoreksi_at' => $a['dikoreksi_at'],
                    'lat' => $a['lat'] !== null ? (float) $a['lat'] : null, 'lng' => $a['lng'] !== null ? (float) $a['lng'] : null,
                    'akurasi_m' => $a['akurasi_m'] !== null ? (int) round((float) $a['akurasi_m']) : null, 'jarak_m' => $a['jarak_m'] !== null ? (int) $a['jarak_m'] : null,
                ];
            }
            $cek = $db->query("SELECT t.id, c.pemicu, t.status, t.dikirim_at, t.respons_at, t.lama_respons_detik, t.berkas_id, t.lat, t.lng, t.akurasi_m, t.jarak_m
                               FROM cek_kehadiran_target t JOIN cek_kehadiran c ON c.id=t.cek_id WHERE t.jadwal_id=? ORDER BY t.dikirim_at", [$jadwalId])->getResultArray();

            return $this->ok(['jadwal' => $j, 'masuk' => $absen['masuk'] ?? null, 'pulang' => $absen['pulang'] ?? null, 'cek' => $cek,
                'pos1' => $pr && $pr['pusat_lat'] !== null ? ['lat' => (float) $pr['pusat_lat'], 'lng' => (float) $pr['pusat_lng'], 'radius_m' => (int) $pr['radius_m']] : null]);
        });
    }

    // ---- Jadwal
    public function jadwal()
    {
        return $this->run(fn () => $this->ok(JadwalService::grid($this->proyek(), (string) ($this->in()['bulan'] ?? date('Y-m')))));
    }

    public function jadwalSet()
    {
        return $this->run(function () {
            $in = $this->in();

            return $this->ok(JadwalService::set($this->proyek(), (int) ($in['pengguna_id'] ?? 0), (string) ($in['tanggal'] ?? ''), (string) ($in['kode'] ?? ''), (string) ($in['jenis'] ?? 'INPUT'), $in['alasan'] ?? null, $in['jenis_off'] ?? null));
        });
    }

    public function jadwalImpor()
    {
        return $this->run(fn () => $this->ok(JadwalService::impor($this->proyek(), $this->request->getFile('berkas') ?? throw new BusinessException('BERKAS_WAJIB', 'Berkas wajib.', 422), (string) ($this->in()['bulan'] ?? ''))));
    }

    public function jadwalTemplate()
    {
        $bulan = (string) ($this->request->getGet('bulan') ?: date('Y-m'));

        return $this->response->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="template-jadwal-' . $bulan . '.xlsx"')
            ->setBody(JadwalService::templateXlsx($this->proyek(), $bulan));
    }

    // ---- Cek kehadiran
    public function cekManual()
    {
        return $this->run(function () {
            $in = $this->in();

            return $this->ok(CekKehadiranService::manual(! empty($in['pengguna_ids']) ? (array) $in['pengguna_ids'] : null, $in['catatan'] ?? null), 201);
        });
    }

    public function cekKesiapan()
    {
        return $this->run(fn () => $this->ok(CekKehadiranService::kesiapan($this->proyek())));
    }

    /** Kecualikan / wajibkan lagi notifikasi HP untuk satu satpam (HP bermasalah). */
    public function cekKecualikan(int $uid)
    {
        return $this->run(function () use ($uid) {
            $db = db_connect();
            $pid = $this->proyek();
            $u = $db->query("SELECT u.id, u.notif_dikecualikan FROM pengguna u JOIN akses_proyek a ON a.pengguna_id=u.id AND a.proyek_id=? WHERE u.id=? AND u.peran='SATPAM' AND u.deleted_at IS NULL", [$pid, $uid])->getRowArray()
                ?? throw new BusinessException('SATPAM', 'Satpam tidak ditemukan.', 404);
            $baru = empty($this->in()['dikecualikan']) ? 0 : 1;
            $db->table('pengguna')->where('id', $uid)->update(['notif_dikecualikan' => $baru]);
            AuditService::log('NOTIF_DIKECUALIKAN', 'pengguna', $uid, ['notif_dikecualikan' => (int) $u['notif_dikecualikan']], ['notif_dikecualikan' => $baru], null, $pid);

            return $this->ok(['pengguna_id' => $uid, 'dikecualikan' => (bool) $baru]);
        });
    }

    public function cekRiwayat()
    {
        return $this->run(function () {
            $in = $this->in();
            $q = "SELECT t.id, c.pemicu, t.status, t.dikirim_at, t.batas_at, t.respons_at, t.lama_respons_detik, t.jarak_m, t.di_luar_area, t.tinjauan_status, t.berkas_id,
                        t.push_terkirim_at, t.push_percobaan, t.tampil_at, t.dibuka_at, t.layar_at,
                        t.status_petugas_saat_respons AS status_saat_respons, u.nama_lengkap AS nama, t.pengguna_id
                 FROM cek_kehadiran_target t JOIN cek_kehadiran c ON c.id=t.cek_id JOIN pengguna u ON u.id=t.pengguna_id
                 WHERE t.proyek_id=?";
            $arg = [$this->proyek()];
            if (! empty($in['pengguna_id'])) {
                $q .= ' AND t.pengguna_id=?';
                $arg[] = (int) $in['pengguna_id'];
            }
            foreach (['dari' => '>= ?', 'sampai' => '< ? + INTERVAL 1 DAY'] as $k => $op) {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in[$k] ?? ''))) {
                    $q .= " AND t.dikirim_at {$op}";
                    $arg[] = $in[$k] . ($k === 'dari' ? ' 00:00:00' : '');
                }
            }

            return $this->ok(db_connect()->query($q . ' ORDER BY t.id DESC LIMIT 200', $arg)->getResultArray());
        });
    }

    /** FR-55: statistik cek kehadiran per satpam (bawaan: periode penilaian berjalan 26–25). */
    public function cekStatistik()
    {
        return $this->run(function () {
            $in = $this->in();
            [$a, $b] = PenilaianService::rentang(PenilaianService::periodeDari(ClockService::fmt()));

            return $this->ok(CekKehadiranService::statistik($this->proyek(), (string) ($in['dari'] ?? substr($a, 0, 10)), (string) ($in['sampai'] ?? substr($b, 0, 10))));
        });
    }

    // ---- FR-51 pencarian foto per unit
    public function fotoUnit()
    {
        return $this->run(function () {
            $in    = $this->in();
            $kode  = strtoupper(trim((string) ($in['unit'] ?? '')));
            $dari  = (string) ($in['dari'] ?? ClockService::now()->format('Y-m-d'));
            $sampai = (string) ($in['sampai'] ?? $dari);
            if ($kode === '') {
                throw new BusinessException('UNIT_WAJIB', 'Pilih kode unit.', 422);
            }
            foreach ([$dari, $sampai] as $t) {
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) {
                    throw new BusinessException('TANGGAL', 'Format tanggal YYYY-MM-DD.', 422);
                }
            }
            $rows = db_connect()->query(
                "SELECT f.id AS foto_id, f.berkas_id, f.diambil_at, DATE_FORMAT(f.diambil_at,'%H:%i') AS jam, u.kode AS unit, pg.nama_lengkap AS petugas, ps.kode AS pos, f.patroli_id, b.lat, b.lng
                 FROM foto_patroli f JOIN unit u ON u.id=f.unit_id JOIN patroli pa ON pa.id=f.patroli_id JOIN pengguna pg ON pg.id=pa.pengguna_id
                 JOIN pos ps ON ps.id=pa.pos_id JOIN berkas b ON b.id=f.berkas_id AND b.dihapus_at IS NULL
                 WHERE f.proyek_id=? AND pa.dibatalkan_at IS NULL AND u.kode=? AND f.diambil_at >= ? AND f.diambil_at < ? + INTERVAL 1 DAY ORDER BY f.diambil_at LIMIT 500",
                [$this->proyek(), $kode, $dari, $sampai]
            )->getResultArray();

            return $this->ok(['unit' => $kode, 'dari' => $dari, 'sampai' => $sampai, 'jumlah' => count($rows), 'foto' => $rows]);
        });
    }

    public function unitDaftar()
    {
        return $this->run(fn () => $this->ok(db_connect()->query('SELECT u.id,u.kode,u.nama,p.kode AS pos FROM unit u JOIN pos p ON p.id=u.pos_id WHERE u.proyek_id=? AND u.aktif=1 ORDER BY p.urutan_patroli, u.id', [$this->proyek()])->getResultArray()));
    }

    // ---- Riwayat (FR-45 dasar)
    // ---- Ekspor Excel absensi (penggajian)
    public function eksporAbsensi()
    {
        try {
            $in = $this->in();
            [$nama, $bin] = EksporAbsensiService::buat($this->proyek(), (string) ($in['dari'] ?? ''), (string) ($in['sampai'] ?? ''), ! empty($in['pengguna_id']) ? (int) $in['pengguna_id'] : null);
        } catch (BusinessException $e) {
            return $this->run(fn () => throw $e);
        }

        return $this->response->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $nama . '"')->setHeader('Cache-Control', 'no-store')->setBody($bin);
    }

    // ---- FR-46 rekap kinerja per satpam & periode ke Excel
    public function eksporPenilaian()
    {
        try {
            $in = $this->in();
            $per = preg_match('/^\d{4}-\d{2}$/', (string) ($in['periode'] ?? '')) ? $in['periode'] : PenilaianService::periodeDari(ClockService::fmt());
            [$nama, $bin] = EksporPenilaianService::buat($this->proyek(), $per, ! empty($in['pengguna_id']) ? (int) $in['pengguna_id'] : null);
        } catch (BusinessException $e) {
            return $this->run(fn () => throw $e);
        }

        return $this->response->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $nama . '"')->setHeader('Cache-Control', 'no-store')->setBody($bin);
    }

    // ---- Riwayat: baca + CRUD dengan jejak (RiwayatService)
    public function riwayat(string $jenis)
    {
        return $this->run(fn () => $this->ok(RiwayatService::daftar($this->proyek(), $jenis, $this->in())));
    }

    public function riwayatOpsi()
    {
        return $this->run(function () {
            $in = $this->in();
            $t = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in['tanggal'] ?? '')) ? $in['tanggal'] : ClockService::now()->format('Y-m-d');
            $satpam = db_connect()->query("SELECT p.id, p.nama_lengkap AS nama FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.peran='SATPAM' AND p.deleted_at IS NULL ORDER BY p.nama_lengkap", [$this->proyek()])->getResultArray();

            return $this->ok(['satpam' => $satpam] + (! empty($in['pengguna_id']) ? RiwayatService::opsi($this->proyek(), (int) $in['pengguna_id'], $t) : ['jadwal' => [], 'slot' => []]));
        });
    }

    public function riwayatTambah(string $jenis)
    {
        return $this->run(fn () => $this->ok(RiwayatService::tambah($this->proyek(), $jenis, $this->in()), 201));
    }

    public function riwayatUbah(string $jenis, int $id)
    {
        return $this->run(fn () => $this->ok(RiwayatService::ubah($this->proyek(), $jenis, $id, $this->in())));
    }

    public function riwayatBatal(string $jenis, int $id)
    {
        return $this->run(fn () => $this->ok(RiwayatService::batal($this->proyek(), $jenis, $id, $this->in())));
    }

    public function riwayatPulih(string $jenis, int $id)
    {
        return $this->run(fn () => $this->ok(RiwayatService::batal($this->proyek(), $jenis, $id, $this->in(), true)));
    }

    public function riwayatJejak(string $jenis, int $id)
    {
        return $this->run(fn () => $this->ok(RiwayatService::jejak($this->proyek(), $jenis, $id)));
    }

    public function patroliDetail(int $id)
    {
        return $this->run(function () use ($id) {
            $d = PatroliService::detail($id, true);
            $l = db_connect()->table('laporan')->where('patroli_id', $id)->get()->getRowArray();
            $d['laporan'] = $l ? ['id' => (int) $l['id'], 'status_waktu' => $l['status_waktu'], 'dikirim_at' => $l['dikirim_at'], 'catatan' => db_connect()->table('catatan_tambahan')->select('narasi,dibuat_at')->where('laporan_id', $l['id'])->get()->getResultArray()] : null;

            return $this->ok($d);
        });
    }

    // ---- Antrean tinjauan (FR-44, bagian Tahap 1)
    public function tinjauan()
    {
        return $this->run(function () {
            $db = db_connect();
            $pid = $this->proyek();

            return $this->ok([
                'absensi' => $db->query("SELECT a.id,a.pengguna_id,a.jenis,a.waktu_server,a.jarak_m,a.berkas_id,u.nama_lengkap AS nama,a.lat,a.lng FROM absensi a JOIN pengguna u ON u.id=a.pengguna_id WHERE a.proyek_id=? AND a.tinjauan_status='MENUNGGU' AND a.dibatalkan_at IS NULL ORDER BY a.id", [$pid])->getResultArray(),
                'patroli' => $db->query("SELECT pa.id,pa.pengguna_id,pa.mulai_at,pa.durasi_detik,pa.terlalu_singkat,u.nama_lengkap AS nama,p.kode AS pos,
                                                l.tertunda,l.dikirim_at,l.diterima_server_at,s.batas_kirim_at
                                         FROM patroli pa JOIN pengguna u ON u.id=pa.pengguna_id JOIN pos p ON p.id=pa.pos_id
                                         LEFT JOIN laporan l ON l.patroli_id=pa.id LEFT JOIN slot_laporan s ON s.id=pa.slot_laporan_id
                                         WHERE pa.proyek_id=? AND pa.tinjauan_status='MENUNGGU' AND pa.dibatalkan_at IS NULL ORDER BY pa.id", [$pid])->getResultArray(),
                'cek' => $db->query("SELECT t.id,t.pengguna_id,t.status,t.dikirim_at,t.batas_at,t.push_percobaan,t.respons_at,t.jarak_m,t.berkas_id,u.nama_lengkap AS nama,u.no_hp FROM cek_kehadiran_target t JOIN pengguna u ON u.id=t.pengguna_id WHERE t.proyek_id=? AND t.tinjauan_status='MENUNGGU' ORDER BY t.id", [$pid])->getResultArray(),
            ]);
        });
    }

    public function tinjauanPutus(string $tipe, int $id)
    {
        return $this->run(function () use ($tipe, $id) {
            $in = $this->in();
            $k  = (string) ($in['keputusan'] ?? '');
            if (! in_array($k, ['TERIMA', 'TEMUAN'], true)) {
                throw new BusinessException('KEPUTUSAN', 'Keputusan: TERIMA atau TEMUAN.', 422);
            }
            $tabel = ['absensi' => 'absensi', 'patroli' => 'patroli', 'cek' => 'cek_kehadiran_target'][$tipe] ?? throw new BusinessException('TIPE', 'Tipe tidak dikenal.', 404);
            $db = db_connect();
            $r  = $db->table($tabel)->where(['id' => $id, 'proyek_id' => $this->proyek(), 'tinjauan_status' => 'MENUNGGU'])->get()->getRowArray();
            if (! $r) {
                throw new BusinessException('TIDAK_ADA', 'Item tinjauan tidak ditemukan / sudah diputuskan.', 404);
            }
            $catatan = trim((string) ($in['catatan'] ?? '')); // opsional
            $upd = ['tinjauan_status' => $k === 'TERIMA' ? 'DITERIMA' : 'DIJADIKAN_TEMUAN'];
            if ($tabel === 'absensi') {
                $upd += ['ditinjau_oleh' => Ctx::uid(), 'ditinjau_at' => ClockService::fmt(), 'catatan_tinjauan' => mb_substr($catatan, 0, 255)];
            }

            return $this->ok(Tx::run(function ($db) use ($tabel, $id, $upd, $k, $in, $r, $tipe, $catatan) {
                $db->table($tabel)->where('id', $id)->update($upd);
                $temuanId = null;
                if ($k === 'TEMUAN') { // PRD §13.3: menjadi temuan berpoin (jenis dipilih Superadmin; bawaan sesuai jenis tinjauan)
                    $kode = (string) ($in['kode'] ?? ['absensi' => 'T-09', 'cek' => ($r['status'] ?? '') === 'TERLEWAT' ? 'T-20' : 'T-09', 'patroli' => 'T-06'][$tipe]);
                    $waktu = $r['waktu_server'] ?? $r['mulai_at'] ?? $r['respons_at'] ?? $r['dikirim_at'] ?? ClockService::fmt();
                    $temuanId = PenilaianService::catat($this->proyek(), (int) $r['pengguna_id'], $kode, $waktu, [
                        'rujukan_tipe' => $tabel, 'rujukan_id' => $id, 'jadwal_id' => isset($r['jadwal_id']) ? (int) $r['jadwal_id'] : null,
                        'narasi' => $catatan ?: null, 'oleh' => Ctx::uid(), 'sumber_bukti' => 'DATA_APLIKASI', 'dedupe' => 'tinjau:' . $tabel . ':' . $id,
                    ]);
                }
                AuditService::log('TINJAUAN_' . $k, $tabel, $id, ['tinjauan_status' => 'MENUNGGU'], $upd + ['temuan_id' => $temuanId], $catatan ?: null);

                return ['id' => $id, 'tinjauan_status' => $upd['tinjauan_status'], 'temuan_id' => $temuanId];
            }));
        });
    }

    /** Urungkan keputusan tinjauan (Terima / Jadikan temuan): kembali ke antrean; temuan yang terbentuk dibatalkan & notifikasinya ditarik. */
    public function tinjauanUrungkan(string $tipe, int $id)
    {
        return $this->run(function () use ($tipe, $id) {
            $tabel = ['absensi' => 'absensi', 'patroli' => 'patroli', 'cek' => 'cek_kehadiran_target'][$tipe] ?? throw new BusinessException('TIPE', 'Tipe tidak dikenal.', 404);
            $pid = $this->proyek();
            $r = db_connect()->table($tabel)->where(['id' => $id, 'proyek_id' => $pid])->whereIn('tinjauan_status', ['DITERIMA', 'DIJADIKAN_TEMUAN'])->get()->getRowArray()
                ?? throw new BusinessException('TIDAK_ADA', 'Keputusan tinjauan tidak ditemukan.', 404);

            return $this->ok(Tx::run(function ($db) use ($tabel, $id, $r, $pid) {
                if ($r['tinjauan_status'] === 'DIJADIKAN_TEMUAN') {
                    $t = $db->table('temuan')->where(['dedupe_key' => 'tinjau:' . $tabel . ':' . $id])->where('status !=', 'DIBATALKAN')->get()->getRowArray();
                    if ($t) {
                        if ($db->table('penilaian_bulanan')->where(['proyek_id' => $pid, 'pengguna_id' => $t['pengguna_id'], 'periode' => $t['periode'], 'status' => 'DITUTUP'])->countAllResults()) {
                            throw new BusinessException('PERIODE_DITUTUP', 'Periode penilaian sudah ditutup; temuan tidak bisa diurungkan.', 409);
                        }
                        // dedupe dilepas agar "Jadikan temuan" berikutnya membuat temuan baru
                        $db->table('temuan')->where('id', $t['id'])->update(['status' => 'DIBATALKAN', 'poin_efektif' => 0, 'dedupe_key' => mb_substr($t['dedupe_key'] . ':urung:' . $t['id'], 0, 120)]);
                        $db->table('keputusan_temuan')->insert(['proyek_id' => $pid, 'temuan_id' => $t['id'], 'tipe' => 'KEPUTUSAN', 'aksi' => 'BATALKAN', 'poin_sebelum' => $t['poin_efektif'], 'poin_sesudah' => 0,
                            'alasan' => 'Diurungkan Superadmin', 'oleh' => Ctx::uid(), 'dibuat_at' => ClockService::fmt()]);
                        $db->query("DELETE FROM notifikasi WHERE pengguna_id=? AND tipe='TEMUAN_BARU' AND JSON_EXTRACT(data_json,'$.temuan_id')=?", [(int) $t['pengguna_id'], (int) $t['id']]);
                    }
                }
                $upd = ['tinjauan_status' => 'MENUNGGU'];
                if ($tabel === 'absensi') {
                    $upd += ['ditinjau_oleh' => null, 'ditinjau_at' => null, 'catatan_tinjauan' => null];
                }
                $db->table($tabel)->where('id', $id)->update($upd);
                AuditService::log('TINJAUAN_DIURUNGKAN', $tabel, $id, ['tinjauan_status' => $r['tinjauan_status']], $upd, null, $pid);

                return ['id' => $id, 'tinjauan_status' => 'MENUNGGU'];
            }));
        });
    }

    public function cekBatal(int $cekId)
    {
        return $this->run(fn () => $this->ok(CekKehadiranService::batalManual($cekId)));
    }

    public function pulangOverride(int $jadwalId)
    {
        return $this->run(fn () => $this->ok(SerahTerimaService::override($jadwalId, (string) ($this->in()['alasan'] ?? ''))));
    }
}
