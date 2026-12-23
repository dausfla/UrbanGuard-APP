<?php

namespace App\Services;

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/** FR-47. Aktif bila VAPID terisi di .env (php spark ug:vapid). Tanpa itu, notifikasi tetap tampil di dalam aplikasi. */
class PushService
{
    public static function siap(): bool
    {
        return env('ug.vapidPublic', '') !== '' && env('ug.vapidPrivate', '') !== '';
    }

    public static function kunciPublik(): string
    {
        return (string) env('ug.vapidPublic', '');
    }

    /** Langganan push aktif milik pengguna; $perangkatId diisi = hanya HP yang sedang dipakai. */
    public static function aktif(int $uid, ?int $perangkatId = null): bool
    {
        $b = db_connect()->table('push_subscription')->where(['pengguna_id' => $uid, 'aktif' => 1]);
        if ($perangkatId) {
            $b->where('perangkat_id', $perangkatId);
        }

        return $b->countAllResults() > 0;
    }

    /** Status notifikasi HP satpam. `wajib` = absen masuk ditolak selama belum `aktif`. */
    public static function statusHp(int $uid, ?int $perangkatId, int $pid): array
    {
        $u = db_connect()->table('pengguna')->select('notif_dikecualikan')->where('id', $uid)->get()->getRowArray();
        $kecuali = (bool) ($u['notif_dikecualikan'] ?? 0);

        return [
            'tersedia' => self::siap(), 'aktif' => self::aktif($uid, $perangkatId), 'dikecualikan' => $kecuali,
            'wajib' => self::siap() && ! $kecuali && SettingService::int('notifikasi.wajib_absen', 1, $pid) === 1,
        ];
    }

    /** Token bukti di dalam push: service worker tidak punya sesi login, jadi laporannya dikenali lewat tanda tangan ini. */
    public static function tokenBukti(int $subId, int $targetId): string
    {
        return $subId . '.' . $targetId . '.' . self::tanda($subId, $targetId);
    }

    private static function tanda(int $subId, int $targetId): string
    {
        return substr(hash_hmac('sha256', "bukti:{$subId}:{$targetId}", (string) env('ug.vapidPrivate', '')), 0, 32);
    }

    /** Laporan service worker: notifikasi TAMPIL / DIBUKA di HP. */
    public static function catatBukti(string $token, string $jenis): bool
    {
        if (! self::siap() || ! in_array($jenis, ['TAMPIL', 'DIBUKA'], true) || ! preg_match('/^(\d{1,18})\.(\d{1,18})\.([0-9a-f]{32})$/', $token, $m)
            || ! hash_equals(self::tanda((int) $m[1], (int) $m[2]), $m[3])) {
            return false;
        }
        $db  = db_connect();
        $now = ClockService::fmt();
        $db->query('UPDATE push_subscription SET terakhir_tampil_at=? WHERE id=?', [$now, (int) $m[1]]);
        if ((int) $m[2]) {
            $kolom = $jenis === 'TAMPIL' ? 'tampil_at' : 'dibuka_at';
            // hanya selama cek masih berjalan: bukti yang datang setelah batas tidak mengubah hasil
            $db->query("UPDATE cek_kehadiran_target SET {$kolom}=COALESCE({$kolom}, ?) WHERE id=? AND status='MENUNGGU' AND batas_at>=?", [$now, (int) $m[2], $now]);
        }

        return true;
    }

    public static function kirimAntrean(int $batas = 100): int
    {
        if (! self::siap()) {
            return 0;
        }
        $db   = db_connect();
        // Push yang tertahan lebih dari 30 menit tidak dikirim belakangan (mis. cek kehadiran yang sudah lewat).
        $db->query("UPDATE notifikasi SET push_status='KEDALUWARSA' WHERE push_status='ANTRE' AND tipe<>'CEK_KEHADIRAN' AND dibuat_at < ?", [ClockService::plus(ClockService::fmt(), '-30 minutes')]);
        $rows = $db->table('notifikasi')->where('push_status', 'ANTRE')->orderBy('id')->get($batas)->getResultArray();
        if (! $rows) {
            return 0;
        }
        try {
            $wp = new WebPush(['VAPID' => [
                'subject' => (string) env('ug.vapidSubject', 'mailto:admin@example.com'),
                'publicKey' => self::kunciPublik(), 'privateKey' => (string) env('ug.vapidPrivate'),
            ]], ['TTL' => 600, 'urgency' => 'high']);
        } catch (Throwable $e) {
            log_message('error', 'Push init: ' . $e->getMessage());

            return 0;
        }
        $peta = []; // endpoint => antrean [notif_id, sub_id] (satu endpoint bisa menerima beberapa notifikasi)
        $target = []; // notif_id => target cek kehadiran
        foreach ($rows as $n) {
            $data = $n['data_json'] ? json_decode($n['data_json'], true) : null;
            $tid  = (int) ($data['cek_target'] ?? 0);
            $ttl  = 600;
            if ($tid) { // cek yang sudah dijawab / lewat batas tidak dikirim lagi
                $t = $db->table('cek_kehadiran_target')->select('status,batas_at')->where('id', $tid)->get()->getRowArray();
                $ttl = $t && $t['status'] === 'MENUNGGU' ? ClockService::diffSeconds($t['batas_at'], ClockService::fmt()) : 0;
                if ($ttl <= 0) {
                    $db->table('notifikasi')->where('id', $n['id'])->update(['push_status' => 'KEDALUWARSA']);

                    continue;
                }
                $target[$n['id']] = $tid;
            }
            $subs = $db->table('push_subscription')->where(['pengguna_id' => $n['pengguna_id'], 'aktif' => 1])->get()->getResultArray();
            if (! $subs) {
                $db->table('notifikasi')->where('id', $n['id'])->update(['push_status' => 'TIDAK_ADA_SUBSCRIPTION']);

                continue;
            }
            $isi = ['title' => $n['judul'], 'body' => $n['isi'], 'tag' => $n['kunci_ganti'] ?: 'n' . $n['id'],
                'tipe' => $n['tipe'], 'prioritas' => $n['prioritas'], 'data' => $data];
            $opsi = ['TTL' => $ttl, 'urgency' => 'high'];
            if ($n['kunci_ganti']) { // HP yang baru online menerima satu notifikasi terbaru, bukan tumpukan kiriman ulang
                $opsi['topic'] = substr(hash('sha256', $n['kunci_ganti']), 0, 32);
            }
            foreach ($subs as $s) {
                $peta[$s['endpoint']][] = [$n['id'], $s['id']];
                $wp->queueNotification(Subscription::create(['endpoint' => $s['endpoint'], 'publicKey' => $s['p256dh'], 'authToken' => $s['auth']]), json_encode($isi + ['bukti' => self::tokenBukti((int) $s['id'], $tid)]), $opsi);
            }
        }
        $terkirim = 0;
        $status   = []; // notif_id => TERKIRIM|GAGAL
        foreach ($peta as $antre) {
            foreach ($antre as [$nid]) {
                $status[$nid] ??= 'GAGAL'; // TERKIRIM bila minimal satu HP berhasil
            }
        }
        foreach ($wp->flush() as $rep) {
            [$nid, $sid] = isset($peta[$rep->getEndpoint()]) ? (array_shift($peta[$rep->getEndpoint()]) ?? [null, null]) : [null, null];
            if ($nid === null) {
                continue;
            }
            if ($rep->isSuccess()) {
                $terkirim++;
                $status[$nid] = 'TERKIRIM';
                $db->table('push_subscription')->where('id', $sid)->update(['gagal_berturut' => 0]);
            } else {
                if ($rep->isSubscriptionExpired()) {
                    $db->table('push_subscription')->where('id', $sid)->update(['aktif' => 0, 'mati_at' => ClockService::fmt()]);
                } else {
                    $db->query('UPDATE push_subscription SET gagal_berturut=gagal_berturut+1 WHERE id=?', [$sid]);
                }
            }
        }
        $now = ClockService::fmt();
        foreach ($status as $nid => $st) {
            $db->table('notifikasi')->where('id', $nid)->update(['push_status' => $st, 'push_dikirim_at' => $now]);
            if (isset($target[$nid])) {
                $db->query('UPDATE cek_kehadiran_target SET push_percobaan=push_percobaan+1' . ($st === 'TERKIRIM' ? ', push_terkirim_at=COALESCE(push_terkirim_at, ' . $db->escape($now) . ')' : '') . ' WHERE id=?', [$target[$nid]]);
            }
        }

        return $terkirim;
    }
}
