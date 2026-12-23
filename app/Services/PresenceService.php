<?php

namespace App\Services;

/** Akses status posisi petugas + pengunci transaksi (BR-06). */
class PresenceService
{
    /**
     * Petugas yang sedang bertugas di proyek. $kunci=true -> SELECT ... FOR UPDATE terurut jadwal_id
     * (urutan tetap mencegah deadlock saat dua transisi serentak).
     */
    public static function bertugas(int $proyekId, bool $kunci = false): array
    {
        $sql = "SELECT sp.*, j.kode_shift, j.mulai_at, j.selesai_at, u.nama_lengkap AS nama, u.foto_profil AS foto, p.kode AS pos_kode, p.nama AS pos_nama, p.urutan_patroli
                FROM status_petugas sp
                JOIN jadwal j ON j.id = sp.jadwal_id AND j.status = 'BERTUGAS'
                JOIN pengguna u ON u.id = sp.pengguna_id
                JOIN pos p ON p.id = sp.pos_id
                WHERE sp.proyek_id = ? ORDER BY sp.jadwal_id" . ($kunci ? ' FOR UPDATE' : '');

        return db_connect()->query($sql, [$proyekId])->getResultArray();
    }

    public static function jadwalBertugas(int $userId): ?array
    {
        return db_connect()->table('jadwal')->where(['pengguna_id' => $userId, 'status' => 'BERTUGAS'])->orderBy('mulai_at', 'DESC')->get(1)->getRowArray();
    }

    /** Petugas pengganti: jadwal di pos sama yang mulai tepat saat jadwal ini selesai. */
    public static function pengganti(array $jadwal): ?array
    {
        return db_connect()->query(
            "SELECT * FROM jadwal WHERE pos_id=? AND mulai_at=? AND kode_shift<>'OFF' AND status<>'DIBATALKAN' AND id<>? LIMIT 1",
            [$jadwal['pos_id'], $jadwal['selesai_at'], $jadwal['id']]
        )->getRowArray() ?: null;
    }

    public static function pendahulu(array $jadwal): ?array
    {
        return db_connect()->query(
            "SELECT * FROM jadwal WHERE pos_id=? AND selesai_at=? AND kode_shift<>'OFF' AND status<>'DIBATALKAN' AND id<>? LIMIT 1",
            [$jadwal['pos_id'], $jadwal['mulai_at'], $jadwal['id']]
        )->getRowArray() ?: null;
    }

    public static function setStatus(int $jadwalId, string $status): void
    {
        db_connect()->query('UPDATE status_petugas SET status=?, versi=versi+1 WHERE jadwal_id=?', [$status, $jadwalId]);
    }
}
