<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\Ctx;
use App\Support\Tx;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * FR-42 / BR-19 / BR-20: rekomendasi sanksi otomatis + pencatatan SP manual.
 * Sistem HANYA merekomendasikan dan mencatat. Keputusan, nomor, dan tanda tangan surat tetap manual;
 * potongan gaji dilakukan di luar sistem.
 *
 * Tangga sanksi (BR-19):
 *  - Ringan: ke-1 dalam periode → teguran lisan, ke-2 → teguran tertulis, ke-3 dst. → dihitung Sedang.
 *  - Sedang → SP 1. Berat → SP 2 + potong gaji 10% (1 bulan). Sangat berat → SP 3 (PHK).
 *  - Sedang/berat saat SP masih berlaku → SP naik satu tingkat dari SP yang berlaku.
 *  - Nilai periode kategori D → SP naik satu tingkat; kategori C → teguran tertulis
 *    (C dua periode berturut-turut → naik satu tingkat, sesuai §13.4).
 * SP berlaku 6 bulan; total potongan gaji per bulan maksimal 50% (BR-20).
 */
class SanksiService
{
    public const TINGKAT = ['TEGURAN_LISAN' => 1, 'TEGURAN_TERTULIS' => 2, 'SP1' => 3, 'SP2' => 4, 'SP3' => 5];
    public const LABEL   = ['TEGURAN_LISAN' => 'Teguran lisan', 'TEGURAN_TERTULIS' => 'Teguran tertulis', 'SP1' => 'SP 1', 'SP2' => 'SP 2', 'SP3' => 'SP 3 (PHK)'];
    private const URUT   = [1 => 'TEGURAN_LISAN', 2 => 'TEGURAN_TERTULIS', 3 => 'SP1', 4 => 'SP2', 5 => 'SP3'];

    private static function hariIni(): string
    {
        return ClockService::now()->format('Y-m-d');
    }

    /** SP (SP1–SP3) yang masih berlaku pada tanggal itu, tingkat tertinggi. */
    public static function spBerlaku(int $pid, int $uid, ?string $tanggal = null): ?array
    {
        return db_connect()->query(
            "SELECT * FROM sp WHERE proyek_id=? AND pengguna_id=? AND tingkat IN ('SP1','SP2','SP3') AND dibatalkan_at IS NULL
               AND tanggal <= ? AND (berlaku_sampai IS NULL OR berlaku_sampai >= ?) ORDER BY FIELD(tingkat,'SP3','SP2','SP1'), tanggal DESC LIMIT 1",
            [$pid, $uid, $tanggal ?? self::hariIni(), $tanggal ?? self::hariIni()]
        )->getRowArray() ?: null;
    }

    /**
     * Rekomendasi untuk satu satpam dari temuan periode berjalan yang BELUM ditindaklanjuti
     * (tidak dirujuk SP mana pun dan dicatat setelah sanksi terakhir), plus kategori periode lalu yang sudah ditutup.
     */
    public static function rekomendasi(int $pid, int $uid): ?array
    {
        $db = db_connect();
        $now = ClockService::fmt();
        $periode = PenilaianService::periodeDari($now);
        $berlaku = self::spBerlaku($pid, $uid);
        $rankSp = $berlaku ? self::TINGKAT[$berlaku['tingkat']] : 0;
        $terakhir = $db->query('SELECT MAX(dicatat_at) w FROM sp WHERE proyek_id=? AND pengguna_id=? AND dibatalkan_at IS NULL', [$pid, $uid])->getRow()->w;
        $lisan6 = (bool) $db->query("SELECT 1 FROM sp WHERE proyek_id=? AND pengguna_id=? AND tingkat='TEGURAN_LISAN' AND dibatalkan_at IS NULL AND tanggal >= ? LIMIT 1",
            [$pid, $uid, ClockService::parse(self::hariIni() . ' 00:00:00')->modify('-6 months')->format('Y-m-d')])->getRowArray();

        // Temuan berlaku pada periode berjalan (masa adaptasi & yang poinnya dihapus GM tidak dihitung)
        $temuan = $db->query(
            "SELECT t.id, t.kode, t.tingkat, t.tanggal_kejadian, t.dibuat_at, t.poin_efektif, k.nama,
                    EXISTS (SELECT 1 FROM sp s WHERE s.temuan_id=t.id AND s.dibatalkan_at IS NULL) AS dirujuk
             FROM temuan t JOIN katalog_temuan k ON k.id=t.katalog_id
             WHERE t.proyek_id=? AND t.pengguna_id=? AND t.periode=? AND t.masa_adaptasi=0
               AND ((t.status IN ('AKTIF','DIKURANGI') AND t.poin_efektif > 0) OR (t.status='AKTIF' AND t.tingkat='SANGAT_BERAT'))
             ORDER BY t.tanggal_kejadian, t.id",
            [$pid, $uid, $periode]
        )->getResultArray();

        $level = 0;
        $potong = null;
        $alasan = [];
        $dasar = [];
        $ringanKe = 0;
        $hitung = [];  // keterangan tingkat per temuan
        $sebab = [];   // [tingkat, kalimat]: yang setingkat usulan akhir menjadi "Kenapa"
        foreach ($temuan as $t) {
            $efektif = $t['tingkat'];
            if ($efektif === 'RINGAN') {
                $ringanKe++;
                if ($ringanKe >= 3) {
                    $efektif = 'SEDANG';
                }
            }
            $hitung[(int) $t['id']] = $t['tingkat'] === 'RINGAN' ? 'Ringan ke-' . $ringanKe . ($efektif === 'SEDANG' ? ' → dihitung sedang' : '') : ucfirst(strtolower(str_replace('_', ' ', $t['tingkat'])));
            $baru = ! $t['dirujuk'] && (! $terakhir || $t['dibuat_at'] > $terakhir);
            if (! $baru) {
                continue;
            }
            $lv = match ($efektif) {
                'RINGAN'       => ($ringanKe >= 2 || $lisan6) ? 2 : 1,
                'SEDANG'       => 3,
                'BERAT'        => 4,
                'SANGAT_BERAT' => 5,
            };
            $ket = $t['kode'] . ' ' . $t['nama'] . ' (' . strtolower(str_replace('_', ' ', $t['tingkat'])) . ($efektif !== $t['tingkat'] ? ', ringan ke-' . $ringanKe . ' → dihitung sedang' : '') . ')';
            $kalimat = match (true) {
                $efektif !== $t['tingkat']                => $ringanKe . ' pelanggaran ringan dalam satu periode dihitung sedang',
                $efektif === 'RINGAN' && $ringanKe >= 2   => 'Pelanggaran ringan ke-' . $ringanKe . ' dalam satu periode',
                $efektif === 'RINGAN' && $lisan6          => 'Pelanggaran ringan, padahal sudah pernah teguran lisan dalam 6 bulan terakhir',
                $efektif === 'RINGAN'                     => 'Pelanggaran ringan pertama dalam periode ini',
                default                                   => 'Pelanggaran ' . strtolower(str_replace('_', ' ', $efektif)) . ': ' . PenilaianService::namaPendek($t['kode'], $t['nama']),
            };
            if (in_array($efektif, ['SEDANG', 'BERAT'], true) && $rankSp >= 3) {
                $kalimat .= ', saat ' . self::LABEL[$berlaku['tingkat']] . ' masih berlaku';
                $lv = max($lv, min(5, $rankSp + 1));
                $ket .= ' saat ' . self::LABEL[$berlaku['tingkat']] . ' masih berlaku';
            }
            if ($efektif === 'BERAT') {
                $potong = 10;
            }
            $sebab[] = [$lv, $kalimat];
            $level = max($level, $lv);
            $alasan[] = $ket;
            $dasar[] = (int) $t['id'];
        }

        // Kategori periode yang sudah ditutup dan belum ditindaklanjuti
        $tutup = $db->query("SELECT periode, kategori FROM penilaian_bulanan WHERE proyek_id=? AND pengguna_id=? AND status='DITUTUP' ORDER BY periode DESC LIMIT 2", [$pid, $uid])->getResultArray();
        $periodeKat = null;
        if ($tutup && in_array($tutup[0]['kategori'], ['C', 'D'], true)
            && ! $db->table('sp')->where(['proyek_id' => $pid, 'pengguna_id' => $uid, 'periode_penilaian' => $tutup[0]['periode'], 'dibatalkan_at' => null])->countAllResults()) {
            $k = $tutup[0]['kategori'];
            $duaC = $k === 'C' && ($tutup[1]['kategori'] ?? null) === 'C';
            $lv = ($k === 'D' || $duaC) ? min(5, max(3, $rankSp + 1)) : 2;
            $level = max($level, $lv);
            $periodeKat = $tutup[0]['periode'];
            $sebab[] = [$lv, 'Nilai periode ' . PenilaianService::label($periodeKat) . ' kategori ' . $k . ($duaC ? ' dua periode berturut-turut' : '') . ($lv > 3 && $berlaku ? ', saat ' . self::LABEL[$berlaku['tingkat']] . ' masih berlaku' : '')];
            $alasan[] = 'Nilai periode ' . PenilaianService::label($tutup[0]['periode']) . ' kategori ' . $k . ($duaC ? ' dua periode berturut-turut' : '');
        }
        if (! $level) {
            return null;
        }
        $tingkat = self::URUT[$level];
        // Rincian untuk GM: semua pelanggaran periode berjalan (yang sudah ditindak diberi label) + pelanggaran periode tertutup yang nilainya jadi dasar
        $ids = $dasar ? array_map('intval', array_column($temuan, 'id')) : [];
        $belum = $dasar;
        if ($periodeKat) {
            $lalu = array_map('intval', array_column($db->query("SELECT id FROM temuan WHERE proyek_id=? AND pengguna_id=? AND periode=? AND status<>'DIBATALKAN' AND poin_efektif>0", [$pid, $uid, $periodeKat])->getResultArray(), 'id'));
            $ids = array_merge($ids, $lalu);
            $belum = array_merge($belum, $lalu);
        }
        $kenapa = array_map(static fn ($s) => $s[1] . ' → ' . self::LABEL[$tingkat] . '.', array_values(array_filter($sebab, static fn ($s) => $s[0] === $level)));
        $rincian = RincianSanksiService::susun($pid, $uid, $ids, $belum, $hitung, array_merge($periodeKat ? [$periodeKat] : [], $dasar ? [$periode] : []), $kenapa, self::LABEL[$tingkat]);

        return [
            'tingkat' => $tingkat, 'label' => self::LABEL[$tingkat], 'potongan_gaji_persen' => $tingkat === 'SP2' ? ($potong ?? 10) : null,
            'alasan' => $alasan, 'temuan_ids' => $dasar, 'temuan_id' => $dasar ? end($dasar) : null, 'periode_penilaian' => $periodeKat,
            'rincian' => $rincian, 'teks' => RincianSanksiService::teks($rincian),
            'sp_berlaku' => $berlaku ? ['tingkat' => $berlaku['tingkat'], 'label' => self::LABEL[$berlaku['tingkat']], 'berlaku_sampai' => $berlaku['berlaku_sampai']] : null,
        ];
    }

    /** Ringkasan untuk layar Sanksi: rekomendasi semua satpam aktif + daftar SP/teguran. */
    public static function ringkasan(int $pid, array $in = []): array
    {
        $db = db_connect();
        $satpam = $db->query("SELECT p.id, p.nama_lengkap AS nama FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.peran='SATPAM' AND p.deleted_at IS NULL ORDER BY p.nama_lengkap", [$pid])->getResultArray();
        $rek = [];
        foreach ($satpam as $s) {
            if ($r = self::rekomendasi($pid, (int) $s['id'])) {
                $rek[] = ['pengguna_id' => (int) $s['id'], 'nama' => $s['nama']] + $r;
            }
        }
        usort($rek, fn ($a, $b) => self::TINGKAT[$b['tingkat']] <=> self::TINGKAT[$a['tingkat']] ?: strcmp($a['nama'], $b['nama']));

        return ['rekomendasi' => $rek, 'daftar' => self::daftar($pid, $in), 'satpam' => $satpam, 'tingkat' => self::LABEL, 'hari_ini' => self::hariIni()];
    }

    public static function daftar(int $pid, array $in = [], ?int $uid = null): array
    {
        $q = "SELECT s.*, u.nama_lengkap AS nama, o.nama_lengkap AS dicatat_oleh_nama, b.mime AS berkas_mime, t.kode AS temuan_kode, sr.rincian_json
              FROM sp s JOIN pengguna u ON u.id=s.pengguna_id JOIN pengguna o ON o.id=s.dicatat_oleh
              LEFT JOIN berkas b ON b.id=s.berkas_id LEFT JOIN temuan t ON t.id=s.temuan_id LEFT JOIN sp_rincian sr ON sr.sp_id=s.id WHERE s.proyek_id=?";
        $arg = [$pid];
        if ($uid ?? (! empty($in['pengguna_id']) ? (int) $in['pengguna_id'] : null)) {
            $q .= ' AND s.pengguna_id=?';
            $arg[] = $uid ?? (int) $in['pengguna_id'];
        }
        if ($uid !== null || empty($in['batal'])) {
            $q .= ' AND s.dibatalkan_at IS NULL';
        }
        $hari = self::hariIni();

        return array_map(static function ($r) use ($hari, $pid) {
            $r['id'] = (int) $r['id'];
            $r['pengguna_id'] = (int) $r['pengguna_id'];
            $r['label'] = self::LABEL[$r['tingkat']];
            $r['rincian'] = $r['rincian_json'] ? json_decode($r['rincian_json'], true) : ($r['temuan_id'] ? RincianSanksiService::lama($pid, $r['pengguna_id'], (int) $r['temuan_id']) : null);
            unset($r['rincian_json']);
            $r['status'] = $r['dibatalkan_at'] ? 'DIBATALKAN' : (in_array($r['tingkat'], ['SP1', 'SP2', 'SP3'], true) ? ($r['berlaku_sampai'] && $r['berlaku_sampai'] < $hari ? 'BERAKHIR' : 'BERLAKU') : 'TERCATAT');

            return $r;
        }, db_connect()->query($q . ' ORDER BY s.tanggal DESC, s.id DESC LIMIT 300', $arg)->getResultArray());
    }

    /** Catat SP / teguran (manual). Surat bertanda tangan boleh diunggah sekarang atau menyusul. */
    public static function catat(int $pid, array $in, ?UploadedFile $surat): array
    {
        $db = db_connect();
        $uid = (int) ($in['pengguna_id'] ?? 0);
        $u = $db->query("SELECT p.id, p.nama_lengkap FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.id=? AND p.peran='SATPAM'", [$pid, $uid])->getRowArray()
            ?? throw new BusinessException('SATPAM', 'Pilih satpam.', 422);
        $tingkat = (string) ($in['tingkat'] ?? '');
        if (! isset(self::TINGKAT[$tingkat])) {
            throw new BusinessException('TINGKAT', 'Pilih tingkat sanksi.', 422);
        }
        $sp = self::TINGKAT[$tingkat] >= 3;
        $tanggal = (string) ($in['tanggal'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || ! strtotime($tanggal)) {
            throw new BusinessException('TANGGAL', 'Isi tanggal surat.', 422);
        }
        if ($tanggal > self::hariIni()) {
            throw new BusinessException('TANGGAL', 'Tanggal surat tidak boleh di masa depan.', 422);
        }
        $nomor = trim((string) ($in['nomor'] ?? ''));
        if ($sp && mb_strlen($nomor) < 3) {
            throw new BusinessException('NOMOR', 'Nomor surat SP wajib diisi.', 422);
        }
        $alasan = \App\Support\Catatan::atau($in['alasan'] ?? ''); // opsional
        $potong = isset($in['potongan_gaji_persen']) && $in['potongan_gaji_persen'] !== '' ? (int) $in['potongan_gaji_persen'] : null;
        if ($potong !== null && ($potong < 0 || $potong > 50)) {
            throw new BusinessException('POTONGAN', 'Potongan gaji 0–50%.', 422);
        }
        if ($potong) {
            $bulan = substr($tanggal, 0, 7);
            $sudah = (int) $db->query("SELECT COALESCE(SUM(potongan_gaji_persen),0) n FROM sp WHERE proyek_id=? AND pengguna_id=? AND dibatalkan_at IS NULL AND DATE_FORMAT(tanggal,'%Y-%m')=?", [$pid, $uid, $bulan])->getRow()->n;
            if ($sudah + $potong > 50) { // BR-20
                throw new BusinessException('POTONGAN_MAKS', "Total potongan gaji bulan {$bulan} menjadi " . ($sudah + $potong) . '% — maksimal 50% per bulan (BR-20).', 422);
            }
        }
        $temuanId = ! empty($in['temuan_id']) ? (int) $in['temuan_id'] : null;
        if ($temuanId && ! $db->table('temuan')->where(['id' => $temuanId, 'pengguna_id' => $uid, 'proyek_id' => $pid])->countAllResults()) {
            throw new BusinessException('TEMUAN', 'Temuan rujukan tidak milik satpam ini.', 422);
        }
        $periode = preg_match('/^\d{4}-\d{2}$/', (string) ($in['periode_penilaian'] ?? '')) ? $in['periode_penilaian'] : null;
        // Dicatat dari rekomendasi: bekukan rincian pelanggarannya. Bila dasarnya berubah sejak form dibuka, GM diminta memeriksa lagi.
        $rincian = null;
        if ($temuanId || $periode) {
            $rek = self::rekomendasi($pid, $uid);
            $cocok = $rek && $rek['temuan_id'] === $temuanId && $rek['periode_penilaian'] === $periode;
            if (isset($in['temuan_ids']) && (! $cocok || implode(',', $rek['temuan_ids']) !== (string) $in['temuan_ids'])) {
                throw new BusinessException('RINCIAN_BERUBAH', 'Data pelanggaran berubah sejak form ini dibuka. Tutup form, periksa rincian terbaru, lalu catat lagi.', 409);
            }
            $rincian = $cocok ? $rek['rincian'] : null;
        }
        $berkasId = $surat && $surat->isValid() ? FotoService::simpanDokumen($surat, 'SP') : null;
        // BR-20: SP berlaku 6 bulan sejak tanggal surat (teguran tidak punya masa berlaku)
        $sampai = $sp ? ClockService::parse($tanggal . ' 00:00:00')->modify('+6 months')->modify('-1 day')->format('Y-m-d') : null;

        return Tx::run(function ($db) use ($pid, $uid, $u, $tingkat, $nomor, $tanggal, $sampai, $potong, $temuanId, $periode, $alasan, $berkasId, $rincian) {
            $db->table('sp')->insert([
                'proyek_id' => $pid, 'pengguna_id' => $uid, 'tingkat' => $tingkat, 'nomor' => $nomor ?: null, 'tanggal' => $tanggal, 'berlaku_sampai' => $sampai,
                'potongan_gaji_persen' => $potong ?: null, 'temuan_id' => $temuanId, 'periode_penilaian' => $periode, 'alasan' => $alasan, 'berkas_id' => $berkasId,
                'dicatat_oleh' => Ctx::uid(), 'dicatat_at' => ClockService::fmt(),
            ]);
            $id = (int) $db->insertID();
            if ($rincian) {
                $db->table('sp_rincian')->insert(['sp_id' => $id, 'rincian_json' => json_encode($rincian, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'dibuat_at' => ClockService::fmt()]);
            }
            AuditService::log('SP_DICATAT', 'sp', $id, null, ['pengguna_id' => $uid, 'tingkat' => $tingkat, 'nomor' => $nomor, 'tanggal' => $tanggal, 'berlaku_sampai' => $sampai, 'potongan' => $potong], $alasan, $pid);
            $isi = ($nomor ? 'No. ' . $nomor . ', ' : '') . NotifikasiService::waktu($tanggal . ' 00:00:00', false) . ($sampai ? ', berlaku sampai ' . NotifikasiService::waktu($sampai . ' 00:00:00', false) : '') . '. '
                . (! empty($rincian['ringkas']) ? $rincian['ringkas'] . '. ' : ($alasan !== \App\Support\Catatan::KOSONG ? mb_substr($alasan, 0, 100) . ' ' : '')) . 'Lihat di menu Nilai.';
            NotifikasiService::kirim($pid, $uid, 'SP_DICATAT', self::LABEL[$tingkat] . ' untuk Anda', $isi, ['url' => '/#nilai', 'sp_id' => $id], 'TINGGI');

            return self::satu($pid, $id) + ['nama' => $u['nama_lengkap']];
        });
    }

    /** Unggah / ganti scan surat bertanda tangan. */
    public static function unggahSurat(int $pid, int $id, ?UploadedFile $surat): array
    {
        $r = db_connect()->table('sp')->where(['id' => $id, 'proyek_id' => $pid])->get()->getRowArray() ?? throw new BusinessException('TIDAK_ADA', 'Catatan SP tidak ditemukan.', 404);
        if ($r['dibatalkan_at']) {
            throw new BusinessException('DIBATALKAN', 'Catatan ini sudah dibatalkan.', 409);
        }
        $berkasId = FotoService::simpanDokumen($surat, 'SP');
        db_connect()->table('sp')->where('id', $id)->update(['berkas_id' => $berkasId]);
        AuditService::log('SP_SURAT_DIUNGGAH', 'sp', $id, ['berkas_id' => $r['berkas_id']], ['berkas_id' => $berkasId], null, $pid);

        return self::satu($pid, $id);
    }

    /** Salah catat: dibatalkan dengan alasan; baris & surat tetap tersimpan. */
    public static function batal(int $pid, int $id, string $alasan): array
    {
        $alasan = \App\Support\Catatan::atau($alasan); // opsional
        $db = db_connect();
        $r = $db->table('sp')->where(['id' => $id, 'proyek_id' => $pid])->get()->getRowArray() ?? throw new BusinessException('TIDAK_ADA', 'Catatan SP tidak ditemukan.', 404);
        if ($r['dibatalkan_at']) {
            throw new BusinessException('SUDAH_DIBATALKAN', 'Catatan ini sudah dibatalkan.', 409);
        }
        $db->table('sp')->where('id', $id)->update(['dibatalkan_at' => ClockService::fmt(), 'dibatalkan_oleh' => Ctx::uid(), 'alasan_batal' => $alasan]);
        AuditService::log('SP_DIBATALKAN', 'sp', $id, ['tingkat' => $r['tingkat'], 'nomor' => $r['nomor']], null, $alasan, $pid);
        NotifikasiService::kirim($pid, (int) $r['pengguna_id'], 'SP_DIBATALKAN', self::LABEL[$r['tingkat']] . ' dibatalkan', $alasan !== \App\Support\Catatan::KOSONG ? mb_substr($alasan, 0, 140) : 'Catatan ini tidak berlaku lagi.', ['url' => '/#nilai', 'sp_id' => $id]);

        return self::satu($pid, $id);
    }

    /** Urungkan pembatalan SP (salah tekan): SP berlaku lagi, notifikasi pembatalan ditarik dari HP satpam. */
    public static function pulih(int $pid, int $id): array
    {
        $db = db_connect();
        $r = $db->table('sp')->where(['id' => $id, 'proyek_id' => $pid])->get()->getRowArray() ?? throw new BusinessException('TIDAK_ADA', 'Catatan SP tidak ditemukan.', 404);
        if (! $r['dibatalkan_at']) {
            throw new BusinessException('TIDAK_DIBATALKAN', 'Catatan ini tidak dalam status dibatalkan.', 409);
        }
        $db->table('sp')->where('id', $id)->update(['dibatalkan_at' => null, 'dibatalkan_oleh' => null, 'alasan_batal' => null]);
        $db->query("DELETE FROM notifikasi WHERE pengguna_id=? AND tipe='SP_DIBATALKAN' AND JSON_EXTRACT(data_json,'$.sp_id')=?", [(int) $r['pengguna_id'], $id]);
        AuditService::log('SP_DIPULIHKAN', 'sp', $id, ['dibatalkan_at' => $r['dibatalkan_at']], ['dibatalkan_at' => null], null, $pid);

        return self::satu($pid, $id);
    }

    private static function satu(int $pid, int $id): array
    {
        foreach (self::daftar($pid, ['batal' => 1]) as $r) {
            if ($r['id'] === $id) {
                return $r;
            }
        }

        return ['id' => $id];
    }
}
