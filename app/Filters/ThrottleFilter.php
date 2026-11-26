<?php

namespace App\Filters;

use App\Support\Api;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Rate limit per IP: 'throttle:30' = 30 permintaan/menit. */
class ThrottleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (ENVIRONMENT !== 'production' && getenv('UG_NO_THROTTLE')) { // hanya untuk uji E2E
            return;
        }
        $batas = (int) ($arguments[0] ?? 30);
        $key   = 'thr_' . md5($request->getIPAddress() . $request->getUri()->getPath());
        if (! service('throttler')->check($key, $batas, MINUTE)) {
            return Api::fail('TERLALU_BANYAK_PERMINTAAN', 'Terlalu banyak permintaan. Tunggu sebentar.', 429);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
