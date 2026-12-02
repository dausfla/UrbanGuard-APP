<?php

namespace App\Services;

class GeoService
{
    public static function jarakM(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $r  = 6371000;
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $a  = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return (int) round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    /**
     * @return array{jarak:?int, di_luar:bool} FR-09: tidak pernah menolak.
     * Keputusan PO 30 Nov 2026: absen & cek kehadiran TIDAK wajib sesuai koordinat. Jarak tetap dihitung
     * (untuk Detail di panel Superadmin), tetapi `di_luar` hanya true bila Pengaturan `lokasi.wajib_area` = true.
     */
    public static function evaluasi(?float $lat, ?float $lng, int $proyekId): array
    {
        $p = db_connect()->table('proyek')->select('pusat_lat,pusat_lng,radius_m')->where('id', $proyekId)->get()->getRowArray();
        $wajib = (bool) SettingService::get('lokasi.wajib_area', false, $proyekId);
        if ($lat === null || $lng === null || ! $p || $p['pusat_lat'] === null) {
            return ['jarak' => null, 'di_luar' => $wajib]; // tak bisa diverifikasi -> ditinjau hanya bila area diwajibkan
        }
        $j = self::jarakM($lat, $lng, (float) $p['pusat_lat'], (float) $p['pusat_lng']);

        return ['jarak' => $j, 'di_luar' => $wajib && $j > (int) $p['radius_m']];
    }
}
