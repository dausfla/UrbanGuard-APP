<?php

namespace App\Services;

use App\Exceptions\BusinessException;

/**
 * FR-49 mode sinyal lemah. Isian & foto yang dibuat tanpa sinyal disimpan di HP (antrean IndexedDB)
 * lalu dikirim otomatis saat sinyal kembali dengan `tertunda=1` + `klien_at` (jam HP yang sudah
 * disinkronkan ke jam server). Server memakai waktu itu sebagai waktu kejadian HANYA bila masuk akal:
 *   - tidak di masa depan (dipotong ke "sekarang"),
 *   - tidak lebih awal dari `$palingAwal` (mis. mulai patroli),
 *   - paling lama `offline.maks_tertunda_menit` (240) sebelum diterima; lebih dari itu ditolak.
 * Data tetap ditandai "tertunda" + selisih waktunya, agar Superadmin dapat menilai.
 */
class TertundaService
{
    /** @return array{waktu:string, tertunda:bool, diterima:string, selisih_detik:int} */
    public static function waktu(array $in, ?string $palingAwal = null): array
    {
        $now = ClockService::fmt();
        $ya  = ! empty($in['tertunda']) && ! empty($in['klien_at']);
        if (! $ya) {
            return ['waktu' => $now, 'tertunda' => false, 'diterima' => $now, 'selisih_detik' => 0];
        }
        $s = str_replace('T', ' ', trim((string) $in['klien_at']));
        if (! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $s)) {
            throw new BusinessException('WAKTU_TERTUNDA', 'Waktu dari HP tidak valid.', 422);
        }
        $s = strlen($s) === 16 ? $s . ':00' : $s;
        $maks = SettingService::int('offline.maks_tertunda_menit', 240);
        if ($s > $now) {
            $s = $now;
        }
        if ($s < ClockService::plus($now, "-{$maks} minutes")) {
            throw new BusinessException('TERTUNDA_KEDALUWARSA', "Data ini tersimpan di HP lebih dari {$maks} menit sehingga tidak dapat diterima otomatis. Laporkan lewat Lapor Kendala atau hubungi Superadmin.", 409);
        }
        if ($palingAwal && $s < $palingAwal) {
            $s = $palingAwal;
        }

        return ['waktu' => $s, 'tertunda' => true, 'diterima' => $now, 'selisih_detik' => ClockService::diffSeconds($now, $s)];
    }

    public static function teksSelisih(int $detik): string
    {
        $m = intdiv(max(0, $detik) + 30, 60);

        return $m < 1 ? '< 1 menit' : ($m < 60 ? "{$m} menit" : intdiv($m, 60) . ' jam ' . ($m % 60) . ' menit');
    }
}
