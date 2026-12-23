<?php

namespace App\Controllers\Api;

use App\Services\ArsipService;
use App\Support\Api;

/** Arsip patroli (Superadmin): ZIP per minggu, lalu pengosongan foto dari server. */
class ArsipController extends ApiController
{
    public function daftar()
    {
        return $this->run(fn () => $this->ok(ArsipService::daftar($this->proyek(), (string) ($this->in()['periode'] ?? ''))));
    }

    public function buat()
    {
        return $this->run(fn () => $this->ok(ArsipService::antre($this->proyek(), (string) ($this->in()['dari'] ?? '')), 201));
    }

    public function tautan(int $id)
    {
        return $this->run(fn () => $this->ok(ArsipService::tautan($this->proyek(), $id)));
    }

    public function hapusFoto(int $id)
    {
        return $this->run(function () use ($id) {
            $in = $this->in();

            return $this->ok(ArsipService::hapusFoto($this->proyek(), $id, (string) ($in['sha256'] ?? ''), (string) ($in['konfirmasi'] ?? '')));
        });
    }

    /** Unduhan langsung oleh browser (tanpa header login): dijaga token acak berumur pendek. */
    public function unduh(int $id, string $token)
    {
        $f = ArsipService::fileDariToken($id, $token);
        if (! $f) {
            return Api::fail('TAUTAN_KEDALUWARSA', 'Tautan unduh sudah tidak berlaku. Tekan Unduh lagi di menu Arsip.', 404);
        }

        return $this->response->download($f['path'], null)->setFileName($f['nama']);
    }
}
