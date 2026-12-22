<?php

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\ClockService;
use App\Services\PushService;
use App\Support\Ctx;

class AuthController extends ApiController
{
    public function waktu()
    {
        $pid = (int) (db_connect()->table('proyek')->select('id')->where('aktif', 1)->orderBy('id')->get(1)->getRow()->id ?? 1);

        return $this->ok(['waktu_server' => ClockService::fmt(), 'epoch' => ClockService::now()->getTimestamp(), 'zona' => 'Asia/Jakarta', 'kunci_perangkat' => AuthService::kunciPerangkatAktif($pid)]);
    }

    public function login()
    {
        return $this->run(function () {
            $in = $this->in();
            $r  = AuthService::login(
                trim((string) ($in['username'] ?? '')),
                (string) ($in['password'] ?? ''),
                $this->request->getHeaderLine('X-Device-Token') ?: ($in['device_token'] ?? null),
                $in['info_perangkat'] ?? null,
                $this->request->getIPAddress()
            );

            return $this->ok($r);
        });
    }

    public function unlock()
    {
        return $this->run(function () {
            AuthService::unlock((string) ($this->in()['password'] ?? ''));

            return $this->ok(['terbuka' => true]);
        });
    }

    public function logout()
    {
        return $this->run(function () {
            AuthService::logout();

            return $this->ok(['keluar' => true]);
        });
    }

    public function me()
    {
        return $this->run(fn () => $this->ok(['pengguna' => AuthService::publik(Ctx::$user), 'proyek_id' => Ctx::$proyekId, 'vapid_public' => PushService::kunciPublik() ?: null]));
    }

    /** Bukti notifikasi dari service worker. Selalu 200 agar tidak membocorkan token mana yang sah. */
    public function pushBukti()
    {
        return $this->run(function () {
            $in = $this->in();
            PushService::catatBukti((string) ($in['t'] ?? ''), (string) ($in['j'] ?? ''));

            return $this->ok(['ok' => true]);
        });
    }
}
