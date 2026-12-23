<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use App\Support\Tx;
use CodeIgniter\HTTP\Files\UploadedFile;

/** FR-26..28. Disederhanakan: laporan akhir tidak menunggu pengganti; pulang tidak menunggu DITERIMA. */
class SerahTerimaService
{
    /**
     * Absen pulang OTOMATIS terbuka sesuai jadwal (keputusan PO 29 Nov 2026), tanpa Superadmin:
     *  - sejak jam shift selesai: selalu boleh (Laporan Akhir yang tidak dikirim tercatat T-06 oleh mesin temuan);
     *  - sebelum jam selesai: hanya bila Laporan Akhir terkirim DAN pengganti sudah datang.
     * Override Superadmin (data lama) tetap dihormati.
     */
    public static function bolehPulang(array $j): array
    {
        if (! empty($j['pulang_override_at']) || ClockService::fmt() >= $j['selesai_at']) {
            return [true, ''];
        }
        if (! db_connect()->table('serah_terima')->where('jadwal_lama_id', $j['id'])->countAllResults()) {
            return [false, 'Kirim LAPORAN AKHIR dulu. Absen pulang terbuka otomatis pukul ' . substr($j['selesai_at'], 11, 5) . '.'];
        }
        // Pos tidak boleh ditinggal sebelum jam shift selesai, kecuali pengganti sudah datang.
        if (ClockService::fmt() < $j['selesai_at']) {
            $peng = PresenceService::pengganti($j);
            if (! $peng || $peng['status'] !== 'BERTUGAS') {
                return [false, 'Absen pulang dibuka pukul ' . substr($j['selesai_at'], 11, 5) . ' (atau lebih awal bila pengganti sudah datang).'];
            }
        }

        return [true, ''];
    }

    /** Laporan akhir dibuka X menit sebelum shift selesai, atau lebih awal bila pengganti sudah absen masuk. */
    public static function akhirTerbuka(array $j, array $slotAkhir, ?string $now = null): bool
    {
        $now ??= ClockService::fmt();
        if (! SlotGenerator::bisaDikerjakan($slotAkhir, $now)) {
            return false;
        }
        $peng = PresenceService::pengganti($j);
        if ($peng && $peng['status'] === 'BERTUGAS') {
            return true;
        }
        $menit = SettingService::int('laporan.akhir_buka_menit_sebelum', 60, (int) $j['proyek_id']);

        return $now >= ClockService::plus($slotAkhir['jam_lapor'], "-{$menit} minutes");
    }

    public static function kirim(?UploadedFile $fotoRak, array $in): array
    {
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;
        $db0 = db_connect();
        if (! empty($in['klien_uuid']) && ($e = $db0->table('serah_terima')->where('klien_uuid', $in['klien_uuid'])->get()->getRowArray())) {
            return self::ringkas($e);
        }
        $j = PresenceService::jadwalBertugas($uid) ?? throw new BusinessException('TIDAK_BERTUGAS', 'Anda tidak sedang bertugas.', 409);
        $slot0 = $db0->table('slot_laporan')->where(['jadwal_id' => $j['id'], 'jenis' => 'AKHIR'])->get()->getRowArray();
        if ($slot0 && ! $db0->table('serah_terima')->where('jadwal_lama_id', $j['id'])->countAllResults() && ! self::akhirTerbuka($j, $slot0)) {
            throw new BusinessException('BELUM_WAKTUNYA', 'Laporan akhir belum dibuka. Dibuka ' . SettingService::int('laporan.akhir_buka_menit_sebelum', 60, $pid) . ' menit sebelum shift selesai.', 409);
        }
        $pos = $db0->table('pos')->where('id', $j['pos_id'])->get()->getRowArray();
        $pos1 = true; // isian paket & foto rak wajib di semua pos (keranjang paket di Pos 1 & Pos 2, 6 Des 2026)
        $angka = static fn ($k) => isset($in[$k]) && $in[$k] !== '' ? max(0, (int) $in[$k]) : null;
        $paket = ['paket_masuk' => $angka('paket_masuk'), 'paket_diambil' => $angka('paket_diambil'), 'paket_sisa' => $angka('paket_sisa'), 'pintu_kamar_dibukakan' => $angka('pintu_kamar_dibukakan')];
        if ($pos1) {
            foreach ($paket as $k => $v) {
                if ($v === null) {
                    throw new BusinessException('ANGKA_WAJIB', 'Isi angka paket masuk, diambil, sisa, dan pintu kamar dibukakan (isi 0 bila tidak ada).', 422, ['kolom' => $k]);
                }
            }
            if (! $fotoRak) {
                throw new BusinessException('FOTO_RAK_WAJIB', 'Foto rak paket wajib diambil.', 422);
            }
        }
        $inv = InventarisService::periksa((int) $j['pos_id'], $in['inventaris'] ?? null); // cek inventaris pos (wajib bila pos punya daftar barang)
        $rakId = $pos1 ? FotoService::simpan($fotoRak, 'SERAH_TERIMA', ['lat' => $in['lat'] ?? null, 'lng' => $in['lng'] ?? null, 'watermark' => $in['watermark'] ?? null, 'klien_diambil_at' => $in['klien_diambil_at'] ?? null, 'klien_uuid' => ! empty($in['klien_uuid']) ? $in['klien_uuid'] . '-rak' : null]) : null;

        return Tx::run(function ($db) use ($uid, $pid, $in, $paket, $rakId, $j, $inv, $pos) {
            PresenceService::bertugas($pid, true);
            $jj = $db->query('SELECT * FROM jadwal WHERE id=? FOR UPDATE', [$j['id']])->getRowArray();
            $sp = $db->table('status_petugas')->where('jadwal_id', $jj['id'])->get()->getRowArray();
            if ($jj['status'] !== 'BERTUGAS' || $sp['status'] !== 'STANDBY') {
                throw new BusinessException('TIDAK_STANDBY', 'Selesaikan patroli Anda dulu.', 409);
            }
            if ($db->table('serah_terima')->where('jadwal_lama_id', $jj['id'])->countAllResults()) {
                throw new BusinessException('SUDAH_DIKIRIM', 'Laporan akhir sudah dikirim.', 409);
            }
            $slot = $db->query("SELECT * FROM slot_laporan WHERE jadwal_id=? AND jenis='AKHIR' FOR UPDATE", [$jj['id']])->getRowArray();
            if (! $slot) {
                throw new BusinessException('SLOT_AKHIR_TIDAK_ADA', 'Laporan akhir tidak tersedia untuk shift ini.', 409);
            }
            $now = ClockService::fmt();
            if (! self::akhirTerbuka($jj, $slot, $now)) {
                throw new BusinessException('BELUM_WAKTUNYA', 'Laporan akhir belum dibuka. Dibuka ' . SettingService::int('laporan.akhir_buka_menit_sebelum', 60, $pid) . ' menit sebelum shift selesai.', 409);
            }
            $baru  = PresenceService::pengganti($jj); // boleh belum datang / tidak ada
            $mulaiBaru = $baru && $baru['mulai_at'] > $now ? $baru['mulai_at'] : $now;
            $telat = ClockService::diffSeconds($now, $slot['batas_kirim_at']);
            $isi   = ['perlengkapan' => $inv ?: null, 'kejadian' => trim((string) ($in['kejadian'] ?? '')), 'pesan' => trim((string) ($in['pesan'] ?? ''))];
            $db->table('laporan')->insert([
                'proyek_id' => $pid, 'slot_laporan_id' => $slot['id'], 'jenis' => 'AKHIR', 'pengguna_id' => $uid, 'jadwal_id' => $jj['id'], 'pos_id' => $jj['pos_id'],
                'isi_json' => json_encode($isi), 'status_waktu' => $telat > 0 ? 'TERLAMBAT' : 'TEPAT_WAKTU', 'menit_terlambat' => max(0, (int) floor($telat / 60)), 'dikirim_at' => $now,
                'klien_uuid' => $in['klien_uuid'] ?? null,
            ]);
            $lid = (int) $db->insertID();
            $db->table('slot_laporan')->where('id', $slot['id'])->update(['status' => $telat > 0 ? 'TERLAMBAT' : 'TEPAT_WAKTU', 'dikirim_at' => $now]);
            if ($telat > 0) { // T-05 laporan akhir terlambat
                PenilaianService::catat($pid, $uid, 'T-05', $now, ['rujukan_tipe' => 'slot_laporan', 'rujukan_id' => (int) $slot['id'], 'jadwal_id' => (int) $jj['id'], 'narasi' => 'Laporan AKHIR terlambat ' . (int) floor($telat / 60) . ' menit.', 'dedupe' => 'T-05:slot:' . $slot['id']]);
            }
            $db->table('serah_terima')->insert($paket + [
                'proyek_id' => $pid, 'pos_id' => $jj['pos_id'], 'jadwal_lama_id' => $jj['id'], 'jadwal_baru_id' => $baru['id'] ?? null, 'laporan_akhir_id' => $lid,
                'perlengkapan_json' => json_encode($isi['perlengkapan']), 'kejadian_teks' => $isi['kejadian'] ?: null, 'pesan_petugas_baru' => $isi['pesan'] ?: null,
                'jumlah_tamu' => isset($in['jumlah_tamu']) && $in['jumlah_tamu'] !== '' ? (int) $in['jumlah_tamu'] : null,
                'foto_rak_berkas_id' => $rakId, 'dikirim_at' => $now, 'status' => 'MENUNGGU',
                'batas_konfirmasi_at' => ClockService::plus($mulaiBaru, '+' . SettingService::int('serah_terima.pengingat_menit', 15) . ' minutes'),
                'klien_uuid' => $in['klien_uuid'] ?? null,
            ]);
            $id = (int) $db->insertID();
            if ($mas = InventarisService::masalah($inv)) {
                NotifikasiService::kirim($pid, NotifikasiService::adminIds($pid), 'INVENTARIS_BERMASALAH', 'Inventaris ' . $pos['nama'] . ': ' . count($mas) . ' tidak sesuai',
                    InventarisService::teks($mas) . '. Dilaporkan ' . Ctx::$user['nama_lengkap'] . '.', ['url' => '/admin#riwayat'], 'TINGGI');
            }
            if ($baru) {
                NotifikasiService::kirim($pid, (int) $baru['pengguna_id'], 'SERAH_TERIMA_MASUK', 'Serah terima dari ' . Ctx::$user['nama_lengkap'], 'Setelah absen masuk, baca catatannya lalu tekan DITERIMA.', ['url' => '/'], 'TINGGI', 'st:' . $id);
            }

            return self::ringkas($db->table('serah_terima')->where('id', $id)->get()->getRowArray());
        });
    }

    public static function konfirmasi(int $id, string $status, ?string $catatan): array
    {
        if (! in_array($status, ['DITERIMA', 'DITERIMA_DENGAN_CATATAN'], true)) {
            throw new BusinessException('STATUS', 'Status tidak valid.', 422);
        }
        $catatan = trim((string) $catatan);
        if ($status === 'DITERIMA_DENGAN_CATATAN' && mb_strlen($catatan) < 5) {
            throw new BusinessException('CATATAN_WAJIB', 'Tulis catatan Anda (minimal 5 karakter).', 422);
        }
        $uid = Ctx::uid();
        $pid = (int) Ctx::$proyekId;

        return Tx::run(function ($db) use ($id, $status, $catatan, $uid, $pid) {
            $st = $db->query('SELECT st.* FROM serah_terima st JOIN jadwal j ON j.id=st.jadwal_baru_id WHERE st.id=? AND j.pengguna_id=? FOR UPDATE', [$id, $uid])->getRowArray();
            if (! $st) {
                throw new BusinessException('ST_TIDAK_ADA', 'Serah terima tidak ditemukan.', 404);
            }
            if ($st['status'] !== 'MENUNGGU') {
                throw new BusinessException('SUDAH_DIKONFIRMASI', 'Serah terima sudah dikonfirmasi.', 409);
            }
            $now = ClockService::fmt();
            $db->table('serah_terima')->where('id', $id)->update(['status' => $status, 'dikonfirmasi_oleh' => $uid, 'dikonfirmasi_at' => $now, 'catatan_penerima' => $catatan ?: null]);
            $lama = $db->table('jadwal')->where('id', $st['jadwal_lama_id'])->get()->getRowArray();
            NotifikasiService::usangkan('st:' . $id);
            NotifikasiService::kirim($pid, (int) $lama['pengguna_id'], 'SERAH_TERIMA_DITERIMA', $status === 'DITERIMA' ? 'Serah terima diterima' : 'Serah terima diterima dengan catatan', Ctx::$user['nama_lengkap'] . ' sudah menerima serah terima Anda.', ['url' => '/']);
            if ($status === 'DITERIMA_DENGAN_CATATAN') { // mis. inventaris tidak cocok dengan laporan petugas lama
                $posNama = $db->table('pos')->select('nama')->where('id', $st['pos_id'])->get()->getRow()->nama ?? 'pos';
                NotifikasiService::kirim($pid, NotifikasiService::adminIds($pid), 'SERAH_TERIMA_CATATAN', 'Serah terima ' . $posNama . ' diterima dengan catatan',
                    Ctx::$user['nama_lengkap'] . ': ' . $catatan, ['url' => '/admin#riwayat'], 'TINGGI');
            }
            AuditService::log('SERAH_TERIMA_DIKONFIRMASI', 'serah_terima', $id, null, ['status' => $status], null, $pid);

            return self::ringkas($db->table('serah_terima')->where('id', $id)->get()->getRowArray());
        });
    }

    /** Serah terima yang relevan bagi saya: sebagai petugas lama (kirim) atau baru (periksa). */
    public static function untuk(int $uid): array
    {
        $db = db_connect();
        $baru = $db->query(
            "SELECT st.*, u.nama_lengkap AS nama_lama, p.kode AS pos_kode, l.dikirim_at AS laporan_at
             FROM serah_terima st JOIN jadwal jb ON jb.id=st.jadwal_baru_id JOIN jadwal jl ON jl.id=st.jadwal_lama_id
             JOIN pengguna u ON u.id=jl.pengguna_id JOIN pos p ON p.id=st.pos_id JOIN laporan l ON l.id=st.laporan_akhir_id
             WHERE jb.pengguna_id=? AND st.status='MENUNGGU' ORDER BY st.id DESC LIMIT 1",
            [$uid]
        )->getRowArray();
        $out = ['sebagai_baru' => null, 'sebagai_lama' => null];
        if ($baru) {
            $out['sebagai_baru'] = self::ringkas($baru) + [
                'nama_lama' => $baru['nama_lama'], 'pos' => $baru['pos_kode'], 'perlengkapan' => json_decode($baru['perlengkapan_json'] ?? 'null', true),
                'kejadian' => $baru['kejadian_teks'], 'pesan' => $baru['pesan_petugas_baru'], 'jumlah_tamu' => $baru['jumlah_tamu'] !== null ? (int) $baru['jumlah_tamu'] : null,
                'foto_rak_berkas_id' => $baru['foto_rak_berkas_id'] ? (int) $baru['foto_rak_berkas_id'] : null, 'laporan_at' => $baru['laporan_at'],
                'paket_masuk' => $baru['paket_masuk'] !== null ? (int) $baru['paket_masuk'] : null, 'paket_diambil' => $baru['paket_diambil'] !== null ? (int) $baru['paket_diambil'] : null,
                'paket_sisa' => $baru['paket_sisa'] !== null ? (int) $baru['paket_sisa'] : null, 'pintu_kamar_dibukakan' => $baru['pintu_kamar_dibukakan'] !== null ? (int) $baru['pintu_kamar_dibukakan'] : null,
            ];
        }
        $j = PresenceService::jadwalBertugas($uid);
        if ($j && ($st = $db->table('serah_terima')->where('jadwal_lama_id', $j['id'])->get()->getRowArray())) {
            $out['sebagai_lama'] = self::ringkas($st);
        }

        return $out;
    }

    public static function override(int $jadwalId, string $alasan): array
    {
        $alasan = \App\Support\Catatan::atau($alasan); // opsional
        $db = db_connect();
        $j  = $db->table('jadwal')->where(['id' => $jadwalId, 'proyek_id' => Ctx::$proyekId])->get()->getRowArray();
        if (! $j || $j['status'] !== 'BERTUGAS') {
            throw new BusinessException('JADWAL_TIDAK_BERTUGAS', 'Petugas tersebut tidak sedang bertugas.', 409);
        }
        $db->table('jadwal')->where('id', $jadwalId)->update(['pulang_override_oleh' => Ctx::uid(), 'pulang_override_alasan' => mb_substr($alasan, 0, 255), 'pulang_override_at' => ClockService::fmt()]);
        AuditService::log('PULANG_OVERRIDE', 'jadwal', $jadwalId, null, ['oleh' => Ctx::uid()], $alasan);
        NotifikasiService::kirim((int) Ctx::$proyekId, (int) $j['pengguna_id'], 'PULANG_DIBUKA', 'Absen pulang sudah bisa', $alasan === \App\Support\Catatan::KOSONG ? 'Dibuka Superadmin.' : 'Dibuka Superadmin: ' . $alasan, ['url' => '/'], 'TINGGI');

        return ['jadwal_id' => $jadwalId, 'override' => true];
    }

    public static function ringkas(array $st): array
    {
        return ['id' => (int) $st['id'], 'status' => $st['status'], 'dikirim_at' => $st['dikirim_at'], 'batas_konfirmasi_at' => $st['batas_konfirmasi_at'],
            'dikonfirmasi_at' => $st['dikonfirmasi_at'] ?? null, 'catatan_penerima' => $st['catatan_penerima'] ?? null];
    }

    /** Tick: pengingat 15 menit (FR-28). Temuan T-04 dibuat mesin temuan Tahap 2. */
    public static function tick(): int
    {
        $db = db_connect();
        $n = 0;
        foreach ($db->query("SELECT st.*, jb.pengguna_id AS baru_uid, ub.nama_lengkap AS baru_nama FROM serah_terima st JOIN jadwal jb ON jb.id=st.jadwal_baru_id JOIN pengguna ub ON ub.id=jb.pengguna_id WHERE st.status='MENUNGGU' AND st.pengingat_at IS NULL AND st.batas_konfirmasi_at<=?", [ClockService::fmt()])->getResultArray() as $st) {
            $db->table('serah_terima')->where('id', $st['id'])->update(['pengingat_at' => ClockService::fmt()]);
            NotifikasiService::kirim((int) $st['proyek_id'], (int) $st['baru_uid'], 'SERAH_TERIMA_INGAT', 'Serah terima belum diterima', 'Baca catatan petugas sebelumnya, lalu tekan DITERIMA.', ['url' => '/'], 'TINGGI');
            NotifikasiService::kirim((int) $st['proyek_id'], NotifikasiService::adminIds((int) $st['proyek_id']), 'SERAH_TERIMA_TERLAMBAT', 'Serah terima belum diterima', $st['baru_nama'] . ' belum menekan DITERIMA lebih dari 15 menit.', ['url' => '/admin']);
            $n++;
        }

        return $n;
    }
}
