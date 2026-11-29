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
            foreach ($db->query("SELECT j.id, j.pos_id, j.kode_shift, j.mulai_at, u.nama_lengkap AS nama FROM jadwal j JOIN pengguna u ON u.id=j.pengguna_id WHERE j.proyek_id=? AND j.status='TERJADWAL' AND j.kode_shift<>'OFF' AND ? >= j.mulai_at - INTERVAL 60 MINUTE AND ? < j.selesai_at", [$pid, $now, $now])->getResultArray() as $m) {
                $pos[$m['pos_id']]['menunggu_masuk'][] = ['jadwal_id' => (int) $m['id'], 'nama' => $m['nama'], 'shift' => $m['kode_shift'], 'mulai_at' => $m['mulai_at'], 'terlambat' => $now > $m['mulai_at']];
            }
            $slot = $db->query(
                "SELECT s.id, s.jenis, s.jam_lapor, s.batas_kirim_at, s.status, s.dikirim_at, p.kode AS pos, u.nama_lengkap AS nama, l.kondisi, l.status_waktu
                 FROM slot_laporan s JOIN pos p ON p.id=s.pos_id JOIN pengguna u ON u.id=s.pengguna_id LEFT JOIN laporan l ON l.slot_laporan_id=s.id
                 WHERE s.proyek_id=? AND s.jam_lapor BETWEEN ? - INTERVAL 18 HOUR AND ? + INTERVAL 8 HOUR ORDER BY s.jam_lapor, p.urutan_patroli",
                [$pid, $now, $now]
            )->getResultArray();
            $cek = $db->query("SELECT t.id,t.cek_id,t.dikirim_at,t.batas_at,u.nama_lengkap AS nama FROM cek_kehadiran_target t JOIN pengguna u ON u.id=t.pengguna_id WHERE t.proyek_id=? AND t.status='MENUNGGU' AND t.batas_at>? ORDER BY t.batas_at", [$pid, $now])->getResultArray();
            $antrean = [
                'absen_di_luar_area' => $db->table('absensi')->where(['proyek_id' => $pid, 'tinjauan_status' => 'MENUNGGU', 'dibatalkan_at' => null])->countAllResults(),
                'patroli_singkat'    => $db->table('patroli')->where(['proyek_id' => $pid, 'tinjauan_status' => 'MENUNGGU', 'dibatalkan_at' => null])->countAllResults(),
                'cek_di_luar_area'   => $db->table('cek_kehadiran_target')->where(['proyek_id' => $pid, 'tinjauan_status' => 'MENUNGGU'])->countAllResults(),
            ];

            $per = PenilaianService::periodeDari($now);
            $nilai = array_map(fn ($r) => ['pengguna_id' => $r['pengguna_id'], 'nama' => $r['nama'], 'total' => $r['total'], 'kategori' => $r['kategori'], 'jumlah_temuan' => $r['jumlah_temuan'], 'klarifikasi_menunggu' => $r['klarifikasi_menunggu']], PenilaianService::rekap($pid, $per));

            return $this->ok(['waktu_server' => $now, 'nilai' => ['label' => PenilaianService::label($per), 'satpam' => $nilai], 'pos' => array_values($pos), 'slot' => $slot, 'cek_berjalan' => $cek, 'antrean' => $antrean]);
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

    public function cekRiwayat()
    {
        return $this->run(function () {
            $in = $this->in();
            $q = "SELECT t.id, c.pemicu, t.status, t.dikirim_at, t.batas_at, t.respons_at, t.lama_respons_detik, t.jarak_m, t.di_luar_area, t.tinjauan_status, t.berkas_id,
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
                'absensi' => $db->query("SELECT a.id,a.jenis,a.waktu_server,a.jarak_m,a.berkas_id,u.nama_lengkap AS nama,a.lat,a.lng FROM absensi a JOIN pengguna u ON u.id=a.pengguna_id WHERE a.proyek_id=? AND a.tinjauan_status='MENUNGGU' AND a.dibatalkan_at IS NULL ORDER BY a.id", [$pid])->getResultArray(),
                'patroli' => $db->query("SELECT pa.id,pa.mulai_at,pa.durasi_detik,pa.terlalu_singkat,u.nama_lengkap AS nama,p.kode AS pos,
                                                l.tertunda,l.dikirim_at,l.diterima_server_at,s.batas_kirim_at
                                         FROM patroli pa JOIN pengguna u ON u.id=pa.pengguna_id JOIN pos p ON p.id=pa.pos_id
                                         LEFT JOIN laporan l ON l.patroli_id=pa.id LEFT JOIN slot_laporan s ON s.id=pa.slot_laporan_id
                                         WHERE pa.proyek_id=? AND pa.tinjauan_status='MENUNGGU' AND pa.dibatalkan_at IS NULL ORDER BY pa.id", [$pid])->getResultArray(),
                'cek' => $db->query("SELECT t.id,t.respons_at,t.jarak_m,t.berkas_id,u.nama_lengkap AS nama FROM cek_kehadiran_target t JOIN pengguna u ON u.id=t.pengguna_id WHERE t.proyek_id=? AND t.tinjauan_status='MENUNGGU' ORDER BY t.id", [$pid])->getResultArray(),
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
            $catatan = trim((string) ($in['catatan'] ?? ''));
            if ($k === 'TEMUAN' && mb_strlen($catatan) < 5) {
                throw new BusinessException('CATATAN_WAJIB', 'Tulis alasan menjadikan temuan (minimal 5 karakter).', 422);
            }
            $upd = ['tinjauan_status' => $k === 'TERIMA' ? 'DITERIMA' : 'DIJADIKAN_TEMUAN'];
            if ($tabel === 'absensi') {
                $upd += ['ditinjau_oleh' => Ctx::uid(), 'ditinjau_at' => ClockService::fmt(), 'catatan_tinjauan' => mb_substr($catatan, 0, 255)];
            }

            return $this->ok(Tx::run(function ($db) use ($tabel, $id, $upd, $k, $in, $r, $tipe, $catatan) {
                $db->table($tabel)->where('id', $id)->update($upd);
                $temuanId = null;
                if ($k === 'TEMUAN') { // PRD §13.3: menjadi temuan berpoin (jenis dipilih Superadmin; bawaan sesuai jenis tinjauan)
                    $kode = (string) ($in['kode'] ?? ['absensi' => 'T-09', 'cek' => 'T-09', 'patroli' => 'T-06'][$tipe]);
                    $waktu = $r['waktu_server'] ?? $r['mulai_at'] ?? $r['respons_at'] ?? $r['dikirim_at'] ?? ClockService::fmt();
                    $temuanId = PenilaianService::catat($this->proyek(), (int) $r['pengguna_id'], $kode, $waktu, [
                        'rujukan_tipe' => $tabel, 'rujukan_id' => $id, 'jadwal_id' => isset($r['jadwal_id']) ? (int) $r['jadwal_id'] : null,
                        'narasi' => $catatan, 'oleh' => Ctx::uid(), 'sumber_bukti' => 'DATA_APLIKASI', 'dedupe' => 'tinjau:' . $tabel . ':' . $id,
                    ]);
                }
                AuditService::log('TINJAUAN_' . $k, $tabel, $id, ['tinjauan_status' => 'MENUNGGU'], $upd + ['temuan_id' => $temuanId], $catatan ?: null);

                return ['id' => $id, 'tinjauan_status' => $upd['tinjauan_status'], 'temuan_id' => $temuanId];
            }));
        });
    }

    public function pulangOverride(int $jadwalId)
    {
        return $this->run(fn () => $this->ok(SerahTerimaService::override($jadwalId, (string) ($this->in()['alasan'] ?? ''))));
    }
}
