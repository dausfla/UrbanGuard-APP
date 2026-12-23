<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * FR-46: rekap kinerja per satpam per periode penilaian (26–25) ke Excel.
 * Sheet: Rekap Kinerja (nilai, aspek A–E, laporan, cek kehadiran, SP, tindak lanjut), Temuan, SP & Teguran.
 */
class EksporPenilaianService
{
    private const WARNA_KAT = ['A' => 'E4F4EC', 'B' => 'E4EEFB', 'C' => 'FFF1D9', 'D' => 'FDE9E8'];

    /** @return array{0:string,1:string} */
    public static function buat(int $pid, string $periode, ?int $uid = null): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $periode)) {
            throw new BusinessException('PERIODE', 'Periode tidak valid (YYYY-MM).', 422);
        }
        $db = db_connect();
        [$awal, $akhir] = PenilaianService::rentang($periode);
        $label = PenilaianService::label($periode);
        $ditutup = (bool) $db->table('penilaian_bulanan')->where(['proyek_id' => $pid, 'periode' => $periode, 'status' => 'DITUTUP'])->countAllResults();
        $rekap = PenilaianService::rekap($pid, $periode);
        if ($uid) {
            $rekap = array_values(array_filter($rekap, fn ($r) => $r['pengguna_id'] === $uid));
            if (! $rekap) {
                throw new BusinessException('TIDAK_ADA', 'Satpam ini tidak punya data pada periode tersebut.', 404);
            }
        }
        usort($rekap, fn ($a, $b) => $b['total'] <=> $a['total'] ?: strcmp($a['nama'], $b['nama']));
        $ids = array_column($rekap, 'pengguna_id') ?: [0];
        $in = implode(',', array_map('intval', $ids));

        $slot = [];
        foreach ($db->query(
            "SELECT s.pengguna_id, COUNT(*) n, SUM(s.status='TEPAT_WAKTU') tepat, SUM(s.status='TERLAMBAT') telat, SUM(s.status='TIDAK_DIKIRIM') tidak,
                    SUM(s.status='MENUNGGU' AND s.batas_kirim_at < ?) belum
             FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id AND j.status NOT IN ('DIBATALKAN','MANGKIR')
             WHERE s.proyek_id=? AND s.jam_lapor BETWEEN ? AND ? AND s.pengguna_id IN ({$in}) GROUP BY s.pengguna_id",
            [ClockService::fmt(), $pid, $awal, $akhir]
        )->getResultArray() as $r) {
            $slot[(int) $r['pengguna_id']] = $r;
        }
        $tunda = [];
        foreach ($db->query("SELECT pengguna_id, COUNT(*) n FROM laporan WHERE proyek_id=? AND tertunda=1 AND dibatalkan_at IS NULL AND dikirim_at BETWEEN ? AND ? AND pengguna_id IN ({$in}) GROUP BY pengguna_id", [$pid, $awal, $akhir])->getResultArray() as $r) {
            $tunda[(int) $r['pengguna_id']] = (int) $r['n'];
        }
        $cek = array_column(CekKehadiranService::statistik($pid, substr($awal, 0, 10), substr($akhir, 0, 10))['satpam'], null, 'pengguna_id');

        $now = ClockService::fmt();
        $proyek = $db->table('proyek')->where('id', $pid)->get()->getRowArray();
        $ss = new Spreadsheet();
        $ss->getProperties()->setCreator('Urban Guard')->setTitle('Rekap kinerja ' . $label);
        $judul = 'Rekap Kinerja Satpam — ' . ($proyek['nama'] ?? 'Urban Guard');
        $sub = 'Periode ' . $label . ($ditutup ? ' (sudah ditutup buku)' : ' (belum ditutup — nilai masih bisa berubah)') . ' · dibuat ' . substr($now, 0, 16) . ' WIB';

        self::sheetRekap($ss->getActiveSheet(), $judul, $sub, $pid, $rekap, $slot, $tunda, $cek, $ditutup);
        self::sheetTemuan($ss->createSheet(), $judul, $sub, $pid, $periode, $in);
        self::sheetSp($ss->createSheet(), $judul, $sub, $pid, substr($awal, 0, 10), substr($akhir, 0, 10), $in);
        $ss->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($ss))->save('php://output');
        $bin = (string) ob_get_clean();
        $nama = 'rekap-kinerja-' . $periode . ($uid ? '-' . $rekap[0]['username'] : '') . '.xlsx';
        AuditService::log('EKSPOR_PENILAIAN', 'penilaian_bulanan', null, null, ['periode' => $periode, 'pengguna_id' => $uid, 'baris' => count($rekap)], null, $pid);

        return [$nama, $bin];
    }

    private static function sheetRekap(Worksheet $ws, string $judul, string $sub, int $pid, array $rekap, array $slot, array $tunda, array $cek, bool $ditutup): void
    {
        $ws->setTitle('Rekap Kinerja');
        $aspek = $rekap ? array_map(fn ($a) => $a['kode'] . ' (' . rtrim(rtrim(number_format($a['bobot'], 2, '.', ''), '0'), '.') . ')', $rekap[0]['aspek']) : ['A', 'B', 'C', 'D', 'E'];
        $kol = array_merge(['Satpam', 'Peringkat', 'Nilai', 'Kategori'], $aspek, ['Jumlah temuan', 'Klarifikasi menunggu',
            'Laporan wajib', 'Tepat waktu', 'Terlambat', 'Tidak dikirim', 'Lewat batas (belum)', 'Laporan tertunda (sinyal)',
            'Cek kehadiran', 'Direspons', 'Terlewat', '% respons', 'Rata-rata respons (mnt)', 'SP berlaku', 'Tindak lanjut']);
        EksporAbsensiService::kepala($ws, $judul, $sub, $kol);
        $b = 5;
        foreach ($rekap as $i => $r) {
            $u = $r['pengguna_id'];
            $s = $slot[$u] ?? [];
            $c = $cek[$u] ?? [];
            $sp = SanksiService::spBerlaku($pid, $u);
            $v = array_merge(
                [$r['nama'], $ditutup && $r['peringkat'] ? (int) $r['peringkat'] : $i + 1, $r['total'], $r['kategori'] . ' · ' . $r['kategori_nama']],
                array_map(fn ($a) => $a['skor'], $r['aspek']),
                [$r['jumlah_temuan'], $r['klarifikasi_menunggu'],
                    (int) ($s['n'] ?? 0), (int) ($s['tepat'] ?? 0), (int) ($s['telat'] ?? 0), (int) ($s['tidak'] ?? 0), (int) ($s['belum'] ?? 0), $tunda[$u] ?? 0,
                    $c['jumlah'] ?? 0, $c['direspons'] ?? 0, $c['terlewat'] ?? 0, isset($c['persen_respons']) ? $c['persen_respons'] / 100 : null,
                    isset($c['rata_detik']) ? round($c['rata_detik'] / 60, 1) : null,
                    $sp ? SanksiService::LABEL[$sp['tingkat']] . ' s.d. ' . EksporAbsensiService::tgl($sp['berlaku_sampai']) : '—', $r['tindak_lanjut']]
            );
            foreach ($v as $k => $x) {
                $ws->setCellValue([$k + 1, $b], $x);
            }
            $ws->getStyle("D{$b}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::WARNA_KAT[$r['kategori']] ?? 'FFFFFF');
            foreach ($r['aspek'] as $k => $a) {
                if ($a['skor'] < $a['bobot']) {
                    $ws->getStyle([5 + $k, $b])->getFont()->getColor()->setRGB('B42318');
                }
            }
            $b++;
        }
        $akhir = Coordinate::stringFromColumnIndex(count($kol));
        if ($rekap) {
            EksporAbsensiService::bingkai($ws, "A4:{$akhir}" . ($b - 1));
            $ws->setAutoFilter("A4:{$akhir}" . ($b - 1));
            $persen = Coordinate::stringFromColumnIndex(count($kol) - 3);
            $ws->getStyle("{$persen}5:{$persen}{$b}")->getNumberFormat()->setFormatCode('0.0%');
            $ws->getStyle("C5:I{$b}")->getNumberFormat()->setFormatCode('0.##');
        }
        $ws->getColumnDimension('A')->setWidth(24);
        for ($c = 2; $c < count($kol); $c++) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth($c === 4 ? 20 : 11);
        }
        $ws->getColumnDimension(Coordinate::stringFromColumnIndex(count($kol) - 1))->setWidth(20);
        $ws->getColumnDimension($akhir)->setWidth(48);
        $ws->getStyle("{$akhir}5:{$akhir}{$b}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $ws->setCellValue('A' . ($b + 1), 'Nilai awal 100 per periode (A 20 · B 30 · C 20 · D 15 · E 15). Kategori A 90–100, B 75–89, C 60–74, D < 60. Merah = aspek berkurang. "Tertunda" = laporan dibuat tanpa sinyal dan dikirim kemudian (FR-49).');
        $ws->getStyle('A' . ($b + 1))->getFont()->setItalic(true)->setSize(9);
    }

    private static function sheetTemuan(Worksheet $ws, string $judul, string $sub, int $pid, string $periode, string $in): void
    {
        $ws->setTitle('Temuan');
        $kol = ['Satpam', 'Waktu kejadian', 'Kode', 'Jenis temuan', 'Aspek', 'Tingkat', 'Poin katalog', 'Poin berlaku', 'Status', 'Sumber', 'Sumber bukti', 'Uraian', 'Klarifikasi satpam', 'Keputusan', 'Masa adaptasi'];
        EksporAbsensiService::kepala($ws, $judul, $sub, $kol);
        $rows = db_connect()->query(
            "SELECT t.*, u.nama_lengkap AS nama, k.nama AS jenis, kl.narasi AS klar,
                    (SELECT CONCAT(kt.aksi, ': ', kt.alasan) FROM keputusan_temuan kt WHERE kt.temuan_id=t.id ORDER BY kt.id DESC LIMIT 1) AS keputusan
             FROM temuan t JOIN pengguna u ON u.id=t.pengguna_id JOIN katalog_temuan k ON k.id=t.katalog_id LEFT JOIN klarifikasi kl ON kl.temuan_id=t.id
             WHERE t.proyek_id=? AND t.periode=? AND t.pengguna_id IN ({$in}) ORDER BY u.nama_lengkap, t.tanggal_kejadian",
            [$pid, $periode]
        )->getResultArray();
        $b = 5;
        foreach ($rows as $t) {
            $v = [$t['nama'], substr($t['tanggal_kejadian'], 0, 16), $t['kode'], $t['jenis'], $t['aspek'], ucfirst(strtolower(str_replace('_', ' ', $t['tingkat']))), (float) $t['poin_katalog'], (float) $t['poin_efektif'],
                ['AKTIF' => 'Berlaku', 'DIKURANGI' => 'Dikurangi', 'DIBATALKAN' => 'Dibatalkan'][$t['status']] ?? $t['status'], $t['sumber'] === 'OTOMATIS' ? 'Otomatis' : 'Manual',
                PenilaianService::SUMBER_BUKTI[$t['sumber_bukti'] ?? ''] ?? '', (string) $t['narasi'], (string) $t['klar'], (string) $t['keputusan'], $t['masa_adaptasi'] ? 'Ya' : ''];
            foreach ($v as $k => $x) {
                $ws->setCellValue([$k + 1, $b], $x);
            }
            if ($t['status'] === 'DIBATALKAN') {
                $ws->getStyle("A{$b}:O{$b}")->getFont()->getColor()->setRGB('8A96A3');
            }
            $b++;
        }
        if ($rows) {
            EksporAbsensiService::bingkai($ws, 'A4:O' . ($b - 1));
            $ws->setAutoFilter('A4:O' . ($b - 1));
        } else {
            $ws->setCellValue('A5', 'Tidak ada temuan pada periode ini.');
        }
        foreach (['A' => 22, 'B' => 16, 'C' => 7, 'D' => 40, 'E' => 7, 'F' => 12, 'G' => 9, 'H' => 9, 'I' => 11, 'J' => 10, 'K' => 22, 'L' => 48, 'M' => 36, 'N' => 36, 'O' => 9] as $c => $w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }
        $ws->getStyle("D5:N{$b}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
    }

    private static function sheetSp(Worksheet $ws, string $judul, string $sub, int $pid, string $awal, string $akhir, string $in): void
    {
        $ws->setTitle('SP & Teguran');
        $kol = ['Satpam', 'Tanggal', 'Tingkat', 'Nomor surat', 'Berlaku sampai', 'Potong gaji', 'Alasan', 'Temuan', 'Surat diunggah', 'Status', 'Dicatat oleh'];
        EksporAbsensiService::kepala($ws, $judul, $sub, $kol);
        $rows = array_filter(SanksiService::daftar($pid, ['batal' => 1]), fn ($r) => in_array($r['pengguna_id'], array_map('intval', explode(',', $in)), true)
            && $r['tanggal'] <= $akhir && ($r['tanggal'] >= $awal || ($r['berlaku_sampai'] && $r['berlaku_sampai'] >= $awal)));
        $b = 5;
        foreach ($rows as $r) {
            $v = [$r['nama'], $r['tanggal'], $r['label'], (string) $r['nomor'], $r['berlaku_sampai'] ?: '—', $r['potongan_gaji_persen'] ? $r['potongan_gaji_persen'] . '%' : '', (string) $r['alasan'],
                (string) $r['temuan_kode'], $r['berkas_id'] ? 'Ya' : 'Belum', ['BERLAKU' => 'Berlaku', 'BERAKHIR' => 'Berakhir', 'TERCATAT' => 'Tercatat', 'DIBATALKAN' => 'Dibatalkan: ' . $r['alasan_batal']][$r['status']], $r['dicatat_oleh_nama']];
            foreach ($v as $k => $x) {
                $ws->setCellValue([$k + 1, $b], $x);
            }
            $b++;
        }
        if ($rows) {
            EksporAbsensiService::bingkai($ws, 'A4:K' . ($b - 1));
        } else {
            $ws->setCellValue('A5', 'Tidak ada SP/teguran yang tercatat atau berlaku pada periode ini.');
        }
        foreach (['A' => 22, 'B' => 12, 'C' => 16, 'D' => 20, 'E' => 14, 'F' => 10, 'G' => 48, 'H' => 9, 'I' => 10, 'J' => 22, 'K' => 18] as $c => $w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }
        $ws->getStyle("G5:G{$b}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
    }
}
