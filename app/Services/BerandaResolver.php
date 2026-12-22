<?php

namespace App\Services;

/**
 * Menentukan tombol besar Beranda Satpam. Murni dibaca dari DB; tidak ada status di klien.
 *
 * Alur sederhana satu shift:
 *   1. ABSEN MASUK → 2. (terima serah terima dari shift sebelumnya, tidak mengunci)
 *   → 3. MULAI PATROLI tiap jam patroli → 4. KIRIM LAPORAN AKHIR → 5. ABSEN PULANG.
 * Cek kehadiran acak selalu menimpa semuanya.
 */
class BerandaResolver
{
    private static function a(string $kode, string $label, array $data = [], bool $aktif = true, ?string $alasan = null): array
    {
        return ['kode' => $kode, 'label' => $label, 'aktif' => $aktif, 'alasan' => $alasan, 'data' => $data];
    }

    /**
     * Semua tugas shift (urut waktu) beserta tombolnya — SELALU tampil:
     * AKTIF (bisa ditekan), NANTI/TERKUNCI (tampil tapi tidak bisa ditekan + alasan/jam buka), SELESAI, TERLEWAT.
     */
    private static function tugas(int $pid, ?array $jd, ?array $j, bool $terbuka, ?array $patroli, array $st, ?array $slots, array $sudahPatroli, string $now, int $buka): array
    {
        if (! $jd || $jd['kode_shift'] === 'OFF') {
            return [];
        }
        $db = db_connect();
        $hm = static fn (?string $dt) => $dt ? substr($dt, 11, 5) : null;
        $slots ??= $db->query('SELECT id,proyek_id,pengguna_id,pos_id,jenis,patroli,jam_lapor,batas_kirim_at,status,dikirim_at FROM slot_laporan WHERE jadwal_id=? ORDER BY jam_lapor', [$jd['id']])->getResultArray();
        $t = [];
        $item = static fn (string $kode, string $label, string $status, ?string $bukaAt, array $data = [], ?string $alasan = null, ?string $selesai = null) => [
            'kode' => $kode, 'label' => $label, 'status' => $status, 'buka_at' => $bukaAt, 'jam' => $bukaAt ? substr($bukaAt, 11, 5) : null,
            'data' => $data, 'alasan' => $alasan, 'selesai_at' => $selesai, 'aktif' => $status === 'AKTIF',
        ];

        // 1. Absen masuk
        $bukaMasuk = ClockService::plus($jd['mulai_at'], "-{$buka} minutes");
        $masuk = $j ? $db->query("SELECT waktu_server FROM absensi WHERE jadwal_id=? AND jenis='MASUK' AND dibatalkan_at IS NULL", [$j['id']])->getRow()->waktu_server ?? null : null;
        $t[] = $item('ABSEN_MASUK', 'Absen masuk', $j ? 'SELESAI' : ($terbuka ? 'AKTIF' : 'NANTI'), $bukaMasuk, ['jadwal_id' => (int) $jd['id']], $j || $terbuka ? null : 'Terbuka pukul ' . $hm($bukaMasuk), $masuk);

        // 2. Terima serah terima (hanya bila ada dari petugas sebelumnya)
        if ($j) {
            if ($st['sebagai_baru']) {
                $t[] = $item('TERIMA_SERAH_TERIMA', 'Terima serah terima', 'AKTIF', null, ['serah_terima_id' => $st['sebagai_baru']['id']]);
            } elseif ($ok = $db->query("SELECT dikonfirmasi_at FROM serah_terima WHERE jadwal_baru_id=? AND status IN ('DITERIMA','DITERIMA_DENGAN_CATATAN') AND dibatalkan_at IS NULL LIMIT 1", [$j['id']])->getRowArray()) {
                $t[] = $item('TERIMA_SERAH_TERIMA', 'Terima serah terima', 'SELESAI', null, [], null, $ok['dikonfirmasi_at']);
            }
        }

        // 3. Patroli per jam lapor
        $akhir = null;
        foreach ($slots as $s) {
            if ($s['jenis'] === 'AKHIR') {
                $akhir = $s;
                continue;
            }
            if (! (int) $s['patroli']) {
                continue;
            }
            $label = 'Patroli ' . $hm($s['jam_lapor']);
            $data = ['slot_id' => (int) $s['id'], 'jenis_slot' => $s['jenis'], 'jam' => $hm($s['jam_lapor'])];
            if (in_array($s['status'], ['TEPAT_WAKTU', 'TERLAMBAT'], true)) {
                $t[] = $item('MULAI_PATROLI', $label, 'SELESAI', $s['jam_lapor'], $data, $s['status'] === 'TERLAMBAT' ? 'Terkirim terlambat' : null, $s['dikirim_at']);
            } elseif ($patroli && (int) $patroli['slot_laporan_id'] === (int) $s['id']) {
                $t[] = $item('LANJUT_PATROLI', $label, 'AKTIF', $s['jam_lapor'], ['patroli_id' => (int) $patroli['id'], 'batas_selesai_at' => $patroli['batas_selesai_at']]);
            } elseif (! $j) {
                $t[] = $item('MULAI_PATROLI', $label, 'NANTI', $s['jam_lapor'], $data, 'Terbuka pukul ' . $hm($s['jam_lapor']) . ' (setelah absen masuk)');
            } elseif ($s['jam_lapor'] > $now) {
                $t[] = $item('MULAI_PATROLI', $label, 'NANTI', $s['jam_lapor'], $data, 'Terbuka pukul ' . $hm($s['jam_lapor']));
            } elseif (! isset($sudahPatroli[(int) $s['id']]) && SlotGenerator::bisaDikerjakan($s, $now)) {
                $g = $patroli ? null : GiliranService::cek($s, $now);
                $t[] = $patroli ? $item('MULAI_PATROLI', $label, 'TERKUNCI', $s['jam_lapor'], $data, 'Selesaikan patroli yang sedang berjalan dulu.')
                    : ($g ? $item('MULAI_PATROLI', $label, 'TUNGGU', $s['jam_lapor'], $data + ['giliran' => $g['kode'], 'buka_otomatis_at' => $g['buka_at']], $g['pesan'])
                        : $item('MULAI_PATROLI', $label, 'AKTIF', $s['jam_lapor'], $data));
            } else {
                $t[] = $item('MULAI_PATROLI', $label, 'TERLEWAT', $s['jam_lapor'], $data, 'Tidak dikerjakan');
            }
        }

        // 4. Laporan akhir
        if ($akhir) {
            $bukaAkhir = ClockService::plus($jd['selesai_at'], '-' . SettingService::int('laporan.akhir_buka_menit_sebelum', 60, $pid) . ' minutes');
            $data = ['pos1' => true, 'inventaris' => InventarisService::daftar((int) $jd['pos_id'])]; // isian paket & foto rak di semua pos (keranjang paket di Pos 1 & 2)
            if ($st['sebagai_lama']) {
                $t[] = $item('KIRIM_LAPORAN_AKHIR', 'Laporan akhir', 'SELESAI', $bukaAkhir, $data, null, $st['sebagai_lama']['dikirim_at'] ?? null);
            } elseif (! $j) {
                $t[] = $item('KIRIM_LAPORAN_AKHIR', 'Laporan akhir', 'NANTI', $bukaAkhir, $data, 'Terbuka pukul ' . $hm($bukaAkhir));
            } elseif (SerahTerimaService::akhirTerbuka($j + ['proyek_id' => $pid], $akhir, $now)) {
                $t[] = $patroli ? $item('KIRIM_LAPORAN_AKHIR', 'Laporan akhir', 'TERKUNCI', $bukaAkhir, $data, 'Selesaikan patroli dulu.') : $item('KIRIM_LAPORAN_AKHIR', 'Laporan akhir', 'AKTIF', $bukaAkhir, $data);
            } elseif ($now > $bukaAkhir && ! SlotGenerator::bisaDikerjakan($akhir, $now)) {
                $t[] = $item('KIRIM_LAPORAN_AKHIR', 'Laporan akhir', 'TERLEWAT', $bukaAkhir, $data, 'Tidak dikirim');
            } else {
                $t[] = $item('KIRIM_LAPORAN_AKHIR', 'Laporan akhir', 'NANTI', $bukaAkhir, $data, 'Terbuka pukul ' . $hm($bukaAkhir) . ' (atau saat pengganti datang)');
            }
        }

        // 5. Absen pulang
        if (! $j) {
            $t[] = $item('ABSEN_PULANG', 'Absen pulang', 'NANTI', $jd['selesai_at'], ['jadwal_id' => (int) $jd['id']], 'Terbuka pukul ' . $hm($jd['selesai_at']));
        } else {
            [$boleh, $alasan] = SerahTerimaService::bolehPulang($j);
            $data = ['jadwal_id' => (int) $j['id'], 'tanpa_laporan_akhir' => ! $st['sebagai_lama'] && $akhir !== null];
            $t[] = $patroli ? $item('ABSEN_PULANG', 'Absen pulang', 'TERKUNCI', $j['selesai_at'], $data, 'Selesaikan patroli dulu.')
                : $item('ABSEN_PULANG', 'Absen pulang', $boleh ? 'AKTIF' : 'NANTI', $j['selesai_at'], $data, $boleh ? null : $alasan);
        }

        return $t;
    }

    public static function resolve(array $user, int $pid): array
    {
        $db  = db_connect();
        $uid = (int) $user['id'];
        $now = ClockService::fmt();
        $buka = SettingService::int('absen.buka_menit_sebelum', 60, $pid);

        $j = PresenceService::jadwalBertugas($uid);
        $terbuka = null;
        $berikut = null;
        if (! $j) {
            $terbuka = $db->query("SELECT j.* FROM jadwal j WHERE j.pengguna_id=? AND j.status='TERJADWAL' AND j.kode_shift<>'OFF' AND ? >= j.mulai_at - INTERVAL ? MINUTE AND ? < j.selesai_at ORDER BY j.mulai_at LIMIT 1", [$uid, $now, $buka, $now])->getRowArray() ?: null;
            if (! $terbuka) {
                $berikut = $db->query("SELECT j.* FROM jadwal j WHERE j.pengguna_id=? AND j.status='TERJADWAL' AND j.kode_shift<>'OFF' AND j.mulai_at > ? ORDER BY j.mulai_at LIMIT 1", [$uid, $now])->getRowArray() ?: null;
            }
        }
        $jd  = $j ?? $terbuka ?? $berikut;
        $pos = $jd && $jd['pos_id'] ? $db->table('pos')->where('id', $jd['pos_id'])->get()->getRowArray() : null;
        $sp  = $j ? $db->table('status_petugas')->where('jadwal_id', $j['id'])->get()->getRowArray() : null;

        $aksi = [];
        // Cek kehadiran (menimpa semua)
        $cek = CekKehadiranService::targetAktif($uid);
        if ($cek) {
            $aksi[] = self::a('CEK_KEHADIRAN', 'CEK KEHADIRAN – AMBIL SWAFOTO', ['target_id' => (int) $cek['id'], 'batas_at' => $cek['batas_at'], 'sisa_detik' => ClockService::diffSeconds($cek['batas_at'], $now)]);
        }
        // 1. Absen masuk
        if ($terbuka) {
            $aksi[] = self::a('ABSEN_MASUK', 'ABSEN MASUK', ['jadwal_id' => (int) $terbuka['id']]);
        }

        $patroli   = null;
        $st        = ['sebagai_baru' => null, 'sebagai_lama' => null];
        $slotBerikut = null;
        $slotsSaya = [];
        $langkah   = [];
        if ($j && $sp) {
            $patroli  = $db->table('patroli')->where(['pengguna_id' => $uid, 'status' => 'BERJALAN'])->get()->getRowArray() ?: null;
            $st       = SerahTerimaService::untuk($uid);
            $slotsSaya = $db->query('SELECT id,proyek_id,pengguna_id,pos_id,jenis,patroli,jam_lapor,batas_kirim_at,status,dikirim_at FROM slot_laporan WHERE jadwal_id=? ORDER BY jam_lapor', [$j['id']])->getResultArray();
            foreach ($slotsSaya as $s) {
                if ($s['status'] === 'MENUNGGU') {
                    $slotBerikut = $s + ['sisa_detik' => ClockService::diffSeconds($s['jam_lapor'], $now)];
                    break;
                }
            }
            $sudahPatroli = [];
            foreach ($db->query("SELECT slot_laporan_id FROM patroli WHERE jadwal_id=? AND status<>'DIBATALKAN'", [$j['id']])->getResultArray() as $r) {
                $sudahPatroli[(int) $r['slot_laporan_id']] = true;
            }

            // 2. Patroli yang sedang berjalan
            if ($patroli) {
                $aksi[] = self::a('LANJUT_PATROLI', 'LANJUTKAN PATROLI', ['patroli_id' => (int) $patroli['id'], 'batas_selesai_at' => $patroli['batas_selesai_at']]);
            }
            // 3. Terima serah terima dari petugas sebelumnya (tidak mengunci apa pun)
            if ($st['sebagai_baru']) {
                $aksi[] = self::a('TERIMA_SERAH_TERIMA', 'CEK & TERIMA SERAH TERIMA', ['serah_terima_id' => $st['sebagai_baru']['id']]);
            }
            // 4. Mulai patroli (slot yang sudah waktunya)
            $akhir = null;
            if (! $patroli) {
                foreach ($slotsSaya as $s) {
                    if ((int) $s['patroli'] && ! isset($sudahPatroli[(int) $s['id']]) && $s['jam_lapor'] <= $now && SlotGenerator::bisaDikerjakan($s, $now)) {
                        $g = GiliranService::cek($s, $now);
                        $aksi[] = self::a('MULAI_PATROLI', 'MULAI PATROLI', ['slot_id' => (int) $s['id'], 'jenis_slot' => $s['jenis'], 'jam' => substr($s['jam_lapor'], 11, 5)], $g === null, $g['pesan'] ?? null);
                        break;
                    }
                }
            }
            foreach ($slotsSaya as $s) {
                if ($s['jenis'] === 'AKHIR') {
                    $akhir = $s;
                }
            }
            // 5. Kirim laporan akhir
            if (! $st['sebagai_lama'] && empty($j['pulang_override_at']) && $akhir && ! $patroli) {
                if (SerahTerimaService::akhirTerbuka($j + ['proyek_id' => $pid], $akhir, $now)) {
                    $aksi[] = self::a('KIRIM_LAPORAN_AKHIR', 'KIRIM LAPORAN AKHIR', ['pos1' => true /* isian paket di semua pos */, 'inventaris' => InventarisService::daftar((int) $j['pos_id'])]);
                }
            }
            // 6. Absen pulang: setelah Laporan Akhir, atau otomatis sejak jam shift selesai (sesuai jadwal)
            if ($st['sebagai_lama'] || ! empty($j['pulang_override_at']) || $now >= $j['selesai_at']) {
                [$boleh, $alasan] = SerahTerimaService::bolehPulang($j);
                $aksi[] = self::a('ABSEN_PULANG', 'ABSEN PULANG', ['jadwal_id' => (int) $j['id'], 'tanpa_laporan_akhir' => ! $st['sebagai_lama'] && $akhir !== null], $boleh && ! $patroli, $patroli ? 'Selesaikan patroli dulu.' : ($boleh ? null : $alasan));
            }

            // Daftar langkah shift (checklist sederhana untuk satpam)
            $langkah[] = ['label' => 'Absen masuk', 'jam' => null, 'status' => 'SELESAI'];
            foreach ($slotsSaya as $s) {
                $kirim = in_array($s['status'], ['TEPAT_WAKTU', 'TERLAMBAT'], true);
                $jam = substr($s['jam_lapor'], 11, 5);
                if ($s['jenis'] === 'AKHIR') {
                    $langkah[] = ['label' => 'Laporan akhir', 'jam' => $jam, 'status' => $kirim || $st['sebagai_lama'] ? 'SELESAI' : 'NANTI'];
                    continue;
                }
                $jalan = $patroli && (int) $patroli['slot_laporan_id'] === (int) $s['id'];
                $langkah[] = ['label' => 'Patroli ' . $jam, 'jam' => $jam,
                    'status' => $kirim ? 'SELESAI' : ($jalan || ($s['jam_lapor'] <= $now && SlotGenerator::bisaDikerjakan($s, $now)) ? 'SEKARANG' : ($s['jam_lapor'] > $now ? 'NANTI' : 'TERLEWAT'))];
            }
            $langkah[] = ['label' => 'Absen pulang', 'jam' => substr($j['selesai_at'], 11, 5), 'status' => 'NANTI'];
            // tandai langkah laporan akhir "SEKARANG" bila tombolnya tampil
            foreach ($aksi as $a) {
                if ($a['kode'] === 'KIRIM_LAPORAN_AKHIR' || $a['kode'] === 'ABSEN_PULANG') {
                    foreach ($langkah as &$l) {
                        if (($a['kode'] === 'KIRIM_LAPORAN_AKHIR' && $l['label'] === 'Laporan akhir') || ($a['kode'] === 'ABSEN_PULANG' && $l['label'] === 'Absen pulang')) {
                            $l['status'] = 'SEKARANG';
                        }
                    }
                    unset($l);
                }
            }
        }

        $rekan = [];
        foreach (PresenceService::bertugas($pid) as $b) {
            if ((int) $b['pengguna_id'] !== $uid) {
                $rekan[] = ['id' => (int) $b['pengguna_id'], 'nama' => $b['nama'], 'foto' => $b['foto'] ?? null, 'pos' => $b['pos_kode'], 'status' => $b['status']];
            }
        }

        $info = null;
        if (! $jd) {
            $info = 'Belum ada jadwal. Hubungi Superadmin.';
        } elseif ($berikut) {
            $info = 'Shift berikutnya ' . $berikut['kode_shift'] . ' mulai ' . $berikut['mulai_at'] . '. Tombol Absen Masuk muncul ' . $buka . ' menit sebelumnya.';
        } elseif ($j && ! $aksi) {
            $info = $slotBerikut ? 'Tombol berikutnya muncul pukul ' . substr($slotBerikut['jam_lapor'], 11, 5) . '.' : 'Tidak ada tugas lain. Tetap waspada.';
        }

        return [
            'waktu_server' => $now,
            'pengguna'     => ['id' => $uid, 'nama' => $user['nama_lengkap'], 'foto' => $user['foto_profil'] ?? null],
            'jadwal'       => $jd ? ['id' => (int) $jd['id'], 'kode' => $jd['kode_shift'], 'status' => $jd['status'], 'mulai_at' => $jd['mulai_at'], 'selesai_at' => $jd['selesai_at'], 'pos' => $pos ? ['kode' => $pos['kode'], 'nama' => $pos['nama']] : null] : null,
            'status_diri'  => $sp['status'] ?? null,
            'rekan'        => $rekan,
            'slot_berikutnya' => $slotBerikut,
            'slot_hari_ini' => $slotsSaya,
            'langkah'      => $langkah,
            'tugas'        => self::tugas($pid, $jd, $j, (bool) $terbuka, $patroli, $st, $j ? $slotsSaya : null, $sudahPatroli ?? [], $now, $buka),
            'aksi_utama'   => array_slice($aksi, 0, 2),
            'semua_aksi'   => $aksi,
            'cek_kehadiran' => $cek ? ['target_id' => (int) $cek['id'], 'batas_at' => $cek['batas_at'], 'sisa_detik' => ClockService::diffSeconds($cek['batas_at'], $now)] : null,
            'notif_hp'     => PushService::statusHp($uid, isset(\App\Support\Ctx::$sesi['perangkat_id']) ? (int) \App\Support\Ctx::$sesi['perangkat_id'] : null, $pid),
            'patroli_aktif' => $patroli ? (int) $patroli['id'] : null,
            'nilai'        => (static function () use ($pid, $uid, $now) {
                $n = PenilaianService::nilai($pid, $uid, PenilaianService::periodeDari($now));

                return ['total' => $n['total'], 'kategori' => $n['kategori'], 'kategori_nama' => $n['kategori_nama'], 'label' => $n['label'], 'jumlah_temuan' => $n['jumlah_temuan'], 'bisa_klarifikasi' => $n['bisa_klarifikasi']];
            })(),
            'info'         => $info,
        ];
    }
}
