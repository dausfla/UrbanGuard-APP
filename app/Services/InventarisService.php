<?php

namespace App\Services;

use App\Exceptions\BusinessException;

/**
 * Inventaris barang per pos (9 Des 2026): dicek satpam yang pulang di Laporan Akhir,
 * dilihat pengganti saat menerima serah terima. Barang kurang/rusak -> notifikasi Superadmin
 * (tanpa temuan otomatis, tanpa foto). Hasil cek = snapshot di serah_terima.perlengkapan_json.
 */
class InventarisService
{
    public const KONDISI = ['LENGKAP', 'KURANG', 'RUSAK'];

    /** Barang aktif sebuah pos, urut tampil. */
    public static function daftar(int $posId): array
    {
        $rows = db_connect()->table('inventaris_pos')->select('id, nama, jumlah')
            ->where(['pos_id' => $posId, 'aktif' => 1])->orderBy('urutan')->orderBy('id')->get()->getResultArray();

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'nama' => $r['nama'], 'jumlah' => (int) $r['jumlah']], $rows);
    }

    /**
     * Validasi isian satpam -> snapshot. $raw = JSON/array [{id, kondisi, ada?, catatan?}].
     * Pos tanpa barang aktif -> [] (tidak wajib).
     */
    public static function periksa(int $posId, mixed $raw): array
    {
        $barang = self::daftar($posId);
        if (! $barang) {
            return [];
        }
        $isi = is_string($raw) ? json_decode($raw, true) : $raw;
        $per = [];
        foreach (is_array($isi) ? $isi : [] as $x) {
            if (is_array($x) && isset($x['id'])) {
                $per[(int) $x['id']] = $x;
            }
        }
        $belum = count(array_filter($barang, static fn ($b) => ! isset($per[$b['id']])));
        if ($belum) {
            throw new BusinessException('INVENTARIS_WAJIB', "Cek inventaris pos dulu ({$belum} barang belum dicek).", 422);
        }
        $out = [];
        foreach ($barang as $b) {
            $x       = $per[$b['id']];
            $kondisi = strtoupper((string) ($x['kondisi'] ?? ''));
            if (! in_array($kondisi, self::KONDISI, true)) {
                throw new BusinessException('INVENTARIS_KONDISI', 'Pilih kondisi untuk ' . $b['nama'] . '.', 422);
            }
            $catatan = trim((string) ($x['catatan'] ?? ''));
            $ada     = $b['jumlah'];
            if ($kondisi === 'KURANG') {
                $ada = isset($x['ada']) && $x['ada'] !== '' ? (int) $x['ada'] : -1;
                if ($ada < 0 || $ada >= $b['jumlah']) {
                    throw new BusinessException('INVENTARIS_JUMLAH', 'Isi jumlah ' . $b['nama'] . ' yang ada (0–' . ($b['jumlah'] - 1) . ').', 422);
                }
            }
            if ($kondisi !== 'LENGKAP' && mb_strlen($catatan) < 3) {
                throw new BusinessException('INVENTARIS_CATATAN', 'Tulis catatan singkat untuk ' . $b['nama'] . '.', 422);
            }
            $out[] = ['id' => $b['id'], 'nama' => $b['nama'], 'standar' => $b['jumlah'], 'kondisi' => $kondisi, 'ada' => $ada,
                'catatan' => $kondisi === 'LENGKAP' ? null : mb_substr($catatan, 0, 200)];
        }

        return $out;
    }

    /** Barang yang tidak sesuai dari sebuah snapshot. */
    public static function masalah(?array $snap): array
    {
        return array_values(array_filter($snap ?? [], static fn ($b) => ($b['kondisi'] ?? 'LENGKAP') !== 'LENGKAP'));
    }

    /** "Kipas rusak (kabel putus); Kursi kurang 1 dari 2 (patah)" */
    public static function teks(array $masalah): string
    {
        return implode('; ', array_map(static fn ($b) => $b['kondisi'] === 'RUSAK'
            ? $b['nama'] . ' rusak (' . $b['catatan'] . ')'
            : $b['nama'] . ' kurang ' . ($b['standar'] - $b['ada']) . ' dari ' . $b['standar'] . ' (' . $b['catatan'] . ')', $masalah));
    }
}
