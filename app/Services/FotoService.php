<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * BR-21/D-07: foto hanya dari kamera dalam aplikasi. Server tidak mempercayai watermark klien:
 * gambar di-decode & di-encode ulang (membuang payload/EXIF), diberi STEMPEL SERVER, di-hash.
 */
class FotoService
{
    public const MAKS_BYTE_UPLOAD = 1_500_000; // klien menargetkan <= 300 KB; server longgar utk HP lama

    /**
     * Folder unggahan di bawah WRITEPATH. Uji otomatis memakai folder TERPISAH (env UG_UPLOADS, mis. "uploads-test",
     * hanya di luar production) supaya tidak pernah menyentuh/menghapus foto asli di writable/uploads.
     */
    public static function folder(): string
    {
        $f = ENVIRONMENT !== 'production' ? (string) getenv('UG_UPLOADS') : '';

        return preg_match('/^[A-Za-z0-9_-]+$/', $f) ? $f : 'uploads';
    }

    /** @param array{lat?:?float,lng?:?float,akurasi?:?float,watermark?:?string,klien_diambil_at?:?string,klien_uuid?:?string,unit?:bool,tertunda?:bool} $meta */
    public static function simpan(?UploadedFile $file, string $kategori, array $meta = []): int
    {
        $db = db_connect();
        if (! empty($meta['klien_uuid'])) {
            $ada = $db->table('berkas')->select('id')->where('klien_uuid', $meta['klien_uuid'])->get()->getRowArray();
            if ($ada) {
                return (int) $ada['id'];
            }
        }
        if (! $file || ! $file->isValid() || $file->hasMoved()) {
            throw new BusinessException('FOTO_WAJIB', 'Foto dari kamera wajib dilampirkan.', 422);
        }
        $bukti = in_array($kategori, ['BUKTI', 'SP'], true); // unggahan Superadmin (bukti temuan / scan surat): boleh PNG/WebP, lebih besar
        if ($file->getSize() > ($bukti ? 6_000_000 : self::MAKS_BYTE_UPLOAD)) {
            throw new BusinessException('FOTO_TERLALU_BESAR', 'Ukuran foto terlalu besar.', 413);
        }
        $raw = file_get_contents($file->getTempName());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($raw);
        if ($bukti && in_array($mime, ['image/png', 'image/webp'], true)) {
            $mime = 'image/jpeg'; // dikonversi ke JPEG di bawah
        }
        if ($mime !== 'image/jpeg') {
            throw new BusinessException('FOTO_FORMAT', 'Format foto tidak valid (harus JPEG dari kamera).', 422);
        }
        $img = @imagecreatefromstring($raw);
        if (! $img) {
            throw new BusinessException('FOTO_RUSAK', 'Foto tidak dapat dibaca.', 422);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w < 200 || $h < 200) {
            throw new BusinessException('FOTO_KECIL', 'Resolusi foto terlalu kecil.', 422);
        }
        if (max($w, $h) > 1600) { // batasi dimensi
            $s   = 1600 / max($w, $h);
            $img = imagescale($img, (int) ($w * $s), (int) ($h * $s));
            $w   = imagesx($img);
            $h   = imagesy($img);
        }

        $sha   = hash('sha256', $raw);
        $phash = self::dhash($img);
        $now   = ClockService::fmt();
        $dup   = $db->table('berkas')->select('id')->where(['pemilik_id' => Ctx::uid(), 'sha256' => $sha])->get(1)->getRowArray();

        // Stempel server (di-render server, tak bisa dipalsukan klien)
        $stempel = 'UG ' . $now . ' WIB #' . Ctx::uid();
        if (! empty($meta['tertunda']) && ! empty($meta['klien_diambil_at']) && strtotime($meta['klien_diambil_at'])) {
            $stempel .= ' | diambil ' . date('H:i', strtotime($meta['klien_diambil_at'])) . ' (tertunda)'; // FR-49
        }
        $band    = imagecolorallocatealpha($img, 0, 0, 0, 40);
        imagefilledrectangle($img, 0, $h - 22, $w, $h, $band);
        imagestring($img, 4, 6, $h - 19, $stempel, imagecolorallocate($img, 255, 255, 255));

        ob_start();
        imagejpeg($img, null, 82);
        $out = ob_get_clean();
        imagedestroy($img);

        $dir = WRITEPATH . self::folder() . '/' . Ctx::$proyekId . '/' . date('Y/m/d', ClockService::now()->getTimestamp());
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new BusinessException('SIMPAN_GAGAL', 'Gagal menyimpan foto.', 500);
        }
        $nama = bin2hex(random_bytes(12)) . '.jpg';
        file_put_contents($dir . '/' . $nama, $out);

        $retensi = ! empty($meta['unit'])
            ? SettingService::int('foto.retensi_hari_unit', 90)
            : SettingService::int('foto.retensi_hari_lain', 365);
        $klienAt = $meta['klien_diambil_at'] ?? null;
        $selisih = null;
        if ($klienAt && strtotime($klienAt)) {
            $selisih = ClockService::now()->getTimestamp() - strtotime($klienAt);
        }

        $db->table('berkas')->insert([
            'proyek_id'        => Ctx::$proyekId,
            'pemilik_id'       => Ctx::uid(),
            'jenis'            => 'FOTO',
            'kategori'         => $kategori,
            'path_relatif'     => substr($dir . '/' . $nama, strlen(WRITEPATH)),
            'mime'             => 'image/jpeg',
            'ukuran_byte'      => strlen($out),
            'lebar'            => $w,
            'tinggi'           => $h,
            'sha256'           => $sha,
            'phash'            => $phash,
            'duplikat_dari_id' => $dup['id'] ?? null,
            'watermark_teks'   => isset($meta['watermark']) ? mb_substr($meta['watermark'], 0, 255) : null,
            'lat'              => $meta['lat'] ?? null,
            'lng'              => $meta['lng'] ?? null,
            'akurasi_m'        => $meta['akurasi'] ?? null,
            'diterima_at'      => $now,
            'klien_diambil_at' => ($klienAt && strtotime($klienAt)) ? date('Y-m-d H:i:s', strtotime($klienAt)) : null,
            'selisih_klien_detik' => $selisih,
            'tertunda'         => ! empty($meta['tertunda']) ? 1 : 0,
            'retensi_sampai'   => ClockService::now()->modify("+{$retensi} days")->format('Y-m-d'),
            'klien_uuid'       => $meta['klien_uuid'] ?? null,
        ]);

        return (int) $db->insertID();
    }

    /**
     * Dokumen unggahan Superadmin (mis. scan surat SP bertanda tangan, FR-42): PDF disimpan apa adanya,
     * gambar (JPEG/PNG/WebP) lewat jalur foto biasa (di-encode ulang + stempel server).
     */
    public static function simpanDokumen(?UploadedFile $file, string $kategori): int
    {
        if (! $file || ! $file->isValid() || $file->hasMoved()) {
            throw new BusinessException('BERKAS_WAJIB', 'Pilih berkas surat (PDF atau foto).', 422);
        }
        if ($file->getSize() > 8_000_000) {
            throw new BusinessException('BERKAS_TERLALU_BESAR', 'Ukuran berkas maksimal 8 MB.', 413);
        }
        $raw  = file_get_contents($file->getTempName());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($raw);
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $id = self::simpan($file, $kategori, ['watermark' => 'DOKUMEN ' . $kategori]);
            db_connect()->table('berkas')->where('id', $id)->update(['jenis' => 'DOKUMEN', 'retensi_sampai' => null]);

            return $id;
        }
        if ($mime !== 'application/pdf' || ! str_starts_with($raw, '%PDF')) {
            throw new BusinessException('BERKAS_FORMAT', 'Format berkas harus PDF, JPEG, atau PNG.', 422);
        }
        $dir = WRITEPATH . self::folder() . '/' . Ctx::$proyekId . '/' . date('Y/m/d', ClockService::now()->getTimestamp());
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new BusinessException('SIMPAN_GAGAL', 'Gagal menyimpan berkas.', 500);
        }
        $nama = bin2hex(random_bytes(12)) . '.pdf';
        file_put_contents($dir . '/' . $nama, $raw);
        $db = db_connect();
        $db->table('berkas')->insert([
            'proyek_id' => Ctx::$proyekId, 'pemilik_id' => Ctx::uid(), 'jenis' => 'DOKUMEN', 'kategori' => $kategori,
            'path_relatif' => substr($dir . '/' . $nama, strlen(WRITEPATH)), 'mime' => 'application/pdf', 'ukuran_byte' => strlen($raw),
            'sha256' => hash('sha256', $raw), 'diterima_at' => ClockService::fmt(),
            'retensi_sampai' => null, // dokumen kepegawaian: tidak dihapus otomatis
        ]);

        return (int) $db->insertID();
    }

    /** dHash 63-bit (muat di BIGINT bertanda positif). */
    private static function dhash(\GdImage $img): int
    {
        $s = imagescale($img, 9, 8, IMG_BILINEAR_FIXED);
        $bits = 0;
        $n = 0;
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                if ($n >= 63) {
                    break 2;
                }
                $a = imagecolorsforindex($s, imagecolorat($s, $x, $y));
                $b = imagecolorsforindex($s, imagecolorat($s, $x + 1, $y));
                $bits = ($bits << 1) | (($a['red'] + $a['green'] + $a['blue']) > ($b['red'] + $b['green'] + $b['blue']) ? 1 : 0);
                $n++;
            }
        }

        return $bits;
    }

    /* ---------- foto profil (diatur Superadmin; tidak ikut retensi/pembersihan foto kerja) ---------- */
    public static function dirProfil(): string
    {
        return WRITEPATH . self::folder() . '/profil';
    }

    /** Simpan foto profil: JPEG/PNG/WebP ≤ 8 MB → dipotong persegi tengah 400×400 JPEG. Mengembalikan nama file. */
    public static function simpanProfil(?UploadedFile $file): string
    {
        if (! $file || ! $file->isValid() || $file->hasMoved()) {
            throw new BusinessException('FOTO_WAJIB', 'Pilih foto terlebih dahulu.', 422);
        }
        if ($file->getSize() > 8_000_000) {
            throw new BusinessException('FOTO_TERLALU_BESAR', 'Ukuran foto maksimal 8 MB.', 413);
        }
        $raw  = file_get_contents($file->getTempName());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($raw);
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new BusinessException('FOTO_FORMAT', 'Format foto harus JPG, PNG, atau WebP.', 422);
        }
        $img = @imagecreatefromstring($raw);
        if (! $img) {
            throw new BusinessException('FOTO_RUSAK', 'Foto tidak dapat dibaca.', 422);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if (min($w, $h) < 80) {
            throw new BusinessException('FOTO_KECIL', 'Resolusi foto terlalu kecil.', 422);
        }
        $s   = min($w, $h);
        $sisi = min(400, $s);
        $out = imagecreatetruecolor($sisi, $sisi);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // latar putih untuk PNG transparan
        imagecopyresampled($out, $img, 0, 0, (int) (($w - $s) / 2), (int) (($h - $s) / 2), $sisi, $sisi, $s, $s);
        imagedestroy($img);
        $dir = self::dirProfil();
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new BusinessException('SIMPAN_GAGAL', 'Gagal menyimpan foto.', 500);
        }
        $nama = bin2hex(random_bytes(12)) . '.jpg';
        imagejpeg($out, $dir . '/' . $nama, 85);
        imagedestroy($out);

        return $nama;
    }

    public static function pathProfil(?string $nama): ?string
    {
        if (! $nama || ! preg_match('/^[a-f0-9]{24}\.jpg$/', $nama)) {
            return null;
        }
        $p = self::dirProfil() . '/' . $nama;

        return is_file($p) ? $p : null;
    }

    public static function hapusProfil(?string $nama): void
    {
        if ($p = self::pathProfil($nama)) {
            @unlink($p);
        }
    }

    /** Baca berkas (kontrol akses dilakukan pemanggil). */
    public static function path(array $berkas): ?string
    {
        $p = WRITEPATH . $berkas['path_relatif'];

        return is_file($p) ? $p : null;
    }
}
