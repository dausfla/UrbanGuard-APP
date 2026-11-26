<?php

namespace App\Filters;

use App\Services\CekKehadiranService;
use App\Support\Api;
use App\Support\Ctx;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** FR-53/TC-19: selama cek kehadiran aktif, endpoint satpam lain ditolak (423) agar overlay muncul. */
class CekKehadiranGate implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (Ctx::peran() !== 'SATPAM') {
            return;
        }
        $t = CekKehadiranService::targetAktif(Ctx::uid());
        if ($t) {
            return Api::fail('CEK_KEHADIRAN_AKTIF', 'Cek kehadiran sedang berlangsung. Ambil swafoto sekarang.', 423, ['target_id' => (int) $t['id'], 'batas_at' => $t['batas_at']]);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
