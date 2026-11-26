<?php

namespace App\Filters;

use App\Exceptions\BusinessException;
use App\Services\AuthService;
use App\Services\ClockService;
use App\Support\Api;
use App\Support\Ctx;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Argumen: 'allowidle' (untuk /auth/unlock & /auth/me). */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        Ctx::reset();
        Ctx::$ip = $request->getIPAddress();
        if (ENVIRONMENT !== 'production' && ($h = $request->getHeaderLine('X-UG-Now'))) {
            ClockService::setOverride($h);
        }
        $auth  = $request->getHeaderLine('Authorization');
        $token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : null;
        $proyek = $request->getHeaderLine('X-Proyek-Id');

        try {
            AuthService::authenticate(
                $token,
                $request->getHeaderLine('X-Device-Token') ?: null,
                in_array('allowidle', (array) $arguments, true),
                $proyek !== '' ? (int) $proyek : null
            );
            db_connect()->simpleQuery("SET time_zone = '+07:00'");
        } catch (BusinessException $e) {
            return Api::fail($e->kode, $e->getMessage(), $e->http, $e->extra);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
