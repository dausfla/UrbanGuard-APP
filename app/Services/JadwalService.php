<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use App\Support\Tx;
use CodeIgniter\HTTP\Files\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** FR-05/06. Pos otomatis: L->POS2, P/M->POS1 (BR-01). Jam shift diturunkan dari template_slot. */
class JadwalService
{
    private const POS_KODE = ['L' => 'POS2', 'P' => 'POS1', 'M' => 'POS1'];
    private const KODE_OK  = ['L', 'P', 'M', 'OFF'];

    /** @return array{0:string,1:string} [mulai, selesai] */
    public static function waktuShift(int $proyekId, string $kode, string $tanggal): array
    {
        $db  = db_connect();
        $awal = $db->table('template_slot')->where(['proyek_id' => $proyekId, 'kode_shift' => $kode, 'jenis' => 'AWAL'])->get(1)->getRowArray();
        $akhir = $db->table('template_slot')->where(['proyek_id' => $proyekId, 'kode_shift' => $kode, 'jenis' => 'AKHIR'])->get(1)->getRowArray();
        if (! $awal || ! $akhir) {
            throw new BusinessException('TEMPLATE_SLOT_KOSONG', "Template slot shift {$kode} belum lengkap.", 500);
        }
        $mulai   = ClockService::parse($tanggal . ' ' . $awal['jam'])->modify('+' . (int) $awal['hari_offset'] . ' day');
        $selesai = ClockService::parse($tanggal . ' ' . $akhir['jam'])->modify('+' . (int) $akhir['hari_offset'] . ' day');

        return [$mulai->format('Y-m-d H:i:s'), $selesai->format('Y-m-d H:i:s')];
    }

    public static function posId(int $proyekId, string $kode): ?int
    {
        if (! isset(self::POS_KODE[$kode])) {
            return null;
        }
        $r = db_connect()->table('pos')->where(['proyek_id' => $proyekId, 'kode' => self::POS_KODE[$kode]])->get()->getRowArray();

        return $r ? (int) $r['id'] : null;
    }

    /** Tambah/ubah satu sel jadwal. $jenis: INPUT|IMPOR|TUKAR|IZIN|SAKIT|KOREKSI */
    public static function set(int $proyekId, int $userId, string $tanggal, string $kode, string $jenis = 'INPUT', ?string $alasan = null, ?string $jenisOff = null): array
    {
        $kode = strtoupper($kode);
        if (! in_array($kode, self::KODE_OK, true)) {
            throw new BusinessException('KODE_SHIFT', "Kode shift harus L, P, M, atau OFF.", 422);
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || ! checkdate((int) substr($tanggal, 5, 2), (int) substr($tanggal, 8, 2), (int) substr($tanggal, 0, 4))) {
            throw new BusinessException('TANGGAL', 'Tanggal tidak valid.', 422);
        }
        if (! in_array($jenis, ['INPUT', 'IMPOR'], true)) {
            $alasan = \App\Support\Catatan::atau($alasan); // opsional (keputusan PO 29 Nov 2026)
        }
        $db = db_connect();
        $u  = $db->query("SELECT p.id FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.id=? AND p.peran='SATPAM' AND p.aktif=1 AND p.deleted_at IS NULL", [$proyekId, $userId])->getRowArray();
        if (! $u) {
            throw new BusinessException('SATPAM_TIDAK_ADA', 'Satpam tidak ditemukan pada proyek ini.', 404);
        }
        if ($tanggal < ClockService::now()->format('Y-m-d')) {
            throw new BusinessException('JADWAL_LAMPAU', 'Jadwal tanggal yang sudah lewat tidak dapat diubah.', 422);
        }

        return Tx::run(function ($db) use ($proyekId, $userId, $tanggal, $kode, $jenis, $alasan, $jenisOff) {
            $ada = $db->query('SELECT * FROM jadwal WHERE pengguna_id=? AND tanggal=? FOR UPDATE', [$userId, $tanggal])->getRowArray();
            if ($ada && in_array($ada['status'], ['BERTUGAS', 'SELESAI', 'MANGKIR'], true) && $ada['kode_shift'] !== 'OFF') {
                throw new BusinessException('SHIFT_SUDAH_JALAN', 'Shift ini sudah berjalan, jadwal tidak dapat diubah.', 409);
            }
            if ($ada && $ada['kode_shift'] === $kode && ($ada['jenis_off'] ?? null) === $jenisOff) {
                return ['id' => (int) $ada['id'], 'berubah' => false];
            }
            $posId = self::posId($proyekId, $kode);
            [$mulai, $selesai] = $kode === 'OFF' ? [null, null] : self::waktuShift($proyekId, $kode, $tanggal);
            $data = [
                'kode_shift' => $kode, 'jenis_off' => $kode === 'OFF' ? ($jenisOff ?: 'LIBUR') : null,
                'pos_id' => $posId, 'mulai_at' => $mulai, 'selesai_at' => $selesai,
                'status' => $kode === 'OFF' ? 'SELESAI' : 'TERJADWAL',
            ];
            if ($ada) {
                $db->query("DELETE FROM slot_laporan WHERE jadwal_id=? AND status='MENUNGGU' AND id NOT IN (SELECT slot_laporan_id FROM laporan)", [$ada['id']]);
                $db->table('jadwal')->where('id', $ada['id'])->update($data);
                $id = (int) $ada['id'];
            } else {
                $db->table('jadwal')->insert($data + ['proyek_id' => $proyekId, 'pengguna_id' => $userId, 'tanggal' => $tanggal, 'created_by' => Ctx::uid() ?: null]);
                $id = (int) $db->insertID();
            }
            $db->table('jadwal_perubahan')->insert([
                'proyek_id' => $proyekId, 'jadwal_id' => $id, 'kode_lama' => $ada['kode_shift'] ?? null, 'kode_baru' => $kode,
                'jenis' => $jenis, 'alasan' => $alasan, 'diubah_oleh' => Ctx::uid() ?: $userId, 'diubah_at' => ClockService::fmt(),
            ]);
            if ($kode !== 'OFF') {
                SlotGenerator::untukJadwal($id);
            }
            if ($ada) {
                AuditService::log('JADWAL_DIUBAH', 'jadwal', $id, ['kode' => $ada['kode_shift']], ['kode' => $kode], $alasan, $proyekId);
                NotifikasiService::kirim($proyekId, $userId, 'JADWAL_BERUBAH', 'Jadwal Anda diubah', NotifikasiService::waktu($tanggal . ' 00:00:00', false) . ': ' . NotifikasiService::shift($ada['kode_shift']) . ' → ' . NotifikasiService::shift($kode) . '.', ['url' => '/']);
            }

            return ['id' => $id, 'berubah' => true];
        });
    }

    public static function grid(int $proyekId, string $bulan): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            throw new BusinessException('BULAN', 'Format bulan YYYY-MM.', 422);
        }
        $db   = db_connect();
        $awal = $bulan . '-01';
        $akhir = date('Y-m-t', strtotime($awal));
        $sat  = $db->query("SELECT p.id, p.username, p.nama_lengkap AS nama FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.peran='SATPAM' AND p.aktif=1 AND p.deleted_at IS NULL ORDER BY p.nama_lengkap", [$proyekId])->getResultArray();
        $rows = $db->table('jadwal')->select('id,pengguna_id,tanggal,kode_shift,jenis_off,status')->where(['proyek_id' => $proyekId, 'tanggal >=' => $awal, 'tanggal <=' => $akhir])->get()->getResultArray();
        $sel = [];
        $hit = [];
        foreach ($rows as $r) {
            $sel[$r['pengguna_id']][$r['tanggal']] = ['kode' => $r['kode_shift'], 'status' => $r['status'], 'id' => (int) $r['id']];
            if (in_array($r['kode_shift'], ['L', 'P', 'M'], true)) {
                $hit[$r['tanggal']][$r['kode_shift']] = ($hit[$r['tanggal']][$r['kode_shift']] ?? 0) + 1;
            }
        }
        // FR-07: peringatan bila suatu tanggal tidak tepat 1 L, 1 P, 1 M
        $peringatan = [];
        for ($d = $awal; $d <= $akhir; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            foreach (['L', 'P', 'M'] as $k) {
                if (($hit[$d][$k] ?? 0) !== 1) {
                    $peringatan[] = ['tanggal' => $d, 'shift' => $k, 'jumlah' => $hit[$d][$k] ?? 0];
                }
            }
        }

        return ['bulan' => $bulan, 'hari' => (int) date('t', strtotime($awal)), 'satpam' => $sat, 'sel' => (object) $sel, 'peringatan' => $peringatan];
    }

    /** Impor Excel. Baris 1: "username" + angka tanggal 1..31 (atau YYYY-MM-DD). Sel: L/P/M/OFF. Semua-atau-tidak-sama-sekali. */
    public static function impor(int $proyekId, UploadedFile $file, string $bulan): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            throw new BusinessException('BULAN', 'Format bulan YYYY-MM.', 422);
        }
        if (! $file->isValid()) {
            throw new BusinessException('BERKAS_WAJIB', 'Berkas Excel wajib diunggah.', 422);
        }
        try {
            $ws = IOFactory::load($file->getTempName())->getActiveSheet();
        } catch (\Throwable) {
            throw new BusinessException('BERKAS_RUSAK', 'Berkas Excel tidak dapat dibaca (.xlsx).', 422);
        }
        $data = $ws->toArray(null, true, false, false);
        if (count($data) < 2) {
            throw new BusinessException('BERKAS_KOSONG', 'Berkas tidak berisi data.', 422);
        }
        $db = db_connect();
        $users = [];
        foreach ($db->query("SELECT p.id,p.username FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.peran='SATPAM'", [$proyekId])->getResultArray() as $u) {
            $users[strtolower($u['username'])] = (int) $u['id'];
        }
        $hdr = array_shift($data);
        $kolom = [];
        foreach ($hdr as $i => $h) {
            if ($i === 0 || $h === null || $h === '') {
                continue;
            }
            $h = trim((string) $h);
            if (ctype_digit($h) && (int) $h >= 1 && (int) $h <= 31) {
                $tgl = sprintf('%s-%02d', $bulan, (int) $h);
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $h)) {
                $tgl = $h;
            } else {
                continue;
            }
            $kolom[$i] = $tgl;
        }
        $alias = ['O' => 'OFF', 'LIBUR' => 'OFF', '-' => 'OFF'];
        $rencana = [];
        $galat   = [];
        $lewati  = [];
        $hariIni = ClockService::now()->format('Y-m-d');
        foreach ($data as $n => $row) {
            $un = strtolower(trim((string) ($row[0] ?? '')));
            if ($un === '') {
                continue;
            }
            $baris = $n + 2;
            if (! isset($users[$un])) {
                $galat[] = "Baris $baris: username '$un' bukan satpam proyek ini.";

                continue;
            }
            foreach ($kolom as $i => $tgl) {
                $v = strtoupper(trim((string) ($row[$i] ?? '')));
                if ($v === '') {
                    continue;
                }
                $v = $alias[$v] ?? $v;
                if (! in_array($v, self::KODE_OK, true)) {
                    $galat[] = "Baris $baris, tanggal $tgl: kode '$v' tidak dikenal (gunakan L/P/M/OFF).";

                    continue;
                }
                if (! checkdate((int) substr($tgl, 5, 2), (int) substr($tgl, 8, 2), (int) substr($tgl, 0, 4))) {
                    $galat[] = "Tanggal $tgl tidak valid."; 

                    continue;
                }
                if ($tgl < $hariIni) {
                    $lewati[] = "$un $tgl (sudah lewat)";

                    continue;
                }
                $rencana[] = [$users[$un], $tgl, $v];
            }
        }
        if ($galat) {
            throw new BusinessException('IMPOR_GAGAL', 'Berkas memiliki ' . count($galat) . ' kesalahan; tidak ada data yang diubah.', 422, ['galat' => array_slice($galat, 0, 50)]);
        }
        $ubah = 0;
        Tx::run(function () use ($rencana, $proyekId, &$ubah) {
            foreach ($rencana as [$uid, $tgl, $kode]) {
                $r = self::set($proyekId, $uid, $tgl, $kode, 'IMPOR');
                $ubah += $r['berubah'] ? 1 : 0;
            }
        });
        AuditService::log('JADWAL_IMPOR', 'jadwal', null, null, ['bulan' => $bulan, 'sel_diubah' => $ubah], null, $proyekId);

        return ['sel_diproses' => count($rencana), 'sel_diubah' => $ubah, 'dilewati' => $lewati];
    }

    public static function templateXlsx(int $proyekId, string $bulan): string
    {
        $sat = db_connect()->query("SELECT p.username FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.peran='SATPAM' AND p.aktif=1 ORDER BY p.nama_lengkap", [$proyekId])->getResultArray();
        $ss = new Spreadsheet();
        $ws = $ss->getActiveSheet();
        $ws->setTitle('Jadwal ' . $bulan);
        $ws->setCellValue('A1', 'username');
        $hari = (int) date('t', strtotime($bulan . '-01'));
        for ($d = 1; $d <= $hari; $d++) {
            $ws->setCellValue([$d + 1, 1], $d);
        }
        foreach ($sat as $i => $u) {
            $ws->setCellValue([1, $i + 2], $u['username']);
        }
        $ws->setCellValue([1, count($sat) + 4], 'Isi sel dengan: L (Long 08-08, Pos 2) · P (Pagi 08-20, Pos 1) · M (Malam 20-08, Pos 1) · OFF (libur). Kosong = tidak diubah.');
        ob_start();
        (new Xlsx($ss))->save('php://output');

        return ob_get_clean();
    }
}
