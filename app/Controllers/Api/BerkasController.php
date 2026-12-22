<?php

namespace App\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Services\AuditService;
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

        // Arah tampil dikirim sebagai header; klien yang memutar (file bukti tetap utuh, server tidak terbebani). ETag berubah saat foto diputar.
        $etag = '"b' . $id . '-r' . (int) $b['rotasi'] . '"';
        $this->response->setHeader('Cache-Control', 'private, no-cache')->setHeader('ETag', $etag)->setHeader('X-Rotasi', (string) (int) $b['rotasi']);
        if (trim(str_replace('W/', '', $this->request->getHeaderLine('If-None-Match'))) === $etag) {
            return $this->response->setStatusCode(304);
        }

        return $this->response->setHeader('Content-Type', $b['mime'])->setBody(file_get_contents($path));
    }

    /** Superadmin menyimpan arah tampil foto (derajat mutlak searah jarum jam, aman diulang). File asli tidak diubah. */
    public function putar(int $id)
    {
        return $this->run(function () use ($id) {
            $db  = db_connect();
            $pid = $this->proyek();
            $b   = $db->table('berkas')->select('id, mime, rotasi')->where(['id' => $id, 'proyek_id' => $pid, 'dihapus_at' => null])->get()->getRowArray();
            if (! $b || ! str_starts_with($b['mime'], 'image/')) {
                throw new BusinessException('BERKAS_TIDAK_ADA', 'Foto tidak ditemukan.', 404);
            }
            $r = filter_var($this->in()['rotasi'] ?? null, FILTER_VALIDATE_INT);
            if (! in_array($r, [0, 90, 180, 270], true)) {
                throw new BusinessException('ROTASI', 'Arah putar tidak valid.', 422);
            }
            if ($r !== (int) $b['rotasi']) {
                $db->table('berkas')->where('id', $id)->update(['rotasi' => $r]);
                AuditService::log('FOTO_DIPUTAR', 'berkas', $id, ['rotasi' => (int) $b['rotasi']], ['rotasi' => $r], null, $pid);
            }

            return $this->ok(['id' => $id, 'rotasi' => $r]);
        });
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
