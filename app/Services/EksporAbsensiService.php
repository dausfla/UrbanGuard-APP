<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Ekspor Excel data absensi untuk penggajian (Superadmin).
 * Sheet: Rekap (per satpam), Detail Harian (per shift), Matriks (satpam × tanggal).
 * Dasar: jadwal pada rentang tanggal (tanggal = tanggal MULAI shift) + absensi MASUK/PULANG yang tidak dibatalkan.
 */
class EksporAbsensiService
{
    private const MAKS_HARI = 93;
    private const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    private const WARNA = ['HADIR' => 'E4F4EC', 'TERLAMBAT' => 'FFF1D9', 'MANGKIR' => 'FDE9E8', 'OFF' => 'EEF1F5', 'BELUM' => 'FFFFFF', 'BERTUGAS' => 'E4EEFB'];

    /** @return array{0:string,1:string} nama berkas & isi biner xlsx */
    public static function buat(int $pid, string $dari, string $sampai, ?int $uid = null): array
    {
        foreach ([$dari, $sampai] as $t) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) || ! strtotime($t)) {
                throw new BusinessException('TANGGAL', 'Tanggal tidak valid (format YYYY-MM-DD).', 422);
            }
        }
        if ($dari > $sampai) {
            throw new BusinessException('RENTANG', 'Tanggal awal harus sebelum tanggal akhir.', 422);
        }
        $hari = (int) ((strtotime($sampai) - strtotime($dari)) / 86400) + 1;
        if ($hari > self::MAKS_HARI) {
            throw new BusinessException('RENTANG', 'Rentang maksimal ' . self::MAKS_HARI . ' hari.', 422);
        }
        $db = db_connect();
        $proyek = $db->table('proyek')->where('id', $pid)->get()->getRowArray();
        $arg = [$pid, $dari, $sampai];
        $filterOrang = '';
        if ($uid) {
            $filterOrang = ' AND j.pengguna_id=?';
            $arg[] = $uid;
        }
        $rows = $db->query(
            "SELECT j.id, j.pengguna_id, j.tanggal, j.kode_shift, j.jenis_off, j.status, j.mulai_at, j.selesai_at, j.pulang_override_at, j.pulang_override_alasan,
                    u.nama_lengkap AS nama, u.username, p.kode AS pos,
                    am.waktu_server AS masuk_at, am.status_waktu, am.menit_terlambat, am.manual AS masuk_manual, am.dikoreksi_at AS masuk_dikoreksi, am.di_luar_area,
                    ap.waktu_server AS pulang_at, ap.manual AS pulang_manual, ap.dikoreksi_at AS pulang_dikoreksi
             FROM jadwal j JOIN pengguna u ON u.id=j.pengguna_id LEFT JOIN pos p ON p.id=j.pos_id
             LEFT JOIN absensi am ON am.jadwal_id=j.id AND am.jenis='MASUK' AND am.dibatalkan_at IS NULL
             LEFT JOIN absensi ap ON ap.jadwal_id=j.id AND ap.jenis='PULANG' AND ap.dibatalkan_at IS NULL
             WHERE j.proyek_id=? AND j.tanggal BETWEEN ? AND ? AND j.status<>'DIBATALKAN' AND u.peran='SATPAM'{$filterOrang}
             ORDER BY u.nama_lengkap, j.tanggal",
            $arg
        )->getResultArray();
        if ($uid && ! $rows) {
            throw new BusinessException('KOSONG', 'Satpam ini tidak punya jadwal pada rentang tersebut.', 404);
        }

        $now = ClockService::fmt();
        $detail = [];
        $rekap = [];
        foreach ($rows as $r) {
            $s = self::status($r, $now);
            $jamJadwal = $r['kode_shift'] === 'OFF' ? 0 : round(ClockService::diffSeconds($r['selesai_at'], $r['mulai_at']) / 3600, 2);
            $jamAktual = $r['masuk_at'] && $r['pulang_at'] ? round(max(0, ClockService::diffSeconds($r['pulang_at'], $r['masuk_at'])) / 3600, 2) : null;
            $ket = [];
            if ((int) $r['masuk_manual']) {
                $ket[] = 'absen masuk manual';
            }
            if ((int) $r['pulang_manual']) {
                $ket[] = 'absen pulang manual';
            }
            if ($r['masuk_dikoreksi'] || $r['pulang_dikoreksi']) {
                $ket[] = 'jam dikoreksi Superadmin';
            }
            if ((int) $r['di_luar_area']) {
                $ket[] = 'absen di luar area';
            }
            if ($r['pulang_override_at']) {
                $ket[] = 'pulang dibuka Superadmin: ' . $r['pulang_override_alasan'];
            }
            if ($r['masuk_at'] && ! $r['pulang_at'] && in_array($r['status'], ['SELESAI'], true)) {
                $ket[] = 'tidak absen pulang';
            }
            $detail[] = $r + ['ket_status' => $s, 'jam_jadwal' => $jamJadwal, 'jam_aktual' => $jamAktual, 'keterangan' => implode('; ', $ket)];

            $k = (int) $r['pengguna_id'];
            $rekap[$k] ??= ['nama' => $r['nama'], 'username' => $r['username'], 'terjadwal' => 0, 'hadir' => 0, 'L' => 0, 'P' => 0, 'M' => 0, 'jam_jadwal' => 0.0, 'jam_aktual' => 0.0,
                'telat_ringan' => 0, 'telat_berat' => 0, 'menit_telat' => 0, 'mangkir' => 0, 'LIBUR' => 0, 'IZIN' => 0, 'SAKIT' => 0, 'CUTI' => 0, 'tanpa_pulang' => 0, 'manual' => 0, 'belum' => 0];
            $x = &$rekap[$k];
            if ($r['kode_shift'] === 'OFF') {
                $x[$r['jenis_off'] ?: 'LIBUR']++;
            } else {
                $x['terjadwal']++;
                if ($r['masuk_at']) {
                    $x['hadir']++;
                    $x[$r['kode_shift']]++;
                    $x['jam_jadwal'] += $jamJadwal;
                    $x['jam_aktual'] += $jamAktual ?? 0;
                    $x['menit_telat'] += (int) $r['menit_terlambat'];
                    $x['telat_ringan'] += $r['status_waktu'] === 'TERLAMBAT_RINGAN' ? 1 : 0;
                    $x['telat_berat'] += $r['status_waktu'] === 'TERLAMBAT' ? 1 : 0;
                    $x['tanpa_pulang'] += ! $r['pulang_at'] && $r['status'] === 'SELESAI' ? 1 : 0;
                } elseif ($r['status'] === 'MANGKIR') {
                    $x['mangkir']++;
                } else {
                    $x['belum']++;
                }
                $x['manual'] += (int) $r['masuk_manual'] + (int) $r['pulang_manual'];
            }
            unset($x);
        }

        $ss = new Spreadsheet();
        $ss->getProperties()->setCreator('Urban Guard')->setTitle('Absensi ' . $dari . ' s.d. ' . $sampai);
        $judul = 'Rekap Absensi Satpam — ' . ($proyek['nama'] ?? 'Urban Guard');
        $periode = 'Periode ' . self::tgl($dari) . ' s.d. ' . self::tgl($sampai) . ' · dibuat ' . substr($now, 0, 16) . ' WIB';

        self::sheetRekap($ss->getActiveSheet(), $judul, $periode, $rekap);
        self::sheetDetail($ss->createSheet(), $judul, $periode, $detail);
        self::sheetMatriks($ss->createSheet(), $judul, $periode, $detail, $dari, $sampai);
        $ss->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($ss))->save('php://output');
        $bin = (string) ob_get_clean();
        $nama = 'absensi-satpam-' . $dari . '-sd-' . $sampai . ($uid && $rows ? '-' . $rows[0]['username'] : '') . '.xlsx';
        AuditService::log('EKSPOR_ABSENSI', 'jadwal', null, null, ['dari' => $dari, 'sampai' => $sampai, 'pengguna_id' => $uid, 'baris' => count($rows)], null, $pid);

        return [$nama, $bin];
    }

    private static function status(array $r, string $now): string
    {
        if ($r['kode_shift'] === 'OFF') {
            return $r['jenis_off'] ?: 'LIBUR';
        }
        if ($r['masuk_at']) {
            if ($r['status'] === 'BERTUGAS') {
                return 'SEDANG BERTUGAS';
            }

            return $r['status_waktu'] === 'TEPAT_WAKTU' ? 'HADIR' : 'HADIR (TERLAMBAT)';
        }
        if ($r['status'] === 'MANGKIR') {
            return 'MANGKIR';
        }

        return $r['mulai_at'] > $now ? 'BELUM DIMULAI' : 'BELUM ABSEN';
    }

    private static function tgl(string $d): string
    {
        $b = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        return (int) substr($d, 8, 2) . ' ' . $b[(int) substr($d, 5, 2)] . ' ' . substr($d, 0, 4);
    }

    private static function kepala(Worksheet $ws, string $judul, string $periode, array $kolom, int $baris = 4): void
    {
        $akhir = Coordinate::stringFromColumnIndex(count($kolom));
        $ws->setCellValue('A1', $judul)->setCellValue('A2', $periode);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ws->getStyle('A2')->getFont()->setItalic(true)->getColor()->setRGB('5A6A7C');
        foreach (array_values($kolom) as $i => $k) {
            $ws->setCellValue([$i + 1, $baris], $k);
        }
        $st = $ws->getStyle("A{$baris}:{$akhir}{$baris}");
        $st->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $st->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F4C81');
        $st->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER)->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $ws->getRowDimension($baris)->setRowHeight(32);
        $ws->freezePane('B' . ($baris + 1));
    }

    private static function bingkai(Worksheet $ws, string $rentang): void
    {
        $ws->getStyle($rentang)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D5DCE5');
    }

    private static function sheetRekap(Worksheet $ws, string $judul, string $periode, array $rekap): void
    {
        $ws->setTitle('Rekap');
        $kol = ['Nama', 'Username', 'Shift terjadwal', 'Hadir', 'Hadir L (24 jam)', 'Hadir P (12 jam)', 'Hadir M (12 jam)', 'Jam kerja sesuai jadwal (shift hadir)', 'Jam kerja aktual (masuk→pulang)',
            'Terlambat ≤ 15 mnt (kali)', 'Terlambat > 15 mnt (kali)', 'Total menit terlambat', 'Mangkir', 'Belum absen / belum dimulai', 'Tidak absen pulang', 'Libur', 'Izin', 'Sakit', 'Cuti', 'Absen manual (kali)'];
        self::kepala($ws, $judul, $periode, $kol);
        $b = 5;
        foreach ($rekap as $x) {
            $ws->fromArray([$x['nama'], $x['username'], $x['terjadwal'], $x['hadir'], $x['L'], $x['P'], $x['M'], round($x['jam_jadwal'], 2), round($x['jam_aktual'], 2),
                $x['telat_ringan'], $x['telat_berat'], $x['menit_telat'], $x['mangkir'], $x['belum'], $x['tanpa_pulang'], $x['LIBUR'], $x['IZIN'], $x['SAKIT'], $x['CUTI'], $x['manual']], null, 'A' . $b, true); // strict: angka 0 tetap ditulis, bukan sel kosong
            if ($x['mangkir']) {
                $ws->getStyle('M' . $b)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::WARNA['MANGKIR']);
            }
            if ($x['telat_berat']) {
                $ws->getStyle('K' . $b)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::WARNA['TERLAMBAT']);
            }
            $b++;
        }
        if ($rekap) {
            $ws->setCellValue('A' . $b, 'TOTAL');
            foreach (range(3, 20) as $c) {
                $h = Coordinate::stringFromColumnIndex($c);
                $ws->setCellValue($h . $b, "=SUM({$h}5:{$h}" . ($b - 1) . ')');
            }
            $ws->getStyle("A{$b}:T{$b}")->getFont()->setBold(true);
            $ws->getStyle("A{$b}:T{$b}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEF1F5');
            self::bingkai($ws, "A4:T{$b}");
            $ws->setAutoFilter('A4:T' . ($b - 1));
            $ws->getStyle("H5:I{$b}")->getNumberFormat()->setFormatCode('0.00');
        } else {
            $ws->setCellValue('A5', 'Tidak ada jadwal pada rentang ini.');
        }
        $ws->getColumnDimension('A')->setWidth(22);
        $ws->getColumnDimension('B')->setWidth(12);
        foreach (range(3, 20) as $c) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(12);
        }
        $ws->setCellValue('A' . ($b + 2), 'Catatan: tanggal = tanggal MULAI shift (shift M & L berakhir esok hari pukul 08.00). Data yang dibatalkan di Riwayat tidak dihitung; absen manual & koreksi Superadmin ikut dihitung (lihat Detail Harian).');
        $ws->getStyle('A' . ($b + 2))->getFont()->setItalic(true)->setSize(9);
    }

    private static function sheetDetail(Worksheet $ws, string $judul, string $periode, array $detail): void
    {
        $ws->setTitle('Detail Harian');
        $kol = ['Nama', 'Tanggal', 'Hari', 'Shift', 'Pos', 'Jadwal mulai', 'Jadwal selesai', 'Status', 'Jam masuk', 'Terlambat (mnt)', 'Jam pulang', 'Jam kerja jadwal', 'Jam kerja aktual', 'Keterangan'];
        self::kepala($ws, $judul, $periode, $kol);
        $b = 5;
        foreach ($detail as $d) {
            $off = $d['kode_shift'] === 'OFF';
            $ws->fromArray([$d['nama'], $d['tanggal'], self::HARI[(int) date('w', strtotime($d['tanggal']))], $d['kode_shift'], $off ? '' : $d['pos'],
                $off ? '' : substr($d['mulai_at'], 0, 16), $off ? '' : substr($d['selesai_at'], 0, 16), $d['ket_status'],
                $d['masuk_at'] ? substr($d['masuk_at'], 0, 16) : '', $d['masuk_at'] ? (int) $d['menit_terlambat'] : '', $d['pulang_at'] ? substr($d['pulang_at'], 0, 16) : '',
                $off ? '' : $d['jam_jadwal'], $d['jam_aktual'] ?? '', $d['keterangan']], null, 'A' . $b, true); // strict: angka 0 tetap ditulis, bukan sel kosong
            $w = $off ? 'OFF' : (str_starts_with($d['ket_status'], 'HADIR (') ? 'TERLAMBAT' : ($d['ket_status'] === 'HADIR' ? 'HADIR' : ($d['ket_status'] === 'MANGKIR' ? 'MANGKIR' : ($d['ket_status'] === 'SEDANG BERTUGAS' ? 'BERTUGAS' : 'BELUM'))));
            $ws->getStyle("H{$b}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::WARNA[$w]);
            $b++;
        }
        if ($detail) {
            self::bingkai($ws, 'A4:N' . ($b - 1));
            $ws->setAutoFilter('A4:N' . ($b - 1));
        }
        foreach (['A' => 22, 'B' => 12, 'C' => 9, 'D' => 7, 'E' => 8, 'F' => 17, 'G' => 17, 'H' => 19, 'I' => 17, 'J' => 11, 'K' => 17, 'L' => 11, 'M' => 11, 'N' => 48] as $c => $wd) {
            $ws->getColumnDimension($c)->setWidth($wd);
        }
    }

    private static function sheetMatriks(Worksheet $ws, string $judul, string $periode, array $detail, string $dari, string $sampai): void
    {
        $ws->setTitle('Matriks');
        $tgl = [];
        for ($t = strtotime($dari); $t <= strtotime($sampai); $t += 86400) {
            $tgl[] = date('Y-m-d', $t);
        }
        $kol = array_merge(['Nama'], array_map(fn ($d) => (int) substr($d, 8, 2) . "\n" . substr(self::HARI[(int) date('w', strtotime($d))], 0, 3), $tgl));
        self::kepala($ws, $judul, $periode, $kol);
        $orang = [];
        foreach ($detail as $d) {
            $orang[$d['nama']][$d['tanggal']] = $d;
        }
        $b = 5;
        foreach ($orang as $nama => $hari) {
            $ws->setCellValue('A' . $b, $nama);
            foreach ($tgl as $i => $t) {
                $c = Coordinate::stringFromColumnIndex($i + 2) . $b;
                $d = $hari[$t] ?? null;
                if (! $d) {
                    continue;
                }
                [$isi, $w] = match (true) {
                    $d['kode_shift'] === 'OFF' => [($d['jenis_off'] && $d['jenis_off'] !== 'LIBUR') ? substr($d['jenis_off'], 0, 1) : 'OFF', 'OFF'],
                    $d['ket_status'] === 'MANGKIR' => ['MK', 'MANGKIR'],
                    str_starts_with($d['ket_status'], 'HADIR (') => [$d['kode_shift'] . '!', 'TERLAMBAT'],
                    $d['ket_status'] === 'HADIR' => [$d['kode_shift'], 'HADIR'],
                    $d['ket_status'] === 'SEDANG BERTUGAS' => [$d['kode_shift'], 'BERTUGAS'],
                    default => [strtolower($d['kode_shift']), 'BELUM'],
                };
                $ws->setCellValue($c, $isi);
                $ws->getStyle($c)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::WARNA[$w]);
            }
            $b++;
        }
        $akhir = Coordinate::stringFromColumnIndex(count($tgl) + 1);
        if ($orang) {
            self::bingkai($ws, "A4:{$akhir}" . ($b - 1));
            $ws->getStyle("B5:{$akhir}" . ($b - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $ws->getColumnDimension('A')->setWidth(22);
        foreach (range(2, count($tgl) + 1) as $c) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(5.5);
        }
        $ws->getRowDimension(4)->setRowHeight(34);
        $leg = $b + 1;
        $ws->setCellValue('A' . $leg, 'Keterangan:');
        $ws->getStyle('A' . $leg)->getFont()->setBold(true);
        foreach ([['L / P / M', 'Hadir tepat waktu (L Long 24 jam · P Pagi · M Malam)', 'HADIR'], ['P!', 'Hadir terlambat', 'TERLAMBAT'], ['MK', 'Mangkir (tidak absen)', 'MANGKIR'],
            ['OFF / S / I / C', 'Libur / Sakit / Izin / Cuti', 'OFF'], ['p (kecil)', 'Belum absen / belum dimulai', 'BELUM'], ['P (biru)', 'Sedang bertugas', 'BERTUGAS']] as $i => [$k, $a, $w]) {
            $r = $leg + 1 + $i;
            $ws->setCellValue('A' . $r, $k)->setCellValue('B' . $r, $a);
            $ws->getStyle('A' . $r)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::WARNA[$w]);
        }
    }
}
