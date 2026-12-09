<?php

namespace App\Controllers\Api;

use App\Services\FotoService;
use App\Support\Api;
use App\Support\Ctx;

/** Penyajian foto berotorisasi (foto disimpan di luar webroot). */
class BerkasController extends ApiController
{
    public function show(int $id)
    {
        $db = db_connect();
        $b  = $db->table('berkas')->where(['id' => $id, 'proyek_id' => $this->proyek()])->get()->getRowArray();
        if (! $b || $b['dihapus_at']) {
            return Api::fail('BERKAS_TIDAK_ADA', 'Berkas tidak ditemukan.', 404);
        }
        if (Ctx::peran() === 'SATPAM' && (int) $b['pemilik_id'] !== Ctx::uid()) {
            // satpam penerima boleh melihat foto rak pada serah terima yang ditujukan kepadanya
            $ok = $db->query('SELECT 1 FROM serah_terima st JOIN jadwal j ON j.id=st.jadwal_baru_id WHERE st.foto_rak_berkas_id=? AND j.pengguna_id=? LIMIT 1', [$id, Ctx::uid()])->getRowArray();
            // satpam boleh melihat bukti yang dilampirkan pada temuan miliknya
            $ok = $ok ?: $db->query("SELECT 1 FROM lampiran l JOIN temuan t ON t.id=l.pemilik_id WHERE l.pemilik_tipe='TEMUAN' AND l.berkas_id=? AND t.pengguna_id=? LIMIT 1", [$id, Ctx::uid()])->getRowArray();
            // satpam boleh melihat surat SP/teguran miliknya (FR-42)
            $ok = $ok ?: $db->query('SELECT 1 FROM sp WHERE berkas_id=? AND pengguna_id=? AND dibatalkan_at IS NULL LIMIT 1', [$id, Ctx::uid()])->getRowArray();
            if (! $ok) {
                return Api::fail('DILARANG', 'Tidak berhak melihat berkas ini.', 403);
            }
        }
        $path = FotoService::path($b);
        if (! $path) {
            return Api::fail('BERKAS_HILANG', 'File tidak ditemukan.', 404);
        }

        return $this->response->setHeader('Content-Type', $b['mime'])->setHeader('Cache-Control', 'private, max-age=86400')->setBody(file_get_contents($path));
    }

    /** Foto profil: satpam hanya foto sendiri & rekan satu proyek; Superadmin semua pengguna di proyeknya. */
    public function fotoProfil(int $id)
    {
        $u = db_connect()->query('SELECT p.foto_profil FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.id=? AND p.deleted_at IS NULL', [$this->proyek(), $id])->getRowArray();
        $path = FotoService::pathProfil($u['foto_profil'] ?? null);
        if (! $path) {
            return Api::fail('FOTO_TIDAK_ADA', 'Foto profil tidak ada.', 404);
        }

        return $this->response->setHeader('Content-Type', 'image/jpeg')->setHeader('Cache-Control', 'private, max-age=604800')->setBody(file_get_contents($path));
    }
}
