<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Minishlink\WebPush\VAPID;

class UgVapid extends BaseCommand
{
    protected $group       = 'UrbanGuard';
    protected $name        = 'ug:vapid';
    protected $description = 'Buat pasangan kunci VAPID untuk Web Push.';

    public function run(array $params)
    {
        $k = VAPID::createVapidKeys();
        CLI::write("Tambahkan ke .env:\nug.vapidPublic = '{$k['publicKey']}'\nug.vapidPrivate = '{$k['privateKey']}'");
    }
}
