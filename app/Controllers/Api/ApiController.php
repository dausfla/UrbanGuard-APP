<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Exceptions\BusinessException;
use App\Support\Api;
use App\Support\Ctx;
use CodeIgniter\Database\Exceptions\DatabaseException;
use App\Services\ClockService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;
use Throwable;

abstract class ApiController extends BaseController
{
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        // Simulasi jam HANYA di luar production (uji E2E).
        if (ENVIRONMENT !== 'production' && ($h = $request->getHeaderLine('X-UG-Now'))) {
            ClockService::setOverride($h);
        }
        db_connect()->simpleQuery("SET time_zone = '+07:00'");
    }

    /** Gabungan body JSON + form + query. */
    protected function in(): array
    {
        $json = [];
        if (str_contains($this->request->getHeaderLine('Content-Type'), 'json')) {
            $json = (array) $this->request->getJSON(true);
        }

        return array_merge($this->request->getGet() ?? [], $this->request->getPost() ?? [], $json);
    }

    protected function ok(mixed $data = null, int $http = 200): ResponseInterface
    {
        return Api::ok($data, $http);
    }

    /** Jalankan aksi; BusinessException -> JSON terstruktur. */
    protected function run(callable $fn): ResponseInterface
    {
        try {
            $r = $fn();

            return $r instanceof ResponseInterface ? $r : Api::ok($r);
        } catch (BusinessException $e) {
            return Api::fail($e->kode, $e->getMessage(), $e->http, $e->extra);
        } catch (DatabaseException $e) {
            if (str_contains($e->getMessage(), 'Duplicate entry') || str_contains($e->getMessage(), '1062')) {
                return Api::fail('BENTROK', 'Permintaan bentrok dengan keadaan terbaru. Muat ulang lalu coba lagi.', 409);
            }
            log_message('error', $e->getMessage());

            return Api::fail('KESALAHAN_DB', ENVIRONMENT === 'production' ? 'Terjadi kesalahan.' : $e->getMessage(), 500);
        } catch (Throwable $e) {
            log_message('error', $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

            return Api::fail('KESALAHAN_SERVER', ENVIRONMENT === 'production' ? 'Terjadi kesalahan.' : $e->getMessage(), 500);
        }
    }

    protected function proyek(): int
    {
        return (int) Ctx::$proyekId;
    }
}
