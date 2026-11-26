<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use App\Support\Tx;

/** FR-12..16, BR-06/07/08. Semua transisi mengunci status_petugas seluruh petugas bertugas (terurut). */
class IzinService
{
    private static function bebas(array $sp): bool
    {
        return $sp['status'] === 'STANDBY' && ! $sp['izin_keluar_id'] && ! $sp['kunci_untuk_izin_id'];
    }

    /** Guard permintaan izin. Melempar BusinessException berpesan jelas. $slot wajib utk PATROLI. */
    public static function evaluasiMinta(array $jadwal, string $jenis, ?array $slot, array $bertugas): void
    {
        $me = null;
        foreach ($bertugas as $b) {
            if ((int) $b['jadwal_id'] === (int) $jadwal['id']) {
                $me = $b;
            }
        }
        if (! $me) {
            throw new BusinessException('TIDAK_BERTUGAS', 'Anda belum/tidak sedang bertugas.', 409);
        }
        if ($me['izin_keluar_id']) {
            throw new BusinessException('SUDAH_ADA_IZIN', 'Anda masih memiliki izin yang berjalan.', 409);
        }
        if ($me['kunci_untuk_izin_id']) {
            throw new BusinessException('TERKUNCI_STANDBY', 'Anda sedang menjaga pos untuk rekan Anda. Tunggu ia kembali.', 409);
        }
        if ($me['status'] !== 'STANDBY') {
            throw new BusinessException('BUKAN_STANDBY', 'Anda sedang tidak berstatus Standby.', 409);
        }
        $ada = false;
        foreach ($bertugas as $b) {
            if ((int) $b['jadwal_id'] !== (int) $jadwal['id'] && self::bebas($b)) {
                $ada = true;
            }
        }
        if (! $ada) {
            throw new BusinessException('TUNGGU_REKAN', 'Tunggu rekan kembali ke pos.', 409); // BR-06/FR-15, TC-01
        }
        if ($jenis !== 'PATROLI') {
            return;
        }
        if (! $slot || (int) $slot['jadwal_id'] !== (int) $jadwal['id'] || ! (int) $slot['patroli']) {
            throw new BusinessException('SLOT_TIDAK_VALID', 'Slot patroli tidak valid.', 422);
        }
        $now = ClockService::fmt();
        if (! SlotGenerator::bisaDikerjakan($slot, $now)) {
            throw new BusinessException('SLOT_SELESAI', 'Slot ini sudah selesai atau melewati batas waktu.', 409);
        }
        if ($now < $slot['jam_lapor']) {
            throw new BusinessException('BELUM_WAKTUNYA', 'Belum waktunya patroli.', 409, ['buka_at' => $slot['jam_lapor']]);
        }
        $db = db_connect();
        if ($db->table('patroli')->where('slot_laporan_id', $slot['id'])->where('status !=', 'DIBATALKAN')->countAllResults()) {
            throw new BusinessException('PATROLI_ADA', 'Patroli untuk slot ini sudah dimulai.', 409);
        }
        // Urutan kerja pergantian shift: patroli AWAL setelah serah terima dikonfirmasi
        if ($slot['jenis'] === 'AWAL') {
            $pend = PresenceService::pendahulu($jadwal);
            if ($pend && $pend['status'] === 'BERTUGAS') {
                $st = $db->table('serah_terima')->where('jadwal_lama_id', $pend['id'])->get()->getRowArray();
                if (! $st) {
                    throw new BusinessException('TUNGGU_SERAH_TERIMA', 'Tunggu petugas lama mengirim serah terima.', 409);
                }
                if ($st['status'] === 'MENUNGGU') {
                    throw new BusinessException('TERIMA_DULU', 'Periksa dan terima serah terima dulu.', 409);
                }
            }
        }
        // BR-08: Pos 2 menunggu laporan Pos 1 (atau 30 menit) pada jam 14.00 & 02.00
        if ((int) $slot['pos1_dulu']) {
            $pos = $db->table('pos')->where('id', $slot['pos_id'])->get()->getRowArray();
            if ((int) $pos['urutan_patroli'] > 1) {
                $s1 = $db->query(
                    "SELECT s.status FROM slot_laporan s JOIN pos p ON p.id=s.pos_id
                     WHERE s.proyek_id=? AND s.jam_lapor=? AND s.patroli=1 AND p.urutan_patroli=1 LIMIT 1",
                    [$slot['proyek_id'], $slot['jam_lapor']]
                )->getRowArray();
                $tunggu = SettingService::int('patroli.pos2_buka_otomatis_menit', 30, (int) $slot['proyek_id']);
                $bukaAt = ClockService::plus($slot['jam_lapor'], "+{$tunggu} minutes");
                if ($s1 && ! in_array($s1['status'], ['TEPAT_WAKTU', 'TERLAMBAT'], true) && $now < $bukaAt) {
                    throw new BusinessException('TUNGGU_POS1', 'Tunggu laporan Pos 1.', 409, ['buka_at' => $bukaAt]); // TC-03
                }
            }
        }
    }

    public static function minta(int $jadwalId, string $jenis, ?int $slotId, ?string $uuid): array
    {
        if (! in_array($jenis, ['PATROLI', 'BANTU_PENGHUNI', 'TOILET_IBADAH'], true)) {
            throw new BusinessException('JENIS_IZIN', 'Jenis izin tidak dikenal.', 422);
        }
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;
        if ($uuid && ($e = db_connect()->table('izin_keluar_pos')->where('klien_uuid', $uuid)->get()->getRowArray())) {
            return self::ringkas($e);
        }

        return Tx::run(function ($db) use ($jadwalId, $jenis, $slotId, $uuid, $uid, $pid) {
            $bertugas = PresenceService::bertugas($pid, true);
            $j = $db->table('jadwal')->where(['id' => $jadwalId, 'pengguna_id' => $uid, 'status' => 'BERTUGAS'])->get()->getRowArray();
            if (! $j) {
                throw new BusinessException('TIDAK_BERTUGAS', 'Anda tidak sedang bertugas.', 409);
            }
            $slot = null;
            if ($jenis === 'PATROLI') {
                $slot = $slotId ? $db->query('SELECT * FROM slot_laporan WHERE id=? FOR UPDATE', [$slotId])->getRowArray() : null;
            } elseif ($slotId) {
                throw new BusinessException('SLOT_TIDAK_VALID', 'Slot hanya untuk izin patroli.', 422);
            }
            self::evaluasiMinta($j, $jenis, $slot, $bertugas);

            $now = ClockService::fmt();
            $db->table('izin_keluar_pos')->insert([
                'proyek_id' => $pid, 'jenis' => $jenis, 'peminta_id' => $uid, 'peminta_jadwal_id' => $j['id'], 'pos_id' => $j['pos_id'],
                'slot_laporan_id' => $slot['id'] ?? null, 'status' => 'MENUNGGU', 'diminta_at' => $now,
                'kedaluwarsa_at' => ClockService::plus($now, '+' . SettingService::int('izin.timeout_menit', 10) . ' minutes'),
                'klien_uuid' => $uuid,
            ]);
            $id = (int) $db->insertID();
            $db->query('UPDATE status_petugas SET izin_keluar_id=?, versi=versi+1 WHERE jadwal_id=?', [$id, $j['id']]);

            $label = ['PATROLI' => 'patroli', 'BANTU_PENGHUNI' => 'membantu penghuni', 'TOILET_IBADAH' => 'toilet/ibadah'][$jenis];
            $kand = [];
            foreach ($bertugas as $b) {
                if ((int) $b['jadwal_id'] !== (int) $j['id'] && self::bebas($b)) {
                    $kand[] = (int) $b['pengguna_id'];
                }
            }
            NotifikasiService::kirim($pid, $kand, 'IZIN_MASUK', 'Izin keluar pos', Ctx::$user['nama_lengkap'] . " minta izin $label. Tekan SETUJUI bila Anda standby.", ['url' => '/', 'izin_id' => $id], 'TINGGI', 'izin:' . $id);

            return self::ringkas($db->table('izin_keluar_pos')->where('id', $id)->get()->getRowArray());
        });
    }

    public static function setuju(int $izinId): array
    {
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;

        return Tx::run(function ($db) use ($izinId, $uid, $pid) {
            $bertugas = PresenceService::bertugas($pid, true);
            $izin = $db->query('SELECT * FROM izin_keluar_pos WHERE id=? AND proyek_id=? FOR UPDATE', [$izinId, $pid])->getRowArray();
            if (! $izin) {
                throw new BusinessException('IZIN_TIDAK_ADA', 'Permintaan izin tidak ditemukan.', 404);
            }
            if ($izin['status'] !== 'MENUNGGU') {
                throw new BusinessException('IZIN_SUDAH_DIPROSES', 'Permintaan ini sudah diproses.', 409, ['status' => $izin['status']]);
            }
            $now = ClockService::fmt();
            if ($izin['kedaluwarsa_at'] <= $now) {
                throw new BusinessException('IZIN_KEDALUWARSA', 'Permintaan ini sudah kedaluwarsa.', 409);
            }
            if ((int) $izin['peminta_id'] === $uid) {
                throw new BusinessException('DIRI_SENDIRI', 'Anda tidak dapat menyetujui izin sendiri.', 403);
            }
            $me = null;
            foreach ($bertugas as $b) {
                if ((int) $b['pengguna_id'] === $uid) {
                    $me = $b;
                }
            }
            if (! $me) {
                throw new BusinessException('TIDAK_BERTUGAS', 'Anda tidak sedang bertugas.', 409);
            }
            if (! self::bebas($me)) {
                throw new BusinessException('TIDAK_STANDBY', 'Anda harus berstatus Standby dan tidak sedang mengurus izin lain.', 409);
            }
            $db->table('izin_keluar_pos')->where('id', $izinId)->update([
                'status' => 'DISETUJUI', 'penyetuju_id' => $uid, 'penyetuju_jadwal_id' => $me['jadwal_id'], 'disetujui_at' => $now,
                'batas_mulai_at' => $izin['jenis'] === 'PATROLI' ? ClockService::plus($now, '+' . SettingService::int('izin.batas_mulai_menit', 5) . ' minutes') : null,
            ]);
            $db->query('UPDATE status_petugas SET kunci_untuk_izin_id=?, versi=versi+1 WHERE jadwal_id=?', [$izinId, $me['jadwal_id']]);
            if ($izin['jenis'] !== 'PATROLI') { // langsung keluar pos
                $db->table('izin_keluar_pos')->where('id', $izinId)->update(['status' => 'BERLANGSUNG', 'mulai_at' => $now]);
                $db->query("UPDATE status_petugas SET status='DI_LUAR_POS', versi=versi+1 WHERE jadwal_id=?", [$izin['peminta_jadwal_id']]);
            }
            NotifikasiService::usangkan('izin:' . $izinId, $uid);
            NotifikasiService::kirim($pid, (int) $izin['peminta_id'], 'IZIN_DISETUJUI', 'Izin disetujui', Ctx::$user['nama_lengkap'] . ' standby. ' . ($izin['jenis'] === 'PATROLI' ? 'Anda dapat MULAI PATROLI.' : 'Anda boleh keluar pos.'), ['url' => '/'], 'TINGGI');
            AuditService::log('IZIN_DISETUJUI', 'izin_keluar_pos', $izinId, null, ['penyetuju' => $uid], null, $pid);

            return self::ringkas($db->table('izin_keluar_pos')->where('id', $izinId)->get()->getRowArray());
        });
    }

    public static function batal(int $izinId): array
    {
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;

        return Tx::run(function ($db) use ($izinId, $uid, $pid) {
            PresenceService::bertugas($pid, true);
            $izin = $db->query('SELECT * FROM izin_keluar_pos WHERE id=? AND peminta_id=? FOR UPDATE', [$izinId, $uid])->getRowArray();
            if (! $izin) {
                throw new BusinessException('IZIN_TIDAK_ADA', 'Izin tidak ditemukan.', 404);
            }
            if (! in_array($izin['status'], ['MENUNGGU', 'DISETUJUI'], true)) {
                throw new BusinessException('TIDAK_DAPAT_DIBATALKAN', 'Izin yang sudah berjalan tidak dapat dibatalkan.', 409);
            }
            self::lepas($izin, 'DIBATALKAN');
            NotifikasiService::usangkan('izin:' . $izinId);

            return self::ringkas($db->table('izin_keluar_pos')->where('id', $izinId)->get()->getRowArray());
        });
    }

    public static function kembali(int $izinId): array
    {
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;

        return Tx::run(function ($db) use ($izinId, $uid, $pid) {
            PresenceService::bertugas($pid, true);
            $izin = $db->query('SELECT * FROM izin_keluar_pos WHERE id=? AND peminta_id=? FOR UPDATE', [$izinId, $uid])->getRowArray();
            if (! $izin || $izin['status'] !== 'BERLANGSUNG' || $izin['jenis'] === 'PATROLI') {
                throw new BusinessException('TIDAK_BISA_KEMBALI', 'Tidak ada izin keluar pos yang sedang berjalan.', 409);
            }
            self::lepas($izin, 'SELESAI');
            if ($izin['penyetuju_id']) {
                NotifikasiService::kirim($pid, (int) $izin['penyetuju_id'], 'REKAN_KEMBALI', 'Rekan sudah kembali', 'Anda bebas dari status standby terkunci.', ['url' => '/']);
            }

            return self::ringkas($db->table('izin_keluar_pos')->where('id', $izinId)->get()->getRowArray());
        });
    }

    /** Akhiri izin: set status, bebaskan peminta (STANDBY) & penyetuju (kunci dibuka). Panggil di dalam transaksi. */
    public static function lepas(array $izin, string $status): void
    {
        $db  = db_connect();
        $now = ClockService::fmt();
        $upd = ['status' => $status];
        if ($status === 'SELESAI') {
            $upd['kembali_at'] = $now;
        }
        $db->table('izin_keluar_pos')->where('id', $izin['id'])->update($upd);
        $db->query("UPDATE status_petugas SET izin_keluar_id=NULL, status='STANDBY', versi=versi+1 WHERE jadwal_id=? AND izin_keluar_id=?", [$izin['peminta_jadwal_id'], $izin['id']]);
        $db->query('UPDATE status_petugas SET kunci_untuk_izin_id=NULL, versi=versi+1 WHERE kunci_untuk_izin_id=?', [$izin['id']]);
    }

    /** Kandidat izin menunggu yang boleh saya setujui (untuk Beranda). */
    public static function menungguUntuk(int $uid, int $pid): array
    {
        $db = db_connect();
        $sp = $db->query("SELECT sp.* FROM status_petugas sp JOIN jadwal j ON j.id=sp.jadwal_id AND j.status='BERTUGAS' WHERE sp.pengguna_id=?", [$uid])->getRowArray();
        if (! $sp || ! self::bebas($sp)) {
            return [];
        }

        return $db->query(
            "SELECT i.id, i.jenis, i.diminta_at, i.kedaluwarsa_at, u.nama_lengkap AS peminta
             FROM izin_keluar_pos i JOIN pengguna u ON u.id=i.peminta_id
             WHERE i.proyek_id=? AND i.status='MENUNGGU' AND i.kedaluwarsa_at>? AND i.peminta_id<>? ORDER BY i.id",
            [$pid, ClockService::fmt(), $uid]
        )->getResultArray();
    }

    /** Tick: kedaluwarsa (BR-07) & hangus. */
    public static function tick(): array
    {
        $db  = db_connect();
        $now = ClockService::fmt();
        $kdl = 0;
        $hgs = 0;
        foreach ($db->query("SELECT * FROM izin_keluar_pos WHERE status='MENUNGGU' AND kedaluwarsa_at<=?", [$now])->getResultArray() as $i) {
            Tx::run(function () use ($i, $now) {
                PresenceService::bertugas((int) $i['proyek_id'], true);
                $cur = db_connect()->query('SELECT * FROM izin_keluar_pos WHERE id=? FOR UPDATE', [$i['id']])->getRowArray();
                if ($cur['status'] !== 'MENUNGGU') {
                    return;
                }
                self::lepas($cur, 'KEDALUWARSA');
                db_connect()->table('izin_keluar_pos')->where('id', $i['id'])->update(['admin_diberi_tahu_at' => $now]);
                NotifikasiService::usangkan('izin:' . $i['id']);
                $nama = db_connect()->table('pengguna')->select('nama_lengkap')->where('id', $i['peminta_id'])->get()->getRow()->nama_lengkap;
                NotifikasiService::kirim((int) $i['proyek_id'], NotifikasiService::adminIds((int) $i['proyek_id']), 'IZIN_KEDALUWARSA', 'Izin tidak direspons', "Permintaan izin $nama tidak disetujui dalam batas waktu.", ['url' => '/admin#tinjauan'], 'TINGGI');
                NotifikasiService::kirim((int) $i['proyek_id'], (int) $i['peminta_id'], 'IZIN_KEDALUWARSA', 'Izin kedaluwarsa', 'Tidak ada rekan yang menyetujui. Tetap di pos; coba ajukan lagi.', ['url' => '/']);
            });
            $kdl++;
        }
        foreach ($db->query("SELECT * FROM izin_keluar_pos WHERE status='DISETUJUI' AND batas_mulai_at IS NOT NULL AND batas_mulai_at<=?", [$now])->getResultArray() as $i) {
            Tx::run(function () use ($i) {
                PresenceService::bertugas((int) $i['proyek_id'], true);
                $cur = db_connect()->query('SELECT * FROM izin_keluar_pos WHERE id=? FOR UPDATE', [$i['id']])->getRowArray();
                if ($cur['status'] !== 'DISETUJUI') {
                    return;
                }
                self::lepas($cur, 'HANGUS');
                NotifikasiService::kirim((int) $i['proyek_id'], array_filter([(int) $i['peminta_id'], (int) $i['penyetuju_id']]), 'IZIN_HANGUS', 'Izin hangus', 'Patroli tidak dimulai tepat waktu setelah disetujui. Ajukan izin lagi.', ['url' => '/']);
            });
            $hgs++;
        }

        return ['kedaluwarsa' => $kdl, 'hangus' => $hgs];
    }

    public static function ringkas(array $i): array
    {
        return ['id' => (int) $i['id'], 'jenis' => $i['jenis'], 'status' => $i['status'], 'diminta_at' => $i['diminta_at'],
            'kedaluwarsa_at' => $i['kedaluwarsa_at'], 'batas_mulai_at' => $i['batas_mulai_at'], 'slot_laporan_id' => $i['slot_laporan_id'] ? (int) $i['slot_laporan_id'] : null];
    }
}
