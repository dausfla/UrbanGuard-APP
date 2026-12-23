<?php

namespace App\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\ClockService;
use App\Services\FotoService;
use App\Services\SettingService;
use App\Support\Ctx;
use App\Support\Tx;

/** FR-04, FR-48: akun, perangkat, pengaturan. Hanya SUPERADMIN. */
class SuperadminController extends ApiController
{
    private static function validasiHp(mixed $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if (! preg_match('/^[0-9+][0-9 \-]{5,18}$/', $v)) {
            throw new BusinessException('NO_HP', 'Nomor HP tidak valid.', 422);
        }

        return $v;
    }

    /** Satpam min. 6 karakter (diketik di HP); Admin/Superadmin min. 8. */
    private static function validasiPassword(string $pw, string $peran): void
    {
        $min = $peran === 'SATPAM' ? 6 : 8;
        if (mb_strlen($pw) < $min) {
            throw new BusinessException('PASSWORD', "Password minimal {$min} karakter.", 422);
        }
    }

    public function pengguna()
    {
        return $this->run(function () {
            $in     = $this->in();
            $cari   = trim((string) ($in['cari'] ?? ''));
            $peran  = (string) ($in['peran'] ?? '');
            $status = (string) ($in['status'] ?? '');
            $w      = ['p.deleted_at IS NULL'];
            $par    = [$this->proyek()];
            if ($cari !== '') {
                $w[] = '(p.nama_lengkap LIKE ? OR p.username LIKE ? OR p.no_hp LIKE ?)';
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $cari) . '%';
                array_push($par, $like, $like, $like);
            }
            if (in_array($peran, ['SATPAM', 'SUPERADMIN'], true)) {
                $w[] = 'p.peran = ?';
                $par[] = $peran;
            }
            if ($status === 'aktif') {
                $w[] = 'p.aktif = 1';
            } elseif ($status === 'nonaktif') {
                $w[] = 'p.aktif = 0';
            } elseif ($status === 'terkunci') {
                $w[] = 'p.terkunci_sampai > ?';
                $par[] = ClockService::fmt();
            }

            return $this->ok(db_connect()->query(
                "SELECT p.id,p.username,p.nama_lengkap AS nama,p.no_hp,p.foto_profil AS foto,p.peran,p.aktif,p.terkunci_sampai,p.terakhir_login_at,p.created_at,
                        (SELECT d.info_perangkat FROM perangkat d WHERE d.pengguna_id=p.id AND d.status='AKTIF') AS perangkat,
                        (SELECT d.didaftarkan_at FROM perangkat d WHERE d.pengguna_id=p.id AND d.status='AKTIF') AS perangkat_sejak
                 FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=?
                 WHERE " . implode(' AND ', $w) . "
                 ORDER BY FIELD(p.peran,'SUPERADMIN','SATPAM'), p.nama_lengkap LIMIT 300",
                $par
            )->getResultArray());
        });
    }

    public function penggunaDetail(int $id)
    {
        return $this->run(function () use ($id) {
            $db = db_connect();
            $u  = $this->cariPengguna($id);
            $p  = $this->proyek();

            return $this->ok([
                'id' => (int) $u['id'], 'username' => $u['username'], 'nama' => $u['nama_lengkap'], 'no_hp' => $u['no_hp'], 'peran' => $u['peran'], 'foto' => $u['foto_profil'],
                'aktif' => (int) $u['aktif'], 'terkunci_sampai' => $u['terkunci_sampai'], 'terakhir_login_at' => $u['terakhir_login_at'],
                'dibuat_at' => $u['created_at'], 'password_diubah_at' => $u['password_diubah_at'],
                'perangkat' => $db->query("SELECT info_perangkat,didaftarkan_at,terakhir_dipakai_at FROM perangkat WHERE pengguna_id=? AND status='AKTIF'", [$id])->getRowArray() ?: null,
                'sesi_aktif' => $db->table('sesi_login')->where(['pengguna_id' => $id, 'dicabut_at' => null, 'kadaluarsa_at >' => ClockService::fmt()])->countAllResults(),
                'jumlah_notifikasi' => $db->table('notifikasi')->where(['pengguna_id' => $id, 'proyek_id' => $this->proyek()])->countAllResults(),
                'jadwal_total' => $db->table('jadwal')->where(['pengguna_id' => $id, 'proyek_id' => $p])->where('kode_shift !=', 'OFF')->countAllResults(),
                'absensi_total' => $db->table('absensi')->where(['pengguna_id' => $id, 'proyek_id' => $p])->countAllResults(),
                'login_terakhir' => $db->query('SELECT berhasil,alasan,ip,dibuat_at FROM percobaan_login WHERE pengguna_id=? ORDER BY id DESC LIMIT 8', [$id])->getResultArray(),
            ]);
        });
    }

    /** Pengguna pada proyek aktif (belum dihapus) atau 404. */
    private function cariPengguna(int $id): array
    {
        $u = db_connect()->query('SELECT p.* FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.id=? AND p.deleted_at IS NULL', [$this->proyek(), $id])->getRowArray();
        if (! $u) {
            throw new BusinessException('PENGGUNA_TIDAK_ADA', 'Pengguna tidak ditemukan.', 404);
        }

        return $u;
    }

    /** Superadmin aktif terakhir tidak boleh dinonaktifkan/dihapus/diturunkan. */
    private function jagaSuperadminTerakhir(array $u): void
    {
        if ($u['peran'] !== 'SUPERADMIN') {
            return;
        }
        $lain = db_connect()->query("SELECT COUNT(*) c FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.peran='SUPERADMIN' AND p.aktif=1 AND p.deleted_at IS NULL AND p.id<>?", [$this->proyek(), $u['id']])->getRow()->c;
        if ((int) $lain === 0) {
            throw new BusinessException('SUPERADMIN_TERAKHIR', 'Ini satu-satunya Superadmin aktif. Buat Superadmin lain terlebih dahulu.', 409);
        }
    }

    /** Foto profil: hanya Superadmin yang mengatur (satpam tidak bisa mengganti fotonya sendiri). */
    public function fotoSimpan(int $id)
    {
        return $this->run(function () use ($id) {
            $u    = $this->cariPengguna($id);
            $nama = FotoService::simpanProfil($this->request->getFile('foto'));
            db_connect()->table('pengguna')->where('id', $id)->update(['foto_profil' => $nama]);
            FotoService::hapusProfil($u['foto_profil']);
            AuditService::log('PENGGUNA_FOTO_DIUBAH', 'pengguna', $id, ['foto' => $u['foto_profil']], ['foto' => $nama]);

            return $this->ok(['foto' => $nama]);
        });
    }

    public function fotoHapus(int $id)
    {
        return $this->run(function () use ($id) {
            $u = $this->cariPengguna($id);
            if ($u['foto_profil']) {
                db_connect()->table('pengguna')->where('id', $id)->update(['foto_profil' => null]);
                FotoService::hapusProfil($u['foto_profil']);
                AuditService::log('PENGGUNA_FOTO_DIHAPUS', 'pengguna', $id, ['foto' => $u['foto_profil']], null);
            }

            return $this->ok(['foto' => null]);
        });
    }

    public function penggunaHapus(int $id)
    {
        return $this->run(function () use ($id) {
            $u = $this->cariPengguna($id);
            if ($id === Ctx::uid()) {
                throw new BusinessException('DIRI_SENDIRI', 'Tidak dapat menghapus akun sendiri.', 409);
            }
            $this->jagaSuperadminTerakhir($u);
            $db  = db_connect();
            $now = ClockService::fmt();
            $db->transBegin();

            try {
                // Soft delete: riwayat absensi/patroli/laporan tetap utuh (bukti kerja), akun tidak bisa dipakai lagi.
                $db->table('pengguna')->where('id', $id)->update([
                    'deleted_at' => $now, 'aktif' => 0, 'username' => mb_substr($u['username'], 0, 38) . '~hapus' . $id,
                ]);
                $db->table('sesi_login')->where(['pengguna_id' => $id, 'dicabut_at' => null])->update(['dicabut_at' => $now]);
                $db->table('perangkat')->where(['pengguna_id' => $id, 'status' => 'AKTIF'])->update(['status' => 'DIRESET', 'direset_oleh' => Ctx::uid(), 'direset_at' => $now, 'alasan_reset' => 'Akun dihapus']);
                $db->table('push_subscription')->where('pengguna_id', $id)->update(['aktif' => 0]);
                // jadwal mendatang yang belum berjalan dibatalkan agar tidak dihitung sebagai mangkir
                $db->query("UPDATE jadwal SET status='DIBATALKAN' WHERE pengguna_id=? AND status='TERJADWAL' AND kode_shift<>'OFF' AND mulai_at>?", [$id, $now]);
                AuditService::log('PENGGUNA_DIHAPUS', 'pengguna', $id, ['username' => $u['username'], 'nama' => $u['nama_lengkap'], 'peran' => $u['peran']], null, (string) ($this->in()['alasan'] ?? '') ?: null);
                $db->transCommit();
            } catch (\Throwable $e) {
                $db->transRollback();

                throw $e;
            }

            return $this->ok(['dihapus' => true]);
        });
    }

    public function penggunaBuat()
    {
        return $this->run(function () {
            $in = $this->in();
            $un = strtolower(trim((string) ($in['username'] ?? '')));
            $peran = (string) ($in['peran'] ?? 'SATPAM');
            if (! preg_match('/^[a-z0-9._-]{3,50}$/', $un)) {
                throw new BusinessException('USERNAME', 'Username 3–50 karakter (huruf kecil, angka, titik, strip).', 422);
            }
            if (! in_array($peran, ['SATPAM', 'SUPERADMIN'], true)) {
                throw new BusinessException('PERAN', 'Peran tidak valid.', 422);
            }
            $nama = trim((string) ($in['nama'] ?? ''));
            if (mb_strlen($nama) < 3) {
                throw new BusinessException('NAMA', 'Nama lengkap minimal 3 karakter.', 422);
            }
            $hp = self::validasiHp($in['no_hp'] ?? null);
            $pw = (string) ($in['password'] ?? '');
            self::validasiPassword($pw, $peran);
            $db = db_connect();
            if ($db->table('pengguna')->where('username', $un)->countAllResults()) {
                throw new BusinessException('USERNAME_ADA', 'Username sudah dipakai.', 409);
            }
            $id = Tx::run(function ($db) use ($un, $nama, $hp, $peran, $pw) {
                $db->table('pengguna')->insert(['username' => $un, 'nama_lengkap' => $nama, 'peran' => $peran, 'password_hash' => AuthService::hash($pw), 'no_hp' => $hp, 'password_diubah_at' => ClockService::fmt()]);
                $id = (int) $db->insertID();
                $db->table('akses_proyek')->insert(['pengguna_id' => $id, 'proyek_id' => $this->proyek()]);

                return $id;
            });
            AuditService::log('PENGGUNA_DIBUAT', 'pengguna', $id, null, ['username' => $un, 'peran' => $peran]);

            return $this->ok(['id' => $id], 201);
        });
    }

    public function penggunaUbah(int $id)
    {
        return $this->run(function () use ($id) {
            $in = $this->in();
            $db = db_connect();
            $u  = $this->cariPengguna($id);
            $upd = [];
            $cabutPerangkat = false;
            if (isset($in['nama'])) {
                $nm = trim((string) $in['nama']);
                if (mb_strlen($nm) < 3) {
                    throw new BusinessException('NAMA', 'Nama lengkap minimal 3 karakter.', 422);
                }
                $upd['nama_lengkap'] = $nm;
            }
            if (isset($in['username'])) {
                $un = strtolower(trim((string) $in['username']));
                if (! preg_match('/^[a-z0-9._-]{3,50}$/', $un)) {
                    throw new BusinessException('USERNAME', 'Username 3–50 karakter (huruf kecil, angka, titik, strip).', 422);
                }
                if ($un !== $u['username']) {
                    if ($db->table('pengguna')->where('username', $un)->where('id !=', $id)->countAllResults()) {
                        throw new BusinessException('USERNAME_ADA', 'Username sudah dipakai.', 409);
                    }
                    $upd['username'] = $un;
                }
            }
            if (isset($in['no_hp'])) {
                $upd['no_hp'] = self::validasiHp($in['no_hp']);
            }
            if (isset($in['peran']) && $in['peran'] !== $u['peran']) {
                if (! in_array($in['peran'], ['SATPAM', 'SUPERADMIN'], true)) {
                    throw new BusinessException('PERAN', 'Peran tidak valid.', 422);
                }
                if ($id === Ctx::uid()) {
                    throw new BusinessException('DIRI_SENDIRI', 'Tidak dapat mengubah peran akun sendiri.', 409);
                }
                $this->jagaSuperadminTerakhir($u);
                $upd['peran'] = $in['peran'];
                $cabutPerangkat = $u['peran'] === 'SATPAM'; // bukan satpam lagi → perangkat tak relevan
            }
            if (isset($in['aktif'])) {
                if (! $in['aktif']) {
                    if ($id === Ctx::uid()) {
                        throw new BusinessException('DIRI_SENDIRI', 'Tidak dapat menonaktifkan akun sendiri.', 409);
                    }
                    $this->jagaSuperadminTerakhir($u);
                }
                $upd['aktif'] = $in['aktif'] ? 1 : 0;
            }
            if (isset($in['password'])) {
                self::validasiPassword((string) $in['password'], $u['peran']);
                $upd += ['password_hash' => AuthService::hash((string) $in['password']), 'password_diubah_at' => ClockService::fmt(), 'gagal_login' => 0, 'terkunci_sampai' => null];
            }
            if (! empty($in['buka_kunci'])) {
                $upd += ['gagal_login' => 0, 'terkunci_sampai' => null];
            }
            if (! $upd) {
                throw new BusinessException('KOSONG', 'Tidak ada perubahan.', 422);
            }
            $db->table('pengguna')->where('id', $id)->update($upd);
            if ($cabutPerangkat) {
                $db->table('perangkat')->where(['pengguna_id' => $id, 'status' => 'AKTIF'])->update(['status' => 'DIRESET', 'direset_oleh' => Ctx::uid(), 'direset_at' => ClockService::fmt(), 'alasan_reset' => 'Peran diubah']);
            }
            if (isset($upd['password_hash']) || isset($upd['peran']) || isset($upd['username']) || (isset($upd['aktif']) && ! $upd['aktif'])) {
                $db->table('sesi_login')->where(['pengguna_id' => $id, 'dicabut_at' => null])->update(['dicabut_at' => ClockService::fmt()]);
            }
            AuditService::log('PENGGUNA_DIUBAH', 'pengguna', $id, null, array_diff_key($upd, ['password_hash' => 1]) + (isset($upd['password_hash']) ? ['password' => 'direset'] : []), $in['alasan'] ?? null);

            return $this->ok(['id' => $id]);
        });
    }

    /** Bersihkan notifikasi di aplikasi satpam: satu orang (id) atau semua satpam (tanpa id). */
    public function notifikasiBersihkan(?int $penggunaId = null)
    {
        return $this->run(function () use ($penggunaId) {
            $pid = $this->proyek();
            $ids = $penggunaId ? [$penggunaId] : array_map('intval', array_column(db_connect()->query("SELECT p.id FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.peran='SATPAM'", [$pid])->getResultArray(), 'id'));
            $n = \App\Services\NotifikasiService::bersihkan($pid, $ids);
            AuditService::log('NOTIFIKASI_DIBERSIHKAN', 'pengguna', $penggunaId, null, ['dihapus' => $n, 'semua_satpam' => ! $penggunaId], null, $pid);

            return $this->ok(['dihapus' => $n]);
        });
    }

    /** FR-02/04: reset perangkat -> semua sesi perangkat dicabut, satpam bisa login di HP baru. */
    public function perangkatReset(int $penggunaId)
    {
        return $this->run(function () use ($penggunaId) {
            $alasan = \App\Support\Catatan::atau($this->in()['alasan'] ?? ''); // opsional
            $db = db_connect();
            $p  = $db->query("SELECT p.id FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.id=? AND p.peran='SATPAM'", [$this->proyek(), $penggunaId])->getRowArray();
            if (! $p) {
                throw new BusinessException('PENGGUNA_TIDAK_ADA', 'Satpam tidak ditemukan.', 404);
            }
            $now = ClockService::fmt();
            $dev = $db->table('perangkat')->where(['pengguna_id' => $penggunaId, 'status' => 'AKTIF'])->get()->getRowArray();
            if (! $dev) {
                throw new BusinessException('TIDAK_ADA_PERANGKAT', 'Akun ini belum memiliki perangkat terdaftar.', 409);
            }
            $db->table('perangkat')->where('id', $dev['id'])->update(['status' => 'DIRESET', 'direset_oleh' => Ctx::uid(), 'direset_at' => $now, 'alasan_reset' => mb_substr($alasan, 0, 255)]);
            $db->table('sesi_login')->where(['pengguna_id' => $penggunaId, 'dicabut_at' => null])->update(['dicabut_at' => $now]);
            $db->table('push_subscription')->where('pengguna_id', $penggunaId)->update(['aktif' => 0]);
            AuditService::log('PERANGKAT_DIRESET', 'perangkat', (int) $dev['id'], ['info' => $dev['info_perangkat']], null, $alasan);

            return $this->ok(['direset' => true]);
        });
    }

    public function pengaturan()
    {
        return $this->run(function () {
            $db = db_connect();
            $p  = $db->table('proyek')->where('id', $this->proyek())->get()->getRowArray();

            return $this->ok([
                'proyek' => ['kode' => $p['kode'], 'nama' => $p['nama'], 'pusat_lat' => $p['pusat_lat'], 'pusat_lng' => $p['pusat_lng'], 'radius_m' => (int) $p['radius_m']],
                'pengaturan' => $db->query('SELECT kunci,nilai,deskripsi FROM pengaturan WHERE proyek_id=? ORDER BY kunci', [$this->proyek()])->getResultArray(),
                'template_slot' => $db->table('template_slot')->where('proyek_id', $this->proyek())->orderBy('kode_shift')->orderBy('hari_offset')->orderBy('jam')->get()->getResultArray(),
            ]);
        });
    }

    public function pengaturanSet()
    {
        return $this->run(function () {
            $in = $this->in();
            $pid = $this->proyek();
            $db = db_connect();
            $diubah = [];
            if (isset($in['proyek']) && is_array($in['proyek'])) {
                $p = $in['proyek'];
                $upd = [];
                foreach (['pusat_lat' => [-90, 90], 'pusat_lng' => [-180, 180]] as $k => [$a, $b]) {
                    if (isset($p[$k]) && $p[$k] !== '') {
                        $v = (float) $p[$k];
                        if ($v < $a || $v > $b) {
                            throw new BusinessException('KOORDINAT', "$k di luar rentang.", 422);
                        }
                        $upd[$k] = $v;
                    }
                }
                if (isset($p['radius_m'])) {
                    $r = (int) $p['radius_m'];
                    if ($r < 20 || $r > 5000) {
                        throw new BusinessException('RADIUS', 'Radius 20–5000 meter.', 422);
                    }
                    $upd['radius_m'] = $r;
                }
                if ($upd) {
                    $lama = $db->table('proyek')->select('pusat_lat,pusat_lng,radius_m')->where('id', $pid)->get()->getRowArray();
                    $db->table('proyek')->where('id', $pid)->update($upd);
                    AuditService::log('PENGATURAN_PROYEK', 'proyek', $pid, $lama, $upd);
                    $diubah[] = 'proyek';
                }
            }
            foreach ((array) ($in['pengaturan'] ?? []) as $kunci => $nilai) {
                if (! $db->table('pengaturan')->where(['proyek_id' => $pid, 'kunci' => $kunci])->countAllResults()) {
                    throw new BusinessException('KUNCI_TIDAK_DIKENAL', "Kunci pengaturan '$kunci' tidak dikenal.", 422);
                }
                $lama = SettingService::get($kunci, null, $pid);
                SettingService::set($pid, $kunci, $nilai, Ctx::uid());
                AuditService::log('PENGATURAN_DIUBAH', 'pengaturan', null, [$kunci => $lama], [$kunci => $nilai]);
                $diubah[] = $kunci;
            }

            return $this->ok(['diubah' => $diubah]);
        });
    }
}
