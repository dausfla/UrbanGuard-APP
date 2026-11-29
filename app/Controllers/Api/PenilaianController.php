<?php

namespace App\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Services\ClockService;
use App\Services\PenilaianService;
use App\Support\Ctx;

/** Penilaian kinerja (PRD §13) — Superadmin. */
class PenilaianController extends ApiController
{
    private function periode(): string
    {
        $p = (string) ($this->in()['periode'] ?? '');

        return preg_match('/^\d{4}-\d{2}$/', $p) ? $p : PenilaianService::periodeDari(ClockService::fmt());
    }

    public function rekap()
    {
        return $this->run(function () {
            $pid = $this->proyek();
            $per = $this->periode();
            $db  = db_connect();

            return $this->ok([
                'periode' => $per, 'label' => PenilaianService::label($per), 'daftar_periode' => PenilaianService::daftarPeriode($pid),
                'rekap' => PenilaianService::rekap($pid, $per),
                'klarifikasi' => PenilaianService::antreanKlarifikasi($pid),
                'ditutup' => (bool) $db->table('penilaian_bulanan')->where(['proyek_id' => $pid, 'periode' => $per, 'status' => 'DITUTUP'])->countAllResults(),
                'bisa_tutup' => ClockService::fmt() > PenilaianService::rentang($per)[1],
                'katalog' => $db->query("SELECT kode, nama, aspek, poin, tingkat FROM katalog_temuan WHERE proyek_id=? AND aktif=1 ORDER BY kode", [$pid])->getResultArray(),
                'sumber_bukti' => PenilaianService::SUMBER_BUKTI,
                'satpam' => $db->query("SELECT p.id, p.nama_lengkap AS nama FROM pengguna p JOIN akses_proyek a ON a.pengguna_id=p.id AND a.proyek_id=? WHERE p.peran='SATPAM' AND p.deleted_at IS NULL ORDER BY p.nama_lengkap", [$pid])->getResultArray(),
            ]);
        });
    }

    public function detail(int $uid)
    {
        return $this->run(function () use ($uid) {
            $pid = $this->proyek();
            $per = $this->periode();
            $u = db_connect()->table('pengguna')->select('id, nama_lengkap')->where('id', $uid)->get()->getRowArray() ?? throw new BusinessException('TIDAK_ADA', 'Satpam tidak ditemukan.', 404);

            return $this->ok(['pengguna' => ['id' => (int) $u['id'], 'nama' => $u['nama_lengkap']], 'nilai' => PenilaianService::nilai($pid, $uid, $per), 'temuan' => PenilaianService::daftarTemuan($pid, $uid, $per), 'pengembalian' => PenilaianService::pengembalianTerakhir($pid, $uid, $per)]);
        });
    }

    public function catat()
    {
        return $this->run(function () {
            $f = $this->request->getFileMultiple('lampiran') ?: array_filter([$this->request->getFile('lampiran')]);

            return $this->ok(PenilaianService::catatManual($this->proyek(), $this->in(), $f), 201);
        });
    }

    public function putuskan(int $id)
    {
        return $this->run(function () use ($id) {
            $in = $this->in();
            $poin = isset($in['poin']) && $in['poin'] !== '' && is_numeric($in['poin']) ? (float) $in['poin'] : null;

            return $this->ok(PenilaianService::putuskan($id, (string) ($in['aksi'] ?? ''), $poin, (string) ($in['alasan'] ?? '')));
        });
    }

    /** Kembalikan nilai satu satpam ke 100 pada periode (bawaan: berjalan). */
    public function kembalikan(int $uid)
    {
        return $this->run(fn () => $this->ok(PenilaianService::kembalikan100($this->proyek(), $uid, $this->periode(), $this->in()['alasan'] ?? '')));
    }

    public function urungkan(int $auditId)
    {
        return $this->run(fn () => $this->ok(PenilaianService::urungkan100($this->proyek(), $auditId)));
    }

    public function tutup()
    {
        return $this->run(fn () => $this->ok(PenilaianService::tutupBuku($this->proyek(), (string) ($this->in()['periode'] ?? ''))));
    }
}
