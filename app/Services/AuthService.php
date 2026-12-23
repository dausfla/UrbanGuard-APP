<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use Throwable;

/** FR-01..04: login (username + password), device lock, sesi 30 hari, password ulang setelah idle 12 jam, kunci 5x salah. */
class AuthService
{
    public static function hash(string $secret): string
    {
        return password_hash($secret, PASSWORD_DEFAULT);
    }

    public static function login(
        string $username,
        string $password,
        ?string $deviceToken,
        ?string $infoPerangkat,
        ?string $ip
    ): array {
        $db   = db_connect();
        $now  = ClockService::fmt();
        $user = $db->table('pengguna')->where('username', $username)->where('deleted_at', null)->get()->getRowArray();

        if (! $user || ! (int) $user['aktif']) {
            password_verify($password, '$2y$10$abcdefghijklmnopqrstuuMnXn1QWj3nNQXDDoZm0lTOZyfwVhZ5K'); // waktu konstan
            self::catat($username, null, false, 'KREDENSIAL_SALAH', $ip);

            throw new BusinessException('KREDENSIAL_SALAH', 'Username atau password salah.', 401);
        }
        if ($user['terkunci_sampai'] && $user['terkunci_sampai'] > $now) {
            self::catat($username, (int) $user['id'], false, 'AKUN_TERKUNCI', $ip);

            throw new BusinessException('AKUN_TERKUNCI', 'Akun terkunci sementara karena terlalu banyak percobaan. Coba lagi nanti.', 423, ['terkunci_sampai' => $user['terkunci_sampai']]);
        }

        $isSatpam = $user['peran'] === 'SATPAM';
        $ok       = $password !== '' && password_verify($password, (string) $user['password_hash']);
        if (! $ok) {
            self::gagal($user, $ip);
        }
        $db->table('pengguna')->where('id', $user['id'])->update(['gagal_login' => 0, 'terkunci_sampai' => null, 'terakhir_login_at' => $now]);

        $proyekId = self::proyekPertama((int) $user['id']);
        if (! $proyekId) {
            throw new BusinessException('TANPA_PROYEK', 'Akun belum ditempatkan pada proyek manapun.', 403);
        }

        $perangkatId = null;
        $deviceOut   = null;
        if ($isSatpam && self::kunciPerangkatAktif($proyekId)) {
            $aktif = $db->table('perangkat')->where(['pengguna_id' => $user['id'], 'status' => 'AKTIF'])->get()->getRowArray();
            if ($aktif) {
                if (! $deviceToken || ! hash_equals($aktif['token_hash'], hash('sha256', $deviceToken))) {
                    self::catat($username, (int) $user['id'], false, 'PERANGKAT_TERKUNCI', $ip);

                    throw new BusinessException('PERANGKAT_TERKUNCI', 'Akun ini terdaftar di HP lain. Hubungi Superadmin untuk reset perangkat.', 403);
                }
                $perangkatId = (int) $aktif['id'];
                $db->table('perangkat')->where('id', $perangkatId)->update(['terakhir_dipakai_at' => $now]);
            } else {
                $deviceOut = bin2hex(random_bytes(32));

                try {
                    $db->table('perangkat')->insert([
                        'pengguna_id'    => $user['id'],
                        'token_hash'     => hash('sha256', $deviceOut),
                        'info_perangkat' => mb_substr((string) $infoPerangkat, 0, 255),
                        'user_agent'     => mb_substr((string) service('request')->getUserAgent(), 0, 255),
                        'didaftarkan_at' => $now,
                        'terakhir_dipakai_at' => $now,
                    ]);
                } catch (Throwable) {
                    throw new BusinessException('PERANGKAT_TERKUNCI', 'Akun ini baru saja didaftarkan di HP lain.', 403);
                }
                $perangkatId = (int) $db->insertID();
                AuditService::log('PERANGKAT_DIDAFTARKAN', 'perangkat', $perangkatId, null, ['pengguna_id' => $user['id']], null, $proyekId);
            }
        }

        $token = bin2hex(random_bytes(32));
        $hari  = SettingService::int('sesi.masa_hari', 30, $proyekId);
        $db->table('sesi_login')->insert([
            'pengguna_id'          => $user['id'],
            'perangkat_id'         => $perangkatId,
            'token_hash'           => hash('sha256', $token),
            'dibuat_at'            => $now,
            'kadaluarsa_at'        => ClockService::plus($now, "+{$hari} days"),
            'terakhir_aktif_at'    => $now,
            'terverifikasi_at'     => $now,
            'ip'                   => $ip,
        ]);
        self::catat($username, (int) $user['id'], true, null, $ip);

        return [
            'token'        => $token,
            'device_token' => $deviceOut, // hanya terisi saat pendaftaran pertama; klien WAJIB menyimpannya
            'pengguna'     => self::publik($user),
            'proyek_id'    => $proyekId,
        ];
    }

    /** Validasi sesi untuk tiap request. Mengisi Ctx. */
    public static function authenticate(?string $token, ?string $deviceToken, bool $allowIdle = false, ?int $proyekHeader = null): void
    {
        if (! $token) {
            throw new BusinessException('BELUM_LOGIN', 'Silakan login.', 401);
        }
        $db   = db_connect();
        $now  = ClockService::fmt();
        $sesi = $db->table('sesi_login')->where('token_hash', hash('sha256', $token))->get()->getRowArray();
        if (! $sesi || $sesi['dicabut_at'] || $sesi['kadaluarsa_at'] <= $now) {
            throw new BusinessException('SESI_TIDAK_VALID', 'Sesi berakhir. Silakan login ulang.', 401);
        }
        $user = $db->table('pengguna')->where('id', $sesi['pengguna_id'])->where('deleted_at', null)->get()->getRowArray();
        if (! $user || ! (int) $user['aktif']) {
            throw new BusinessException('SESI_TIDAK_VALID', 'Akun tidak aktif.', 401);
        }

        $proyekId = self::proyekUntuk((int) $user['id'], $proyekHeader);
        if ($user['peran'] === 'SATPAM' && self::kunciPerangkatAktif($proyekId)) {
            $aktif = $db->table('perangkat')->where(['pengguna_id' => $user['id'], 'status' => 'AKTIF'])->get()->getRowArray();
            if (! $aktif || (int) $sesi['perangkat_id'] !== (int) $aktif['id']
                || ! $deviceToken || ! hash_equals($aktif['token_hash'], hash('sha256', $deviceToken))) {
                throw new BusinessException('PERANGKAT_TERKUNCI', 'Perangkat ini tidak terdaftar untuk akun Anda.', 403);
            }
        }

        // Satpam TIDAK diminta password ulang selama belum menekan Keluar (keputusan PO 3 Des 2026);
        // HP-nya sudah dijaga kunci perangkat. Superadmin tetap: idle > N jam -> password ulang.
        $idleJam  = SettingService::int('sesi.idle_jam_minta_password', 12, $proyekId);
        $idle     = $user['peran'] !== 'SATPAM' && $idleJam > 0
            && ClockService::diffSeconds($now, $sesi['terakhir_aktif_at']) > $idleJam * 3600;
        if ($idle && ! $allowIdle) {
            throw new BusinessException('PASSWORD_REQUIRED', 'Masukkan password Anda untuk melanjutkan.', 401);
        }
        if (! $idle && ClockService::diffSeconds($now, $sesi['terakhir_aktif_at']) >= 60) {
            // Masa berlaku bergeser: dihitung sejak terakhir dipakai, bukan sejak login.
            $hari = SettingService::int('sesi.masa_hari', 30, $proyekId);
            $db->table('sesi_login')->where('id', $sesi['id'])->update(['terakhir_aktif_at' => $now, 'kadaluarsa_at' => ClockService::plus($now, "+{$hari} days")]);
        }

        Ctx::$user     = $user;
        Ctx::$sesi     = $sesi;
        Ctx::$proyekId = $proyekId;
    }

    public static function unlock(string $password): void
    {
        $user = Ctx::$user;
        $now  = ClockService::fmt();
        if ($user['terkunci_sampai'] && $user['terkunci_sampai'] > $now) {
            throw new BusinessException('AKUN_TERKUNCI', 'Akun terkunci sementara.', 423);
        }
        if (! password_verify($password, (string) $user['password_hash'])) {
            self::gagal($user, Ctx::$ip);
        }
        $db = db_connect();
        $db->table('pengguna')->where('id', $user['id'])->update(['gagal_login' => 0, 'terkunci_sampai' => null]);
        $db->table('sesi_login')->where('id', Ctx::$sesi['id'])->update(['terakhir_aktif_at' => $now, 'terverifikasi_at' => $now]);
    }

    public static function logout(): void
    {
        db_connect()->table('sesi_login')->where('id', Ctx::$sesi['id'])->update(['dicabut_at' => ClockService::fmt()]);
    }

    public static function publik(array $u): array
    {
        return ['id' => (int) $u['id'], 'username' => $u['username'], 'nama' => $u['nama_lengkap'], 'peran' => $u['peran'], 'foto' => $u['foto_profil'] ?? null];
    }

    private static function gagal(array $user, ?string $ip): never
    {
        $db    = db_connect();
        $maks  = SettingService::int('login.maks_gagal', 5, self::proyekPertama((int) $user['id']) ?? 1);
        $menit = SettingService::int('login.kunci_menit', 15, self::proyekPertama((int) $user['id']) ?? 1);
        $n     = (int) $user['gagal_login'] + 1;
        $upd   = ['gagal_login' => $n];
        $kunci = false;
        if ($n >= $maks) {
            $upd = ['gagal_login' => 0, 'terkunci_sampai' => ClockService::plus(ClockService::fmt(), "+{$menit} minutes")];
            $kunci = true;
        }
        $db->table('pengguna')->where('id', $user['id'])->update($upd);
        self::catat($user['username'], (int) $user['id'], false, $kunci ? 'DIKUNCI' : 'PASSWORD_SALAH', $ip);

        throw new BusinessException(
            $kunci ? 'AKUN_TERKUNCI' : 'KREDENSIAL_SALAH',
            $kunci ? "Terlalu banyak percobaan. Akun dikunci {$menit} menit." : 'Username atau password salah.',
            $kunci ? 423 : 401
        );
    }

    private static function catat(string $username, ?int $uid, bool $ok, ?string $alasan, ?string $ip): void
    {
        db_connect()->table('percobaan_login')->insert([
            'username' => mb_substr($username, 0, 50), 'pengguna_id' => $uid, 'berhasil' => $ok ? 1 : 0,
            'alasan' => $alasan, 'ip' => $ip, 'dibuat_at' => ClockService::fmt(),
        ]);
    }

    /** FR-02 dapat dimatikan sementara (masa pengembangan) lewat Pengaturan: keamanan.kunci_perangkat. Default: AKTIF. */
    public static function kunciPerangkatAktif(int $proyekId): bool
    {
        return (bool) SettingService::get('keamanan.kunci_perangkat', true, $proyekId);
    }

    public static function proyekPertama(int $uid): ?int
    {
        $r = db_connect()->table('akses_proyek')->where('pengguna_id', $uid)->orderBy('proyek_id')->get(1)->getRowArray();

        return $r ? (int) $r['proyek_id'] : null;
    }

    private static function proyekUntuk(int $uid, ?int $diminta): int
    {
        if ($diminta) {
            $r = db_connect()->table('akses_proyek')->where(['pengguna_id' => $uid, 'proyek_id' => $diminta])->get()->getRowArray();
            if ($r) {
                return $diminta;
            }
        }

        return self::proyekPertama($uid) ?? throw new BusinessException('TANPA_PROYEK', 'Akun belum ditempatkan pada proyek.', 403);
    }
}
