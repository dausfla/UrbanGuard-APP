<?php

namespace App\Commands;

use App\Services\AuthService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class UgSeedUsers extends BaseCommand
{
    protected $group       = 'UrbanGuard';
    protected $name        = 'ug:seed-users';
    protected $description = 'Buat akun superadmin (password acak). --demo: password uji + 5 satpam (ditolak di production).';
    protected $usage       = 'ug:seed-users [--demo] [--reset] [--satpam=N]';

    public function run(array $params)
    {
        $db   = db_connect();
        $demo = CLI::getOption('demo') !== null || in_array('--demo', $params, true);
        if ($demo && ENVIRONMENT === 'production') {
            CLI::error('--demo ditolak di production: password contohnya tertulis di README.');

            return EXIT_ERROR;
        }
        $pid  = (int) $db->table('proyek')->where('kode', 'CASA')->get()->getRow()->id;
        // Tanpa --demo: password acak, hanya tampil sekali di layar ini.
        $pwSa = $demo ? 'Demo#Uji-2026' : 'UG-' . strtr(substr(base64_encode(random_bytes(12)), 0, 14), '+/', 'kQ');
        $akun = [
            ['superadmin', 'Superadmin (GM)', 'SUPERADMIN', $pwSa],
        ];
        if ($demo) {
            // CI4 membaca "--satpam=2" sebagai opsi bernama "satpam=2"; dukung kedua bentuk ("--satpam 2" juga).
            $opt = CLI::getOption('satpam');
            foreach (array_keys(CLI::getOptions()) as $k) {
                if (preg_match('/^satpam=(\d+)$/', (string) $k, $m)) {
                    $opt = $m[1];
                }
            }
            $jumlah = max(0, min(5, (int) ($opt ?? 5)));
            foreach (array_slice(['satpam1' => 'Satpam Satu', 'satpam2' => 'Satpam Dua', 'satpam3' => 'Satpam Tiga', 'satpam4' => 'Satpam Empat', 'satpam5' => 'Satpam Lima'], 0, $jumlah, true) as $u => $n) {
                $akun[] = [$u, $n, 'SATPAM', 'uji-satpam-26'];
            }
        }
        $reset = CLI::getOption('reset') !== null || in_array('--reset', $params, true);
        foreach ($akun as [$un, $nama, $peran, $pw]) {
            $ada = $db->table('pengguna')->where('username', $un)->get()->getRowArray();
            if ($ada && ! $reset) {
                CLI::write("lewati $un (sudah ada)", 'yellow');

                continue;
            }
            if ($ada) {
                $db->table('pengguna')->where('id', $ada['id'])->update(['password_hash' => AuthService::hash($pw), 'password_diubah_at' => date('Y-m-d H:i:s'), 'gagal_login' => 0, 'terkunci_sampai' => null]);
                CLI::write("reset password $un", 'green');

                continue;
            }
            $db->table('pengguna')->insert(['username' => $un, 'nama_lengkap' => $nama, 'peran' => $peran, 'password_hash' => AuthService::hash($pw), 'password_diubah_at' => date('Y-m-d H:i:s')]);
            $db->table('akses_proyek')->insert(['pengguna_id' => $db->insertID(), 'proyek_id' => $pid]);
            CLI::write("dibuat $un ($peran)  password $pw", 'green');
        }
        CLI::write($demo ? 'GANTI semua password ini sebelum dipakai sungguhan.' : 'Catat password di atas (tidak disimpan di mana pun), lalu ganti setelah login.', 'red');
    }
}
