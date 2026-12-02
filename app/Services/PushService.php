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

    public static function kirimAntrean(int $batas = 100): int
    {
        if (! self::siap()) {
            return 0;
        }
        $db   = db_connect();
        // Push yang tertahan lebih dari 30 menit tidak dikirim belakangan (mis. cek kehadiran yang sudah lewat).
        $db->query("UPDATE notifikasi SET push_status='KEDALUWARSA' WHERE push_status='ANTRE' AND dibuat_at < ?", [ClockService::plus(ClockService::fmt(), '-30 minutes')]);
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
        foreach ($rows as $n) {
            $subs = $db->table('push_subscription')->where(['pengguna_id' => $n['pengguna_id'], 'aktif' => 1])->get()->getResultArray();
            if (! $subs) {
                $db->table('notifikasi')->where('id', $n['id'])->update(['push_status' => 'TIDAK_ADA_SUBSCRIPTION']);

                continue;
            }
            $payload = json_encode(['title' => $n['judul'], 'body' => $n['isi'], 'tag' => $n['kunci_ganti'] ?: 'n' . $n['id'],
                'tipe' => $n['tipe'], 'prioritas' => $n['prioritas'], 'data' => $n['data_json'] ? json_decode($n['data_json'], true) : null]);
            foreach ($subs as $s) {
                $peta[$s['endpoint']][] = [$n['id'], $s['id']];
                $wp->queueNotification(Subscription::create(['endpoint' => $s['endpoint'], 'publicKey' => $s['p256dh'], 'authToken' => $s['auth']]), $payload);
            }
        }
        $terkirim = 0;
        $status   = []; // notif_id => TERKIRIM|GAGAL
        foreach ($peta as $antre) {
            foreach ($antre as [$nid]) {
                $status[$nid] ??= 'TERKIRIM';
            }
        }
        foreach ($wp->flush() as $rep) {
            [$nid, $sid] = isset($peta[$rep->getEndpoint()]) ? (array_shift($peta[$rep->getEndpoint()]) ?? [null, null]) : [null, null];
            if ($nid === null) {
                continue;
            }
            if ($rep->isSuccess()) {
                $terkirim++;
                $db->table('push_subscription')->where('id', $sid)->update(['gagal_berturut' => 0]);
            } else {
                $status[$nid] = 'GAGAL';
                if ($rep->isSubscriptionExpired()) {
                    $db->table('push_subscription')->where('id', $sid)->update(['aktif' => 0]);
                } else {
                    $db->query('UPDATE push_subscription SET gagal_berturut=gagal_berturut+1 WHERE id=?', [$sid]);
                }
            }
        }
        $now = ClockService::fmt();
        foreach ($status as $nid => $st) {
            $db->table('notifikasi')->where('id', $nid)->update(['push_status' => $st, 'push_dikirim_at' => $now]);
        }

        return $terkirim;
    }
}
