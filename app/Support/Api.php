<?php

namespace App\Support;

use CodeIgniter\HTTP\ResponseInterface;

final class Api
{
    public static function ok(mixed $data = null, int $http = 200): ResponseInterface
    {
        return service('response')->setStatusCode($http)->setJSON(['ok' => true, 'data' => $data]);
    }

    public static function fail(string $kode, string $pesan, int $http = 400, array $extra = []): ResponseInterface
    {
        return service('response')->setStatusCode($http)->setJSON(['ok' => false, 'kode' => $kode, 'pesan' => $pesan] + $extra);
    }
}
