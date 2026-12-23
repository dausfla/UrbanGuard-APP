<?php

namespace App\Services;

use App\Support\Ctx;

class AuditService
{
    public static function log(
        string $aksi,
        string $entitasTipe,
        ?int $entitasId,
        mixed $sebelum = null,
        mixed $sesudah = null,
        ?string $alasan = null,
        ?int $proyekId = null
    ): void {
        db_connect()->table('audit_log')->insert([
            'proyek_id'    => $proyekId ?? Ctx::$proyekId,
            'aktor_id'     => Ctx::$user['id'] ?? null,
            'aktor_peran'  => Ctx::$user['peran'] ?? null,
            'aksi'         => $aksi,
            'entitas_tipe' => $entitasTipe,
            'entitas_id'   => $entitasId,
            'sebelum_json' => $sebelum === null ? null : json_encode($sebelum),
            'sesudah_json' => $sesudah === null ? null : json_encode($sesudah),
            'alasan'       => $alasan,
            'ip'           => Ctx::$ip,
            'user_agent'   => self::agen(),
            'dibuat_at'    => ClockService::fmt(),
        ]);
    }

    /** User agent permintaan; 'sistem (cli)' bila dijalankan penjadwal (ug:tick). */
    private static function agen(): string
    {
        $req = service('request');

        return method_exists($req, 'getUserAgent') ? substr((string) $req->getUserAgent(), 0, 255) : 'sistem (cli)';
    }
}
