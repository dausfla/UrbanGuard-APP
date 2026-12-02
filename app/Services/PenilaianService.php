<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use App\Support\Tx;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Penilaian kinerja (PRD §13).
 * - Periode: tanggal 26 s.d. 25 bulan berikutnya. Kunci periode = 'YYYY-MM' dari BULAN BERAKHIRNYA
 *   (26 Nov 2026 – 25 Des 2026 = '2026-12'). Periode pertama mulai `penilaian.periode_pertama`.
 * - Tiap periode mulai 100 poin (jumlah bobot aspek A–E). Skor aspek = bobot − poin temuan, minimal 0.
 * - Kategori: A ≥ 90, B ≥ 75, C ≥ 60, D < 60.
 * - Klarifikasi ≤ 3 hari sejak temuan dicatat; keputusan batal/kurangi hanya Superadmin (GM) dengan alasan tertulis.
 */
class PenilaianService
{
    public const SUMBER_BUKTI = [
        'DATA_APLIKASI' => 'Data aplikasi Urban Guard', 'ADUAN_PENGHUNI' => 'Aduan penghuni',
        'KESAKSIAN_MANAJEMEN' => 'Kesaksian manajemen / backoffice', 'CCTV' => 'Rekaman CCTV',
        'WHATSAPP' => 'Percakapan WhatsApp', 'BUKU' => 'Buku Paket / buku tamu / formulir', 'SAKSI_LAIN' => 'Keterangan saksi lain',
    ];

    /* ===================== periode ===================== */

    public static function periodeDari(string $waktu): string
    {
        $d = ClockService::parse(substr($waktu, 0, 10) . ' 12:00:00');
        if ((int) $d->format('d') >= 26) {
            $d = $d->modify('first day of next month');
        }

        return $d->format('Y-m');
    }

    /** @return array{0:string,1:string} [mulai 'Y-m-26 00:00:00' bulan sebelumnya, selesai 'Y-m-25 23:59:59'] */
    public static function rentang(string $periode): array
    {
        $akhir = ClockService::parse($periode . '-25 00:00:00');
        $awal  = $akhir->modify('first day of previous month')->format('Y-m') . '-26 00:00:00';

        return [$awal, $periode . '-25 23:59:59'];
    }

    public static function label(string $periode): string
    {
        $bln = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        [$a, $b] = self::rentang($periode);

        return '26 ' . $bln[(int) substr($a, 5, 2)] . ' – 25 ' . $bln[(int) substr($b, 5, 2)] . ' ' . substr($b, 0, 4);
    }

    public static function periodePertama(int $pid): string
    {
        return (string) (SettingService::get('penilaian.periode_pertama', '2026-11-26', $pid) ?: '2026-11-26');
    }

    /** Daftar periode dari periode pertama s.d. periode berjalan (terbaru dulu). */
    public static function daftarPeriode(int $pid): array
    {
        $awal = self::periodeDari(self::periodePertama($pid));
        $kini = self::periodeDari(ClockService::fmt());
        $out  = [];
        for ($p = $kini; $p >= $awal; $p = ClockService::parse($p . '-01 00:00:00')->modify('-1 month')->format('Y-m')) {
            $out[] = ['periode' => $p, 'label' => self::label($p), 'berjalan' => $p === $kini];
            if (count($out) > 36) {
                break;
            }
        }

        return $out ?: [['periode' => $kini, 'label' => self::label($kini), 'berjalan' => true]];
    }

    public static function kategori(float $total): string
    {
        return $total >= 90 ? 'A' : ($total >= 75 ? 'B' : ($total >= 60 ? 'C' : 'D'));
    }

    public const NAMA_KATEGORI = ['A' => 'Sangat Baik', 'B' => 'Baik', 'C' => 'Perlu Perbaikan', 'D' => 'Buruk'];

    /** Nama temuan versi pendek untuk notifikasi & layar satpam (katalog memakai nama resmi yang panjang). */
    public const NAMA_PENDEK = [
        'T-01' => 'Terlambat datang (≤ 15 menit)', 'T-02' => 'Terlambat datang (> 15 menit)', 'T-03' => 'Tidak masuk kerja (mangkir)',
        'T-04' => 'Serah terima tidak segera diterima', 'T-05' => 'Laporan terlambat', 'T-06' => 'Laporan tidak dikirim',
        'T-07' => 'Patroli lebih dari 30 menit', 'T-08' => 'Tidak menanggapi izin rekan', 'T-09' => 'Lokasi tidak sesuai',
        'T-10' => 'Meninggalkan pos', 'T-11' => 'Tidur saat bertugas', 'T-12' => 'Tidak memeriksa orang/kendaraan masuk',
        'T-13' => 'Membiarkan orang masuk gedung', 'T-14' => 'Buku paket/tamu tidak lengkap', 'T-15' => 'Paket hilang',
        'T-16' => 'Instruksi tidak dijalankan', 'T-17' => 'Seragam, sikap, atau aduan penghuni', 'T-18' => 'Laporan palsu',
        'T-19' => 'Pelanggaran sangat berat', 'T-20' => 'Cek kehadiran tidak dijawab', 'T-21' => 'Mengerjakan area pos lain',
    ];

    public static function namaPendek(string $kode, ?string $cadangan = null): string
    {
        return self::NAMA_PENDEK[$kode] ?? ($cadangan ?: $kode);
    }

    private static function poin(float $p): string
    {
        return rtrim(rtrim(number_format($p, 2, ',', ''), '0'), ',');
    }

    /* ===================== mencatat temuan ===================== */

    /**
     * Catat temuan. Untuk temuan OTOMATIS dipakai `dedupe` (idempoten) dan galat periode-tertutup diabaikan.
     *
     * @param array{rujukan_tipe?:string,rujukan_id?:int,jadwal_id?:int,narasi?:string,dedupe?:string,oleh?:int,sumber_bukti?:string} $o
     */
    public static function catat(int $pid, int $uid, string $kode, string $waktu, array $o = []): ?int
    {
        $db = db_connect();
        if ($waktu < self::periodePertama($pid)) {
            return null; // sebelum penilaian berlaku
        }
        $k = $db->table('katalog_temuan')->where(['proyek_id' => $pid, 'kode' => $kode])->get()->getRowArray();
        if (! $k || ! (int) $k['aktif']) {
            if (empty($o['oleh'])) {
                return null; // otomatis: jenis nonaktif → tidak dicatat
            }
            throw new BusinessException('JENIS_TEMUAN', 'Jenis temuan tidak ditemukan / nonaktif.', 422);
        }
        if (! empty($o['dedupe']) && ($ada = $db->table('temuan')->select('id')->where('dedupe_key', $o['dedupe'])->get()->getRowArray())) {
            return (int) $ada['id'];
        }
        $adaptasi = SettingService::get('penilaian.masa_adaptasi_sampai', null, $pid);
        $masaAdaptasi = $adaptasi && substr($waktu, 0, 10) <= $adaptasi;
        $poin = (float) $k['poin'];
        $row = [
            'proyek_id' => $pid, 'pengguna_id' => $uid, 'katalog_id' => $k['id'], 'kode' => $k['kode'], 'aspek' => $k['aspek'], 'tingkat' => $k['tingkat'],
            'poin_katalog' => $poin, 'poin_efektif' => $masaAdaptasi ? 0 : $poin, 'sumber' => empty($o['oleh']) ? 'OTOMATIS' : 'MANUAL',
            'sumber_bukti' => $o['sumber_bukti'] ?? (empty($o['oleh']) ? 'DATA_APLIKASI' : null),
            'status' => 'AKTIF', 'periode' => self::periodeDari($waktu), 'tanggal_kejadian' => $waktu,
            'jadwal_id' => $o['jadwal_id'] ?? null, 'rujukan_tipe' => $o['rujukan_tipe'] ?? null, 'rujukan_id' => $o['rujukan_id'] ?? null,
            'narasi' => $o['narasi'] ?? null, 'masa_adaptasi' => $masaAdaptasi ? 1 : 0, 'dedupe_key' => $o['dedupe'] ?? null,
            'dibuat_oleh' => $o['oleh'] ?? null, 'dibuat_at' => ClockService::fmt(),
        ];
        try {
            $db->table('temuan')->insert($row);
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'PERIODE_SUDAH_DITUTUP')) {
                if (empty($o['oleh'])) {
                    return null;
                }
                throw new BusinessException('PERIODE_DITUTUP', 'Periode penilaian ini sudah ditutup.', 409);
            }
            if (str_contains($e->getMessage(), 'Duplicate') && ! empty($o['dedupe'])) {
                return (int) $db->table('temuan')->select('id')->where('dedupe_key', $o['dedupe'])->get()->getRow()->id;
            }
            throw $e;
        }
        $id = (int) $db->insertID();
        $p = (float) $row['poin_efektif'];
        $hari = SettingService::int('klarifikasi.batas_hari', 3, $pid);
        $batas = NotifikasiService::waktu(ClockService::plus(ClockService::fmt(), "+{$hari} days"), false);
        NotifikasiService::kirim($pid, $uid, 'TEMUAN_BARU', 'Temuan: ' . self::namaPendek($k['kode'], $k['nama']) . ($p > 0 ? ' (−' . self::poin($p) . ')' : ''),
            NotifikasiService::waktu($waktu) . '. ' . ($p > 0 ? '' : ($masaAdaptasi ? 'Masa adaptasi, tidak mengurangi poin. ' : 'Tidak mengurangi poin. ')) . "Bisa diklarifikasi sampai {$batas} di menu Nilai.", ['url' => '/#nilai', 'temuan_id' => $id]);

        return $id;
    }

    /** Temuan manual oleh Superadmin. Sumber bukti, uraian, dan lampiran OPSIONAL (keputusan PO 29 Nov 2026). */
    public static function catatManual(int $pid, array $in, array $files): array
    {
        $uid = (int) ($in['pengguna_id'] ?? 0);
        $kode = (string) ($in['kode'] ?? '');
        $waktu = trim((string) ($in['waktu'] ?? ''));
        $sumber = (string) ($in['sumber_bukti'] ?? '');
        $narasi = \App\Support\Catatan::atauNull($in['narasi'] ?? '', 5000);
        $db = db_connect();
        $u = $db->query("SELECT p.id, p.nama_lengkap FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.id=? AND p.peran='SATPAM' AND p.deleted_at IS NULL", [$pid, $uid])->getRowArray();
        if (! $u) {
            throw new BusinessException('SATPAM', 'Pilih satpam.', 422);
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $waktu)) {
            throw new BusinessException('WAKTU', 'Isi tanggal & jam kejadian.', 422);
        }
        $waktu = str_replace('T', ' ', substr($waktu, 0, 16)) . ':00';
        if ($waktu > ClockService::fmt()) {
            throw new BusinessException('WAKTU', 'Waktu kejadian tidak boleh di masa depan.', 422);
        }
        if ($waktu < self::periodePertama($pid)) {
            throw new BusinessException('WAKTU', 'Waktu kejadian sebelum periode penilaian pertama.', 422);
        }
        if ($sumber !== '' && ! isset(self::SUMBER_BUKTI[$sumber])) {
            throw new BusinessException('SUMBER_BUKTI', 'Sumber bukti tidak dikenal.', 422);
        }
        $sumber = $sumber !== '' ? $sumber : null;
        $files = array_values(array_filter($files, fn ($f) => $f instanceof UploadedFile && $f->isValid()));
        $berkas = [];
        foreach (array_slice($files, 0, 5) as $f) {
            $berkas[] = FotoService::simpan($f, 'BUKTI', ['watermark' => 'BUKTI TEMUAN']);
        }

        return Tx::run(function ($db) use ($pid, $uid, $kode, $waktu, $sumber, $narasi, $berkas) {
            $id = self::catat($pid, $uid, $kode, $waktu, ['narasi' => $narasi, 'oleh' => Ctx::uid(), 'sumber_bukti' => $sumber]);
            foreach ($berkas as $b) {
                $db->table('lampiran')->insert(['proyek_id' => $pid, 'pemilik_tipe' => 'TEMUAN', 'pemilik_id' => $id, 'berkas_id' => $b]);
            }
            AuditService::log('TEMUAN_DICATAT', 'temuan', $id, null, ['kode' => $kode, 'pengguna_id' => $uid, 'sumber_bukti' => $sumber], $narasi, $pid);

            return self::ringkas($db->table('temuan')->where('id', $id)->get()->getRowArray());
        });
    }

    /* ===================== klarifikasi & keputusan ===================== */

    public static function klarifikasi(int $temuanId, string $narasi): array
    {
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;
        $narasi = trim($narasi);
        if (mb_strlen($narasi) < 10) {
            throw new BusinessException('NARASI', 'Tulis klarifikasi minimal 10 karakter.', 422);
        }
        $db = db_connect();
        $t = $db->table('temuan')->where(['id' => $temuanId, 'pengguna_id' => $uid])->get()->getRowArray();
        if (! $t) {
            throw new BusinessException('TEMUAN_TIDAK_ADA', 'Temuan tidak ditemukan.', 404);
        }
        if ($t['status'] !== 'AKTIF') {
            throw new BusinessException('SUDAH_DIPUTUSKAN', 'Temuan ini sudah diputuskan.', 409);
        }
        if ($db->table('klarifikasi')->where('temuan_id', $temuanId)->countAllResults()) {
            throw new BusinessException('SUDAH_DIAJUKAN', 'Klarifikasi untuk temuan ini sudah diajukan.', 409);
        }
        $hari = SettingService::int('klarifikasi.batas_hari', 3, $pid);
        $batas = ClockService::plus($t['dibuat_at'], "+{$hari} days");
        if (ClockService::fmt() > $batas) {
            throw new BusinessException('LEWAT_BATAS', "Batas klarifikasi {$hari} hari sudah lewat — temuan dianggap diterima.", 409);
        }
        $db->table('klarifikasi')->insert(['proyek_id' => $pid, 'temuan_id' => $temuanId, 'pengguna_id' => $uid, 'narasi' => $narasi, 'diajukan_at' => ClockService::fmt(), 'status' => 'MENUNGGU']);
        NotifikasiService::kirim($pid, NotifikasiService::adminIds($pid), 'KLARIFIKASI_MASUK', 'Klarifikasi dari ' . Ctx::$user['nama_lengkap'], self::namaPendek($t['kode']) . ': “' . mb_substr($narasi, 0, 120) . '”', ['url' => '/admin#penilaian'], 'TINGGI');

        return self::ringkas($db->table('temuan')->where('id', $temuanId)->get()->getRowArray());
    }

    /** Keputusan GM/Superadmin: TETAP / KURANGI (poin baru) / BATALKAN. Alasan opsional (kosong = "Tanpa catatan"). */
    public static function putuskan(int $temuanId, string $aksi, ?float $poinBaru, string $alasan): array
    {
        $pid = (int) Ctx::$proyekId;
        $alasan = \App\Support\Catatan::atau($alasan);
        if (! in_array($aksi, ['TETAP', 'KURANGI', 'BATALKAN'], true)) {
            throw new BusinessException('AKSI', 'Pilih: tetap, kurangi, atau batalkan.', 422);
        }

        return Tx::run(function ($db) use ($temuanId, $aksi, $poinBaru, $alasan, $pid) {
            $t = $db->query('SELECT * FROM temuan WHERE id=? AND proyek_id=? FOR UPDATE', [$temuanId, $pid])->getRowArray();
            if (! $t) {
                throw new BusinessException('TEMUAN_TIDAK_ADA', 'Temuan tidak ditemukan.', 404);
            }
            if ($t['status'] === 'DIBATALKAN') {
                throw new BusinessException('SUDAH_DIBATALKAN', 'Temuan sudah dibatalkan.', 409);
            }
            $lama = (float) $t['poin_efektif'];
            $baru = match ($aksi) {
                'TETAP' => $lama,
                'BATALKAN' => 0.0,
                'KURANGI' => $poinBaru === null || $poinBaru < 0 || $poinBaru >= $lama ? throw new BusinessException('POIN', 'Poin baru harus 0 sampai kurang dari ' . $lama . '.', 422) : round($poinBaru, 2),
            };
            try {
                $db->table('temuan')->where('id', $temuanId)->update(['poin_efektif' => $baru, 'status' => $aksi === 'BATALKAN' ? 'DIBATALKAN' : ($aksi === 'KURANGI' ? 'DIKURANGI' : $t['status'])]);
            } catch (\Throwable $e) {
                if (str_contains($e->getMessage(), 'PERIODE_SUDAH_DITUTUP')) {
                    throw new BusinessException('PERIODE_DITUTUP', 'Periode penilaian ini sudah ditutup.', 409);
                }
                throw $e;
            }
            $db->table('keputusan_temuan')->insert(['proyek_id' => $pid, 'temuan_id' => $temuanId, 'tipe' => 'KEPUTUSAN', 'aksi' => $aksi, 'poin_sebelum' => $lama, 'poin_sesudah' => $baru, 'alasan' => $alasan, 'oleh' => Ctx::uid(), 'dibuat_at' => ClockService::fmt()]);
            $db->table('klarifikasi')->where('temuan_id', $temuanId)->update(['status' => 'DIPUTUSKAN', 'catatan_admin' => $alasan, 'catatan_admin_oleh' => Ctx::uid()]);
            AuditService::log('TEMUAN_DIPUTUSKAN', 'temuan', $temuanId, ['poin' => $lama], ['aksi' => $aksi, 'poin' => $baru], $alasan, $pid);
            $judul = ['TETAP' => 'Temuan tetap berlaku', 'KURANGI' => 'Poin temuan dikurangi', 'BATALKAN' => 'Temuan dibatalkan'][$aksi];
            $isi = self::namaPendek($t['kode']) . ' (' . NotifikasiService::waktu($t['tanggal_kejadian'], false) . ')'
                . ['TETAP' => '.', 'KURANGI' => ': −' . self::poin($lama) . ' menjadi −' . self::poin($baru) . '.', 'BATALKAN' => ': poin dikembalikan.'][$aksi]
                . ($alasan !== \App\Support\Catatan::KOSONG ? ' Catatan: ' . mb_substr($alasan, 0, 120) : '');
            NotifikasiService::kirim($pid, (int) $t['pengguna_id'], 'TEMUAN_DIPUTUSKAN', $judul, $isi, ['url' => '/#nilai']);

            return self::ringkas($db->table('temuan')->where('id', $temuanId)->get()->getRowArray());
        });
    }

    /* ===================== kembalikan ke 100 (per satpam) ===================== */

    /**
     * Batalkan sekaligus semua temuan berpoin milik satu satpam pada satu periode terbuka → nilai kembali 100.
     * Tiap temuan tetap ada (status Dibatalkan + keputusan_temuan), plus satu audit NILAI_DIKEMBALIKAN
     * yang menyimpan keadaan sebelumnya sehingga bisa diurungkan.
     */
    public static function kembalikan100(int $pid, int $uid, string $periode, mixed $alasan = ''): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $periode)) {
            throw new BusinessException('PERIODE', 'Periode tidak valid.', 422);
        }
        $alasan = \App\Support\Catatan::atau($alasan);
        $db = db_connect();
        $u = $db->query("SELECT p.id, p.nama_lengkap FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.id=? AND p.peran='SATPAM'", [$pid, $uid])->getRowArray()
            ?? throw new BusinessException('SATPAM', 'Satpam tidak ditemukan.', 404);
        if ($db->table('penilaian_bulanan')->where(['proyek_id' => $pid, 'pengguna_id' => $uid, 'periode' => $periode, 'status' => 'DITUTUP'])->countAllResults()) {
            throw new BusinessException('PERIODE_DITUTUP', 'Periode ini sudah tutup buku, nilainya tidak bisa diubah.', 409);
        }
        $sebelum = self::nilai($pid, $uid, $periode)['total'];

        return Tx::run(function ($db) use ($pid, $uid, $periode, $alasan, $u, $sebelum) {
            $rows = $db->query("SELECT id, status, poin_efektif FROM temuan WHERE proyek_id=? AND pengguna_id=? AND periode=? AND status IN ('AKTIF','DIKURANGI') AND poin_efektif > 0 FOR UPDATE", [$pid, $uid, $periode])->getResultArray();
            if (! $rows) {
                throw new BusinessException('SUDAH_100', $u['nama_lengkap'] . ' tidak punya temuan berpoin pada periode ini.', 409);
            }
            $now = ClockService::fmt();
            $ids = array_map(fn ($r) => (int) $r['id'], $rows);
            $klar = array_map('intval', array_column($db->table('klarifikasi')->select('id')->whereIn('temuan_id', $ids)->where('status', 'MENUNGGU')->get()->getResultArray(), 'id'));
            foreach ($rows as $r) {
                $db->table('temuan')->where('id', $r['id'])->update(['status' => 'DIBATALKAN', 'poin_efektif' => 0]);
                $db->table('keputusan_temuan')->insert(['proyek_id' => $pid, 'temuan_id' => $r['id'], 'tipe' => 'KEPUTUSAN', 'aksi' => 'BATALKAN', 'poin_sebelum' => $r['poin_efektif'], 'poin_sesudah' => 0,
                    'alasan' => 'Kembalikan ke 100: ' . $alasan, 'oleh' => Ctx::uid(), 'dibuat_at' => $now]);
            }
            if ($klar) {
                $db->table('klarifikasi')->whereIn('id', $klar)->update(['status' => 'DIPUTUSKAN', 'catatan_admin' => 'Nilai dikembalikan ke 100', 'catatan_admin_oleh' => Ctx::uid()]);
            }
            $db->table('audit_log')->insert([
                'proyek_id' => $pid, 'aktor_id' => Ctx::$user['id'] ?? null, 'aktor_peran' => Ctx::$user['peran'] ?? null, 'aksi' => 'NILAI_DIKEMBALIKAN',
                'entitas_tipe' => 'pengguna', 'entitas_id' => $uid, 'sebelum_json' => json_encode(['periode' => $periode, 'total' => $sebelum, 'temuan' => $rows, 'klarifikasi' => $klar]),
                'sesudah_json' => json_encode(['total' => 100, 'jumlah_temuan' => count($rows)]), 'alasan' => mb_substr($alasan, 0, 500),
                'ip' => Ctx::$ip, 'user_agent' => substr((string) service('request')->getUserAgent(), 0, 255), 'dibuat_at' => $now,
            ]);
            $aid = (int) $db->insertID();
            NotifikasiService::kirim($pid, $uid, 'NILAI_DIKEMBALIKAN', 'Nilai Anda kembali 100', count($rows) . ' temuan periode ' . self::label($periode) . ' dibatalkan.', ['url' => '/#nilai']);

            return ['pemulihan_id' => $aid, 'jumlah_temuan' => count($rows), 'nilai_sebelum' => $sebelum, 'nilai' => 100.0];
        });
    }

    /** Urungkan "kembalikan ke 100": temuan yang dibatalkan oleh pemulihan itu kembali seperti semula. */
    public static function urungkan100(int $pid, int $auditId): array
    {
        $db = db_connect();
        $a = $db->table('audit_log')->where(['id' => $auditId, 'proyek_id' => $pid, 'aksi' => 'NILAI_DIKEMBALIKAN'])->get()->getRowArray()
            ?? throw new BusinessException('TIDAK_ADA', 'Data pengembalian nilai tidak ditemukan.', 404);
        if ($db->table('audit_log')->where(['aksi' => 'NILAI_DIURUNGKAN', 'entitas_tipe' => 'audit_log', 'entitas_id' => $auditId])->countAllResults()) {
            throw new BusinessException('SUDAH_DIURUNGKAN', 'Pengembalian ini sudah diurungkan.', 409);
        }
        $x = json_decode($a['sebelum_json'], true);
        $uid = (int) $a['entitas_id'];
        if ($db->table('penilaian_bulanan')->where(['proyek_id' => $pid, 'pengguna_id' => $uid, 'periode' => $x['periode'], 'status' => 'DITUTUP'])->countAllResults()) {
            throw new BusinessException('PERIODE_DITUTUP', 'Periode ini sudah tutup buku.', 409);
        }

        return Tx::run(function ($db) use ($pid, $a, $x, $uid, $auditId) {
            $now = ClockService::fmt();
            $n = 0;
            foreach ($x['temuan'] as $t) {
                $cur = $db->query('SELECT status FROM temuan WHERE id=? FOR UPDATE', [$t['id']])->getRowArray();
                if (($cur['status'] ?? '') !== 'DIBATALKAN') {
                    continue; // sudah diubah lagi sesudahnya: biarkan
                }
                $db->table('temuan')->where('id', $t['id'])->update(['status' => $t['status'], 'poin_efektif' => $t['poin_efektif']]);
                $db->table('keputusan_temuan')->insert(['proyek_id' => $pid, 'temuan_id' => $t['id'], 'tipe' => 'KEPUTUSAN', 'aksi' => 'TETAP', 'poin_sebelum' => 0, 'poin_sesudah' => $t['poin_efektif'],
                    'alasan' => 'Urungkan "Kembalikan ke 100"', 'oleh' => Ctx::uid(), 'dibuat_at' => $now]);
                $n++;
            }
            if (! empty($x['klarifikasi'])) {
                $db->table('klarifikasi')->whereIn('id', $x['klarifikasi'])->update(['status' => 'MENUNGGU', 'catatan_admin' => null, 'catatan_admin_oleh' => null]);
            }
            AuditService::log('NILAI_DIURUNGKAN', 'audit_log', $auditId, null, ['pengguna_id' => $uid, 'temuan_dipulihkan' => $n], null, $pid);
            NotifikasiService::kirim($pid, $uid, 'NILAI_DIURUNGKAN', 'Nilai Anda kembali seperti semula', 'Temuan periode ' . self::label($x['periode']) . ' berlaku lagi.', ['url' => '/#nilai']);

            return ['pengguna_id' => $uid, 'temuan_dipulihkan' => $n, 'nilai' => self::nilai($pid, $uid, $x['periode'])['total']];
        });
    }

    /** Pengembalian ke 100 terakhir yang masih bisa diurungkan (untuk tombol di rincian nilai). */
    public static function pengembalianTerakhir(int $pid, int $uid, string $periode): ?array
    {
        $db = db_connect();
        foreach ($db->query("SELECT a.id, a.dibuat_at, a.sebelum_json, u.nama_lengkap AS oleh FROM audit_log a LEFT JOIN pengguna u ON u.id=a.aktor_id
                             WHERE a.proyek_id=? AND a.aksi='NILAI_DIKEMBALIKAN' AND a.entitas_tipe='pengguna' AND a.entitas_id=? ORDER BY a.id DESC LIMIT 5", [$pid, $uid])->getResultArray() as $r) {
            $x = json_decode($r['sebelum_json'], true);
            if (($x['periode'] ?? '') !== $periode) {
                continue;
            }
            if ($db->table('audit_log')->where(['aksi' => 'NILAI_DIURUNGKAN', 'entitas_tipe' => 'audit_log', 'entitas_id' => $r['id']])->countAllResults()) {
                return null;
            }

            return ['id' => (int) $r['id'], 'waktu' => $r['dibuat_at'], 'oleh' => $r['oleh'], 'nilai_sebelum' => $x['total'], 'jumlah_temuan' => count($x['temuan'])];
        }

        return null;
    }

    /* ===================== nilai & rekap ===================== */

    private static function aspek(int $pid): array
    {
        return db_connect()->table('aspek_penilaian')->where('proyek_id', $pid)->orderBy('kode')->get()->getResultArray();
    }

    /** Nilai satu satpam pada satu periode (snapshot bila sudah ditutup). */
    public static function nilai(int $pid, int $uid, string $periode): array
    {
        $db = db_connect();
        $tutup = $db->table('penilaian_bulanan')->where(['proyek_id' => $pid, 'pengguna_id' => $uid, 'periode' => $periode, 'status' => 'DITUTUP'])->get()->getRowArray();
        $potong = [];
        foreach ($db->query("SELECT aspek, SUM(poin_efektif) p, COUNT(*) n FROM temuan WHERE proyek_id=? AND pengguna_id=? AND periode=? AND status<>'DIBATALKAN' GROUP BY aspek", [$pid, $uid, $periode])->getResultArray() as $r) {
            $potong[$r['aspek'] ?? '-'] = (float) $r['p'];
        }
        $aspek = [];
        $total = 0.0;
        foreach (self::aspek($pid) as $a) {
            $bobot = (float) $a['bobot'];
            $skor = $tutup ? (float) $tutup['skor_' . strtolower($a['kode'])] : max(0, $bobot - ($potong[$a['kode']] ?? 0));
            $aspek[] = ['kode' => $a['kode'], 'nama' => $a['nama'], 'bobot' => $bobot, 'skor' => $skor, 'potong' => $potong[$a['kode']] ?? 0.0];
            $total += $skor;
        }
        if ($tutup) {
            $total = (float) $tutup['total'];
        }
        $jml = $db->query("SELECT COUNT(*) n, SUM(t.status='AKTIF' AND k.id IS NULL AND t.dibuat_at > ?) bisa_klarifikasi, SUM(k.status='MENUNGGU') klarifikasi_menunggu
                           FROM temuan t LEFT JOIN klarifikasi k ON k.temuan_id=t.id WHERE t.proyek_id=? AND t.pengguna_id=? AND t.periode=? AND t.status<>'DIBATALKAN'",
            [ClockService::plus(ClockService::fmt(), '-' . SettingService::int('klarifikasi.batas_hari', 3, $pid) . ' days'), $pid, $uid, $periode])->getRowArray();
        $kat = $tutup['kategori'] ?? self::kategori($total);

        return [
            'periode' => $periode, 'label' => self::label($periode), 'ditutup' => (bool) $tutup,
            'total' => round($total, 2), 'kategori' => $kat, 'kategori_nama' => self::NAMA_KATEGORI[$kat],
            'aspek' => $aspek, 'jumlah_temuan' => (int) ($jml['n'] ?? 0),
            'bisa_klarifikasi' => (int) ($jml['bisa_klarifikasi'] ?? 0), 'klarifikasi_menunggu' => (int) ($jml['klarifikasi_menunggu'] ?? 0),
            'peringkat' => $tutup['peringkat'] ?? null,
        ];
    }

    public static function daftarTemuan(int $pid, int $uid, string $periode): array
    {
        $db = db_connect();
        $hari = SettingService::int('klarifikasi.batas_hari', 3, $pid);
        $now = ClockService::fmt();
        $rows = $db->query(
            "SELECT t.*, k.nama, k2.narasi AS klar_narasi, k2.diajukan_at AS klar_at, k2.status AS klar_status, k2.catatan_admin,
                    u.nama_lengkap AS oleh_nama
             FROM temuan t JOIN katalog_temuan k ON k.id=t.katalog_id LEFT JOIN klarifikasi k2 ON k2.temuan_id=t.id LEFT JOIN pengguna u ON u.id=t.dibuat_oleh
             WHERE t.proyek_id=? AND t.pengguna_id=? AND t.periode=? ORDER BY t.tanggal_kejadian DESC, t.id DESC",
            [$pid, $uid, $periode]
        )->getResultArray();
        $out = [];
        foreach ($rows as $r) {
            $batas = ClockService::plus($r['dibuat_at'], "+{$hari} days");
            $x = self::ringkas($r) + [
                'nama' => $r['nama'], 'oleh' => $r['oleh_nama'], 'batas_klarifikasi' => $batas,
                'boleh_klarifikasi' => $r['status'] === 'AKTIF' && ! $r['klar_status'] && $now <= $batas,
                'klarifikasi' => $r['klar_status'] ? ['narasi' => $r['klar_narasi'], 'diajukan_at' => $r['klar_at'], 'status' => $r['klar_status'], 'catatan' => $r['catatan_admin']] : null,
                'keputusan' => $db->query('SELECT aksi, poin_sebelum, poin_sesudah, alasan, dibuat_at FROM keputusan_temuan WHERE temuan_id=? ORDER BY id DESC LIMIT 1', [$r['id']])->getRowArray() ?: null,
                'lampiran' => array_map('intval', array_column($db->query("SELECT berkas_id FROM lampiran WHERE pemilik_tipe='TEMUAN' AND pemilik_id=?", [$r['id']])->getResultArray(), 'berkas_id')),
            ];
            $out[] = $x;
        }

        return $out;
    }

    /** Rekap semua satpam (aktif / punya jadwal atau temuan di periode itu), urut nilai terendah dulu. */
    public static function rekap(int $pid, string $periode): array
    {
        $db = db_connect();
        [$a, $b] = self::rentang($periode);
        $orang = $db->query(
            "SELECT DISTINCT p.id, p.nama_lengkap, p.username FROM pengguna p JOIN akses_proyek ap ON ap.pengguna_id=p.id AND ap.proyek_id=?
             WHERE p.peran='SATPAM' AND (p.deleted_at IS NULL
                OR EXISTS (SELECT 1 FROM temuan t WHERE t.pengguna_id=p.id AND t.periode=?)
                OR EXISTS (SELECT 1 FROM jadwal j WHERE j.pengguna_id=p.id AND j.tanggal BETWEEN ? AND ?))
             ORDER BY p.nama_lengkap",
            [$pid, $periode, substr($a, 0, 10), substr($b, 0, 10)]
        )->getResultArray();
        $out = [];
        foreach ($orang as $o) {
            $n = self::nilai($pid, (int) $o['id'], $periode);
            $out[] = ['pengguna_id' => (int) $o['id'], 'nama' => $o['nama_lengkap'], 'username' => $o['username']] + $n + ['tindak_lanjut' => self::tindakLanjut($pid, (int) $o['id'], $periode, $n['kategori'])];
        }
        usort($out, fn ($x, $y) => $x['total'] <=> $y['total'] ?: strcmp($x['nama'], $y['nama']));

        return $out;
    }

    /** §13.4: rekomendasi tindak lanjut dari kategori + SP yang masih berlaku + kategori periode sebelumnya. */
    public static function tindakLanjut(int $pid, int $uid, string $periode, string $kat): string
    {
        if ($kat === 'A' || $kat === 'B') {
            return $kat === 'A' ? 'Dipertahankan.' : 'Dipertahankan, dengan catatan perbaikan bila ada.';
        }
        $db = db_connect();
        [, $akhir] = self::rentang($periode);
        $sp = $db->query("SELECT tingkat FROM sp WHERE proyek_id=? AND pengguna_id=? AND tingkat IN ('SP1','SP2','SP3') AND dibatalkan_at IS NULL AND (berlaku_sampai IS NULL OR berlaku_sampai >= ?) ORDER BY FIELD(tingkat,'SP3','SP2','SP1') LIMIT 1", [$pid, $uid, substr($akhir, 0, 10)])->getRowArray();
        $naik = ['' => 'SP 1', 'SP1' => 'SP 2', 'SP2' => 'SP 3 (PHK)', 'SP3' => 'SP 3 (PHK)'][$sp['tingkat'] ?? ''];
        if ($kat === 'D') {
            return 'Surat Peringatan: ' . $naik . ($sp ? ' (naik dari ' . $sp['tingkat'] . ' yang masih berlaku).' : '.');
        }
        $sebelum = ClockService::parse($periode . '-01 00:00:00')->modify('-1 month')->format('Y-m');
        $katLalu = $db->table('penilaian_bulanan')->select('kategori')->where(['proyek_id' => $pid, 'pengguna_id' => $uid, 'periode' => $sebelum, 'status' => 'DITUTUP'])->get()->getRow()->kategori ?? null;

        return $katLalu === 'C'
            ? 'Kategori C dua periode berturut-turut: ' . $naik . '.'
            : 'Teguran tertulis dan pembinaan oleh manajemen.';
    }

    /** Klarifikasi yang menunggu keputusan (semua periode terbuka). */
    public static function antreanKlarifikasi(int $pid): array
    {
        return db_connect()->query(
            "SELECT k.id, k.temuan_id, k.narasi, k.diajukan_at, t.kode, kt.nama, t.poin_efektif, t.tanggal_kejadian, t.periode, u.nama_lengkap AS satpam, t.pengguna_id
             FROM klarifikasi k JOIN temuan t ON t.id=k.temuan_id JOIN katalog_temuan kt ON kt.id=t.katalog_id JOIN pengguna u ON u.id=t.pengguna_id
             WHERE k.proyek_id=? AND k.status='MENUNGGU' ORDER BY k.diajukan_at",
            [$pid]
        )->getResultArray();
    }

    /** Tutup buku: simpan skor akhir, kategori, peringkat; temuan periode itu terkunci (trigger DB). */
    public static function tutupBuku(int $pid, string $periode): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $periode)) {
            throw new BusinessException('PERIODE', 'Periode tidak valid.', 422);
        }
        [, $akhir] = self::rentang($periode);
        if (ClockService::fmt() <= $akhir) {
            throw new BusinessException('BELUM_BERAKHIR', 'Periode ini belum berakhir (sampai ' . substr($akhir, 0, 10) . ').', 409);
        }
        $db = db_connect();
        if ($db->table('penilaian_bulanan')->where(['proyek_id' => $pid, 'periode' => $periode, 'status' => 'DITUTUP'])->countAllResults()) {
            throw new BusinessException('SUDAH_DITUTUP', 'Periode ini sudah ditutup.', 409);
        }
        $menunggu = $db->query("SELECT COUNT(*) n FROM klarifikasi k JOIN temuan t ON t.id=k.temuan_id WHERE t.proyek_id=? AND t.periode=? AND k.status='MENUNGGU'", [$pid, $periode])->getRow()->n;
        if ($menunggu) {
            throw new BusinessException('KLARIFIKASI_MENUNGGU', "Masih ada {$menunggu} klarifikasi yang belum diputuskan.", 409);
        }
        $rekap = self::rekap($pid, $periode);
        $aspek = self::aspek($pid);

        return Tx::run(function ($db) use ($pid, $periode, $rekap, $aspek) {
            $now = ClockService::fmt();
            $urut = $rekap;
            usort($urut, fn ($x, $y) => $y['total'] <=> $x['total']);
            $rank = [];
            foreach ($urut as $i => $r) {
                $rank[$r['pengguna_id']] = $i + 1;
            }
            foreach ($rekap as $r) {
                $skor = array_column($r['aspek'], 'skor', 'kode');
                $db->query(
                    "INSERT INTO penilaian_bulanan (proyek_id,pengguna_id,periode,skor_a,skor_b,skor_c,skor_d,skor_e,total,kategori,peringkat,bobot_json,status,ditutup_oleh,ditutup_at)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'DITUTUP',?,?)
                     ON DUPLICATE KEY UPDATE skor_a=VALUES(skor_a),skor_b=VALUES(skor_b),skor_c=VALUES(skor_c),skor_d=VALUES(skor_d),skor_e=VALUES(skor_e),total=VALUES(total),
                       kategori=VALUES(kategori),peringkat=VALUES(peringkat),bobot_json=VALUES(bobot_json),status='DITUTUP',ditutup_oleh=VALUES(ditutup_oleh),ditutup_at=VALUES(ditutup_at)",
                    [$pid, $r['pengguna_id'], $periode, $skor['A'] ?? 0, $skor['B'] ?? 0, $skor['C'] ?? 0, $skor['D'] ?? 0, $skor['E'] ?? 0, $r['total'], $r['kategori'], $rank[$r['pengguna_id']],
                        json_encode(array_column($aspek, 'bobot', 'kode')), Ctx::uid(), $now]
                );
                NotifikasiService::kirim($pid, $r['pengguna_id'], 'NILAI_DITUTUP', 'Nilai akhir: ' . self::poin((float) $r['total']) . ' (' . $r['kategori_nama'] . ')', 'Periode ' . self::label($periode) . ' sudah ditutup.', ['url' => '/#nilai']);
            }
            AuditService::log('PERIODE_DITUTUP', 'penilaian_bulanan', null, null, ['periode' => $periode, 'jumlah' => count($rekap)], null, $pid);

            return ['periode' => $periode, 'ditutup' => count($rekap)];
        });
    }

    public static function ringkas(array $t): array
    {
        return [
            'id' => (int) $t['id'], 'kode' => $t['kode'], 'aspek' => $t['aspek'], 'tingkat' => $t['tingkat'],
            'poin_katalog' => (float) $t['poin_katalog'], 'poin' => (float) $t['poin_efektif'], 'status' => $t['status'],
            'sumber' => $t['sumber'], 'sumber_bukti' => $t['sumber_bukti'] ?? null, 'sumber_bukti_label' => self::SUMBER_BUKTI[$t['sumber_bukti'] ?? ''] ?? null,
            'periode' => $t['periode'], 'waktu' => $t['tanggal_kejadian'], 'dicatat_at' => $t['dibuat_at'], 'narasi' => $t['narasi'],
            'masa_adaptasi' => (bool) $t['masa_adaptasi'],
        ];
    }

    /* ===================== mesin temuan otomatis (dipanggil tick) ===================== */

    public static function tick(): array
    {
        $db = db_connect();
        $now = ClockService::fmt();
        $n = ['t04' => 0, 't06' => 0];
        // T-04: petugas baru belum menekan DITERIMA > 15 menit sejak ia bertugas & serah terima ada
        foreach ($db->query(
            "SELECT st.id, st.proyek_id, st.batas_konfirmasi_at, jb.id jadwal_id, jb.pengguna_id, a.waktu_server masuk_at
             FROM serah_terima st JOIN jadwal jb ON jb.id=st.jadwal_baru_id AND jb.status IN ('BERTUGAS','SELESAI')
             JOIN absensi a ON a.jadwal_id=jb.id AND a.jenis='MASUK'
             WHERE st.status='MENUNGGU' AND NOT EXISTS (SELECT 1 FROM temuan t WHERE t.dedupe_key=CONCAT('T-04:st:', st.id))"
        )->getResultArray() as $r) {
            $menit = SettingService::int('serah_terima.pengingat_menit', 15, (int) $r['proyek_id']);
            $batas = max($r['batas_konfirmasi_at'], ClockService::plus($r['masuk_at'], "+{$menit} minutes"));
            if ($batas <= $now && self::catat((int) $r['proyek_id'], (int) $r['pengguna_id'], 'T-04', $batas, ['rujukan_tipe' => 'serah_terima', 'rujukan_id' => (int) $r['id'], 'jadwal_id' => (int) $r['jadwal_id'], 'dedupe' => 'T-04:st:' . $r['id']])) {
                $n['t04']++;
            }
        }
        // T-06: laporan/patroli tidak dikirim sampai batas akhir boleh terlambat (bukan untuk shift mangkir: sudah T-03)
        foreach ($db->query(
            "SELECT s.id, s.proyek_id, s.pengguna_id, s.jadwal_id, s.jam_lapor, s.jenis FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id AND j.status IN ('BERTUGAS','SELESAI')
             WHERE s.status IN ('MENUNGGU','TIDAK_DIKIRIM') AND s.jam_lapor <= ? AND s.jam_lapor >= ?
               AND NOT EXISTS (SELECT 1 FROM temuan t WHERE t.dedupe_key=CONCAT('T-06:slot:', s.id))",
            [$now, ClockService::plus($now, '-14 days')]
        )->getResultArray() as $s) {
            $maks = SettingService::int('laporan.maks_terlambat_menit', 180, (int) $s['proyek_id']);
            $tutup = ClockService::plus($s['jam_lapor'], "+{$maks} minutes");
            if ($tutup <= $now && self::catat((int) $s['proyek_id'], (int) $s['pengguna_id'], 'T-06', $tutup, ['rujukan_tipe' => 'slot_laporan', 'rujukan_id' => (int) $s['id'], 'jadwal_id' => (int) $s['jadwal_id'], 'narasi' => 'Laporan ' . $s['jenis'] . ' pukul ' . substr($s['jam_lapor'], 11, 5) . ' tidak dikirim.', 'dedupe' => 'T-06:slot:' . $s['id']])) {
                $n['t06']++;
            }
        }

        return $n;
    }
}
