<?php

namespace App\Support;

use Throwable;

/**
 * Transaksi eksplisit: commit bila sukses, rollback + lempar ulang bila gagal.
 * transException(true): tanpa ini CodeIgniter TIDAK melempar galat query di dalam transaksi
 * (mis. SIGNAL dari trigger PERIODE_SUDAH_DITUTUP) — query gagal diam-diam dan kode berjalan terus.
 */
final class Tx
{
    public static function run(callable $fn): mixed
    {
        $db = db_connect();
        $db->transException(true);
        $db->transBegin();
        try {
            $r = $fn($db);
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi gagal: ' . ($db->error()['message'] ?? 'tidak diketahui'));
            }
            $db->transCommit();

            return $r;
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        }
    }
}
