<?php

namespace App\Commands;

use App\Services\TickService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class UgTick extends BaseCommand
{
    protected $group       = 'UrbanGuard';
    protected $name        = 'ug:tick';
    protected $description = 'Pekerjaan terjadwal (jalankan tiap menit via cron).';

    public function run(array $params)
    {
        if (ENVIRONMENT !== 'production' && ($n = getenv('UG_NOW'))) {
            \App\Services\ClockService::setOverride($n);
        }
        $lock = db_connect()->query("SELECT GET_LOCK('ug_tick', 0) AS l")->getRow()->l;
        if (! (int) $lock) {
            CLI::write('tick lain sedang berjalan', 'yellow');

            return;
        }
        $r = TickService::jalan();
        db_connect()->query("SELECT RELEASE_LOCK('ug_tick')");
        CLI::write(json_encode($r));
    }
}
