<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;

/** FR-24/25: laporan final; koreksi hanya catatan tambahan; Lapor Kendala. */
class LaporanService
{
    public static function catatanTambahan(int $laporanId, string $narasi, ?string $uuid): array
    {
        $narasi = trim($narasi);
        if (mb_strlen($narasi) < 5) {
            throw new BusinessException('NARASI_WAJIB', 'Catatan minimal 5 karakter.', 422);
        }
        $db = db_connect();
        $l  = $db->table('laporan')->where(['id' => $laporanId, 'pengguna_id' => Ctx::uid()])->get()->getRowArray();
        if (! $l) {
            throw new BusinessException('LAPORAN_TIDAK_ADA', 'Laporan tidak ditemukan.', 404);
        }
        if ($uuid && ($c = $db->table('catatan_tambahan')->where('klien_uuid', $uuid)->get()->getRowArray())) {
            return ['id' => (int) $c['id'], 'dibuat_at' => $c['dibuat_at']];
        }
        $now = ClockService::fmt();
        $db->table('catatan_tambahan')->insert(['proyek_id' => Ctx::$proyekId, 'laporan_id' => $laporanId, 'pengguna_id' => Ctx::uid(), 'narasi' => $narasi, 'dibuat_at' => $now, 'klien_uuid' => $uuid]);

        return ['id' => (int) $db->insertID(), 'dibuat_at' => $now];
    }

    public static function kendala(string $jenis, string $narasi, ?int $slotId, ?string $uuid, array $in = []): array
    {
        if (! in_array($jenis, ['HP_MATI', 'SINYAL', 'MENANGANI_KEJADIAN', 'SAKIT', 'LAINNYA'], true)) {
            throw new BusinessException('JENIS_KENDALA', 'Jenis kendala tidak dikenal.', 422);
        }
        $narasi = trim($narasi);
        if (mb_strlen($narasi) < 5) {
            throw new BusinessException('NARASI_WAJIB', 'Narasi kendala wajib diisi.', 422);
        }
        $db = db_connect();
        if ($uuid && ($k = $db->table('kendala')->where('klien_uuid', $uuid)->get()->getRowArray())) {
            return ['id' => (int) $k['id'], 'dibuat_at' => $k['dibuat_at']];
        }
        $j = PresenceService::jadwalBertugas(Ctx::uid());
        if ($slotId && ! $db->table('slot_laporan')->where(['id' => $slotId, 'pengguna_id' => Ctx::uid()])->countAllResults()) {
            throw new BusinessException('SLOT_TIDAK_VALID', 'Slot tidak valid.', 422);
        }
        $tt  = TertundaService::waktu($in); // FR-49: kendala bisa ditulis tanpa sinyal
        $now = $tt['waktu'];
        $db->table('kendala')->insert(['proyek_id' => Ctx::$proyekId, 'pengguna_id' => Ctx::uid(), 'jadwal_id' => $j['id'] ?? null, 'slot_laporan_id' => $slotId, 'jenis' => $jenis, 'narasi' => $narasi, 'dibuat_at' => $now,
            'tertunda' => $tt['tertunda'] ? 1 : 0, 'diterima_server_at' => $tt['tertunda'] ? $tt['diterima'] : null, 'klien_uuid' => $uuid]);
        $id = (int) $db->insertID();
        $tunda = $tt['tertunda'] ? ' (ditulis ' . NotifikasiService::jam($now) . ' tanpa sinyal, tertunda ' . TertundaService::teksSelisih($tt['selisih_detik']) . ')' : '';
        NotifikasiService::kirim((int) Ctx::$proyekId, NotifikasiService::adminIds((int) Ctx::$proyekId), 'KENDALA', 'Kendala dari ' . Ctx::$user['nama_lengkap'], ['HP_MATI' => 'HP mati', 'SINYAL' => 'Sinyal', 'MENANGANI_KEJADIAN' => 'Menangani kejadian', 'SAKIT' => 'Sakit', 'LAINNYA' => 'Lainnya'][$jenis] . ': ' . mb_substr($narasi, 0, 140) . $tunda, ['url' => '/admin#riwayat']);

        return ['id' => $id, 'dibuat_at' => $now];
    }

    public static function saya(int $uid): array
    {
        $db = db_connect();
        $rows = $db->query(
            "SELECT l.id, l.jenis, l.kondisi, l.status_waktu, l.dikirim_at, p.kode AS pos,
                    (SELECT COUNT(*) FROM catatan_tambahan c WHERE c.laporan_id=l.id) AS catatan
             FROM laporan l JOIN pos p ON p.id=l.pos_id WHERE l.pengguna_id=? AND l.dibatalkan_at IS NULL ORDER BY l.id DESC LIMIT 20",
            [$uid]
        )->getResultArray();

        return $rows;
    }
}
