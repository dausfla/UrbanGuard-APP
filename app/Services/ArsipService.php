<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use App\Support\Tx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Arsip hasil patroli: satu ZIP per minggu (rekap Excel + galeri HTML luring + foto tegak), dibuat `ug:arsip` di latar belakang.
 *
 * Aturan aman menghapus foto dari server:
 *  1. Hanya foto di `arsip_berkas`, yaitu yang isinya sudah dicocokkan byte demi byte di dalam ZIP.
 *  2. Superadmin harus menunjukkan sidik (SHA-256) ZIP yang tersimpan di komputernya + mengetik HAPUS.
 *  3. Foto patroli yang ada temuannya, belum ditinjau, atau dipakai sebagai bukti/lampiran TIDAK dihapus.
 *  Data patroli, jam, dan nilai tidak pernah dihapus; hanya file fotonya.
 */
class ArsipService
{
    private const SISA_DISK_MIN = 2_147_483_648; // jangan membuat ZIP bila sisa disk akan < 2 GB
    private const MAKS_PERCOBAAN = 3;

    public static function dir(): string
    {
        $f = FotoService::folder();

        return WRITEPATH . 'arsip' . ($f === 'uploads' ? '' : '-' . $f);
    }

    /** Periode 26–25 dibagi 4 bagian: 7 hari ×3, bagian terakhir sampai tanggal 25. */
    public static function minggu(string $periode): array
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
            throw new BusinessException('PERIODE', 'Periode tidak valid.', 422);
        }
        [$a, $b] = PenilaianService::rentang($periode);
        $out = [];
        for ($i = 0; $i < 4; $i++) {
            $out[] = ['dari' => substr(ClockService::plus($a, '+' . (7 * $i) . ' days'), 0, 10), 'sampai' => $i === 3 ? substr($b, 0, 10) : substr(ClockService::plus($a, '+' . (7 * $i + 6) . ' days'), 0, 10)];
        }

        return $out;
    }

    public static function daftar(int $pid, string $periode): array
    {
        $db   = db_connect();
        $per  = PenilaianService::daftarPeriode($pid);
        $periode = $periode ?: $per[0]['periode'];
        $hari = substr(ClockService::fmt(), 0, 10);
        $rows = [];
        foreach (self::minggu($periode) as $m) {
            $isi = $db->query("SELECT COUNT(DISTINCT pa.id) patroli, COUNT(b.id) foto, COALESCE(SUM(b.ukuran_byte),0) byte
                               FROM patroli pa LEFT JOIN foto_patroli f ON f.patroli_id=pa.id LEFT JOIN berkas b ON b.id=f.berkas_id AND b.dihapus_at IS NULL
                               WHERE pa.proyek_id=? AND pa.mulai_at>=? AND pa.mulai_at < ? + INTERVAL 1 DAY", [$pid, $m['dari'], $m['sampai']])->getRowArray();
            $a = $db->table('arsip')->where(['proyek_id' => $pid, 'dari' => $m['dari']])->get()->getRowArray();
            $rows[] = $m + ['patroli' => (int) $isi['patroli'], 'foto_server' => (int) $isi['foto'], 'byte_server' => (int) $isi['byte'],
                'selesai' => $m['sampai'] < $hari, 'arsip' => $a ? self::ringkas($a) : null];
        }
        $foto = $db->query("SELECT COUNT(*) n, COALESCE(SUM(ukuran_byte),0) b FROM berkas WHERE proyek_id=? AND dihapus_at IS NULL", [$pid])->getRowArray();

        return ['periode' => $periode, 'periode_opsi' => $per, 'minggu' => $rows, 'min_hari' => SettingService::int('arsip.hapus_min_hari', 0, $pid),
            'penyimpanan' => ['foto_jumlah' => (int) $foto['n'], 'foto_byte' => (int) $foto['b'], 'sisa_byte' => (int) @disk_free_space(WRITEPATH), 'total_byte' => (int) @disk_total_space(WRITEPATH)]];
    }

    private static function ringkas(array $a): array
    {
        $bisa = $a['status'] === 'SIAP' ? count(self::bolehHapus($a)) : 0;
        $sisa = $a['status'] === 'SIAP' ? (int) db_connect()->query('SELECT COUNT(*) n FROM arsip_berkas ab JOIN berkas b ON b.id=ab.berkas_id WHERE ab.arsip_id=? AND b.dihapus_at IS NULL', [$a['id']])->getRow()->n : 0;

        return ['id' => (int) $a['id'], 'status' => $a['status'], 'galat' => $a['galat'], 'jumlah_patroli' => (int) $a['jumlah_patroli'], 'jumlah_foto' => (int) $a['jumlah_foto'],
            'nama_file' => $a['nama_file'], 'ukuran_byte' => (int) $a['ukuran_byte'], 'sha256' => $a['sha256'], 'siap_at' => $a['siap_at'], 'diunduh_at' => $a['diunduh_at'],
            'zip_ada' => $a['status'] === 'SIAP' && ! $a['zip_dihapus_at'], 'foto_dihapus_at' => $a['foto_dihapus_at'], 'foto_dihapus_jumlah' => (int) $a['foto_dihapus_jumlah'],
            'foto_dihapus_byte' => (int) $a['foto_dihapus_byte'], 'bisa_dihapus' => $bisa, 'dilindungi' => $sisa - $bisa];
    }

    /** Antrekan pembuatan ZIP untuk minggu yang dimulai pada $dari. */
    public static function antre(int $pid, string $dari): array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari) || ! strtotime($dari)) {
            throw new BusinessException('TANGGAL', 'Tanggal tidak valid.', 422);
        }
        $periode = PenilaianService::periodeDari($dari . ' 00:00:00');
        $m = array_values(array_filter(self::minggu($periode), static fn ($x) => $x['dari'] === $dari))[0] ?? throw new BusinessException('TANGGAL', 'Minggu arsip tidak dikenal.', 422);
        if ($m['sampai'] >= substr(ClockService::fmt(), 0, 10)) {
            throw new BusinessException('BELUM_SELESAI', 'Minggu ini belum selesai. Arsip bisa dibuat mulai tanggal ' . EksporAbsensiService::tgl(substr(ClockService::plus($m['sampai'] . ' 00:00:00', '+1 day'), 0, 10)) . '.', 409);
        }

        return Tx::run(function ($db) use ($pid, $m, $periode) {
            $n = $db->query("SELECT COUNT(*) n, SUM(status='BERJALAN') jalan FROM patroli WHERE proyek_id=? AND mulai_at>=? AND mulai_at < ? + INTERVAL 1 DAY", [$pid, $m['dari'], $m['sampai']])->getRowArray();
            if (! (int) $n['n']) {
                throw new BusinessException('KOSONG', 'Tidak ada patroli pada minggu ini.', 404);
            }
            if ((int) $n['jalan']) {
                throw new BusinessException('MASIH_BERJALAN', 'Masih ada patroli yang berjalan pada minggu ini.', 409);
            }
            $a = $db->query('SELECT * FROM arsip WHERE proyek_id=? AND dari=? FOR UPDATE', [$pid, $m['dari']])->getRowArray();
            $baru = ['status' => 'ANTRE', 'percobaan' => 0, 'galat' => null, 'dibuat_oleh' => Ctx::uid(), 'dibuat_at' => ClockService::fmt()];
            if ($a) {
                if (in_array($a['status'], ['ANTRE', 'DIBUAT'], true)) {
                    throw new BusinessException('SEDANG_DIBUAT', 'Arsip minggu ini sedang dibuat.', 409);
                }
                if ($a['foto_dihapus_at']) {
                    throw new BusinessException('SUDAH_DIKOSONGKAN', 'Foto minggu ini sudah dihapus dari server, jadi arsipnya tidak bisa dibuat ulang. Pakai ZIP yang Anda simpan.', 409);
                }
                self::hapusFile($a);
                $db->table('arsip_berkas')->where('arsip_id', $a['id'])->delete();
                $db->table('arsip')->where('id', $a['id'])->update($baru + ['sha256' => null, 'nama_file' => null, 'ukuran_byte' => null, 'siap_at' => null, 'diunduh_at' => null, 'zip_dihapus_at' => null, 'token_hash' => null]);
                $id = (int) $a['id'];
            } else {
                $db->table('arsip')->insert($baru + ['proyek_id' => $pid, 'periode' => $periode, 'dari' => $m['dari'], 'sampai' => $m['sampai']]);
                $id = (int) $db->insertID();
            }
            AuditService::log('ARSIP_DIBUAT', 'arsip', $id, null, $m, null, $pid);

            return ['id' => $id, 'status' => 'ANTRE'];
        });
    }

    /* ===================== pekerjaan latar (ug:arsip) ===================== */
    public static function jalan(): array
    {
        $db  = db_connect();
        $db->simpleQuery("SET time_zone = '+07:00'");
        $r   = ['dibuat' => 0, 'gagal' => 0, 'zip_dibersihkan' => 0, 'diingatkan' => self::ingatkan()];
        foreach ($db->query("SELECT * FROM arsip WHERE status='SIAP' AND zip_dihapus_at IS NULL")->getResultArray() as $a) {
            $hari = max(1, SettingService::int('arsip.simpan_zip_hari', 7, (int) $a['proyek_id']));
            if ($a['siap_at'] < ClockService::plus(ClockService::fmt(), "-{$hari} days")) {
                self::hapusFile($a);
                $db->table('arsip')->where('id', $a['id'])->update(['zip_dihapus_at' => ClockService::fmt(), 'token_hash' => null]);
                $r['zip_dibersihkan']++;
            }
        }
        // Kunci ug_arsip dipegang pemanggil, jadi baris DIBUAT pasti sisa proses yang terputus (mis. container diganti): ulangi.
        $a = $db->query("SELECT * FROM arsip WHERE status IN ('ANTRE','DIBUAT') ORDER BY id LIMIT 1")->getRowArray();
        if (! $a) {
            return $r;
        }
        if ((int) $a['percobaan'] >= self::MAKS_PERCOBAAN) {
            $db->table('arsip')->where('id', $a['id'])->update(['status' => 'GAGAL', 'galat' => $a['galat'] ?: 'Pembuatan terputus berulang kali.']);
            $r['gagal']++;

            return $r;
        }
        $db->table('arsip')->where('id', $a['id'])->update(['status' => 'DIBUAT', 'percobaan' => (int) $a['percobaan'] + 1]);
        $nama = 'arsip-patroli-' . $a['dari'] . '-sd-' . $a['sampai'] . '.zip';
        $tmp  = self::dir() . '/tmp-' . $a['id'];
        try {
            [$hasil, $isi] = self::buatZip($a, $nama, $tmp);
            Tx::run(function ($db) use ($a, $hasil, $isi) {
                $db->table('arsip_berkas')->where('arsip_id', $a['id'])->delete();
                foreach (array_chunk($isi, 300) as $c) {
                    $db->table('arsip_berkas')->insertBatch($c);
                }
                $db->table('arsip')->where('id', $a['id'])->update($hasil + ['status' => 'SIAP', 'galat' => null, 'siap_at' => ClockService::fmt(), 'zip_dihapus_at' => null]);
            });
            NotifikasiService::kirim((int) $a['proyek_id'], (int) $a['dibuat_oleh'], 'ARSIP_SIAP', 'Arsip patroli siap diunduh', EksporAbsensiService::tgl($a['dari']) . ' s.d. ' . EksporAbsensiService::tgl($a['sampai']) . ' · ' . $hasil['jumlah_foto'] . ' foto.', ['url' => '/admin#arsip']);
            $r['dibuat']++;
        } catch (\Throwable $e) {
            log_message('error', 'Arsip #' . $a['id'] . ': ' . $e->getMessage());
            @unlink(self::dir() . '/' . $nama);
            $db->table('arsip')->where('id', $a['id'])->update(['status' => 'GAGAL', 'galat' => mb_substr($e instanceof BusinessException ? $e->getMessage() : 'Gagal membuat ZIP: ' . $e->getMessage(), 0, 255)]);
            $r['gagal']++;
        } finally {
            foreach (glob($tmp . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmp);
        }

        return $r;
    }

    /** Tanggal 26–30: ingatkan Superadmin sekali bahwa periode yang baru selesai siap diarsipkan. */
    private static function ingatkan(): int
    {
        $now = ClockService::now();
        $n = 0;
        if ((int) $now->format('d') < 26 || (int) $now->format('d') > 30 || (int) $now->format('H') < 9) {
            return 0;
        }
        $db = db_connect();
        $periode = $now->format('Y-m');
        [$a, $b] = PenilaianService::rentang($periode);
        foreach ($db->table('proyek')->select('id')->get()->getResultArray() as $p) {
            $pid = (int) $p['id'];
            if (! $db->query('SELECT 1 FROM patroli WHERE proyek_id=? AND mulai_at BETWEEN ? AND ? LIMIT 1', [$pid, $a, $b])->getRow() || ! ($admin = NotifikasiService::adminIds($pid))) {
                continue;
            }
            $db->query('INSERT IGNORE INTO pengingat_terkirim (kunci, pengguna_id, dibuat_at) VALUES (?, ?, ?)', ["arsip:{$pid}:{$periode}", $admin[0], ClockService::fmt()]);
            if ($db->affectedRows() > 0) {
                NotifikasiService::kirim($pid, $admin, 'ARSIP_INGAT', 'Saatnya mengarsipkan patroli', 'Periode ' . PenilaianService::label($periode) . ' sudah selesai. Unduh arsipnya di menu Bukti → Arsip.', ['url' => '/admin#arsip']);
                $n++;
            }
        }

        return $n;
    }

    /** @return array{0:array,1:list<array>} kolom arsip & baris arsip_berkas */
    private static function buatZip(array $a, string $nama, string $tmp): array
    {
        $db = db_connect();
        [$patroli, $foto] = self::data($a);
        $butuh = array_sum(array_column($foto, 'ukuran_byte'));
        if (disk_free_space(WRITEPATH) - 2 * $butuh < self::SISA_DISK_MIN) {
            throw new BusinessException('DISK', 'Sisa penyimpanan server tidak cukup untuk membuat arsip ini.', 507);
        }
        if (! is_dir($tmp) && ! mkdir($tmp, 0770, true) && ! is_dir($tmp)) {
            throw new \RuntimeException('folder arsip tidak bisa dibuat');
        }
        $path = self::dir() . '/' . $nama;
        @unlink($path);
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('ZIP tidak bisa dibuka');
        }
        $isi = [];
        $sumber = [];
        foreach ($foto as &$f) {
            $src = $f['berkas_id'] && ! $f['dihapus_at'] ? FotoService::path($f) : null;
            $f['file'] = null;
            if (! $src) {
                continue;
            }
            if ((int) $f['rotasi']) { // tegak di semua penampil foto: beri tanda arah EXIF, piksel aslinya tidak diubah
                $t = $tmp . '/' . $f['berkas_id'] . '.jpg';
                if (file_put_contents($t, self::tandaiArah((string) file_get_contents($src), (int) $f['rotasi'])) === false) {
                    throw new \RuntimeException('gagal menulis berkas sementara');
                }
                $src = $t;
            }
            $f['file'] = 'foto/' . substr($f['mulai_at'], 0, 10) . '/' . self::folderPatroli($f) . '/' . sprintf('%02d', $f['no']) . '-' . self::aman($f['nama_titik'] ?: 'foto') . '.jpg';
            $zip->addFile($src, $f['file']);
            $zip->setCompressionName($f['file'], \ZipArchive::CM_STORE); // JPEG sudah terkompres: simpan apa adanya (hemat CPU)
            $sumber[$f['file']] = $src;
            $isi[] = ['arsip_id' => (int) $a['id'], 'berkas_id' => (int) $f['berkas_id'], 'patroli_id' => (int) $f['patroli_id']];
        }
        unset($f);
        if (count($sumber) !== count($isi)) {
            throw new \RuntimeException('nama file foto bentrok');
        }
        $xlsx = $tmp . '/rekap.xlsx';
        self::excel($a, $patroli, $foto, $xlsx);
        $zip->addFile($xlsx, 'rekap-patroli.xlsx');
        $zip->addFromString('buka-galeri.html', self::html($a, $patroli, $foto));
        $zip->addFromString('BACA-SAYA.txt', "Arsip patroli Urban Guard\r\n" . EksporAbsensiService::tgl($a['dari']) . ' s.d. ' . EksporAbsensiService::tgl($a['sampai']) . "\r\n\r\n"
            . "1. Klik kanan ZIP ini lalu Extract / Ekstrak ke sebuah folder.\r\n2. Buka buka-galeri.html untuk melihat foto (tanpa internet).\r\n3. rekap-patroli.xlsx berisi data patroli dan daftar foto.\r\n\r\n"
            . "SIMPAN file ZIP aslinya di dua tempat (mis. laptop dan Google Drive). ZIP asli diperlukan untuk mengosongkan foto di server.\r\n");
        if (! $zip->close()) {
            throw new \RuntimeException('ZIP gagal ditulis');
        }
        // Buktikan isi ZIP sama dengan sumbernya sebelum dinyatakan siap.
        $z = new \ZipArchive();
        if ($z->open($path, \ZipArchive::CHECKCONS) !== true) {
            throw new \RuntimeException('ZIP rusak saat diperiksa');
        }
        foreach ($sumber as $n => $src) {
            $s = $z->getStream($n);
            $h = hash_init('sha256');
            if (! $s || hash_update_stream($h, $s) < 1 || ! hash_equals((string) hash_file('sha256', $src), hash_final($h))) {
                throw new \RuntimeException('isi ZIP tidak cocok: ' . $n);
            }
            fclose($s);
        }
        $z->close();

        return [['nama_file' => $nama, 'ukuran_byte' => filesize($path), 'sha256' => hash_file('sha256', $path), 'jumlah_patroli' => count($patroli), 'jumlah_foto' => count($isi)], $isi];
    }

    private static function data(array $a): array
    {
        $db  = db_connect();
        $arg = [$a['proyek_id'], $a['dari'], $a['sampai']];
        $w   = 'pa.proyek_id=? AND pa.mulai_at>=? AND pa.mulai_at < ? + INTERVAL 1 DAY';
        $patroli = [];
        foreach ($db->query("SELECT pa.*, u.nama_lengkap AS nama, p.kode AS pos, s.jam_lapor, l.status_waktu, l.dikirim_at, l.menit_terlambat
                             FROM patroli pa JOIN pengguna u ON u.id=pa.pengguna_id JOIN pos p ON p.id=pa.pos_id LEFT JOIN slot_laporan s ON s.id=pa.slot_laporan_id LEFT JOIN laporan l ON l.patroli_id=pa.id
                             WHERE $w ORDER BY pa.mulai_at, pa.id", $arg)->getResultArray() as $p) {
            $patroli[(int) $p['id']] = $p + ['temuan' => []];
        }
        foreach ($db->query("SELECT pa.id, t.kode, t.status FROM patroli pa JOIN temuan t ON (t.rujukan_tipe='patroli' AND t.rujukan_id=pa.id) OR (t.rujukan_tipe='slot_laporan' AND t.rujukan_id=pa.slot_laporan_id) WHERE $w ORDER BY t.id", $arg)->getResultArray() as $t) {
            $patroli[(int) $t['id']]['temuan'][] = $t['kode'] . ($t['status'] === 'DIBATALKAN' ? ' (dibatalkan)' : '');
        }
        $foto = $db->query("SELECT f.id, f.patroli_id, f.jenis, f.nama_titik, f.berkas_id, f.diambil_at, un.kode AS unit, pa.mulai_at, u.nama_lengkap AS nama, p.kode AS pos,
                                   b.path_relatif, b.ukuran_byte, b.rotasi, b.dihapus_at, b.lat, b.lng
                            FROM foto_patroli f JOIN patroli pa ON pa.id=f.patroli_id JOIN pengguna u ON u.id=pa.pengguna_id JOIN pos p ON p.id=pa.pos_id
                            LEFT JOIN unit un ON un.id=f.unit_id LEFT JOIN berkas b ON b.id=f.berkas_id
                            WHERE $w ORDER BY pa.mulai_at, pa.id, f.jenis='TEMUAN', f.urutan_rute, f.id", $arg)->getResultArray();
        $no = [];
        foreach ($foto as &$f) {
            $f['no'] = $no[$f['patroli_id']] = ($no[$f['patroli_id']] ?? 0) + 1;
        }

        return [$patroli, $foto];
    }

    private static function aman(string $s): string
    {
        return trim(mb_substr((string) preg_replace('/[^A-Za-z0-9]+/', '-', $s), 0, 50), '-') ?: 'x';
    }

    private static function folderPatroli(array $f): string
    {
        return substr($f['mulai_at'], 11, 2) . substr($f['mulai_at'], 14, 2) . '-' . self::aman($f['pos']) . '-' . self::aman($f['nama']) . '-P' . $f['patroli_id'];
    }

    /** Sisipkan EXIF Orientation (6 = putar 90° kanan, 3 = 180°, 8 = 90° kiri) tepat setelah penanda awal JPEG. */
    public static function tandaiArah(string $jpg, int $rotasi): string
    {
        $o = [90 => 6, 180 => 3, 270 => 8][$rotasi] ?? 0;
        if (! $o || ! str_starts_with($jpg, "\xFF\xD8")) {
            return $jpg;
        }
        $tiff = "II\x2A\x00" . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, $o, 0) . pack('V', 0);

        return "\xFF\xD8\xFF\xE1" . pack('n', 2 + 6 + strlen($tiff)) . "Exif\0\0" . $tiff . substr($jpg, 2);
    }

    private static function status(array $p): string
    {
        return $p['dibatalkan_at'] || $p['status'] === 'DIBATALKAN' ? 'Dibatalkan' : ($p['kondisi'] === 'ADA_TEMUAN' ? 'Ada temuan' : ($p['kondisi'] === 'AMAN' ? 'Aman' : 'Tidak selesai'));
    }

    private static function waktuKirim(array $p): string
    {
        return $p['status_waktu'] === 'TERLAMBAT' ? 'Terlambat ' . (int) $p['menit_terlambat'] . ' mnt' : ($p['status_waktu'] ? 'Tepat waktu' : '');
    }

    private static function excel(array $a, array $patroli, array $foto, string $path): void
    {
        $ss = new Spreadsheet();
        $periode = EksporAbsensiService::tgl($a['dari']) . ' s.d. ' . EksporAbsensiService::tgl($a['sampai']) . ' · dibuat ' . substr(ClockService::fmt(), 0, 16) . ' WIB';
        $jml = array_count_values(array_column(array_filter($foto, static fn ($f) => $f['berkas_id']), 'patroli_id'));
        $total = array_count_values(array_column($foto, 'patroli_id'));
        $baris = [];
        foreach ($patroli as $id => $p) {
            $baris[] = [$id, substr($p['mulai_at'], 0, 10), $p['nama'], $p['pos'], $p['jam_lapor'] ? substr($p['jam_lapor'], 11, 5) : '', substr($p['mulai_at'], 11, 5), $p['selesai_at'] ? substr($p['selesai_at'], 11, 5) : '',
                $p['durasi_detik'] !== null ? round($p['durasi_detik'] / 60, 1) : '', self::status($p), self::waktuKirim($p), $jml[$id] ?? 0, $total[$id] ?? 0, implode(', ', $p['temuan']), (string) $p['narasi']];
        }
        $rinci = [];
        foreach ($foto as $f) {
            $rinci[] = [(int) $f['patroli_id'], $f['no'], $f['nama'], $f['pos'], (string) $f['nama_titik'], (string) $f['unit'], (string) $f['diambil_at'], $f['lat'] !== null ? $f['lat'] . ', ' . $f['lng'] : '',
                $f['file'] ?? ($f['berkas_id'] ? 'foto sudah tidak ada di server' : 'tidak difoto')];
        }
        foreach ([['Patroli', 'Rekap Patroli', ['No. patroli', 'Tanggal', 'Satpam', 'Pos', 'Jam tugas', 'Mulai', 'Selesai', 'Durasi (mnt)', 'Kondisi', 'Laporan', 'Foto terisi', 'Jumlah titik', 'Temuan', 'Narasi'], $baris, [11, 12, 22, 8, 9, 8, 8, 9, 13, 18, 9, 9, 18, 60]],
            ['Foto', 'Daftar Foto Patroli', ['No. patroli', 'Urutan', 'Satpam', 'Pos', 'Titik foto', 'Unit', 'Waktu diambil', 'Koordinat', 'File di dalam arsip'], $rinci, [11, 8, 22, 8, 34, 8, 20, 24, 80]]] as $i => [$tab, $judul, $kol, $isi, $lebar]) {
            $ws = $i ? $ss->createSheet() : $ss->getActiveSheet();
            $ws->setTitle($tab);
            EksporAbsensiService::kepala($ws, $judul, $periode, $kol);
            $b = 5;
            foreach ($isi as $r) {
                foreach ($r as $c => $v) { // teks ditulis sebagai teks: narasi berawalan "=" tidak menjadi rumus
                    is_string($v) ? $ws->setCellValueExplicit([$c + 1, $b], $v, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING) : $ws->setCellValue([$c + 1, $b], $v);
                }
                $b++;
            }
            $akhir = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($kol));
            if ($isi) {
                $ws->setAutoFilter("A4:{$akhir}" . ($b - 1));
            }
            foreach ($lebar as $c => $w) {
                $ws->getColumnDimensionByColumn($c + 1)->setWidth($w);
            }
        }
        $ss->setActiveSheetIndex(0);
        (new Xlsx($ss))->save($path);
        $ss->disconnectWorksheets();
    }

    private static function html(array $a, array $patroli, array $foto): string
    {
        $e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $per = [];
        foreach ($foto as $f) {
            $per[$f['patroli_id']][] = $f;
        }
        $isi = '';
        $tgl = '';
        foreach ($patroli as $id => $p) {
            if ($tgl !== $t = substr($p['mulai_at'], 0, 10)) {
                $isi .= '<h2>' . $e(EksporAbsensiService::tgl($t)) . '</h2>';
                $tgl = $t;
            }
            $s = self::status($p);
            $isi .= '<details data-n="' . $e(mb_strtolower($p['nama'] . ' ' . $p['pos'] . ' ' . $t . ' ' . $s)) . '"><summary><b>' . $e(substr($p['mulai_at'], 11, 5) . ($p['selesai_at'] ? '–' . substr($p['selesai_at'], 11, 5) : '')) . '</b> ' . $e($p['nama'] . ' · ' . $p['pos'])
                . ' <span class="' . ($s === 'Aman' ? 'ok' : 'cek') . '">' . $e($s) . '</span> <small>' . $e(implode(' · ', array_filter([self::waktuKirim($p), $p['temuan'] ? 'Temuan ' . implode(', ', $p['temuan']) : '', 'No. ' . $id]))) . '</small></summary>'
                . ($p['narasi'] ? '<p>' . nl2br($e($p['narasi'])) . '</p>' : '') . '<div class="g">';
            foreach ($per[$id] ?? [] as $f) {
                $isi .= '<figure>' . ($f['file'] ? '<a href="' . $e($f['file']) . '" target="_blank"><img loading="lazy" src="' . $e($f['file']) . '" alt=""></a>' : '<div class="x">Tidak ada foto</div>')
                    . '<figcaption>' . $e($f['nama_titik']) . '<br><small>' . $e(substr((string) $f['diambil_at'], 11, 5)) . '</small></figcaption></figure>';
            }
            $isi .= '</div></details>';
        }

        return '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Arsip patroli ' . $e($a['dari'] . ' s.d. ' . $a['sampai']) . '</title><style>'
            . 'body{font:16px/1.5 system-ui,sans-serif;max-width:1100px;margin:0 auto;padding:20px;color:#1a2433;background:#f5f7fa}h1{font-size:1.5rem;margin:0}h2{font-size:1.05rem;margin:28px 0 8px}input{font:inherit;width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #c5cedb;border-radius:8px;margin-top:14px}'
            . 'details{background:#fff;border:1px solid #dbe2ea;border-radius:10px;margin:6px 0}summary{cursor:pointer;padding:11px 14px}summary small{color:#5a6a7c}details p{margin:0 14px 10px}.ok,.cek{font-size:.8rem;padding:2px 8px;border-radius:99px;background:#e4f4ec;color:#12603a}.cek{background:#fff1d9;color:#7a4a00}'
            . '.g{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:10px;padding:0 14px 14px;align-items:start}figure{margin:0}img{width:100%;height:auto;border-radius:8px;display:block;image-orientation:from-image}figcaption{font-size:.85rem;margin-top:4px}.x{padding:40px 0;text-align:center;background:#eef1f5;border-radius:8px;color:#5a6a7c}'
            . '</style></head><body><h1>Arsip patroli Casa Nawasena</h1><div>' . $e(EksporAbsensiService::tgl($a['dari']) . ' s.d. ' . EksporAbsensiService::tgl($a['sampai'])) . ' · ' . count($patroli) . ' patroli</div>'
            . '<input id="c" type="search" placeholder="Cari satpam, pos, tanggal (2026-12-05), atau &quot;temuan&quot;" aria-label="Cari patroli">' . $isi
            . '<script>document.getElementById("c").oninput=function(){var q=this.value.toLowerCase().trim();document.querySelectorAll("details").forEach(function(d){d.hidden=q&&d.dataset.n.indexOf(q)<0})}</script></body></html>';
    }

    /* ===================== unduh & kosongkan ===================== */
    private static function ambil(int $pid, int $id, bool $kunci = false): array
    {
        return db_connect()->query('SELECT * FROM arsip WHERE id=? AND proyek_id=?' . ($kunci ? ' FOR UPDATE' : ''), [$id, $pid])->getRowArray() ?? throw new BusinessException('ARSIP_TIDAK_ADA', 'Arsip tidak ditemukan.', 404);
    }

    private static function hapusFile(array $a): void
    {
        if ($a['nama_file'] && preg_match('/^arsip-patroli-[0-9a-z-]+\.zip$/', $a['nama_file'])) {
            @unlink(self::dir() . '/' . $a['nama_file']);
        }
    }

    public static function tautan(int $pid, int $id): array
    {
        $a = self::ambil($pid, $id);
        if ($a['status'] !== 'SIAP' || $a['zip_dihapus_at'] || ! is_file(self::dir() . '/' . $a['nama_file'])) {
            throw new BusinessException('ZIP_TIDAK_ADA', 'File ZIP sudah tidak ada di server. Buat ulang arsipnya.', 410);
        }
        $token = bin2hex(random_bytes(24));
        db_connect()->table('arsip')->where('id', $id)->update(['token_hash' => hash('sha256', $token), 'token_sampai' => ClockService::plus(ClockService::fmt(), '+10 minutes')]);
        AuditService::log('ARSIP_DIUNDUH', 'arsip', $id, null, ['file' => $a['nama_file']], null, $pid);

        return ['path' => "/api/v1/arsip/{$id}/unduh/{$token}", 'nama_file' => $a['nama_file'], 'ukuran_byte' => (int) $a['ukuran_byte']];
    }

    public static function fileDariToken(int $id, string $token): ?array
    {
        $db = db_connect();
        $a = $db->table('arsip')->where('id', $id)->get()->getRowArray();
        if (! $a || ! $a['token_hash'] || $a['status'] !== 'SIAP' || $a['zip_dihapus_at'] || $a['token_sampai'] < ClockService::fmt() || ! hash_equals($a['token_hash'], hash('sha256', $token))) {
            return null;
        }
        $p = self::dir() . '/' . $a['nama_file'];
        if (! is_file($p)) {
            return null;
        }
        $db->table('arsip')->where('id', $id)->update(['diunduh_at' => ClockService::fmt()]);

        return ['path' => $p, 'nama' => $a['nama_file']];
    }

    /** Foto di dalam ZIP yang boleh dihapus dari server (bukan bukti temuan/tinjauan/lampiran). */
    private static function bolehHapus(array $a): array
    {
        return db_connect()->query("SELECT b.id, b.path_relatif, b.ukuran_byte FROM arsip_berkas ab JOIN berkas b ON b.id=ab.berkas_id JOIN patroli pa ON pa.id=ab.patroli_id
            WHERE ab.arsip_id=? AND b.dihapus_at IS NULL AND b.kategori IN ('PATROLI','PATROLI_TEMUAN')
              AND pa.status<>'BERJALAN' AND pa.tinjauan_status NOT IN ('MENUNGGU','DIJADIKAN_TEMUAN') AND (pa.kondisi IS NULL OR pa.kondisi<>'ADA_TEMUAN')
              AND NOT EXISTS (SELECT 1 FROM foto_patroli f WHERE f.berkas_id=b.id AND f.jenis='TEMUAN')
              AND NOT EXISTS (SELECT 1 FROM temuan t WHERE t.status<>'DIBATALKAN' AND ((t.rujukan_tipe='patroli' AND t.rujukan_id=pa.id) OR (t.rujukan_tipe='slot_laporan' AND t.rujukan_id=pa.slot_laporan_id)))
              AND NOT EXISTS (SELECT 1 FROM lampiran l WHERE l.berkas_id=b.id) AND NOT EXISTS (SELECT 1 FROM sp WHERE sp.berkas_id=b.id)
              AND NOT EXISTS (SELECT 1 FROM absensi ab2 WHERE ab2.berkas_id=b.id) AND NOT EXISTS (SELECT 1 FROM cek_kehadiran_target c WHERE c.berkas_id=b.id)
              AND NOT EXISTS (SELECT 1 FROM serah_terima s WHERE s.foto_rak_berkas_id=b.id)
              AND NOT EXISTS (SELECT 1 FROM paket pk WHERE pk.foto_label_id=b.id OR pk.foto_rusak_id=b.id)", [$a['id']])->getResultArray();
    }

    public static function hapusFoto(int $pid, int $id, string $sha, string $konfirmasi): array
    {
        if ($konfirmasi !== 'HAPUS') {
            throw new BusinessException('KONFIRMASI', 'Ketik HAPUS untuk melanjutkan.', 422);
        }
        $hapus = [];
        $r = Tx::run(function ($db) use ($pid, $id, $sha, &$hapus) {
            $a = self::ambil($pid, $id, true);
            if ($a['status'] !== 'SIAP' || ! $a['sha256']) {
                throw new BusinessException('BELUM_SIAP', 'Arsip belum siap.', 409);
            }
            if (! hash_equals($a['sha256'], strtolower($sha))) {
                throw new BusinessException('ZIP_BEDA', 'File yang dipilih tidak sama dengan arsip ini, atau unduhannya tidak lengkap. Unduh ulang lalu coba lagi.', 422);
            }
            $min = SettingService::int('arsip.hapus_min_hari', 0, $pid);
            if ($min > 0 && ClockService::plus($a['sampai'] . ' 23:59:59', "+{$min} days") > ClockService::fmt()) {
                throw new BusinessException('BELUM_BOLEH', "Foto baru boleh dihapus {$min} hari setelah akhir minggu arsip (Pengaturan).", 409);
            }
            $hapus = self::bolehHapus($a);
            if (! $hapus) {
                throw new BusinessException('KOSONG', 'Tidak ada foto yang bisa dihapus. Foto yang tersisa terkait temuan atau masih ditinjau.', 409);
            }
            $now = ClockService::fmt();
            $byte = array_sum(array_column($hapus, 'ukuran_byte'));
            foreach (array_chunk(array_column($hapus, 'id'), 500) as $c) {
                $db->table('berkas')->whereIn('id', $c)->update(['dihapus_at' => $now]);
            }
            $db->table('arsip')->where('id', $id)->update(['foto_dihapus_at' => $now, 'foto_dihapus_oleh' => Ctx::uid(), 'foto_dihapus_jumlah' => (int) $a['foto_dihapus_jumlah'] + count($hapus),
                'foto_dihapus_byte' => (int) $a['foto_dihapus_byte'] + $byte, 'zip_dihapus_at' => $a['zip_dihapus_at'] ?: $now, 'token_hash' => null]);
            AuditService::log('ARSIP_FOTO_DIHAPUS', 'arsip', $id, null, ['jumlah' => count($hapus), 'byte' => $byte, 'sha256' => $a['sha256']], null, $pid);

            return ['dihapus' => count($hapus), 'byte' => $byte, 'a' => $a];
        });
        // File dihapus SETELAH transaksi tercatat: bila terputus di sini, yang tersisa hanya file yatim, bukan data yang menunjuk file hilang.
        self::hapusFile($r['a']);
        $gagal = 0;
        foreach ($hapus as $b) {
            $p = FotoService::path($b);
            if ($p && ! @unlink($p)) {
                $gagal++;
            }
        }
        if ($gagal) {
            log_message('error', "Arsip #{$id}: {$gagal} file foto gagal dihapus dari disk.");
        }

        return ['dihapus' => $r['dihapus'], 'byte' => $r['byte'], 'gagal' => $gagal, 'dilindungi' => self::ringkas(self::ambil($pid, $id))['dilindungi']];
    }
}
