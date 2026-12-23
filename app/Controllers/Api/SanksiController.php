<?php

namespace App\Controllers\Api;

use App\Services\SanksiService;

/** FR-42: rekomendasi sanksi + pencatatan SP/teguran (Superadmin). */
class SanksiController extends ApiController
{
    public function ringkasan()
    {
        return $this->run(fn () => $this->ok(SanksiService::ringkasan($this->proyek(), $this->in())));
    }

    public function catat()
    {
        return $this->run(fn () => $this->ok(SanksiService::catat($this->proyek(), $this->in(), $this->request->getFile('surat')), 201));
    }

    public function surat(int $id)
    {
        return $this->run(fn () => $this->ok(SanksiService::unggahSurat($this->proyek(), $id, $this->request->getFile('surat'))));
    }

    public function pulih(int $id)
    {
        return $this->run(fn () => $this->ok(SanksiService::pulih($this->proyek(), $id)));
    }

    public function batal(int $id)
    {
        return $this->run(fn () => $this->ok(SanksiService::batal($this->proyek(), $id, (string) ($this->in()['alasan'] ?? ''))));
    }
}
