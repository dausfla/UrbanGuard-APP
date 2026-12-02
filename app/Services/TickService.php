<?php

namespace App\Services;

use App\Support\Tx;

/** Dijalankan `php spark ug:tick` tiap menit via cron. Idempoten. */
class TickService
{
    public static function jalan(): array
    {
        $db  = db_connect();
        $db->simpleQuery("SET time_zone = '+07:00'");
        $now = ClockService::fmt();
        $r   = [];
        $r['slot_dibuat'] = SlotGenerator::backfill();
        $r['izin']        = IzinService::tick();
        $r['temuan']      = PenilaianService::tick();
        $r['cek']         = CekKehadiranService::tick();
        $r['serah_terima_diingatkan'] = SerahTerimaService::tick();

        // FR-11: belum absen masuk 30 menit -> notifikasi; BR-04: 2 jam -> MANGKIR
        $telat = SettingService::int('absen.notif_belum_masuk_menit', 30);
        $mangkirJam = SettingService::int('absen.mangkir_jam_setelah_mulai', 2);
        $r['belum_masuk'] = 0;
        $r['mangkir'] = 0;
        foreach ($db->query("SELECT j.*, u.nama_lengkap FROM jadwal j JOIN pengguna u ON u.id=j.pengguna_id WHERE j.status='TERJADWAL' AND j.kode_shift<>'OFF' AND j.mulai_at + INTERVAL ? MINUTE <= ?", [$telat, $now])->getResultArray() as $j) {
            $kunci = 'belum-masuk:' . $j['id'];
            if (! $db->table('notifikasi')->where('kunci_ganti', $kunci)->countAllResults()) {
                $tujuan = NotifikasiService::adminIds((int) $j['proyek_id']);
                $pend = PresenceService::pendahulu($j);
                if ($pend && $pend['status'] === 'BERTUGAS') {
                    $tujuan[] = (int) $pend['pengguna_id'];
                }
                NotifikasiService::kirim((int) $j['proyek_id'], $tujuan, 'BELUM_ABSEN_MASUK', $j['nama_lengkap'] . ' belum absen masuk', 'Shift ' . NotifikasiService::shift($j['kode_shift']) . ' mulai ' . NotifikasiService::jam($j['mulai_at']) . '.', ['url' => '/admin'], 'TINGGI', $kunci);
                $r['belum_masuk']++;
            }
            if ($j['mulai_at'] <= ClockService::plus($now, "-{$mangkirJam} hours")) {
                $db->table('jadwal')->where(['id' => $j['id'], 'status' => 'TERJADWAL'])->update(['status' => 'MANGKIR']);
                PenilaianService::catat((int) $j['proyek_id'], (int) $j['pengguna_id'], 'T-03', ClockService::plus($j['mulai_at'], "+{$mangkirJam} hours"), ['rujukan_tipe' => 'jadwal', 'rujukan_id' => (int) $j['id'], 'jadwal_id' => (int) $j['id'], 'narasi' => "Tidak absen masuk shift {$j['kode_shift']} ({$j['mulai_at']}) sampai {$mangkirJam} jam.", 'dedupe' => 'T-03:jadwal:' . $j['id']]);
                $r['mangkir']++;
            }
        }

        // Lupa absen pulang: shift ditutup otomatis sekian jam setelah jam selesai (tanpa Superadmin).
        $jamTutup = SettingService::int('absen.pulang_otomatis_jam', 2);
        $r['pulang_otomatis'] = 0;
        foreach ($db->query("SELECT j.*, u.nama_lengkap FROM jadwal j JOIN pengguna u ON u.id=j.pengguna_id WHERE j.status='BERTUGAS' AND j.selesai_at + INTERVAL ? HOUR <= ?", [$jamTutup, $now])->getResultArray() as $j) {
            Tx::run(function ($db) use ($j, $jamTutup) {
                $db->table('jadwal')->where(['id' => $j['id'], 'status' => 'BERTUGAS'])->update(['status' => 'SELESAI']);
                if (! $db->affectedRows()) {
                    return;
                }
                $db->query("UPDATE cek_kehadiran SET status='DIBATALKAN' WHERE jadwal_id=? AND status='DIJADWALKAN'", [$j['id']]);
                AuditService::log('PULANG_OTOMATIS', 'jadwal', (int) $j['id'], ['status' => 'BERTUGAS'], ['status' => 'SELESAI', 'tanpa_absen_pulang' => true], "Tidak absen pulang sampai {$jamTutup} jam setelah shift selesai.", (int) $j['proyek_id']);
                NotifikasiService::kirim((int) $j['proyek_id'], (int) $j['pengguna_id'], 'PULANG_OTOMATIS', 'Shift Anda ditutup otomatis', 'Anda belum absen pulang sampai ' . NotifikasiService::jam(ClockService::plus($j['selesai_at'], "+{$jamTutup} hours")) . '. Tercatat tidak absen pulang.', ['url' => '/']);
            });
            $r['pulang_otomatis']++;
        }

        // FR-23: slot tak dikirim (hanya bagi shift yang benar-benar bertugas; mangkir ditangani T-03)
        $db->query("UPDATE slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id SET s.status='TIDAK_DIKIRIM' WHERE s.status='MENUNGGU' AND s.batas_kirim_at<=? AND j.status IN ('BERTUGAS','SELESAI')", [$now]);
        $r['slot_tidak_dikirim'] = $db->affectedRows();

        // FR-19: pengingat 15 menit sebelum jam lapor
        $r['pengingat'] = 0;
        foreach ($db->query("SELECT s.* FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id AND j.status='BERTUGAS' WHERE s.status='MENUNGGU' AND s.patroli=1 AND s.pengingat_at IS NULL AND s.jam_lapor - INTERVAL 15 MINUTE <= ? AND s.jam_lapor > ?", [$now, $now])->getResultArray() as $s) {
            $db->table('slot_laporan')->where('id', $s['id'])->update(['pengingat_at' => $now]);
            NotifikasiService::kirim((int) $s['proyek_id'], (int) $s['pengguna_id'], 'PENGINGAT_LAPOR', 'Patroli ' . NotifikasiService::jam($s['jam_lapor']) . ' sebentar lagi', 'Tombol MULAI PATROLI aktif 15 menit lagi.', ['url' => '/']);
            $r['pengingat']++;
        }
        $r['push_terkirim'] = PushService::kirimAntrean();
        foreach ($db->query('SELECT id FROM proyek')->getResultArray() as $pr) { // notifikasi > 14 hari dihapus
            $r['notifikasi_dihapus'] = ($r['notifikasi_dihapus'] ?? 0) + NotifikasiService::bersihkanLama((int) $pr['id']);
        }

        return $r;
    }
}
