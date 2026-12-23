<?php

namespace App\Services;

/**
 * Rincian pelanggaran di balik rekomendasi / catatan SP: apa, kapan, berapa poin, bukti, dan klarifikasinya.
 * Dipakai layar GM, form Catat SP, riwayat SP, dan HP satpam. Saat SP dicatat, hasilnya dibekukan di `sp_rincian`.
 */
class RincianSanksiService
{
    /** Sebutan singkat untuk ringkasan "Terlambat 2x, laporan tidak dikirim 1x". */
    private const SEBUTAN = [
        'T-01' => 'Terlambat', 'T-02' => 'Terlambat', 'T-03' => 'Mangkir', 'T-04' => 'Serah terima terlambat', 'T-05' => 'Laporan terlambat',
        'T-06' => 'Laporan tidak dikirim', 'T-07' => 'Patroli terlalu lama', 'T-08' => 'Izin rekan tidak ditanggapi', 'T-09' => 'Lokasi tidak sesuai',
        'T-10' => 'Meninggalkan pos', 'T-11' => 'Tidur saat bertugas', 'T-12' => 'Tamu/kendaraan tidak diperiksa', 'T-13' => 'Membiarkan orang masuk gedung',
        'T-14' => 'Buku paket/tamu tidak lengkap', 'T-15' => 'Paket hilang', 'T-16' => 'Instruksi tidak dijalankan', 'T-17' => 'Seragam/sikap/aduan penghuni',
        'T-18' => 'Laporan palsu', 'T-19' => 'Pelanggaran sangat berat', 'T-20' => 'Cek kehadiran tidak dijawab', 'T-21' => 'Mengerjakan area pos lain',
    ];
    private const BULAN = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    private const HARI  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    /** "Senin, 7 Desember 2026, 08.22 WIB" */
    public static function tanggal(string $dt, bool $jam = true): string
    {
        $d = ClockService::parse(strlen($dt) === 10 ? $dt . ' 00:00:00' : $dt);

        return self::HARI[(int) $d->format('w')] . ', ' . (int) $d->format('j') . ' ' . self::BULAN[(int) $d->format('n')] . ' ' . $d->format('Y') . ($jam ? ', ' . $d->format('H.i') . ' WIB' : '');
    }

    public static function angka(float $p): string
    {
        return rtrim(rtrim(number_format($p, 2, ',', ''), '0'), ',');
    }

    /**
     * @param array<int,string> $hitung  temuan_id => keterangan tingkat ("Ringan ke-3 → dihitung sedang")
     * @param int[]             $baru    temuan yang belum ditindak (dasar usulan)
     * @param string[]          $periode periode yang nilainya ditampilkan
     */
    public static function susun(int $pid, int $uid, array $ids, array $baru, array $hitung, array $periode, array $kenapa, string $usulan): array
    {
        $daftar = self::pelanggaran($pid, $uid, $ids, $baru, $hitung);
        $dasar = array_values(array_filter($daftar, static fn ($p) => ! $p['sudah_ditindak']));

        return [
            'usulan' => $usulan, 'ringkas' => self::ringkas($dasar), 'poin' => array_sum(array_column($dasar, 'poin')),
            'terakhir' => $dasar ? self::tanggal(max(array_column($dasar, 'waktu')), false) : null,
            'nilai' => array_map(static fn ($p) => self::nilai($pid, $uid, $p), array_values(array_unique($periode))),
            'pelanggaran' => $daftar, 'kenapa' => array_values(array_unique($kenapa)),
            'menunggu' => count(array_filter($daftar, static fn ($p) => ($p['klarifikasi']['status'] ?? '') === 'MENUNGGU')),
        ];
    }

    /** SP lama (sebelum rincian dibekukan): hanya satu temuan rujukan yang diketahui. */
    public static function lama(int $pid, int $uid, int $temuanId): array
    {
        $p = self::pelanggaran($pid, $uid, [$temuanId], [$temuanId], []);

        return ['lama' => true, 'usulan' => null, 'ringkas' => self::ringkas($p), 'poin' => array_sum(array_column($p, 'poin')), 'terakhir' => null, 'nilai' => [], 'pelanggaran' => $p, 'kenapa' => [], 'menunggu' => 0];
    }

    /** Kalimat siap pakai untuk kolom pelanggaran di surat/riwayat. */
    public static function teks(array $r): string
    {
        $out = [];
        foreach (array_filter($r['pelanggaran'], static fn ($p) => ! $p['sudah_ditindak']) as $p) {
            $out[] = (count($out) + 1) . '. ' . $p['nama'] . ', ' . $p['waktu_teks'] . ' (' . ($p['poin'] > 0 ? '−' . self::angka($p['poin']) . ' poin' : 'sanksi langsung') . ')' . ($p['narasi'] ? ': ' . $p['narasi'] : '');
        }
        if (! $out) {
            $out = $r['kenapa'];
        }

        return implode("\n", $out);
    }

    private static function ringkas(array $daftar): string
    {
        $n = array_count_values(array_map(static fn ($p) => self::SEBUTAN[$p['kode']] ?? $p['nama'], $daftar));
        arsort($n);
        $s = implode(', ', array_map(static fn ($k, $v) => mb_strtolower(mb_substr($k, 0, 1)) . mb_substr($k, 1) . " {$v}x", array_keys($n), $n));

        return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    private static function nilai(int $pid, int $uid, string $periode): array
    {
        $n = PenilaianService::nilai($pid, $uid, $periode);

        return [
            'label' => $n['label'], 'total' => $n['total'], 'kategori' => $n['kategori'], 'kategori_nama' => $n['kategori_nama'], 'kurang' => round(100 - $n['total'], 2),
            'aspek' => array_values(array_map(static fn ($a) => ['nama' => $a['nama'], 'bobot' => $a['bobot'], 'skor' => $a['skor'], 'kurang' => round($a['bobot'] - $a['skor'], 2),
                'poin' => $a['potong'], 'mentok' => $a['potong'] > $a['bobot']],
                array_filter($n['aspek'], static fn ($a) => $a['skor'] < $a['bobot']))),
        ];
    }

    private static function pelanggaran(int $pid, int $uid, array $ids, array $baru, array $hitung): array
    {
        if (! $ids) {
            return [];
        }
        $db = db_connect();
        $now = ClockService::fmt();
        $batasHari = SettingService::int('klarifikasi.batas_hari', 3, $pid);
        $in = implode(',', array_map('intval', $ids));
        $rows = $db->query(
            "SELECT t.*, k.nama AS nama_resmi, c.narasi AS klar_narasi, c.status AS klar_status
             FROM temuan t JOIN katalog_temuan k ON k.id=t.katalog_id LEFT JOIN klarifikasi c ON c.temuan_id=t.id
             WHERE t.proyek_id=? AND t.pengguna_id=? AND t.id IN ($in) ORDER BY t.tanggal_kejadian, t.id", [$pid, $uid])->getResultArray();
        $out = [];
        foreach ($rows as $t) {
            $id = (int) $t['id'];
            // temuan manual tidak menyimpan jadwal: cari shift yang sedang berjalan saat kejadian
            $j = $t['jadwal_id']
                ? $db->query('SELECT kode_shift, mulai_at, selesai_at FROM jadwal WHERE id=?', [$t['jadwal_id']])->getRowArray()
                : $db->query("SELECT kode_shift, mulai_at, selesai_at FROM jadwal WHERE proyek_id=? AND pengguna_id=? AND kode_shift<>'OFF' AND status<>'DIBATALKAN' AND mulai_at<=? AND selesai_at>=? ORDER BY mulai_at DESC LIMIT 1",
                    [$pid, $uid, $t['tanggal_kejadian'], $t['tanggal_kejadian']])->getRowArray();
            $kep = $db->query("SELECT aksi, alasan FROM keputusan_temuan WHERE temuan_id=? AND tipe='KEPUTUSAN' ORDER BY id DESC LIMIT 1", [$id])->getRowArray();
            $tindak = in_array($id, $baru, true) ? null
                : $db->query('SELECT tingkat, tanggal FROM sp WHERE proyek_id=? AND pengguna_id=? AND dibatalkan_at IS NULL AND (temuan_id=? OR dicatat_at>=?) ORDER BY (temuan_id=?) DESC, dicatat_at LIMIT 1',
                    [$pid, $uid, $id, $t['dibuat_at'], $id])->getRowArray();
            $batas = ClockService::plus($t['dibuat_at'], "+{$batasHari} days");
            $klar = match (true) {
                $t['klar_status'] === 'MENUNGGU' => 'Menunggu keputusan',
                (bool) $t['klar_status']         => ['KURANGI' => 'Diputuskan: poin dikurangi', 'BATALKAN' => 'Diputuskan: temuan dibatalkan'][$kep['aksi'] ?? ''] ?? 'Diputuskan: poin tetap',
                $now <= $batas                   => 'Belum diajukan, batas ' . self::tanggal($batas),
                default                          => 'Tidak diajukan',
            };
            $tingkat = ucfirst(strtolower(str_replace('_', ' ', $t['tingkat'])));
            $out[] = [
                'id' => $id, 'kode' => $t['kode'], 'nama' => PenilaianService::namaPendek($t['kode'], $t['nama_resmi']), 'nama_resmi' => $t['nama_resmi'],
                'waktu' => $t['tanggal_kejadian'], 'waktu_teks' => self::tanggal($t['tanggal_kejadian']), 'dicatat_teks' => self::tanggal($t['dibuat_at']),
                'shift' => $j && $j['mulai_at'] ? NotifikasiService::shift($j['kode_shift']) . ', ' . str_replace(':', '.', substr($j['mulai_at'], 11, 5) . '–' . substr((string) $j['selesai_at'], 11, 5)) : null,
                'narasi' => $t['narasi'] ?: null, 'tingkat' => $hitung[$id] ?? $tingkat,
                'poin' => (float) $t['poin_efektif'], 'poin_awal' => (float) $t['poin_katalog'],
                'alasan_poin' => $t['status'] === 'DIKURANGI' ? ($kep['alasan'] ?? null) : null,
                'bukti' => PenilaianService::SUMBER_BUKTI[$t['sumber_bukti'] ?? ''] ?? null,
                'lampiran' => array_map('intval', array_column($db->query("SELECT berkas_id FROM lampiran WHERE pemilik_tipe='TEMUAN' AND pemilik_id=?", [$id])->getResultArray(), 'berkas_id')),
                'klarifikasi' => ['status' => $t['klar_status'] ?: null, 'teks' => $klar, 'narasi' => $t['klar_narasi']],
                'sudah_ditindak' => $tindak ? SanksiService::LABEL[$tindak['tingkat']] . ', ' . self::tanggal($tindak['tanggal'], false) : null,
            ];
        }

        return $out;
    }
}
