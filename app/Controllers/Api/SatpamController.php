<?php

namespace App\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Services\AbsensiService;
use App\Services\BerandaResolver;
use App\Services\CekKehadiranService;
use App\Services\ClockService;
use App\Services\LaporanService;
use App\Services\PatroliService;
use App\Services\PresenceService;
use App\Services\SerahTerimaService;
use App\Support\Ctx;

class SatpamController extends ApiController
{
    private function meta(): array
    {
        $in = $this->in();
        $f  = static fn ($k) => isset($in[$k]) && $in[$k] !== '' ? (float) $in[$k] : null;

        return ['lat' => $f('lat'), 'lng' => $f('lng'), 'akurasi' => $f('akurasi'), 'watermark' => $in['watermark'] ?? null,
            'klien_diambil_at' => $in['klien_diambil_at'] ?? null, 'klien_uuid' => $in['klien_uuid'] ?? null, 'tertunda' => ! empty($in['tertunda']),
            'klien_at' => $in['klien_at'] ?? ($in['klien_diambil_at'] ?? null)];
    }

    public function beranda()
    {
        return $this->run(fn () => $this->ok(BerandaResolver::resolve(Ctx::$user, $this->proyek())));
    }

    // ---- Absensi
    public function absenMasuk()
    {
        return $this->run(fn () => $this->ok(AbsensiService::masuk((int) ($this->in()['jadwal_id'] ?? 0), $this->request->getFile('foto'), $this->meta())));
    }

    public function absenPulang()
    {
        return $this->run(fn () => $this->ok(AbsensiService::pulang($this->request->getFile('foto'), $this->meta())));
    }

    // ---- Patroli
    public function patroliMulai()
    {
        return $this->run(fn () => $this->ok(PatroliService::mulai((int) ($this->in()['slot_id'] ?? 0)), 201));
    }

    public function patroliDetail(int $id)
    {
        return $this->run(fn () => $this->ok(PatroliService::detail($id)));
    }

    public function patroliFoto(int $id)
    {
        return $this->run(function () use ($id) {
            $in = $this->in();

            return $this->ok(PatroliService::foto($id, ! empty($in['titik_id']) ? (int) $in['titik_id'] : null, ($in['jenis'] ?? '') === 'TEMUAN', $this->request->getFile('foto'), $this->meta()));
        });
    }

    public function patroliSelesai(int $id)
    {
        return $this->run(fn () => $this->ok(PatroliService::selesai($id, $this->in())));
    }

    // ---- Nilai & temuan saya (PRD §13)
    public function nilai()
    {
        return $this->run(function () {
            $pid = $this->proyek();
            $p = (string) ($this->in()['periode'] ?? '');
            $per = preg_match('/^\d{4}-\d{2}$/', $p) ? $p : \App\Services\PenilaianService::periodeDari(ClockService::fmt());

            return $this->ok(['nilai' => \App\Services\PenilaianService::nilai($pid, Ctx::uid(), $per), 'temuan' => \App\Services\PenilaianService::daftarTemuan($pid, Ctx::uid(), $per), 'daftar_periode' => \App\Services\PenilaianService::daftarPeriode($pid),
                'sp' => array_map(static fn ($r) => array_intersect_key($r, array_flip(['id', 'tingkat', 'label', 'nomor', 'tanggal', 'berlaku_sampai', 'potongan_gaji_persen', 'alasan', 'status', 'berkas_id', 'berkas_mime', 'rincian'])), \App\Services\SanksiService::daftar($pid, [], Ctx::uid()))]);
        });
    }

    public function klarifikasi(int $id)
    {
        return $this->run(fn () => $this->ok(\App\Services\PenilaianService::klarifikasi($id, (string) ($this->in()['narasi'] ?? '')), 201));
    }

    // ---- Laporan, kendala
    public function laporanCatatan(int $id)
    {
        return $this->run(function () use ($id) {
            $in = $this->in();

            return $this->ok(LaporanService::catatanTambahan($id, (string) ($in['narasi'] ?? ''), $in['klien_uuid'] ?? null), 201);
        });
    }

    public function laporanSaya()
    {
        return $this->run(fn () => $this->ok(LaporanService::saya(Ctx::uid())));
    }

    public function kendala()
    {
        return $this->run(function () {
            $in = $this->in();

            return $this->ok(LaporanService::kendala((string) ($in['jenis'] ?? ''), (string) ($in['narasi'] ?? ''), ! empty($in['slot_id']) ? (int) $in['slot_id'] : null, $in['klien_uuid'] ?? null, $in), 201);
        });
    }

    // ---- Serah terima
    public function serahTerimaAktif()
    {
        return $this->run(fn () => $this->ok(SerahTerimaService::untuk(Ctx::uid())));
    }

    public function serahTerimaKirim()
    {
        return $this->run(fn () => $this->ok(SerahTerimaService::kirim($this->request->getFile('foto_rak'), $this->in()), 201));
    }

    public function serahTerimaKonfirmasi(int $id)
    {
        return $this->run(function () use ($id) {
            $in = $this->in();

            return $this->ok(SerahTerimaService::konfirmasi($id, (string) ($in['status'] ?? ''), $in['catatan'] ?? null));
        });
    }

    // ---- Cek kehadiran
    public function cekRespons(int $id)
    {
        return $this->run(fn () => $this->ok(CekKehadiranService::respons($id, $this->request->getFile('foto'), $this->meta())));
    }

    public function cekTampil(int $id)
    {
        return $this->run(fn () => $this->ok(CekKehadiranService::layarTampil($id)));
    }

    // ---- Jadwal & notifikasi
    public function jadwalSaya()
    {
        return $this->run(function () {
            $rows = db_connect()->query(
                "SELECT j.id, j.tanggal, j.kode_shift, j.jenis_off, j.status, p.kode AS pos FROM jadwal j LEFT JOIN pos p ON p.id=j.pos_id
                 WHERE j.pengguna_id=? AND j.tanggal >= ? - INTERVAL 1 DAY AND j.tanggal <= ? + INTERVAL 21 DAY ORDER BY j.tanggal",
                [Ctx::uid(), ClockService::now()->format('Y-m-d'), ClockService::now()->format('Y-m-d')]
            )->getResultArray();

            return $this->ok($rows);
        });
    }

    public function notifikasi()
    {
        return $this->run(function () {
            $db = db_connect();
            \App\Services\NotifikasiService::bersihkanLama($this->proyek(), Ctx::uid()); // tidak menumpuk: > 14 hari dihapus
            $rows = $db->query('SELECT id,tipe,judul,isi,data_json,prioritas,dibuat_at,dibaca_at FROM notifikasi WHERE pengguna_id=? ORDER BY id DESC LIMIT 30', [Ctx::uid()])->getResultArray();

            return $this->ok(['belum_dibaca' => $db->table('notifikasi')->where(['pengguna_id' => Ctx::uid(), 'dibaca_at' => null])->countAllResults(), 'daftar' => $rows]);
        });
    }

    /** "Bersihkan notifikasi": satpam menghapus semua notifikasinya sendiri. */
    public function notifikasiBersihkan()
    {
        return $this->run(fn () => $this->ok(['dihapus' => \App\Services\NotifikasiService::bersihkan($this->proyek(), Ctx::uid())]));
    }

    public function notifikasiBaca()
    {
        return $this->run(function () {
            db_connect()->table('notifikasi')->where(['pengguna_id' => Ctx::uid(), 'dibaca_at' => null])->update(['dibaca_at' => ClockService::fmt()]);

            return $this->ok(['ok' => true]);
        });
    }

    public function pushSubscribe()
    {
        return $this->run(function () {
            $in  = $this->in();
            $sub = $in['subscription'] ?? $in;
            $ep  = $sub['endpoint'] ?? null;
            $k   = $sub['keys'] ?? [];
            if (! $ep || empty($k['p256dh']) || empty($k['auth'])) {
                throw new BusinessException('SUBSCRIPTION', 'Data langganan push tidak lengkap.', 422);
            }
            // Endpoint yang sudah dinyatakan mati oleh server push tidak bisa dipakai lagi: HP diminta membuat langganan baru
            if (db_connect()->table('push_subscription')->where('endpoint_hash', hash('sha256', $ep))->where('mati_at IS NOT NULL', null, false)->countAllResults()) {
                return $this->ok(['tersimpan' => false, 'perbarui' => true]);
            }
            db_connect()->query(
                'INSERT INTO push_subscription (pengguna_id,perangkat_id,endpoint,endpoint_hash,p256dh,auth,aktif) VALUES (?,?,?,?,?,?,1)
                 ON DUPLICATE KEY UPDATE pengguna_id=VALUES(pengguna_id), perangkat_id=VALUES(perangkat_id), p256dh=VALUES(p256dh), auth=VALUES(auth), aktif=1, gagal_berturut=0',
                [Ctx::uid(), Ctx::$sesi['perangkat_id'], $ep, hash('sha256', $ep), $k['p256dh'], $k['auth']]
            );

            return $this->ok(['tersimpan' => true, 'perbarui' => false]);
        });
    }

    /** HP melapor: izin notifikasi dicabut / langganan hilang. */
    public function pushLepas()
    {
        return $this->run(function () {
            db_connect()->table('push_subscription')->where(['pengguna_id' => Ctx::uid(), 'perangkat_id' => Ctx::$sesi['perangkat_id']])->update(['aktif' => 0]);

            return $this->ok(['ok' => true]);
        });
    }

    /** Tes notifikasi: HP menunggu `terakhir_tampil_at` >= `sejak`. */
    public function pushTes()
    {
        return $this->run(function () {
            if (! \App\Services\PushService::aktif(Ctx::uid(), Ctx::$sesi['perangkat_id'] ? (int) Ctx::$sesi['perangkat_id'] : null)) {
                throw new BusinessException('NOTIFIKASI_MATI', 'Notifikasi di HP ini belum aktif.', 409);
            }
            $now = ClockService::fmt();
            \App\Services\NotifikasiService::kirim($this->proyek(), Ctx::uid(), 'TES', 'Tes notifikasi berhasil', 'HP Anda siap menerima cek kehadiran.', ['url' => '/'], 'TINGGI', 'tes:' . Ctx::uid());

            return $this->ok(['sejak' => $now]);
        });
    }

    public function pushStatus()
    {
        return $this->run(function () {
            $r = db_connect()->table('push_subscription')->selectMax('terakhir_tampil_at')->where(['pengguna_id' => Ctx::uid(), 'perangkat_id' => Ctx::$sesi['perangkat_id'], 'aktif' => 1])->get()->getRowArray();

            return $this->ok(['terakhir_tampil_at' => $r['terakhir_tampil_at'] ?? null]);
        });
    }
}
