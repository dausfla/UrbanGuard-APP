<?php

namespace App\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Services\AuditService;
use App\Services\ClockService;
use App\Support\Ctx;
use App\Support\Tx;

/**
 * FR-48 (Superadmin): rute patroli & daftar unit, katalog temuan & poin, aturan cek kehadiran acak.
 * Semua perubahan tercatat di audit_log. Patroli yang SEDANG berjalan tidak terpengaruh
 * (checklist-nya adalah snapshot saat patroli dimulai).
 */
class KonfigurasiController extends ApiController
{
    private const TIPE = ['SWAFOTO_POS', 'PERIMETER_LUAR', 'AREA', 'UNIT'];

    /* ------------------------------------------------------------------ */
    /* RUTE PATROLI & UNIT                                                 */
    /* ------------------------------------------------------------------ */
    public function rute()
    {
        return $this->run(function () {
            $db  = db_connect();
            $pid = $this->proyek();
            $pos = $db->table('pos')->where('proyek_id', $pid)->orderBy('urutan_patroli')->get()->getResultArray();
            $rows = $db->query(
                "SELECT t.id,t.pos_id,t.tipe,t.nama,t.unit_id,u.kode AS unit_kode,t.urutan_rute,t.aktif,
                        (SELECT COUNT(*) FROM foto_patroli f WHERE f.titik_foto_id=t.id) AS dipakai,
                        (SELECT COUNT(*) FROM foto_patroli f WHERE f.titik_foto_id=t.id AND f.berkas_id IS NOT NULL) AS jumlah_foto
                 FROM titik_foto t LEFT JOIN unit u ON u.id=t.unit_id WHERE t.proyek_id=? ORDER BY t.pos_id, t.urutan_rute",
                [$pid]
            )->getResultArray();
            $out = [];
            foreach ($pos as $p) {
                $titik = array_values(array_filter($rows, static fn ($r) => (int) $r['pos_id'] === (int) $p['id']));
                foreach ($titik as &$t) {
                    $t['id'] = (int) $t['id']; $t['aktif'] = (int) $t['aktif']; $t['urutan_rute'] = (int) $t['urutan_rute'];
                    $t['dipakai'] = (int) $t['dipakai']; $t['jumlah_foto'] = (int) $t['jumlah_foto'];
                }
                unset($t);
                $out[] = [
                    'id' => (int) $p['id'], 'kode' => $p['kode'], 'nama' => $p['nama'], 'titik' => $titik,
                    'ringkas' => ['aktif' => count(array_filter($titik, static fn ($t) => $t['aktif'])), 'unit' => count(array_filter($titik, static fn ($t) => $t['tipe'] === 'UNIT' && $t['aktif'])), 'total' => count($titik)],
                ];
            }

            return $this->ok($out);
        });
    }

    private static function kodeUnit(mixed $v): string
    {
        $k = strtoupper(trim((string) $v));
        if (! preg_match('/^[A-Z0-9][A-Z0-9-]{0,9}$/', $k)) {
            throw new BusinessException('KODE_UNIT', 'Kode unit 1–10 karakter (huruf/angka/strip), contoh: A1, B12A.', 422);
        }

        return $k;
    }

    private function titik(int $id): array
    {
        $t = db_connect()->table('titik_foto')->where(['id' => $id, 'proyek_id' => $this->proyek()])->get()->getRowArray();
        if (! $t) {
            throw new BusinessException('TITIK_TIDAK_ADA', 'Titik tidak ditemukan.', 404);
        }

        return $t;
    }

    public function ruteTambah()
    {
        return $this->run(function () {
            $in   = $this->in();
            $db   = db_connect();
            $pid  = $this->proyek();
            $tipe = (string) ($in['tipe'] ?? '');
            if (! in_array($tipe, self::TIPE, true)) {
                throw new BusinessException('TIPE', 'Tipe titik tidak dikenal.', 422);
            }
            $pos = $db->table('pos')->where(['id' => (int) ($in['pos_id'] ?? 0), 'proyek_id' => $pid])->get()->getRowArray();
            if (! $pos) {
                throw new BusinessException('POS_TIDAK_ADA', 'Pos tidak ditemukan.', 404);
            }

            return Tx::run(function ($db) use ($in, $tipe, $pos, $pid) {
                $unitId = null;
                $nama   = trim((string) ($in['nama'] ?? ''));
                if ($tipe === 'UNIT') {
                    $kode = self::kodeUnit($in['kode_unit'] ?? '');
                    $u = $db->query('SELECT * FROM unit WHERE proyek_id=? AND kode=? FOR UPDATE', [$pid, $kode])->getRowArray();
                    if ($u) {
                        if ((int) $u['pos_id'] !== (int) $pos['id']) {
                            throw new BusinessException('UNIT_POS_LAIN', "Unit $kode terdaftar di pos lain.", 409);
                        }
                        if ($db->table('titik_foto')->where('unit_id', $u['id'])->countAllResults()) {
                            throw new BusinessException('UNIT_SUDAH_ADA', "Unit $kode sudah ada di rute.", 409);
                        }
                        $unitId = (int) $u['id'];
                    } else {
                        $db->table('unit')->insert(['proyek_id' => $pid, 'pos_id' => $pos['id'], 'kode' => $kode]);
                        $unitId = (int) $db->insertID();
                    }
                    $nama = $nama !== '' ? $nama : "Tampak depan $kode";
                } elseif (mb_strlen($nama) < 3) {
                    throw new BusinessException('NAMA', 'Nama titik minimal 3 karakter.', 422);
                }
                $urut = (int) $db->query('SELECT COALESCE(MAX(urutan_rute),0)+1 AS n FROM titik_foto WHERE pos_id=?', [$pos['id']])->getRow()->n;
                $db->table('titik_foto')->insert(['proyek_id' => $pid, 'pos_id' => $pos['id'], 'tipe' => $tipe, 'nama' => mb_substr($nama, 0, 100), 'unit_id' => $unitId, 'urutan_rute' => $urut, 'aktif' => 1]);
                $id = (int) $db->insertID();
                AuditService::log('RUTE_TITIK_DITAMBAH', 'titik_foto', $id, null, ['pos' => $pos['kode'], 'tipe' => $tipe, 'nama' => $nama, 'urutan' => $urut]);

                return $this->ok(['id' => $id, 'urutan_rute' => $urut], 201);
            });
        });
    }

    public function ruteUbah(int $id)
    {
        return $this->run(function () use ($id) {
            $in = $this->in();
            $db = db_connect();
            $t  = $this->titik($id);

            return Tx::run(function ($db) use ($in, $t, $id) {
                $upd = [];
                $sebelum = ['nama' => $t['nama'], 'aktif' => (int) $t['aktif']];
                if (isset($in['aktif'])) {
                    $upd['aktif'] = $in['aktif'] ? 1 : 0;
                }
                if (isset($in['nama'])) {
                    $nm = trim((string) $in['nama']);
                    if (mb_strlen($nm) < 3) {
                        throw new BusinessException('NAMA', 'Nama titik minimal 3 karakter.', 422);
                    }
                    $upd['nama'] = mb_substr($nm, 0, 100);
                }
                if (isset($in['kode_unit']) && $t['tipe'] === 'UNIT') {
                    $kode = self::kodeUnit($in['kode_unit']);
                    $u = $db->table('unit')->where('id', $t['unit_id'])->get()->getRowArray();
                    if ($kode !== $u['kode']) {
                        if ($db->table('unit')->where(['proyek_id' => $u['proyek_id'], 'kode' => $kode])->where('id !=', $u['id'])->countAllResults()) {
                            throw new BusinessException('UNIT_SUDAH_ADA', "Kode $kode sudah dipakai unit lain.", 409);
                        }
                        $db->table('unit')->where('id', $u['id'])->update(['kode' => $kode]);
                        if (! isset($upd['nama']) && $t['nama'] === 'Tampak depan ' . $u['kode']) { // nama bawaan ikut berganti
                            $upd['nama'] = "Tampak depan $kode";
                        }
                        $sebelum['kode_unit'] = $u['kode'];
                        $sesudahKode = $kode;
                    }
                }
                if (! $upd && ! isset($sesudahKode)) {
                    throw new BusinessException('KOSONG', 'Tidak ada perubahan.', 422);
                }
                if ($upd) {
                    $db->table('titik_foto')->where('id', $id)->update($upd);
                }
                AuditService::log('RUTE_TITIK_DIUBAH', 'titik_foto', $id, $sebelum, $upd + (isset($sesudahKode) ? ['kode_unit' => $sesudahKode] : []));

                return $this->ok(['id' => $id]);
            });
        });
    }

    /** Susun ulang SELURUH rute satu pos: ids = urutan baru (harus memuat semua titik pos itu tepat sekali). */
    public function ruteUrutan(int $posId)
    {
        return $this->run(function () use ($posId) {
            $ids = array_map('intval', (array) ($this->in()['ids'] ?? []));

            return Tx::run(function ($db) use ($posId, $ids) {
                $ada = array_map('intval', array_column($db->query('SELECT id FROM titik_foto WHERE pos_id=? AND proyek_id=? ORDER BY urutan_rute FOR UPDATE', [$posId, $this->proyek()])->getResultArray(), 'id'));
                $a = $ada; $b = $ids; sort($a); sort($b);
                if (! $ada || $a !== $b) {
                    throw new BusinessException('URUTAN_TIDAK_VALID', 'Daftar urutan harus memuat semua titik pos ini tepat satu kali.', 422);
                }
                foreach ($ids as $i => $id) { // dua tahap agar UNIQUE(pos_id, urutan_rute) tak bentrok
                    $db->table('titik_foto')->where('id', $id)->update(['urutan_rute' => 1000 + $i]);
                }
                foreach ($ids as $i => $id) {
                    $db->table('titik_foto')->where('id', $id)->update(['urutan_rute' => $i + 1]);
                }
                AuditService::log('RUTE_DIURUTKAN', 'pos', $posId, ['urutan' => $ada], ['urutan' => $ids]);

                return $this->ok(['jumlah' => count($ids)]);
            });
        });
    }

    public function ruteHapus(int $id)
    {
        return $this->run(function () use ($id) {
            $t = $this->titik($id);

            return Tx::run(function ($db) use ($t, $id) {
                if ($db->table('foto_patroli')->where('titik_foto_id', $id)->countAllResults()) {
                    throw new BusinessException('TITIK_DIPAKAI', 'Titik ini sudah tercatat di riwayat patroli. Nonaktifkan saja agar riwayat tetap utuh.', 409);
                }
                $unit = null;
                $db->table('titik_foto')->where('id', $id)->delete();
                if ($t['unit_id']) {
                    $u = $db->table('unit')->where('id', $t['unit_id'])->get()->getRowArray();
                    $dipakai = $db->table('foto_patroli')->where('unit_id', $u['id'])->countAllResults() + $db->table('paket')->where('unit_id', $u['id'])->countAllResults() + $db->table('buka_pintu')->where('unit_id', $u['id'])->countAllResults();
                    if (! $dipakai) {
                        $db->table('unit')->where('id', $u['id'])->delete();
                        $unit = $u['kode'];
                    }
                }
                // rapikan nomor urut tanpa celah
                $sisa = $db->query('SELECT id FROM titik_foto WHERE pos_id=? ORDER BY urutan_rute', [$t['pos_id']])->getResultArray();
                foreach ($sisa as $i => $r) { $db->table('titik_foto')->where('id', $r['id'])->update(['urutan_rute' => 1000 + $i]); }
                foreach ($sisa as $i => $r) { $db->table('titik_foto')->where('id', $r['id'])->update(['urutan_rute' => $i + 1]); }
                AuditService::log('RUTE_TITIK_DIHAPUS', 'titik_foto', $id, ['nama' => $t['nama'], 'tipe' => $t['tipe'], 'unit_dihapus' => $unit]);

                return $this->ok(['dihapus' => true, 'unit_dihapus' => $unit]);
            });
        });
    }

    /* ------------------------------------------------------------------ */
    /* INVENTARIS POS (dicek tiap pergantian satpam, 9 Des 2026)           */
    /* ------------------------------------------------------------------ */
    public function inventaris()
    {
        return $this->run(function () {
            $db  = db_connect();
            $pid = $this->proyek();
            $out = [];
            foreach ($db->table('pos')->where('proyek_id', $pid)->orderBy('urutan_patroli')->get()->getResultArray() as $p) {
                $b = $db->table('inventaris_pos')->select('id, nama, jumlah, urutan, aktif')->where('pos_id', $p['id'])->orderBy('urutan')->orderBy('id')->get()->getResultArray();
                $b = array_map(static fn ($r) => ['id' => (int) $r['id'], 'nama' => $r['nama'], 'jumlah' => (int) $r['jumlah'], 'aktif' => (int) $r['aktif']], $b);
                $out[] = ['id' => (int) $p['id'], 'kode' => $p['kode'], 'nama' => $p['nama'], 'barang' => $b];
            }

            return $this->ok($out);
        });
    }

    private function barang(int $id): array
    {
        $b = db_connect()->table('inventaris_pos')->where(['id' => $id, 'proyek_id' => $this->proyek()])->get()->getRowArray();

        return $b ?: throw new BusinessException('BARANG_TIDAK_ADA', 'Barang tidak ditemukan.', 404);
    }

    private static function isiBarang(array $in, bool $wajib): array
    {
        $o = [];
        if ($wajib || array_key_exists('nama', $in)) {
            $nama = trim(preg_replace('/\s+/', ' ', (string) ($in['nama'] ?? '')));
            if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100) {
                throw new BusinessException('NAMA', 'Nama barang 2–100 karakter.', 422);
            }
            $o['nama'] = $nama;
        }
        if ($wajib || array_key_exists('jumlah', $in)) {
            $j = filter_var($in['jumlah'] ?? null, FILTER_VALIDATE_INT);
            if ($j === false || $j < 1 || $j > 999) {
                throw new BusinessException('JUMLAH', 'Jumlah standar 1–999.', 422);
            }
            $o['jumlah'] = $j;
        }
        if (array_key_exists('aktif', $in)) {
            $o['aktif'] = $in['aktif'] ? 1 : 0;
        }

        return $o;
    }

    public function inventarisTambah()
    {
        return $this->run(function () {
            $in  = $this->in();
            $pid = $this->proyek();
            $pos = db_connect()->table('pos')->where(['id' => (int) ($in['pos_id'] ?? 0), 'proyek_id' => $pid])->get()->getRowArray()
                ?: throw new BusinessException('POS', 'Pos tidak ditemukan.', 422);
            $o  = self::isiBarang($in, true);
            $db = db_connect();
            $o += ['proyek_id' => $pid, 'pos_id' => $pos['id'], 'aktif' => 1, 'urutan' => (int) $db->query('SELECT COALESCE(MAX(urutan),0)+1 n FROM inventaris_pos WHERE pos_id=?', [$pos['id']])->getRow()->n];
            $db->table('inventaris_pos')->insert($o);
            $id = (int) $db->insertID();
            AuditService::log('INVENTARIS_DITAMBAH', 'inventaris_pos', $id, null, ['pos' => $pos['kode'], 'nama' => $o['nama'], 'jumlah' => $o['jumlah']]);

            return $this->ok(['id' => $id], 201);
        });
    }

    public function inventarisUbah(int $id)
    {
        return $this->run(function () use ($id) {
            $b = $this->barang($id);
            $o = self::isiBarang($this->in(), false);
            if (! $o) {
                throw new BusinessException('KOSONG', 'Tidak ada perubahan.', 422);
            }
            db_connect()->table('inventaris_pos')->where('id', $id)->update($o);
            AuditService::log('INVENTARIS_DIUBAH', 'inventaris_pos', $id, array_intersect_key($b, $o), $o);

            return $this->ok(['id' => $id]);
        });
    }

    /** Hapus aman: hasil cek lama tersimpan sebagai snapshot di serah terima. */
    public function inventarisHapus(int $id)
    {
        return $this->run(function () use ($id) {
            $b = $this->barang($id);
            db_connect()->table('inventaris_pos')->where('id', $id)->delete();
            AuditService::log('INVENTARIS_DIHAPUS', 'inventaris_pos', $id, ['nama' => $b['nama'], 'jumlah' => (int) $b['jumlah'], 'pos_id' => (int) $b['pos_id']]);

            return $this->ok(['dihapus' => true]);
        });
    }

    public function inventarisUrutan(int $posId)
    {
        return $this->run(function () use ($posId) {
            $ids = array_map('intval', (array) ($this->in()['ids'] ?? []));
            $db  = db_connect();
            $ada = array_map('intval', array_column($db->table('inventaris_pos')->select('id')->where(['pos_id' => $posId, 'proyek_id' => $this->proyek()])->get()->getResultArray(), 'id'));
            if (! $ids || count($ids) !== count($ada) || array_diff($ids, $ada)) {
                throw new BusinessException('URUTAN', 'Daftar urutan tidak cocok.', 422);
            }
            foreach ($ids as $i => $bid) {
                $db->table('inventaris_pos')->where('id', $bid)->update(['urutan' => $i + 1]);
            }

            return $this->ok(['ids' => $ids]);
        });
    }

    /* ------------------------------------------------------------------ */
    /* KATALOG TEMUAN & POIN                                               */
    /* ------------------------------------------------------------------ */
    public function katalog()
    {
        return $this->run(fn () => $this->ok(db_connect()->query(
            'SELECT id,kode,nama,deteksi,aspek,poin,tingkat,usulan,aktif FROM katalog_temuan WHERE proyek_id=? ORDER BY CAST(SUBSTRING(kode,3) AS UNSIGNED)',
            [$this->proyek()]
        )->getResultArray()));
    }

    public function katalogUbah(int $id)
    {
        return $this->run(function () use ($id) {
            $in = $this->in();
            $db = db_connect();
            $k  = $db->table('katalog_temuan')->where(['id' => $id, 'proyek_id' => $this->proyek()])->get()->getRowArray();
            if (! $k) {
                throw new BusinessException('KATALOG_TIDAK_ADA', 'Jenis temuan tidak ditemukan.', 404);
            }
            $upd = [];
            if (array_key_exists('poin', $in)) {
                if (! is_numeric($in['poin']) || (float) $in['poin'] < 0 || (float) $in['poin'] > 100) {
                    throw new BusinessException('POIN', 'Poin pengurang 0–100 (isi angka positif; sistem yang mengurangi).', 422);
                }
                $upd['poin'] = round((float) $in['poin'], 2);
            }
            if (isset($in['tingkat'])) {
                if (! in_array($in['tingkat'], ['RINGAN', 'SEDANG', 'BERAT', 'SANGAT_BERAT'], true)) {
                    throw new BusinessException('TINGKAT', 'Tingkat tidak valid.', 422);
                }
                $upd['tingkat'] = $in['tingkat'];
            }
            if (array_key_exists('aspek', $in)) {
                $as = $in['aspek'] === '' || $in['aspek'] === null ? null : strtoupper((string) $in['aspek']);
                if ($as !== null && ! preg_match('/^[A-E]$/', $as)) {
                    throw new BusinessException('ASPEK', 'Aspek A–E.', 422);
                }
                $upd['aspek'] = $as;
            }
            if (isset($in['nama'])) {
                $nm = trim((string) $in['nama']);
                if (mb_strlen($nm) < 5) {
                    throw new BusinessException('NAMA', 'Nama temuan minimal 5 karakter.', 422);
                }
                $upd['nama'] = mb_substr($nm, 0, 255);
            }
            if (isset($in['aktif'])) {
                $upd['aktif'] = $in['aktif'] ? 1 : 0;
            }
            if (isset($in['konfirmasi'])) { // Product Owner telah menyetujui nilai ini (menghapus tanda "usulan")
                $upd['usulan'] = $in['konfirmasi'] ? 0 : 1;
            }
            if (! $upd) {
                throw new BusinessException('KOSONG', 'Tidak ada perubahan.', 422);
            }
            $sebelum = array_intersect_key($k, $upd);
            $db->table('katalog_temuan')->where('id', $id)->update($upd);
            AuditService::log('KATALOG_TEMUAN_DIUBAH', 'katalog_temuan', $id, $sebelum + ['kode' => $k['kode']], $upd, $in['alasan'] ?? null);

            return $this->ok(['id' => $id]);
        });
    }

    /* ------------------------------------------------------------------ */
    /* ATURAN CEK KEHADIRAN ACAK                                           */
    /* ------------------------------------------------------------------ */
    public function cekAturan()
    {
        return $this->run(fn () => $this->ok(db_connect()->query(
            "SELECT kode_shift,aktif,maks_per_shift,mulai_offset_menit,selesai_offset_menit,jarak_minimal_menit,diubah_at FROM cek_kehadiran_aturan WHERE proyek_id=? ORDER BY FIELD(kode_shift,'P','M','L')",
            [$this->proyek()]
        )->getResultArray()));
    }

    public function cekAturanUbah(string $kode)
    {
        return $this->run(function () use ($kode) {
            $in = $this->in();
            $db = db_connect();
            $a  = $db->table('cek_kehadiran_aturan')->where(['proyek_id' => $this->proyek(), 'kode_shift' => $kode])->get()->getRowArray();
            if (! $a) {
                throw new BusinessException('ATURAN_TIDAK_ADA', 'Aturan shift tidak ditemukan.', 404);
            }
            $rentang = ['maks_per_shift' => [0, 6], 'mulai_offset_menit' => [0, 1440], 'selesai_offset_menit' => [1, 1440], 'jarak_minimal_menit' => [0, 720]];
            $upd = [];
            foreach ($rentang as $f => [$min, $max]) {
                if (array_key_exists($f, $in)) {
                    if (! is_numeric($in[$f]) || (int) $in[$f] < $min || (int) $in[$f] > $max || (string) (int) $in[$f] !== (string) (0 + $in[$f])) {
                        throw new BusinessException('NILAI', "{$f} harus bilangan bulat {$min}–{$max}.", 422);
                    }
                    $upd[$f] = (int) $in[$f];
                }
            }
            if (isset($in['aktif'])) {
                $upd['aktif'] = $in['aktif'] ? 1 : 0;
            }
            if (! $upd) {
                throw new BusinessException('KOSONG', 'Tidak ada perubahan.', 422);
            }
            $akhir = $upd + $a;
            if ((int) $akhir['mulai_offset_menit'] >= (int) $akhir['selesai_offset_menit']) {
                throw new BusinessException('RENTANG', 'Awal rentang harus lebih kecil dari akhir rentang.', 422);
            }
            $upd['diubah_oleh'] = Ctx::uid();
            $db->table('cek_kehadiran_aturan')->where('id', $a['id'])->update($upd);
            AuditService::log('CEK_ATURAN_DIUBAH', 'cek_kehadiran_aturan', (int) $a['id'], array_intersect_key($a, $upd) + ['shift' => $kode], $upd);

            return $this->ok(['kode_shift' => $kode, 'berlaku_mulai' => 'shift yang belum dimulai (jam acak dibuat saat absen masuk)']);
        });
    }
}
