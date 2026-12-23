<?php

namespace App\Commands;

use App\Services\ArsipService;
use App\Services\ClockService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Terpisah dari ug:tick: membuat ZIP bisa lama dan tidak boleh menahan notifikasi/cek kehadiran. */
class UgArsip extends BaseCommand
{
    protected $group       = 'UrbanGuard';
    protected $name        = 'ug:arsip';
    protected $description = 'Buat ZIP arsip patroli yang antre & bersihkan ZIP lama (jalankan tiap menit via cron).';

    public function run(array $params)
    {
        if (ENVIRONMENT !== 'production' && ($n = getenv('UG_NOW'))) {
            ClockService::setOverride($n);
        }
        if (! (int) db_connect()->query("SELECT GET_LOCK('ug_arsip', 0) AS l")->getRow()->l) {
            CLI::write('{"sibuk":true}');

            return;
        }
        $r = ArsipService::jalan();
        db_connect()->query("SELECT RELEASE_LOCK('ug_arsip')");
        CLI::write(json_encode($r));
    }
}
