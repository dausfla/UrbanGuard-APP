<?php
/**
 * E2E Urban Guard — Tahap 1. Satu hari kerja penuh dengan jam simulasi (header X-UG-Now).
 * Jalankan: tests/e2e/jalankan.sh   (memakai DB terpisah urbanguard_test)
 */
require __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

date_default_timezone_set('Asia/Jakarta');
// Data uji mencapai H+3 dan harus tetap satu periode nilai (26-25): pada tanggal 23-25 hari dasar dimundurkan ke tanggal 22.
define('DASAR', time() - (in_array((int) date('j'), [23, 24, 25], true) ? (int) date('j') - 22 : 0) * 86400);
$BASE = getenv('UG_BASE') ?: 'http://localhost:8089';
$PHPBIN = getenv('UG_PHP') ?: PHP_BINARY;
$ROOT = realpath(__DIR__ . '/../..');
$TMP = $ROOT . '/writable/tmp-e2e';
@mkdir($TMP, 0775, true);

$pass = 0; $fail = 0; $gagal = [];
$TOK = []; $DEV = []; $IDS = [];
$db = new mysqli('127.0.0.1', 'root', '', 'urbanguard_test', (int) (getenv('UG_DB_PORT') ?: 3306));
$db->set_charset('utf8mb4');
$db->query("SET time_zone='+07:00'");

function q(string $sql): array { global $db; $r = $db->query($sql); return $r instanceof mysqli_result ? $r->fetch_all(MYSQLI_ASSOC) : []; }
function q1(string $sql): ?array { return q($sql)[0] ?? null; }
/** Isian cek inventaris pos: semua LENGKAP kecuali yang di-$ubah [nama => [kondisi, ada, catatan]]. */
function inv(string $kodePos, array $ubah = []): string
{
    $out = [];
    foreach (q("SELECT i.id, i.nama, i.jumlah FROM inventaris_pos i JOIN pos p ON p.id=i.pos_id WHERE p.kode='$kodePos' AND i.aktif=1") as $b) {
        $u = $ubah[$b['nama']] ?? null;
        $out[] = ['id' => (int) $b['id'], 'kondisi' => $u[0] ?? 'LENGKAP', 'ada' => $u[1] ?? (int) $b['jumlah'], 'catatan' => $u[2] ?? ''];
    }
    return json_encode($out);
}
function ok($cond, string $label, $detail = ''): void
{
    global $pass, $fail, $gagal;
    if ($cond) { $pass++; echo "  \033[32m✓\033[0m $label\n"; }
    else { $fail++; $gagal[] = $label; echo "  \033[31m✗ $label\033[0m " . (is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE)) . "\n"; }
}
function section(string $t): void { echo "\n\033[1m== $t\033[0m\n"; }
function uuid(): string { $d = random_bytes(16); $d[6] = chr(ord($d[6]) & 0x0f | 0x40); $d[8] = chr(ord($d[8]) & 0x3f | 0x80); return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4)); }

function http(string $method, string $path, array $o = []): array
{
    global $BASE;
    $ch = curl_init($BASE . '/api/v1/' . ltrim($path, '/'));
    $h = ['Accept: application/json'];
    if (!empty($o['token'])) $h[] = 'Authorization: Bearer ' . $o['token'];
    if (!empty($o['device'])) $h[] = 'X-Device-Token: ' . $o['device'];
    if (!empty($o['now'])) $h[] = 'X-UG-Now: ' . $o['now'];
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 60, CURLOPT_HEADER => true];
    if (isset($o['json'])) { $h[] = 'Content-Type: application/json'; $opt[CURLOPT_POSTFIELDS] = json_encode($o['json']); }
    elseif (isset($o['form'])) { $opt[CURLOPT_POSTFIELDS] = $o['form']; }
    $opt[CURLOPT_HTTPHEADER] = $h;
    curl_setopt_array($ch, $opt);
    $raw = curl_exec($ch);
    $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdr = substr($raw, 0, $hs); $body = substr($raw, $hs);
    curl_close($ch);
    return ['s' => $code, 'j' => json_decode($body, true), 'raw' => $body, 'hdr' => $hdr, 'kode' => json_decode($body, true)['kode'] ?? null, 'd' => json_decode($body, true)['data'] ?? null];
}

function jpg(bool $besar = false): string
{
    global $TMP;
    $im = imagecreatetruecolor(640, 480);
    for ($i = 0; $i < 40; $i++) {
        imagefilledrectangle($im, random_int(0, 600), random_int(0, 440), random_int(40, 640), random_int(40, 480), imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
    }
    $f = $TMP . '/' . bin2hex(random_bytes(6)) . '.jpg';
    imagejpeg($im, $f, 70);
    return $f;
}
function foto(): CURLFile { return new CURLFile(jpg(), 'image/jpeg', 'foto.jpg'); }

/** login (bila perlu pada jam simulasi) */
function lg(string $u, string $now, ?string $pw = null): array
{
    global $TOK, $DEV;
    static $kata = ['superadmin' => 'Demo#Uji-2026'];
    $pw ??= $kata[$u] ?? 'uji-satpam-26';
    $r = http('POST', 'auth/login', ['json' => ['username' => $u, 'password' => $pw, 'info_perangkat' => 'uji-' . $u], 'device' => $DEV[$u] ?? null, 'now' => $now]);
    if ($r['s'] === 200) {
        $TOK[$u] = $r['d']['token'];
        if (!empty($r['d']['device_token'])) $DEV[$u] = $r['d']['device_token'];
    }
    return $r;
}
function api(string $u, string $method, string $path, array $o = [], ?string $now = null): array
{
    global $TOK, $DEV;
    return http($method, $path, $o + ['token' => $TOK[$u] ?? null, 'device' => $DEV[$u] ?? null, 'now' => $now]);
}
function beranda(string $u, string $now): array { return api($u, 'GET', 'satpam/beranda', [], $now)['d'] ?? []; }
function aksi(array $b, string $kode): ?array { foreach ($b['semua_aksi'] ?? [] as $a) if ($a['kode'] === $kode) return $a; return null; }
function tick(string $now): array
{
    global $PHPBIN, $ROOT;
    $out = shell_exec('cd ' . escapeshellarg($ROOT) . ' && env CI_ENVIRONMENT=development UG_DB=urbanguard_test UG_NOW=' . escapeshellarg($now) . ' ' . escapeshellarg($PHPBIN) . ' spark ug:tick 2>&1');
    $lines = array_values(array_filter(explode("\n", trim((string) $out))));
    return json_decode(end($lines) ?: '[]', true) ?: ['raw' => $out];
}
function t(string $d, string $hm): string { return strlen($hm) === 5 ? "$d $hm:00" : "$d $hm"; }
const NEAR = ['lat' => -6.2005, 'lng' => 106.816666, 'akurasi' => 12];
const FAR = ['lat' => -6.2036, 'lng' => 106.816666, 'akurasi' => 20];

function absenMasuk(string $u, string $now, array $geo = NEAR, ?string $uuid = null): array
{
    $b = beranda($u, $now);
    return api($u, 'POST', 'satpam/absen/masuk', ['form' => $geo + ['jadwal_id' => $b['jadwal']['id'] ?? 0, 'foto' => foto(), 'klien_uuid' => $uuid ?? uuid(), 'watermark' => $u]], $now);
}
function uploadTitik(string $u, int $pid, array $titik, string $now): void
{
    foreach ($titik as $t) {
        $r = api($u, 'POST', "satpam/patroli/$pid/foto", ['form' => NEAR + ['titik_id' => $t['id'], 'foto' => foto(), 'klien_uuid' => uuid()]], $now);
        if ($r['s'] !== 200) { echo "   upload gagal: " . json_encode($r['j']) . "\n"; }
    }
}
/** Seluruh patroli (alur sederhana): tombol MULAI PATROLI -> foto semua titik -> selesai. Tanpa izin rekan. */
function patroliPenuh(string $u, string $tMulai, string $tSelesai, string $kondisi = 'AMAN', int $paket = 0): array
{
    $a = aksi(beranda($u, $tMulai), 'MULAI_PATROLI');
    $m = api($u, 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $a['data']['slot_id'] ?? 0]], $tMulai);
    $pid = $m['d']['id'] ?? 0;
    uploadTitik($u, $pid, $m['d']['titik'] ?? [], $tMulai);
    $r = api($u, 'POST', "satpam/patroli/$pid/selesai", ['json' => ['kondisi' => $kondisi, 'paket_belum_diambil' => $paket, 'klien_uuid' => uuid()]], $tSelesai);
    return ['a' => $a, 'm' => $m, 'pid' => $pid, 'r' => $r];
}

// ===================================================================
$D0 = date('Y-m-d', DASAR);
$D1 = date('Y-m-d', strtotime('+1 day', DASAR));
$D2 = date('Y-m-d', strtotime('+2 day', DASAR));
$D3 = date('Y-m-d', strtotime('+3 day', DASAR));
echo "Hari uji: D0=$D0  D1=$D1\n";

// PENGAMAN: server harus menulis ke urbanguard_test, bukan DB asli.
if ((int) q1('SELECT COUNT(*) c FROM pengguna')['c'] < 6) { fwrite(STDERR, "ABORT: urbanguard_test belum berisi akun demo.\n"); exit(2); }
$antes = (int) q1('SELECT COUNT(*) c FROM percobaan_login')['c'];
http('POST', 'auth/login', ['json' => ['username' => 'tidak.ada', 'password' => 'salahsalah']]);
if ((int) q1('SELECT COUNT(*) c FROM percobaan_login')['c'] !== $antes + 1) { fwrite(STDERR, "ABORT: server TIDAK memakai urbanguard_test. Uji dihentikan agar DB asli aman.\n"); exit(2); }

$db->query("UPDATE pengaturan SET nilai='0' WHERE kunci='notifikasi.wajib_absen'"); // aturan ini diuji di bagian tersendiri

section('AUTH — login, lockout, device lock (FR-01..04, TC-14)');
$r = lg('satpam1', t($D0, '06:00'), 'passwordsalah');
ok($r['s'] === 401 && $r['kode'] === 'KREDENSIAL_SALAH', 'Password salah ditolak 401');
$r = lg('superadmin', t($D0, '06:00'));
ok($r['s'] === 200 && $r['d']['pengguna']['peran'] === 'SUPERADMIN', 'Superadmin login (username + password saja)');
ok(q1("SELECT nilai FROM pengaturan WHERE kunci='lokasi.wajib_area'")['nilai'] === 'false', 'Bawaan: lokasi tidak wajib (lokasi.wajib_area = false)');
ok(api('superadmin', 'PUT', 'superadmin/pengaturan', ['json' => ['pengaturan' => ['lokasi.wajib_area' => true]]], t($D0, '06:00'))['s'] === 200, 'Uji tanda "di luar area": saklar lokasi.wajib_area dinyalakan sementara');
$r2 = http('POST', 'auth/login', ['json' => ['username' => 'superadmin', 'password' => '']]);
ok($r2['s'] === 401, 'Password kosong ditolak');
foreach (q('SELECT id,username FROM pengguna') as $u) $IDS[$u['username']] = (int) $u['id'];
$r = api('superadmin', 'POST', 'superadmin/pengguna', ['json' => ['username' => 'uji.kunci', 'nama' => 'Uji Kunci', 'peran' => 'SATPAM', 'password' => 'abc']], t($D0, '06:00'));
ok($r['s'] === 422 && $r['kode'] === 'PASSWORD', 'Password satpam < 6 karakter ditolak');
$r = api('superadmin', 'POST', 'superadmin/pengguna', ['json' => ['username' => 'uji.kunci', 'nama' => 'Uji Kunci', 'peran' => 'SATPAM', 'password' => 'uji12345']], t($D0, '06:00'));
ok($r['s'] === 201, 'Superadmin membuat akun satpam');
$IDS['uji.kunci'] = $r['d']['id'];
for ($i = 1; $i <= 4; $i++) $x = lg('uji.kunci', t($D0, '06:00'), 'salah12345');
ok($x['s'] === 401, '4 salah masih 401');
$x = lg('uji.kunci', t($D0, '06:00'), 'salah12345');
ok($x['s'] === 423 && $x['kode'] === 'AKUN_TERKUNCI', '5 salah -> akun terkunci 423 (NFR-05)');
$x = lg('uji.kunci', t($D0, '06:05'), 'uji12345');
ok($x['s'] === 423, 'Password benar pun ditolak saat terkunci');
$x = lg('uji.kunci', t($D0, '06:16'), 'uji12345');
ok($x['s'] === 200, 'Setelah 15 menit bisa login lagi');

$r = lg('satpam1', t($D0, '06:00'));
ok($r['s'] === 200 && !empty($r['d']['device_token']), 'Satpam1 login pertama: perangkat terdaftar');
$tokenAwalSatpam1 = $TOK['satpam1']; $devAwal = $DEV['satpam1'];
$r = http('POST', 'auth/login', ['json' => ['username' => 'satpam1', 'password' => 'uji-satpam-26'], 'now' => t($D0, '06:01')]);
ok($r['s'] === 403 && $r['kode'] === 'PERANGKAT_TERKUNCI', 'TC-14: login dari HP kedua ditolak');
$r = http('POST', 'auth/login', ['json' => ['username' => 'satpam1', 'password' => 'uji-satpam-26'], 'device' => str_repeat('a', 64), 'now' => t($D0, '06:01')]);
ok($r['s'] === 403, 'Token perangkat palsu ditolak');
$r = api('superadmin', 'POST', 'superadmin/pengguna/' . $IDS['satpam1'] . '/reset-perangkat', ['json' => ['alasan' => '']], t($D0, '06:02'));
ok($r['s'] === 200, 'Superadmin mereset perangkat (catatan opsional)');
ok(q1("SELECT alasan FROM audit_log WHERE aksi='PERANGKAT_DIRESET' ORDER BY id DESC LIMIT 1")['alasan'] === 'Tanpa catatan', 'Catatan kosong → audit tetap tercatat "Tanpa catatan"');
$r = http('GET', 'satpam/beranda', ['token' => $tokenAwalSatpam1, 'device' => $devAwal, 'now' => t($D0, '06:03')]);
ok($r['s'] === 401 || $r['s'] === 403, 'Sesi lama langsung tidak berlaku setelah reset', $r['kode']);
unset($DEV['satpam1']);
$r = lg('satpam1', t($D0, '06:03'));
ok($r['s'] === 200 && !empty($DEV['satpam1']) && $DEV['satpam1'] !== $devAwal, 'Login di HP baru berhasil setelah reset');
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi='PERANGKAT_DIRESET'")['c'] === 1, 'Reset perangkat tercatat di audit_log');

section('RBAC (server-side)');
ok(api('satpam1', 'GET', 'admin/dashboard', [], t($D0, '06:05'))['s'] === 403, 'Satpam tidak bisa akses endpoint admin');
ok(api('superadmin', 'GET', 'satpam/beranda', [], t($D0, '06:05'))['s'] === 403, 'Superadmin tidak memakai endpoint satpam');
ok(api('satpam1', 'GET', 'superadmin/pengguna', [], t($D0, '06:05'))['s'] === 403, 'Satpam tidak bisa akses endpoint superadmin');
ok((int) q1("SELECT COUNT(*) c FROM pengguna WHERE peran NOT IN ('SATPAM','SUPERADMIN')")['c'] === 0, 'Hanya ada 2 peran: Superadmin & Satpam');
ok(http('GET', 'satpam/beranda')['s'] === 401, 'Tanpa token = 401');

section('SESI — satpam tetap masuk; Superadmin idle 12 jam minta password ulang (FR-01)');
lg('satpam1', t($D0, '06:10'));
$r = api('satpam1', 'GET', 'satpam/beranda', [], t($D0, '19:30'));
ok($r['s'] === 200, 'Satpam idle > 12 jam TETAP masuk (tidak diminta password)', $r['kode'] ?? null);
$kd = q1("SELECT kadaluarsa_at FROM sesi_login WHERE pengguna_id={$IDS['satpam1']} AND dicabut_at IS NULL ORDER BY id DESC LIMIT 1")['kadaluarsa_at'];
ok(substr($kd, 0, 16) === date('Y-m-d H:i', strtotime(t($D0, '19:30') . ' +30 days')), 'Masa berlaku sesi bergeser dari pemakaian terakhir (+30 hari)', $kd);
lg('superadmin', t($D0, '06:10'));
$r = api('superadmin', 'GET', 'admin/dashboard', [], t($D0, '19:30'));
ok($r['s'] === 401 && $r['kode'] === 'PASSWORD_REQUIRED', 'Superadmin idle > 12 jam -> PASSWORD_REQUIRED');
$r = api('superadmin', 'POST', 'auth/unlock', ['json' => ['password' => 'salahsalah']], t($D0, '19:30'));
ok($r['s'] === 401, 'Password unlock salah ditolak');
$r = api('superadmin', 'POST', 'auth/unlock', ['json' => ['password' => 'Demo#Uji-2026']], t($D0, '19:30'));
ok($r['s'] === 200, 'Unlock dengan password benar');
ok(api('superadmin', 'GET', 'admin/dashboard', [], t($D0, '19:31'))['s'] === 200, 'Setelah unlock sesi aktif lagi');

section('JADWAL (FR-05, FR-06, FR-07)');
$jd = static function (string $u, string $tgl, string $kode, array $extra = []) use ($IDS) {
    return api('superadmin', 'PUT', 'admin/jadwal', ['json' => ['pengguna_id' => $IDS[$u], 'tanggal' => $tgl, 'kode' => $kode] + $extra], t(date('Y-m-d', DASAR), '06:20'));
};
foreach ([[$D0, ['satpam1' => 'P', 'satpam2' => 'M', 'satpam3' => 'L', 'satpam4' => 'OFF', 'satpam5' => 'OFF']], [$D1, ['satpam4' => 'P', 'satpam5' => 'L', 'satpam1' => 'M', 'satpam2' => 'OFF', 'satpam3' => 'OFF']]] as [$tgl, $map]) {
    foreach ($map as $u => $k) { $r = $jd($u, $tgl, $k); if ($r['s'] !== 200) echo "   jadwal gagal $u $tgl: " . json_encode($r['j']) . "\n"; }
}
$j = q("SELECT j.kode_shift,p.kode pos,j.mulai_at,j.selesai_at,(SELECT COUNT(*) FROM slot_laporan s WHERE s.jadwal_id=j.id) slot FROM jadwal j JOIN pengguna u ON u.id=j.pengguna_id LEFT JOIN pos p ON p.id=j.pos_id WHERE u.username IN ('satpam1','satpam2','satpam3') AND j.tanggal='$D0' ORDER BY u.username");
ok($j[0]['pos'] === 'POS1' && $j[0]['mulai_at'] === "$D0 08:00:00" && $j[0]['selesai_at'] === "$D0 20:00:00" && (int) $j[0]['slot'] === 3, 'P: Pos 1, 08–20, 3 slot');
ok($j[1]['pos'] === 'POS1' && $j[1]['mulai_at'] === "$D0 20:00:00" && $j[1]['selesai_at'] === "$D1 08:00:00" && (int) $j[1]['slot'] === 3, 'M: Pos 1, 20–08 (lewat tengah malam), 3 slot');
ok($j[2]['pos'] === 'POS2' && $j[2]['mulai_at'] === "$D0 08:00:00" && $j[2]['selesai_at'] === "$D1 08:00:00" && (int) $j[2]['slot'] === 5, 'L: Pos 2, 24 jam, 5 slot');
$sl = q("SELECT jenis,jam_lapor,batas_kirim_at FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id JOIN pengguna u ON u.id=j.pengguna_id WHERE u.username='satpam3' AND j.tanggal='$D0' ORDER BY jam_lapor");
ok(count($sl) === 5 && $sl[3]['jam_lapor'] === "$D1 02:00:00" && $sl[0]['batas_kirim_at'] === "$D0 09:00:00", 'Slot L: 08,14,20,02(+1 hari),08; batas kirim = jam lapor + 60 menit');
ok($jd('satpam1', $D0, 'P')['d']['berubah'] === false, 'Set ulang nilai sama = tidak berubah');
ok($jd('satpam1', date('Y-m-d', strtotime('-3 day', DASAR)), 'P')['kode'] === 'JADWAL_LAMPAU', 'Tanggal lampau ditolak');
ok($jd('satpam4', $D2, 'P')['s'] === 200, 'Input P utk D2');
$r = $jd('satpam4', $D2, 'M', ['jenis' => 'TUKAR']);
ok($r['s'] === 200 && q1("SELECT alasan FROM jadwal_perubahan ORDER BY id DESC LIMIT 1")['alasan'] === 'Tanpa catatan', 'Tukar shift: catatan opsional, tetap tercatat (FR-06)', $r['j']);
ok($r['s'] === 200 && (int) q1("SELECT COUNT(*) c FROM slot_laporan WHERE jadwal_id={$r['d']['id']}")['c'] === 3, 'Tukar P->M: slot dibuat ulang (3 slot)');
$r = $jd('satpam4', $D2, 'OFF', ['jenis' => 'SAKIT', 'alasan' => 'Sakit', 'jenis_off' => 'SAKIT']);
ok($r['s'] === 200 && (int) q1("SELECT COUNT(*) c FROM slot_laporan WHERE jadwal_id={$r['d']['id']}")['c'] === 0, 'OFF: slot dihapus');
ok((int) q1("SELECT COUNT(*) c FROM jadwal_perubahan WHERE alasan='Tanpa catatan' AND jenis='TUKAR'")['c'] === 1, 'Riwayat perubahan jadwal tersimpan');
$g = api('superadmin', 'GET', 'admin/jadwal?bulan=' . date('Y-m'), [], t($D0, '06:20'))['d'];
ok(count($g['satpam']) >= 5 && count($g['peringatan']) > 0, 'Grid bulanan + peringatan tanggal tak lengkap 1L/1P/1M (FR-07)');
// Impor Excel
$mkx = function (array $rows) use ($TMP) {
    $ss = new Spreadsheet(); $ws = $ss->getActiveSheet();
    foreach ($rows as $r => $cols) foreach ($cols as $c => $v) $ws->setCellValue([$c + 1, $r + 1], $v);
    $f = $TMP . '/impor-' . bin2hex(random_bytes(4)) . '.xlsx'; (new Xlsx($ss))->save($f); return $f;
};
$bad = $mkx([['username', $D3], ['satpam4', 'P'], ['tidakada', 'M'], ['satpam5', 'X']]);
$r = api('superadmin', 'POST', 'admin/jadwal/impor', ['form' => ['bulan' => substr($D3, 0, 7), 'berkas' => new CURLFile($bad, 'application/octet-stream', 'j.xlsx')]], t($D0, '06:21'));
ok($r['s'] === 422 && $r['kode'] === 'IMPOR_GAGAL' && count($r['j']['galat']) === 2, 'Impor dengan kesalahan: semua ditolak + daftar galat', $r['j']);
ok((int) q1("SELECT COUNT(*) c FROM jadwal WHERE tanggal='$D3'")['c'] === 0, 'Impor gagal tidak mengubah data (atomik)');
$good = $mkx([['username', $D3], ['satpam4', 'P'], ['satpam5', 'L'], ['satpam1', 'M']]);
$r = api('superadmin', 'POST', 'admin/jadwal/impor', ['form' => ['bulan' => substr($D3, 0, 7), 'berkas' => new CURLFile($good, 'application/octet-stream', 'j.xlsx')]], t($D0, '06:21'));
ok($r['s'] === 200 && $r['d']['sel_diubah'] === 3, 'Impor Excel valid: 3 sel', $r['j']);
$tp = api('superadmin', 'GET', 'admin/jadwal/template?bulan=' . date('Y-m'), [], t($D0, '06:21'));
ok($tp['s'] === 200 && str_starts_with($tp['raw'], 'PK'), 'Template Excel dapat diunduh');

// ===================================================================
section('ABSENSI MASUK (FR-08..11, BR-02/03/05)');
lg('satpam1', t($D0, '06:55')); lg('satpam3', t($D0, '06:55')); lg('satpam2', t($D0, '06:55'));
$b = beranda('satpam1', t($D0, '06:59'));
ok(aksi($b, 'ABSEN_MASUK') === null && !empty($b['info'] ?? $b['jadwal']), 'H-61 menit: tombol Absen Masuk belum bisa ditekan');
$tg = array_column($b['tugas'] ?? [], 'status', 'label');
ok(count($b['tugas'] ?? []) === 5 && $tg === ['Absen masuk' => 'NANTI', 'Patroli 08:00' => 'NANTI', 'Patroli 14:00' => 'NANTI', 'Laporan akhir' => 'NANTI', 'Absen pulang' => 'NANTI'] && $b['tugas'][0]['jam'] === '07:00' && !$b['tugas'][0]['aktif'], 'Sebelum shift: SEMUA tugas tampil (5) tetapi terkunci, dengan jam buka (Absen masuk 07:00)', $b['tugas'] ?? null);
$r = absenMasuk('satpam1', t($D0, '06:59'));
ok($r['s'] === 409 && $r['kode'] === 'BELUM_DIBUKA', 'Absen sebelum H-60 ditolak');
$b = beranda('satpam1', t($D0, '07:00'));
ok(($b['aksi_utama'][0]['kode'] ?? '') === 'ABSEN_MASUK', 'H-60: tombol raksasa ABSEN MASUK');
ok($b['tugas'][0]['status'] === 'AKTIF' && $b['tugas'][1]['status'] === 'NANTI' && $b['tugas'][1]['alasan'] === 'Terbuka pukul 08:00 (setelah absen masuk)', 'Daftar tugas: Absen masuk aktif, patroli 08:00 terkunci sampai jamnya');
$r = absenMasuk('satpam3', t($D0, '07:45'));
ok($r['s'] === 200 && $r['d']['status_waktu'] === 'TEPAT_WAKTU' && $r['d']['di_luar_area'] === false, 'Satpam3 (L) 07:45 tepat waktu');
$la = array_values(array_filter(beranda('satpam3', t($D0, '07:46'))['tugas'] ?? [], fn ($x) => $x['label'] === 'Laporan akhir'))[0] ?? null;
ok(($la['data']['pos1'] ?? null) === true, 'Pos 2: Laporan akhir dari daftar tugas juga menampilkan isian paket & foto rak', $la);
ok(q1("SELECT nilai FROM pengaturan WHERE kunci='absen.wajib_datang_menit'")['nilai'] === '0', 'Bawaan: tepat waktu sampai jam mulai shift (absen.wajib_datang_menit = 0)');
$u1 = uuid();
$r = absenMasuk('satpam1', t($D0, '08:05'), NEAR, $u1);
ok($r['s'] === 200 && $r['d']['status_waktu'] === 'TERLAMBAT_RINGAN' && $r['d']['menit_terlambat'] === 5, 'Satpam1 08:05 = terlambat ringan 5 mnt dari jam mulai shift (BR-03)', $r['j']);
$id1 = $r['d']['id'];
$r = api('satpam1', 'POST', 'satpam/absen/masuk', ['form' => NEAR + ['jadwal_id' => beranda('satpam1', t($D0, '08:06'))['jadwal']['id'], 'foto' => foto(), 'klien_uuid' => $u1]], t($D0, '08:06'));
ok($r['s'] === 200 && $r['d']['id'] === $id1, 'Kirim ulang klien_uuid sama = idempoten (tidak dobel)');
$r = absenMasuk('satpam1', t($D0, '08:07'));
ok($r['s'] === 409, 'Absen masuk kedua ditolak');
ok(q1("SELECT jarak_m FROM absensi WHERE id=$id1")['jarak_m'] > 0, 'Jarak GPS dihitung');
$acak = (int) q1("SELECT COUNT(*) c FROM cek_kehadiran WHERE pemicu='ACAK' AND status='DIJADWALKAN'")['c'];
ok($acak === 4, "Jam cek acak dibangkitkan (2/shift x 2 petugas) = $acak");
$cekRows = q("SELECT c.id,c.waktu_dijadwalkan, j.mulai_at FROM cek_kehadiran c JOIN jadwal j ON j.id=c.jadwal_id WHERE c.pemicu='ACAK' ORDER BY c.id");
ok(strtotime($cekRows[0]['waktu_dijadwalkan']) > strtotime(t($D0, '08:05')), 'Jam acak di masa depan');
$q = q("SELECT id FROM cek_kehadiran WHERE pemicu='ACAK'");
$db->query("UPDATE cek_kehadiran SET status='DIBATALKAN' WHERE pemicu='ACAK'"); // agar tidak mengganggu skenario lain
$bj = api('satpam1', 'GET', 'satpam/beranda', [], t($D0, '08:08'));
ok(!str_contains($bj['raw'], 'waktu_dijadwalkan') && !str_contains($bj['raw'], 'dijadwalkan'), 'Jam acak tidak bocor ke API satpam (FR-52)');

// ===================================================================
section('PATROLI AWAL 08.00 — langsung tanpa izin rekan (FR-17/18, TC-04/06)');
$b = beranda('satpam1', t($D0, '08:05'));
ok(($b['aksi_utama'][0]['kode'] ?? '') === 'MULAI_PATROLI' && $b['aksi_utama'][0]['aktif'], 'Beranda 08.05: tombol MULAI PATROLI langsung aktif');
ok($b['status_diri'] === 'STANDBY' && count($b['rekan']) === 1 && $b['rekan'][0]['pos'] === 'POS2', 'Status diri Jaga pos + status rekan Pos 2 tampil');
$tg = array_column($b['tugas'], 'status', 'label');
ok($tg === ['Absen masuk' => 'SELESAI', 'Patroli 08:00' => 'AKTIF', 'Patroli 14:00' => 'NANTI', 'Laporan akhir' => 'NANTI', 'Absen pulang' => 'NANTI'] && $b['tugas'][1]['kode'] === 'MULAI_PATROLI' && $b['tugas'][4]['alasan'] !== null, '08.05: patroli 08:00 aktif; patroli 14:00, laporan akhir, absen pulang tetap tampil terkunci + alasan', $b['tugas']);
ok(($b['langkah'][0]['status'] ?? '') === 'SELESAI' && ($b['langkah'][1]['label'] ?? '') === 'Patroli 08:00' && $b['langkah'][1]['status'] === 'SEKARANG' && end($b['langkah'])['label'] === 'Absen pulang', 'Checklist tugas shift: Absen masuk ✓, Patroli 08:00 = Sekarang, … Absen pulang', $b['langkah'] ?? null);
ok(!array_key_exists('izin_saya', $b) && aksi($b, 'MINTA_IZIN_PATROLI') === null && aksi($b, 'SETUJUI_STANDBY') === null, 'Tidak ada lagi tombol izin/persetujuan rekan');
$slotAwal1 = $b['aksi_utama'][0]['data']['slot_id'];
$slotLain = (int) q1("SELECT s.id FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id WHERE j.pengguna_id={$IDS['satpam3']} AND j.tanggal='$D0' AND s.jenis='AWAL'")['id'];
ok(api('satpam1', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $slotLain]], t($D0, '08:06'))['kode'] === 'SLOT_TIDAK_VALID', 'Tidak bisa memulai patroli milik orang lain');
$slotAkhir1 = (int) q1("SELECT s.id FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id WHERE j.pengguna_id={$IDS['satpam1']} AND j.tanggal='$D0' AND s.jenis='AREA'")['id'];
ok(api('satpam1', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $slotAkhir1]], t($D0, '08:06'))['kode'] === 'BELUM_WAKTUNYA', 'Patroli 14.00 belum bisa dimulai pukul 08.06');
$m = api('satpam1', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $slotAwal1]], t($D0, '08:07'));
ok($m['s'] === 201 && $m['d']['total'] === 13 && $m['d']['terisi'] === 0, 'Patroli mulai: checklist 13 titik (Pos 1)', $m['j']);
$pid1 = $m['d']['id'];
ok(api('satpam1', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $slotAwal1]], t($D0, '08:07'))['d']['id'] === $pid1, 'Tekan MULAI lagi = lanjutkan patroli yang sama (tidak dobel)');
ok($m['d']['titik'][0]['nama_titik'] === 'Swafoto berseragam di gerbang' && $m['d']['titik'][3]['unit_kode'] === 'A1', 'Urutan rute: gerbang, perimeter, communal, lalu unit A1…');
ok($m['d']['sisa_detik'] === 1800, 'Timer 30 menit berjalan');
ok($m['d']['pengingat'] === [], 'FR-20: patroli Pos 1 pukul 08.00 tanpa pengingat tutup gerbang');
ok((int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='REKAN_PATROLI' AND pengguna_id={$IDS['satpam3']}")['c'] === 1, 'Rekan hanya diberi tahu "rekan sedang patroli" (tanpa perlu menyetujui)');
$b1 = beranda('satpam1', t($D0, '08:08'));
ok(($b1['aksi_utama'][0]['kode'] ?? '') === 'LANJUT_PATROLI' && $b1['status_diri'] === 'PATROLI', 'Beranda selama patroli: LANJUTKAN PATROLI');
ok($b1['tugas'][1]['kode'] === 'LANJUT_PATROLI' && $b1['tugas'][1]['status'] === 'AKTIF' && $b1['tugas'][4]['status'] === 'TERKUNCI' && $b1['tugas'][4]['alasan'] === 'Selesaikan patroli dulu.', 'Selama patroli: LANJUTKAN aktif, absen pulang terkunci dengan alasan');
$dash = api('superadmin', 'GET', 'admin/dashboard', [], t($D0, '08:08'))['d'];
ok(($dash['pos'][0]['petugas'][0]['status'] ?? '') === 'PATROLI' && ($dash['pos'][1]['petugas'][0]['status'] ?? '') === 'STANDBY', 'Dashboard live: Pos 1 PATROLI, Pos 2 jaga pos (FR-43)');
// foto non-JPEG
$txt = $TMP . '/x.jpg'; file_put_contents($txt, 'bukan gambar');
$r = api('satpam1', 'POST', "satpam/patroli/$pid1/foto", ['form' => NEAR + ['titik_id' => $m['d']['titik'][0]['id'], 'foto' => new CURLFile($txt, 'image/jpeg', 'x.jpg')]], t($D0, '08:08'));
ok($r['s'] === 422 && $r['kode'] === 'FOTO_FORMAT', 'File non-JPEG ditolak');
$r = api('satpam1', 'POST', "satpam/patroli/$pid1/foto", ['form' => NEAR + ['titik_id' => $m['d']['titik'][0]['id']]], t($D0, '08:08'));
ok($r['s'] === 422 && $r['kode'] === 'FOTO_WAJIB', 'Tanpa foto ditolak (tak ada jalur selain kamera)');
uploadTitik('satpam1', $pid1, array_slice($m['d']['titik'], 0, 12), t($D0, '08:10'));
$r = api('satpam1', 'POST', "satpam/patroli/$pid1/selesai", ['json' => ['kondisi' => 'AMAN', 'paket_belum_diambil' => 0]], t($D0, '08:20'));
ok($r['s'] === 422 && $r['kode'] === 'TITIK_BELUM_LENGKAP' && count($r['j']['belum']) === 1, 'TC-04: 12/13 foto -> Selesai ditolak, titik kurang disebut', $r['j']);
uploadTitik('satpam1', $pid1, array_slice($m['d']['titik'], 12), t($D0, '08:21'));
$r = api('satpam1', 'POST', "satpam/patroli/$pid1/selesai", ['json' => ['kondisi' => 'ADA_TEMUAN', 'narasi' => 'pendek']], t($D0, '08:22'));
ok($r['s'] === 422 && $r['kode'] === 'NARASI_WAJIB', 'TC-06: ADA TEMUAN tanpa narasi >=20 karakter ditolak');
$r = api('satpam1', 'POST', "satpam/patroli/$pid1/selesai", ['json' => ['kondisi' => 'ADA_TEMUAN', 'narasi' => 'Lampu jalan dekat A3 mati sejak malam, sudah dilaporkan ke teknisi.']], t($D0, '08:22'));
ok($r['s'] === 422 && $r['kode'] === 'FOTO_TEMUAN_WAJIB', 'ADA TEMUAN tanpa foto tambahan ditolak');
$r = api('satpam1', 'POST', "satpam/patroli/$pid1/selesai", ['json' => ['kondisi' => 'AMAN']], t($D0, '08:22'));
ok($r['s'] === 422 && $r['kode'] === 'PAKET_WAJIB', 'Pos 1: jumlah paket (angka) wajib');
$r = api('satpam1', 'POST', "satpam/patroli/$pid1/selesai", ['json' => ['kondisi' => 'AMAN', 'paket_belum_diambil' => 3, 'perlengkapan' => ['senter' => true, 'HT' => true], 'klien_uuid' => uuid()]], t($D0, '08:25'));
ok($r['s'] === 200 && $r['d']['status_waktu'] === 'TEPAT_WAKTU' && $r['d']['jenis'] === 'AWAL', 'Patroli AMAN tanpa mengetik -> LAPORAN AWAL tepat waktu (NFR-07)', $r['j']);
$lap1 = $r['d']['laporan_id'];
ok(beranda('satpam1', t($D0, '08:26'))['status_diri'] === 'STANDBY', 'Setelah patroli selesai status kembali Jaga pos');
$r = api('satpam1', 'POST', "satpam/patroli/$pid1/foto", ['form' => NEAR + ['titik_id' => $m['d']['titik'][0]['id'], 'foto' => foto()]], t($D0, '08:26'));
ok($r['s'] === 409, 'Foto setelah patroli selesai ditolak');
$r = api('satpam1', 'POST', "satpam/laporan/$lap1/catatan", ['json' => ['narasi' => 'Koreksi: paket sebenarnya 4.', 'klien_uuid' => uuid()]], t($D0, '08:30'));
ok($r['s'] === 201, 'Catatan tambahan bertanda waktu diterima (FR-24)');
$err = ''; try { $db->query("UPDATE laporan SET kondisi='ADA_TEMUAN' WHERE id=$lap1"); } catch (mysqli_sql_exception $e) { $err = $e->getMessage(); }
ok(str_contains($err, 'LAPORAN_IMMUTABLE'), 'Laporan tidak bisa diubah (trigger DB) — BR-11');
$err = ''; try { $db->query("DELETE FROM laporan WHERE id=$lap1"); } catch (mysqli_sql_exception $e) { $err = $e->getMessage(); }
ok(str_contains($err, 'LAPORAN_IMMUTABLE'), 'Laporan tidak bisa dihapus (trigger DB)');
ok(api('satpam2', 'POST', "satpam/laporan/$lap1/catatan", ['json' => ['narasi' => 'bukan pemilik']], t($D0, '08:31'))['s'] === 404, 'Catatan tambahan hanya oleh pemilik laporan');

section('PATROLI 14.00 — giliran Pos 1 dulu + terlambat (TC-07, TC-08)');
lg('satpam3', t($D0, '14:00')); lg('satpam1', t($D0, '14:00'));
$b3 = beranda('satpam3', t($D0, '14:10')); $a = aksi($b3, 'MULAI_PATROLI');
$tg3 = array_values(array_filter($b3['tugas'], fn ($x) => $x['label'] === 'Patroli 14:00'))[0] ?? [];
ok($a && $a['aktif'] === false && str_contains((string) $a['alasan'], 'Pos 1 patroli dulu') && $tg3['status'] === 'TUNGGU' && $tg3['data']['giliran'] === 'TUNGGU_POS1' && $tg3['data']['buka_otomatis_at'] === null, 'Giliran: Pos 2 pukul 14.10 menunggu Pos 1 (tombol terkunci)', [$a, $tg3]);
ok(api('satpam3', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $tg3['data']['slot_id'] ?? 0]], t($D0, '14:10'))['kode'] === 'TUNGGU_POS1', 'Giliran: server menolak Pos 2 mulai sebelum Pos 1');
$a1 = aksi(beranda('satpam1', t($D0, '14:12')), 'MULAI_PATROLI');
$m1 = api('satpam1', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $a1['data']['slot_id'] ?? 0]], t($D0, '14:12'));
$tg3 = array_values(array_filter(beranda('satpam3', t($D0, '14:13'))['tugas'], fn ($x) => $x['label'] === 'Patroli 14:00'))[0] ?? [];
ok($m1['s'] === 201 && $tg3['status'] === 'TUNGGU' && $tg3['data']['giliran'] === 'REKAN_PATROLI' && str_contains($tg3['alasan'], 'sedang patroli sejak pukul 14.12'), 'Giliran: saat Pos 1 patroli, Pos 2 melihat "sedang patroli, tunggu"', $tg3);
ok(api('satpam3', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $tg3['data']['slot_id'] ?? 0]], t($D0, '14:13'))['kode'] === 'REKAN_PATROLI', 'Giliran: dua satpam tidak bisa patroli bersamaan');
uploadTitik('satpam1', $m1['d']['id'], $m1['d']['titik'], t($D0, '14:12'));
$pp = ['a' => $a1, 'm' => $m1, 'pid' => $m1['d']['id'], 'r' => api('satpam1', 'POST', "satpam/patroli/{$m1['d']['id']}/selesai", ['json' => ['kondisi' => 'AMAN', 'paket_belum_diambil' => 2, 'klien_uuid' => uuid()]], t($D0, '14:30'))];

ok($pp['r']['s'] === 200 && $pp['r']['d']['status_waktu'] === 'TEPAT_WAKTU' && $pp['r']['d']['jenis'] === 'AREA', 'Pos 1 patroli 14.00 selesai (LAPORAN AREA)', $pp['r']['j']);
ok(($pp['m']['d']['pengingat'][0]['kode'] ?? '') === 'TUTUP_GERBANG' && str_contains($pp['m']['d']['pengingat'][0]['isi'], '14.00'), 'FR-20: mulai patroli Pos 1 pukul 14.00 menampilkan pengingat tutup gerbang', $pp['m']['d']['pengingat'] ?? null);
ok(($pp['m']['d']['jam_lapor'] ?? '') === t($D0, '14:00') && api('satpam1', 'GET', "satpam/patroli/{$pp['pid']}", [], t($D0, '14:31'))['d']['pengingat'][0]['kode'] === 'TUTUP_GERBANG', 'FR-20: pengingat juga ada saat membuka ulang patroli');
$a = aksi(beranda('satpam3', t($D0, '14:31')), 'MULAI_PATROLI');
ok($a && $a['aktif'] === true, 'Giliran: setelah Pos 1 selesai, tombol patroli Pos 2 aktif');
$tk = tick(t($D0, '14:46'));
ok(q1("SELECT s.status FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id WHERE j.pengguna_id={$IDS['satpam3']} AND j.tanggal='$D0' AND s.jenis='AWAL'")['status'] === 'TIDAK_DIKIRIM', 'Slot AWAL 08.00 Pos 2 yang lewat 60 menit = TIDAK_DIKIRIM (TC-08)');
$l3 = beranda('satpam3', t($D0, '14:47'))['langkah'];
ok(($l3[1]['label'] ?? '') === 'Patroli 08:00' && $l3[1]['status'] === 'TERLEWAT' && $l3[2]['status'] === 'SEKARANG', 'Checklist: patroli 08:00 Terlewat, patroli 14:00 Sekarang', $l3);
$pp = patroliPenuh('satpam3', t($D0, '15:01:30'), t($D0, '15:05'), 'AMAN', 0);
ok($pp['r']['s'] === 200 && $pp['r']['d']['status_waktu'] === 'TERLAMBAT' && $pp['r']['d']['menit_terlambat'] === 5, 'TC-07: LAPORAN AREA 14.00 dikirim 15.05 = Terlambat', $pp['r']['j']);
ok((int) q1("SELECT terlalu_singkat FROM patroli WHERE id={$pp['pid']}")['terlalu_singkat'] === 1, 'Patroli < 10 menit ditandai untuk tinjauan (BR-09)');
ok($pp['m']['d']['pengingat'] === [], 'FR-20: patroli Pos 2 pukul 14.00 tanpa pengingat tutup gerbang (khusus Pos 1)');
$tj = api('superadmin', 'GET', 'admin/tinjauan', [], t($D0, '15:10'))['d'];
ok(count($tj['patroli']) === 1, 'Antrean tinjauan memuat patroli singkat');
$db15 = api('superadmin', 'GET', 'admin/dashboard', [], t($D0, '15:10'))['d'];
$ibP = array_values(array_filter($db15['inbox'] ?? [], fn ($x) => $x['kunci'] === 'patroli:' . $pp['pid']));
ok(count($ibP) === 1 && $ibP[0]['tipe'] === 'tinjau' && $ibP[0]['kode'] === 'T-06', 'Beranda "Perlu tindakan": patroli singkat masuk kotak masuk (aksi T-06)', $ibP);
ok(count($db15['minggu']['hari']) === 7 && end($db15['minggu']['hari'])['tanggal'] === $D0 && end($db15['minggu']['hari'])['tepat'] + end($db15['minggu']['hari'])['telat'] >= 2, 'Beranda: kehadiran 7 hari (hari ini terhitung)', $db15['minggu']);
ok($db15['hari_ini']['laporan_jatuh_tempo'] >= 3 && $db15['hari_ini']['laporan_masuk'] >= 2 && count($db15['nilai']['satpam'][0]['aspek']) === 5 && isset($db15['nilai']['berakhir']), 'Beranda: ringkasan hari ini + aspek nilai + akhir periode', $db15['hari_ini']);
$pidPos2 = $pp['pid'];

section('PENCARIAN FOTO PER UNIT (FR-51, TC-16)');
$r = api('superadmin', 'GET', "admin/foto-unit?unit=A1&dari=$D0&sampai=$D0", [], t($D0, '15:11'));
ok($r['s'] === 200 && $r['d']['jumlah'] === 2 && $r['d']['foto'][0]['jam'] === '08:08' || $r['d']['jumlah'] === 2, 'Unit A1: foto per patroli tampil berurutan', array_column($r['d']['foto'] ?? [], 'jam'));
$jam = array_column($r['d']['foto'] ?? [], 'diambil_at');
$sorted = $jam; sort($sorted);
ok($jam === $sorted, 'Urut menurut jam pengambilan');
$r = api('superadmin', 'GET', "admin/foto-unit?unit=B12A&dari=$D0&sampai=$D0", [], t($D0, '15:11'));
ok($r['d']['jumlah'] === 1 && $r['d']['foto'][0]['pos'] === 'POS2', 'Unit B12A: 1 foto dari patroli Pos 2');
$fid = $r['d']['foto'][0]['berkas_id'];
$rb = api('superadmin', 'GET', "berkas/$fid", [], t($D0, '15:12'));
ok($rb['s'] === 200 && str_contains($rb['hdr'], 'image/jpeg') && strlen($rb['raw']) > 1000, 'Superadmin dapat melihat foto (berotorisasi)');
ok(api('satpam1', 'GET', "berkas/$fid", [], t($D0, '15:12'))['s'] === 403, 'Satpam lain tak bisa melihat foto orang lain');
ok(http('GET', "berkas/$fid")['s'] === 401, 'Tanpa login tak bisa melihat foto');
// Arah tampil foto: tersimpan permanen, file asli utuh
$h0 = q1("SELECT sha256, path_relatif, rotasi FROM berkas WHERE id=$fid");
ok($h0['rotasi'] == 0 && preg_match('/X-Rotasi: 0/i', $rb['hdr']) === 1, 'Foto baru: arah tampil 0');
$rp = api('superadmin', 'POST', "admin/berkas/$fid/putar", ['json' => ['rotasi' => 270]], t($D0, '15:12'));
$rb2 = api('superadmin', 'GET', "berkas/$fid", [], t($D0, '15:12'));
ok($rp['s'] === 200 && preg_match('/X-Rotasi: 270/i', $rb2['hdr']) === 1 && $rb2['raw'] === $rb['raw'], 'Superadmin memutar foto: arah tersimpan, isi file asli tidak berubah');
preg_match('/^ETag: (.+?)\r?$/mi', $rb['hdr'], $e1);
preg_match('/^ETag: (.+?)\r?$/mi', $rb2['hdr'], $e2);
ok(! empty($e1[1]) && ! empty($e2[1]) && $e1[1] !== $e2[1], 'ETag berubah saat foto diputar (salinan lama tidak dipakai)', [$e1, $e2]);
$h1 = q1("SELECT sha256, path_relatif, rotasi FROM berkas WHERE id=$fid");
ok($h1['rotasi'] == 270 && $h1['sha256'] === $h0['sha256'] && $h1['path_relatif'] === $h0['path_relatif'], 'Hash & lokasi berkas tetap');
ok(q1("SELECT COUNT(*) n FROM audit_log WHERE aksi='FOTO_DIPUTAR'")['n'] == 1, 'Pemutaran foto tercatat di audit');
ok(api('superadmin', 'POST', "admin/berkas/$fid/putar", ['json' => ['rotasi' => 45]], t($D0, '15:12'))['s'] === 422, 'Arah selain 0/90/180/270 ditolak');
ok(api('satpam1', 'POST', "admin/berkas/$fid/putar", ['json' => ['rotasi' => 90]], t($D0, '15:12'))['s'] === 403, 'Satpam tidak bisa memutar foto tersimpan');
ok(api('superadmin', 'POST', 'admin/berkas/99999999/putar', ['json' => ['rotasi' => 90]], t($D0, '15:12'))['s'] === 404, 'Putar foto yang tidak ada: 404');
$info = q1("SELECT ukuran_byte, LENGTH(sha256) h, tertunda, diterima_at FROM berkas WHERE id=$fid");
ok($info['h'] == 64 && $info['ukuran_byte'] > 0, 'Foto tersimpan dengan sha256 + stempel server');

// ===================================================================
section('LAPORAN AKHIR & SERAH TERIMA 20.00 — P → M, pulang tanpa menunggu pengganti (FR-26..28, TC-09, TC-11)');
ok(aksi(beranda('satpam1', t($D0, '18:30')), 'KIRIM_LAPORAN_AKHIR') === null, '18.30: Laporan Akhir belum dibuka');
ok(api('satpam1', 'POST', 'satpam/serah-terima', ['form' => ['kejadian' => 'x']], t($D0, '18:30'))['kode'] === 'BELUM_WAKTUNYA', 'Kirim Laporan Akhir terlalu awal ditolak');
ok(aksi(beranda('satpam1', t($D0, '19:05')), 'KIRIM_LAPORAN_AKHIR') !== null, '19.05: Laporan Akhir dibuka 60 menit sebelum shift selesai (walau pengganti belum datang)');
lg('satpam2', t($D0, '19:30')); lg('satpam1', t($D0, '19:30')); lg('satpam3', t($D0, '19:30')); lg('superadmin', t($D0, '19:30'));
$b2 = beranda('satpam2', t($D0, '19:30'));
ok(($b2['aksi_utama'][0]['kode'] ?? '') === 'ABSEN_MASUK', 'Petugas Malam: ABSEN MASUK terbuka 19.30');
$r = absenMasuk('satpam2', t($D0, '19:45'), FAR);
ok($r['s'] === 200 && $r['d']['di_luar_area'] === true && $r['d']['status_waktu'] === 'TEPAT_WAKTU' && $r['d']['jarak_m'] > 300, 'TC-11: absen 400 m = tercatat, ditandai "di luar area"', $r['j']);
$absLuar = $r['d']['id'];
ok(q1("SELECT tinjauan_status FROM absensi WHERE id=$absLuar")['tinjauan_status'] === 'MENUNGGU', 'Masuk antrean tinjauan (tidak ditolak)');
$tj = api('superadmin', 'GET', 'admin/tinjauan', [], t($D0, '19:46'))['d'];
ok(count($tj['absensi']) === 1, 'Antrean tinjauan memuat absen di luar area');
$r = api('superadmin', 'POST', "admin/tinjauan/absensi/$absLuar", ['json' => ['keputusan' => 'TERIMA', 'catatan' => 'GPS HP meleset']], t($D0, '19:47'));
ok($r['s'] === 200 && q1("SELECT tinjauan_status FROM absensi WHERE id=$absLuar")['tinjauan_status'] === 'DITERIMA', 'Superadmin menerima absen di luar area');
ok(aksi(beranda('satpam1', t($D0, '19:46')), 'KIRIM_LAPORAN_AKHIR') !== null, 'Petugas Pagi: tombol KIRIM LAPORAN AKHIR');
$r = api('satpam1', 'POST', 'satpam/absen/pulang', ['form' => NEAR + ['foto' => foto()]], t($D0, '19:46'));
ok($r['s'] === 409 && $r['kode'] === 'PULANG_TERKUNCI' && str_contains($r['j']['pesan'], 'LAPORAN AKHIR'), 'TC-09: Absen Pulang terkunci sebelum Laporan Akhir', $r['j']);
$r = api('satpam1', 'POST', 'satpam/serah-terima', ['form' => ['paket_masuk' => 5, 'paket_diambil' => 3, 'paket_sisa' => 4, 'pintu_kamar_dibukakan' => 1]], t($D0, '19:47'));
ok($r['s'] === 422 && $r['kode'] === 'FOTO_RAK_WAJIB', 'Pos 1: foto rak paket wajib');
$r = api('satpam1', 'POST', 'satpam/serah-terima', ['form' => ['paket_masuk' => 5, 'foto_rak' => foto()]], t($D0, '19:47'));
ok($r['s'] === 422 && $r['kode'] === 'ANGKA_WAJIB', 'Pos 1: angka paket/pintu kamar wajib');
$r = api('satpam1', 'POST', 'satpam/serah-terima', ['form' => ['paket_masuk' => 5, 'paket_diambil' => 3, 'paket_sisa' => 4, 'pintu_kamar_dibukakan' => 1, 'jumlah_tamu' => 7, 'kejadian' => 'Tidak ada', 'pesan' => 'Lampu A3 mati', 'foto_rak' => foto()]], t($D0, '19:47'));
ok($r['s'] === 422 && $r['kode'] === 'INVENTARIS_WAJIB', 'Cek inventaris pos wajib di Laporan Akhir', $r['j']);
$r = api('satpam1', 'POST', 'satpam/serah-terima', ['form' => ['paket_masuk' => 5, 'paket_diambil' => 3, 'paket_sisa' => 4, 'pintu_kamar_dibukakan' => 1, 'jumlah_tamu' => 7, 'kejadian' => 'Tidak ada', 'pesan' => 'Lampu A3 mati', 'foto_rak' => foto(), 'inventaris' => inv('POS1', ['Kursi' => ['HILANG', 1, 'x']])]], t($D0, '19:47'));
ok($r['s'] === 422 && $r['kode'] === 'INVENTARIS_KONDISI', 'Kondisi inventaris tak dikenal ditolak', $r['j']);
$r = api('satpam1', 'POST', 'satpam/serah-terima', ['form' => ['paket_masuk' => 5, 'paket_diambil' => 3, 'paket_sisa' => 4, 'pintu_kamar_dibukakan' => 1, 'jumlah_tamu' => 7, 'kejadian' => 'Tidak ada', 'pesan' => 'Lampu A3 mati', 'foto_rak' => foto(), 'inventaris' => inv('POS1', ['Keranjang paket' => ['KURANG', 4, '']])]], t($D0, '19:47'));
ok($r['s'] === 422 && $r['kode'] === 'INVENTARIS_CATATAN', 'KURANG: satpam tidak mengisi jumlah (ditentukan Superadmin), cukup catatan', $r['j']);
$r = api('satpam1', 'POST', 'satpam/serah-terima', ['form' => ['paket_masuk' => 5, 'paket_diambil' => 3, 'paket_sisa' => 4, 'pintu_kamar_dibukakan' => 1, 'jumlah_tamu' => 7, 'kejadian' => 'Tidak ada', 'pesan' => 'Lampu A3 mati', 'foto_rak' => foto(), 'inventaris' => inv('POS1', ['Kipas' => ['RUSAK', 1, '']])]], t($D0, '19:47'));
ok($r['s'] === 422 && $r['kode'] === 'INVENTARIS_CATATAN', 'Barang rusak/kurang wajib catatan', $r['j']);
$r = api('satpam1', 'POST', 'satpam/serah-terima', ['form' => ['paket_masuk' => 5, 'paket_diambil' => 3, 'paket_sisa' => 4, 'pintu_kamar_dibukakan' => 1, 'jumlah_tamu' => 7, 'kejadian' => 'Tidak ada', 'pesan' => 'Lampu A3 mati', 'foto_rak' => foto(), 'klien_uuid' => uuid(), 'inventaris' => inv('POS1', ['Keranjang paket' => ['KURANG', 3, 'Satu dipinjam warga A2'], 'Kipas' => ['RUSAK', 1, 'Baling-baling patah']])]], t($D0, '19:48'));
ok($r['s'] === 201 && $r['d']['status'] === 'MENUNGGU', 'LAPORAN AKHIR terkirim');
$stId = $r['d']['id'];
$r = api('satpam1', 'POST', 'satpam/serah-terima', ['form' => ['paket_masuk' => 5, 'paket_diambil' => 3, 'paket_sisa' => 4, 'pintu_kamar_dibukakan' => 1, 'foto_rak' => foto(), 'inventaris' => inv('POS1')]], t($D0, '19:49'));
ok($r['s'] === 409, 'Laporan Akhir tidak bisa dikirim dua kali');
$ab = aksi(beranda('satpam1', t($D0, '19:49')), 'ABSEN_PULANG');
ok($ab && $ab['aktif'] === true && aksi(beranda('satpam1', t($D0, '19:49')), 'KIRIM_LAPORAN_AKHIR') === null, 'Sesudah Laporan Akhir: ABSEN PULANG langsung aktif (pengganti sudah datang, tak perlu menunggu DITERIMA)');
$r = api('satpam1', 'POST', 'satpam/absen/pulang', ['form' => NEAR + ['foto' => foto(), 'klien_uuid' => uuid()]], t($D0, '19:50'));
ok($r['s'] === 200 && $r['d']['jenis'] === 'PULANG', 'Absen pulang berhasil tanpa menunggu petugas baru menekan DITERIMA');
ok(q1("SELECT j.status FROM jadwal j WHERE j.pengguna_id={$IDS['satpam1']} AND j.tanggal='$D0'")['status'] === 'SELESAI', 'Jadwal satpam1 = SELESAI');
ok(beranda('satpam1', t($D0, '19:51'))['status_diri'] === null, 'Beranda satpam1 tidak lagi bertugas');
ok(api('satpam1', 'POST', 'satpam/absen/pulang', ['form' => NEAR + ['foto' => foto()]], t($D0, '19:52'))['s'] === 409, 'Absen pulang dua kali ditolak');
$b2 = beranda('satpam2', t($D0, '19:52'));
ok(($b2['aksi_utama'][0]['kode'] ?? '') === 'TERIMA_SERAH_TERIMA', 'Petugas baru: CEK & TERIMA SERAH TERIMA');
$info = api('satpam2', 'GET', 'satpam/serah-terima', [], t($D0, '19:52'))['d']['sebagai_baru'];
ok($info['paket_sisa'] === 4 && $info['pesan'] === 'Lampu A3 mati' && $info['foto_rak_berkas_id'] > 0, 'Ringkasan serah terima tampil utk penerima');
$nInv = (int) q1("SELECT COUNT(*) c FROM inventaris_pos i JOIN pos p ON p.id=i.pos_id WHERE p.kode='POS1' AND i.aktif=1")['c'];
$kr = array_values(array_filter($info['perlengkapan'] ?? [], fn ($b) => $b['nama'] === 'Keranjang paket'))[0] ?? [];
ok(count($info['perlengkapan'] ?? []) === $nInv && ($kr['kondisi'] ?? '') === 'KURANG' && $kr['ada'] === null && $kr['standar'] === 4, 'Penerima melihat hasil cek inventaris (snapshot)', $info['perlengkapan'] ?? null);
$nt = q1("SELECT judul, isi FROM notifikasi WHERE tipe='INVENTARIS_BERMASALAH' AND pengguna_id={$IDS['superadmin']} ORDER BY id DESC LIMIT 1");
ok($nt && str_contains($nt['judul'], '2 tidak sesuai') && str_contains($nt['isi'], 'Kipas'), 'Superadmin dinotifikasi inventaris kurang/rusak', $nt);
ok((int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='INVENTARIS_BERMASALAH' AND pengguna_id={$IDS['satpam2']}")['c'] === 0, 'Notif inventaris hanya untuk Superadmin');
ok(api('satpam2', 'GET', 'berkas/' . $info['foto_rak_berkas_id'], [], t($D0, '19:52'))['s'] === 200, 'Penerima dapat melihat foto rak paket');
$r = api('satpam2', 'POST', "satpam/serah-terima/$stId/konfirmasi", ['json' => ['status' => 'DITERIMA_DENGAN_CATATAN']], t($D0, '19:53'));
ok($r['s'] === 422 && $r['kode'] === 'CATATAN_WAJIB', 'DITERIMA DENGAN CATATAN wajib narasi');
ok(api('satpam3', 'POST', "satpam/serah-terima/$stId/konfirmasi", ['json' => ['status' => 'DITERIMA']], t($D0, '19:53'))['s'] === 404, 'Orang lain tak bisa menerima serah terima');
// Patroli AWAL 20.00 tidak terkunci oleh serah terima
$b2 = beranda('satpam2', t($D0, '20:01'));
ok(aksi($b2, 'MULAI_PATROLI') !== null && aksi($b2, 'TERIMA_SERAH_TERIMA') !== null, '20.01: MULAI PATROLI dan TERIMA SERAH TERIMA tampil berdampingan (tidak saling mengunci)');
$m = api('satpam2', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => aksi($b2, 'MULAI_PATROLI')['data']['slot_id']]], t($D0, '20:02'));
ok($m['s'] === 201, 'Petugas baru boleh patroli walau serah terima belum diterima', $m['j']);
$r = api('satpam2', 'POST', "satpam/serah-terima/$stId/konfirmasi", ['json' => ['status' => 'DITERIMA_DENGAN_CATATAN', 'catatan' => 'Lampu A3 mati, sudah saya cek.']], t($D0, '20:03'));
ok($r['s'] === 200 && $r['d']['status'] === 'DITERIMA_DENGAN_CATATAN', 'Petugas baru: DITERIMA DENGAN CATATAN');
ok((int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='SERAH_TERIMA_CATATAN' AND pengguna_id={$IDS['superadmin']}")['c'] === 1, 'Diterima dengan catatan: Superadmin dinotifikasi');
uploadTitik('satpam2', $m['d']['id'], $m['d']['titik'], t($D0, '20:05'));
$r = api('satpam2', 'POST', 'satpam/patroli/' . $m['d']['id'] . '/selesai', ['json' => ['kondisi' => 'ADA_TEMUAN', 'narasi' => 'Pintu pagar samping A6 tidak terkunci, sudah dikunci dan dilaporkan.', 'paket_belum_diambil' => 4]], t($D0, '20:06'));
ok($r['s'] === 422 && $r['kode'] === 'FOTO_TEMUAN_WAJIB', 'Temuan wajib foto tambahan');
$ft = api('satpam2', 'POST', 'satpam/patroli/' . $m['d']['id'] . '/foto', ['form' => NEAR + ['jenis' => 'TEMUAN', 'foto' => foto(), 'klien_uuid' => uuid()]], t($D0, '20:07'));
ok($ft['s'] === 200 && count($ft['d']['foto_temuan']) === 1, 'Foto tambahan temuan tersimpan');
$r = api('satpam2', 'POST', 'satpam/patroli/' . $m['d']['id'] . '/selesai', ['json' => ['kondisi' => 'ADA_TEMUAN', 'narasi' => 'Pintu pagar samping A6 tidak terkunci, sudah dikunci dan dilaporkan.', 'paket_belum_diambil' => 4, 'klien_uuid' => uuid()]], t($D0, '20:25'));
ok($r['s'] === 200 && $r['d']['jenis'] === 'AWAL' && $r['d']['status_waktu'] === 'TEPAT_WAKTU', 'LAPORAN AWAL petugas baru terkirim (ADA TEMUAN lengkap)', $r['j']);
ok((int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='PATROLI_ADA_TEMUAN' AND pengguna_id={$IDS['superadmin']}")['c'] === 1, 'Superadmin dinotifikasi ADA TEMUAN');
$err = ''; try { $db->query("UPDATE absensi SET waktu_server='2000-01-01 00:00:00' WHERE id=$absLuar"); } catch (mysqli_sql_exception $e) { $err = $e->getMessage(); }
ok(str_contains($err, 'ABSENSI_BUKTI_IMMUTABLE'), 'Bukti absensi tak bisa diubah di DB');

section('TICK — slot tak dikirim (FR-23, TC-08)');
$tk = tick(t($D0, '21:01'));
$s20 = q1("SELECT s.status FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id WHERE j.pengguna_id={$IDS['satpam3']} AND j.tanggal='$D0' AND s.jenis='AREA' AND s.jam_lapor='$D0 20:00:00'");
ok($s20['status'] === 'TIDAK_DIKIRIM', 'Slot AREA 20.00 Pos 2 tak dikirim -> TIDAK_DIKIRIM', $tk);
$sA = q1("SELECT s.status FROM slot_laporan s WHERE s.jadwal_id=(SELECT id FROM jadwal WHERE pengguna_id={$IDS['satpam1']} AND tanggal='$D0') AND s.jenis='AKHIR'");
ok($sA['status'] === 'TEPAT_WAKTU', 'Slot AKHIR yang terkirim tidak berubah');

// ===================================================================
section('CEK KEHADIRAN ACAK (FR-52..54, TC-18/19)');
lg('satpam2', t($D0, '21:05')); lg('satpam3', t($D0, '21:05')); lg('superadmin', t($D0, '21:05'));
$acKeep = q1("SELECT c.id FROM cek_kehadiran c JOIN jadwal j ON j.id=c.jadwal_id WHERE c.pemicu='ACAK' AND j.pengguna_id={$IDS['satpam2']} AND NOT EXISTS (SELECT 1 FROM cek_kehadiran_target t WHERE t.cek_id=c.id) ORDER BY c.id LIMIT 1"); // yang belum pernah terpicu
$db->query("UPDATE cek_kehadiran SET status='DIBATALKAN' WHERE pemicu='ACAK' AND id<>{$acKeep['id']}"); $db->query("UPDATE cek_kehadiran SET waktu_dijadwalkan='" . t($D0, '21:30') . "' WHERE id={$acKeep['id']}"); // deterministik: jam acak acak tidak boleh ikut terpicu
$r = api('superadmin', 'POST', 'admin/cek-kehadiran', ['json' => ['catatan' => 'uji']], t($D0, '21:10'));
ok($r['s'] === 201 && $r['d']['target'] === 2, 'Superadmin memicu cek manual: 2 petugas bertugas', $r['j']);
$b2 = beranda('satpam2', t($D0, '21:11'));
ok(($b2['aksi_utama'][0]['kode'] ?? '') === 'CEK_KEHADIRAN' && $b2['cek_kehadiran']['sisa_detik'] > 0, 'TC-19: CEK KEHADIRAN menimpa semua tombol lain (+hitung mundur)');
$r = api('satpam2', 'POST', 'satpam/kendala', ['json' => ['jenis' => 'SINYAL', 'narasi' => 'uji gerbang cek']], t($D0, '21:11'));
ok($r['s'] === 423 && $r['kode'] === 'CEK_KEHADIRAN_AKTIF', 'Endpoint lain diblokir (423) selama cek aktif');
$tid = $b2['cek_kehadiran']['target_id'];
$r = api('satpam2', 'POST', "satpam/cek-kehadiran/$tid/respons", ['form' => NEAR + ['foto' => foto(), 'klien_uuid' => uuid()]], t($D0, '21:15'));
ok($r['s'] === 200 && $r['d']['status'] === 'DIRESPONS' && $r['d']['lama_respons_detik'] === 300, 'Respons swafoto+GPS tercatat, lama respons 300 dtk', $r['j']);
ok(beranda('satpam2', t($D0, '21:16'))['cek_kehadiran'] === null, 'Overlay hilang setelah merespons');
$r = api('satpam2', 'POST', "satpam/cek-kehadiran/$tid/respons", ['form' => NEAR + ['foto' => foto()]], t($D0, '21:16'));
ok($r['s'] === 409, 'Respons ganda ditolak');
$tid3 = beranda('satpam3', t($D0, '21:12'))['cek_kehadiran']['target_id'];
api('satpam3', 'POST', "satpam/cek-kehadiran/$tid3/tampil", ['json' => []], t($D0, '21:12')); // bukti layar cek tampil -> T-20 otomatis
$r = api('satpam3', 'POST', "satpam/cek-kehadiran/$tid3/respons", ['form' => NEAR + ['foto' => foto()]], t($D0, '21:21'));
ok($r['s'] === 410, 'Respons setelah 10 menit ditolak (410)');
ok(api('satpam3', 'POST', 'satpam/kendala', ['json' => ['jenis' => 'HP_MATI', 'narasi' => 'HP kehabisan baterai tadi']], t($D0, '21:22'))['s'] === 201, 'Setelah batas lewat, gerbang lepas; Lapor Kendala tercatat');
$tk = tick(t($D0, '21:22'));
ok(($tk['cek']['terlewat'] ?? 0) === 1 && q1("SELECT status FROM cek_kehadiran_target WHERE id=$tid3")['status'] === 'TERLEWAT', 'TC-18: tak merespons -> TERLEWAT', $tk);
ok((int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='CEK_TERLEWAT' AND pengguna_id={$IDS['superadmin']}")['c'] === 1, 'Superadmin dinotifikasi cek terlewat');
// Cek acak jatuh tempo oleh tick
$ac = $acKeep;
$db->query("UPDATE cek_kehadiran SET status='DIJADWALKAN', waktu_dijadwalkan='" . t($D0, '21:30') . "' WHERE id={$ac['id']}");
$tk = tick(t($D0, '21:31'));
ok(($tk['cek']['dipicu'] ?? 0) === 1 && (int) q1("SELECT COUNT(*) c FROM cek_kehadiran_target WHERE cek_id={$ac['id']} AND status='MENUNGGU'")['c'] === 1, 'Cek ACAK jatuh tempo dipicu oleh tick', $tk);
$rb2 = api('satpam2', 'GET', 'satpam/beranda', [], t($D0, '21:32')); $b2 = $rb2['d'] ?? [];
$r = api('satpam2', 'POST', 'satpam/cek-kehadiran/' . ($b2['cek_kehadiran']['target_id'] ?? 0) . '/respons', ['form' => FAR + ['foto' => foto()]], t($D0, '21:33'));
ok($r['s'] === 200 && $r['d']['di_luar_area'] === true, 'Respons di luar radius ditandai untuk ditinjau', $r['j'] ?? $b2);
$cr = api('superadmin', 'GET', 'admin/cek-kehadiran', [], t($D0, '21:34'))['d'];
ok(count($cr) === 3 && !empty(array_filter($cr, fn ($c) => $c['status'] === 'TERLEWAT')), 'Riwayat cek kehadiran (Superadmin)');
$cu = api('superadmin', 'POST', 'admin/cek-kehadiran', ['json' => []], t($D0, '21:40'));
ok($cu['s'] === 201 && $cu['d']['target'] === 2 && q1("SELECT judul, isi FROM notifikasi WHERE tipe='CEK_KEHADIRAN' ORDER BY id DESC LIMIT 1") === ['judul' => 'Cek kehadiran', 'isi' => 'Ambil swafoto di aplikasi sebelum 21.50.'], 'Teks notifikasi cek kehadiran: pendek & jelas', $cu['j']);
$ub = api('superadmin', 'POST', "admin/cek-kehadiran/{$cu['d']['id']}/batal", ['json' => []], t($D0, '21:40'));
ok($ub['s'] === 200 && $ub['d']['dibatalkan'] === 2 && q1("SELECT status FROM cek_kehadiran WHERE id={$cu['d']['id']}")['status'] === 'DIBATALKAN' && !q1("SELECT 1 FROM notifikasi WHERE kunci_ganti='cek:{$cu['d']['id']}'") && beranda('satpam2', t($D0, '21:41'))['cek_kehadiran'] === null, 'Urungkan cek kehadiran: target & notifikasinya ditarik, overlay satpam hilang', $ub['j']);
ok(api('superadmin', 'POST', "admin/cek-kehadiran/{$acKeep['id']}/batal", ['json' => []], t($D0, '21:41'))['kode'] === 'BUKAN_MANUAL', 'Cek acak tidak bisa diurungkan');

// ===================================================================
section('MODE SINYAL LEMAH — antrean HP, ditandai tertunda (FR-49) + tutup gerbang 02.00 (FR-20)');
lg('satpam2', t($D1, '02:05'));
$a = aksi(beranda('satpam2', t($D1, '02:05')), 'MULAI_PATROLI');
$m = api('satpam2', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $a['data']['slot_id'] ?? 0]], t($D1, '02:05'));
$pidT = $m['d']['id'] ?? 0; $slotT = $m['d']['slot_laporan_id'] ?? 0;
ok($m['s'] === 201 && ($m['d']['pengingat'][0]['kode'] ?? '') === 'TUTUP_GERBANG' && str_contains($m['d']['pengingat'][0]['isi'], '02.00'), 'FR-20: patroli Pos 1 pukul 02.00 menampilkan pengingat tutup gerbang', $m['j']);
uploadTitik('satpam2', $pidT, array_slice($m['d']['titik'], 0, 5), t($D1, '02:07'));
$tk = tick(t($D1, '05:01')); // HP tanpa sinyal: server menutup slot 02.00 lebih dulu
// 8 titik sisanya diambil 02.10–02.17 tanpa sinyal, terkirim dari antrean HP pukul 05.20
foreach (array_slice($m['d']['titik'], 5) as $i => $tt) {
    $jam = t($D1, sprintf('02:%02d', 10 + $i));
    $r = api('satpam2', 'POST', "satpam/patroli/$pidT/foto", ['form' => NEAR + ['titik_id' => $tt['id'], 'foto' => foto(), 'klien_uuid' => uuid(), 'klien_diambil_at' => $jam, 'tertunda' => 1, 'klien_at' => $jam]], t($D1, '05:20'));
}
$fz = q1("SELECT f.diambil_at, b.tertunda, b.selisih_klien_detik FROM foto_patroli f JOIN berkas b ON b.id=f.berkas_id WHERE f.id={$m['d']['titik'][12]['id']}");
ok($r['s'] === 200 && $r['d']['siap_selesai'] && $fz['diambil_at'] === t($D1, '02:17') && (int) $fz['tertunda'] === 1 && (int) $fz['selisih_klien_detik'] === 3*3600 + 3*60, 'Foto dari antrean HP: waktu diambil = jam di HP, berkas ditandai tertunda + selisih (3 jam 3 mnt)', [$r['j']['kode'] ?? null, $fz]);
ok((int) q1("SELECT COUNT(*) c FROM foto_patroli f JOIN berkas b ON b.id=f.berkas_id WHERE f.patroli_id=$pidT AND b.tertunda=1")['c'] === 8, '8 foto tertunda, 5 foto langsung');
$uT = uuid();
$r = api('satpam2', 'POST', "satpam/patroli/$pidT/foto", ['form' => NEAR + ['jenis' => 'TEMUAN', 'foto' => foto(), 'klien_uuid' => $uT, 'klien_diambil_at' => t($D1, '02:18'), 'tertunda' => 1, 'klien_at' => t($D1, '02:18')]], t($D1, '05:20'));
$r2 = api('satpam2', 'POST', "satpam/patroli/$pidT/foto", ['form' => NEAR + ['jenis' => 'TEMUAN', 'foto' => foto(), 'klien_uuid' => $uT, 'klien_diambil_at' => t($D1, '02:18'), 'tertunda' => 1, 'klien_at' => t($D1, '02:18')]], t($D1, '05:21'));
ok(count($r['d']['foto_temuan']) === 1 && count($r2['d']['foto_temuan']) === 1, 'Foto temuan yang terkirim ulang dari antrean tidak menggandakan (klien_uuid)');
ok(q1("SELECT status FROM slot_laporan WHERE id=$slotT")['status'] === 'TIDAK_DIKIRIM' && (int) q1("SELECT COUNT(*) c FROM temuan WHERE kode='T-06' AND rujukan_tipe='slot_laporan' AND rujukan_id=$slotT AND status='AKTIF'")['c'] === 1, 'Selama HP tanpa sinyal, server mencatat slot 02.00 TIDAK_DIKIRIM + T-06 (jam lapor + 3 jam)');
$uS = uuid();
$sel = ['kondisi' => 'ADA_TEMUAN', 'narasi' => 'Lampu taman dekat B7 mati, sudah dicatat untuk teknisi pagi.', 'paket_belum_diambil' => 1, 'klien_uuid' => $uS, 'tertunda' => 1, 'klien_at' => t($D1, '02:24')];
$r = api('satpam2', 'POST', "satpam/patroli/$pidT/selesai", ['json' => $sel], t($D1, '05:30'));
ok($r['s'] === 200 && $r['d']['status_waktu'] === 'TEPAT_WAKTU' && $r['d']['tertunda'] === true && $r['d']['dikirim_at'] === t($D1, '02:24') && $r['d']['diterima_server_at'] === t($D1, '05:30'), 'Laporan dibuat 02.24 tanpa sinyal, terkirim 05.30 = TEPAT WAKTU, ditandai tertunda (+ jam diterima server)', $r['j']);
$pT = q1("SELECT durasi_detik, selesai_at FROM patroli WHERE id=$pidT");
ok((int) $pT['durasi_detik'] === 19 * 60 && $pT['selesai_at'] === t($D1, '02:24') && q1("SELECT status FROM slot_laporan WHERE id=$slotT")['status'] === 'TEPAT_WAKTU', 'Durasi patroli & status slot memakai jam di HP (19 mnt), bukan jam terkirim');
ok(q1("SELECT status FROM temuan WHERE kode='T-06' AND rujukan_tipe='slot_laporan' AND rujukan_id=$slotT")['status'] === 'DIBATALKAN' && str_contains(q1("SELECT k.alasan FROM keputusan_temuan k JOIN temuan t ON t.id=k.temuan_id WHERE t.kode='T-06' AND t.rujukan_id=$slotT")['alasan'], 'tanpa sinyal'), 'T-06 "tidak dikirim" dibatalkan otomatis dengan alasan (laporan dibuat sebelum batas)');
ok(api('satpam2', 'POST', "satpam/patroli/$pidT/selesai", ['json' => $sel], t($D1, '05:31'))['d']['laporan_id'] === $r['d']['laporan_id'], 'Kirim ulang laporan dari antrean = hasil yang sama (idempoten)');
$tjT = array_values(array_filter(api('superadmin', 'GET', 'admin/tinjauan', [], t($D1, '05:35'))['d']['patroli'] ?? [], fn ($x) => (int) $x['id'] === $pidT));
ok(count($tjT) === 1 && (int) $tjT[0]['tertunda'] === 1 && !(int) $tjT[0]['terlalu_singkat'] && $tjT[0]['diterima_server_at'] === t($D1, '05:30') && (int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='LAPORAN_TERTUNDA'")['c'] >= 1, 'Laporan tertunda yang menurut jam server terlambat masuk Antrean Tinjauan (+ notifikasi)', $tjT);
$r9 = api('superadmin', 'POST', "admin/tinjauan/patroli/$pidT", ['json' => ['keputusan' => 'TEMUAN', 'kode' => 'T-05', 'catatan' => 'Rekan di pos bersinyal, laporan sengaja dimundurkan.']], t($D1, '05:36'));
ok($r9['s'] === 200 && q1("SELECT kode, poin_efektif FROM temuan WHERE id=" . (int) ($r9['d']['temuan_id'] ?? 0)) === ['kode' => 'T-05', 'poin_efektif' => '2.00'], 'Superadmin dapat menjadikannya temuan T-05 (laporan terlambat −2)', $r9['j']);
$r = api('satpam2', 'POST', 'satpam/kendala', ['json' => ['jenis' => 'SINYAL', 'narasi' => 'Sinyal hilang di area belakang B9 sejak 02.10.', 'klien_uuid' => uuid(), 'tertunda' => 1, 'klien_at' => t($D1, '02:30')]], t($D1, '05:32'));
$kT = q1("SELECT dibuat_at, tertunda, diterima_server_at FROM kendala WHERE id=" . (int) ($r['d']['id'] ?? 0));
ok($r['s'] === 201 && $kT['dibuat_at'] === t($D1, '02:30') && (int) $kT['tertunda'] === 1 && $kT['diterima_server_at'] === t($D1, '05:32'), 'Kendala tanpa sinyal: waktu dibuat = jam di HP, ditandai tertunda', $r['j']);
ok(str_contains(q1("SELECT isi FROM notifikasi WHERE tipe='KENDALA' ORDER BY id DESC LIMIT 1")['isi'], 'tertunda 3 jam 2 menit'), 'Notifikasi kendala ke Superadmin menyebut jam dibuat & lama tertunda');
$r = api('satpam2', 'POST', 'satpam/kendala', ['json' => ['jenis' => 'SINYAL', 'narasi' => 'Kendala lama sekali tertunda di HP.', 'klien_uuid' => uuid(), 'tertunda' => 1, 'klien_at' => t($D1, '01:00')]], t($D1, '05:33'));
ok($r['s'] === 409 && $r['kode'] === 'TERTUNDA_KEDALUWARSA', 'Data tertunda lebih dari 240 menit ditolak (tidak bisa memundurkan waktu sesukanya)', $r['j']);
$r = api('satpam2', 'POST', 'satpam/kendala', ['json' => ['jenis' => 'LAINNYA', 'narasi' => 'Jam HP lebih cepat dari server.', 'klien_uuid' => uuid(), 'tertunda' => 1, 'klien_at' => t($D1, '07:00')]], t($D1, '05:34'));
ok($r['s'] === 201 && $r['d']['dibuat_at'] === t($D1, '05:34'), 'Jam HP di masa depan dipotong ke jam server');
$rl = api('superadmin', 'GET', 'admin/riwayat/laporan?rentang=tanggal&tanggal=' . $D1, [], t($D1, '05:40'));
$lt = array_values(array_filter($rl['d']['data'] ?? [], fn ($x) => (int) $x['id'] === (int) q1("SELECT id FROM laporan WHERE patroli_id=$pidT")['id']));
ok(count($lt) === 1 && (int) $lt[0]['tertunda'] === 1 && (int) $lt[0]['tertunda_detik'] === (3 * 60 + 6) * 60, 'Riwayat laporan menampilkan tanda tertunda + selisihnya', $lt);
$rp = array_values(array_filter(api('superadmin', 'GET', 'admin/riwayat/patroli?rentang=tanggal&tanggal=' . $D1, [], t($D1, '05:40'))['d']['data'] ?? [], fn ($x) => (int) $x['id'] === $pidT));
ok(count($rp) === 1 && (int) $rp[0]['foto_tertunda'] === 9 && (int) $rp[0]['tertunda'] === 1, 'Riwayat patroli: jumlah foto tertunda ikut tampil');

// ===================================================================
section('PERGANTIAN 08.00 — pengganti tidak hadir (FR-11, BR-04, override)');
lg('satpam3', t($D1, '08:20')); lg('satpam2', t($D1, '08:20')); lg('superadmin', t($D1, '08:20'));
$ap = aksi(beranda('satpam3', t($D1, '08:25')), 'ABSEN_PULANG');
ok($ap && $ap['aktif'] === true && $ap['data']['tanpa_laporan_akhir'] === true, 'Shift selesai: ABSEN PULANG terbuka otomatis sesuai jadwal (tanpa Superadmin), dengan tanda laporan akhir belum dikirim', $ap);
$tk = tick(t($D1, '08:31'));
ok((int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='BELUM_ABSEN_MASUK' AND pengguna_id={$IDS['satpam3']}")['c'] === 1, 'FR-11: petugas yang menunggu digantikan dinotifikasi', $tk);
ok((int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='BELUM_ABSEN_MASUK' AND pengguna_id={$IDS['superadmin']}")['c'] === 2, 'FR-11: Superadmin dinotifikasi (satpam4 & satpam5 belum masuk)');
$r = api('satpam3', 'POST', 'satpam/serah-terima', ['form' => ['kejadian' => 'Aman', 'pesan' => 'Kunci gudang di laci', 'klien_uuid' => uuid()]], t($D1, '08:31'));
ok($r['s'] === 422 && $r['kode'] === 'ANGKA_WAJIB', 'Pos 2 juga wajib isi angka paket (keranjang paket di Pos 1 & 2)', $r['j']);
$r = api('satpam3', 'POST', 'satpam/serah-terima', ['form' => ['paket_masuk' => 2, 'paket_diambil' => 1, 'paket_sisa' => 1, 'pintu_kamar_dibukakan' => 0, 'kejadian' => 'Aman', 'pesan' => 'Kunci gudang di laci', 'foto_rak' => foto(), 'klien_uuid' => uuid(), 'inventaris' => inv('POS2')]], t($D1, '08:32'));
ok($r['s'] === 201, 'Laporan Akhir bisa dikirim walau pengganti belum datang', $r['j']);
ok(q1("SELECT jadwal_baru_id FROM serah_terima WHERE id={$r['d']['id']}")['jadwal_baru_id'] == q1("SELECT id FROM jadwal WHERE pengguna_id={$IDS['satpam5']} AND tanggal='$D1'")['id'], 'Serah terima tetap ditujukan ke pengganti terjadwal (dibaca saat ia datang)');
api('superadmin', 'PUT', 'superadmin/pengaturan', ['json' => ['pengaturan' => ['lokasi.wajib_area' => false]]], t($D1, '08:32'));
$r = api('satpam3', 'POST', 'satpam/absen/pulang', ['form' => FAR + ['foto' => foto()]], t($D1, '08:33'));
$ap3 = q1("SELECT di_luar_area, tinjauan_status, jarak_m, jadwal_id FROM absensi WHERE pengguna_id={$IDS['satpam3']} AND jenis='PULANG' ORDER BY id DESC LIMIT 1");
ok($r['s'] === 200 && $r['d']['di_luar_area'] === false && $ap3['di_luar_area'] === '0' && $ap3['tinjauan_status'] === 'TIDAK_PERLU' && (int) $ap3['jarak_m'] > 300, 'Lokasi tidak wajib: absen 400 m tetap biasa (tidak ditandai, tidak masuk tinjauan), jarak tetap dicatat', $ap3);
$det = api('superadmin', 'GET', 'admin/absensi/jadwal/' . $ap3['jadwal_id'], [], t($D1, '08:34'))['d'] ?? [];
ok(($det['masuk']['berkas_id'] ?? 0) > 0 && ($det['pulang']['berkas_id'] ?? 0) > 0 && $det['pulang']['lat'] !== null && $det['pulang']['jarak_m'] > 300 && $det['jadwal']['nama'] === 'Satpam Tiga' && isset($det['pos1']['lat']), 'Detail absensi: foto masuk & pulang, koordinat, jarak dari Pos 1', $det);
$bf = api('superadmin', 'GET', 'berkas/' . ($det['pulang']['berkas_id'] ?? 0), [], t($D1, '08:34'));
ok($bf['s'] === 200 && str_contains($bf['hdr'], 'image/jpeg') && strlen($bf['raw']) > 1000, 'Superadmin bisa membuka foto absen (berkas ada di folder uji)');
ok(api('satpam3', 'GET', 'admin/absensi/jadwal/' . $ap3['jadwal_id'], [], t($D1, '08:34'))['s'] === 403, 'Detail absensi hanya Superadmin');
api('superadmin', 'PUT', 'superadmin/pengaturan', ['json' => ['pengaturan' => ['lokasi.wajib_area' => true]]], t($D1, '08:34'));
ok($r['s'] === 200, 'Satpam3 absen pulang tanpa menunggu pengganti (jam shift sudah selesai)', $r['j']);
$jd2 = q1("SELECT id FROM jadwal WHERE pengguna_id={$IDS['satpam2']} AND tanggal='$D0'")['id'];
// satpam2 (M, selesai 08.00) lupa absen pulang → tidak perlu Superadmin: sistem menutup shift otomatis 2 jam setelah jam selesai
$jd5 = q1("SELECT id FROM jadwal WHERE pengguna_id={$IDS['satpam5']} AND tanggal='$D1'");
ok(q1("SELECT status FROM jadwal WHERE id=$jd2")['status'] === 'BERTUGAS' && tick(t($D1, '09:59'))['pulang_otomatis'] === 0, 'Belum 2 jam setelah shift selesai: shift belum ditutup');
$tk = tick(t($D1, '10:01'));
ok(($tk['pulang_otomatis'] ?? 0) === 1 && q1("SELECT status FROM jadwal WHERE id=$jd2")['status'] === 'SELESAI' && !q1("SELECT 1 FROM absensi WHERE jadwal_id=$jd2 AND jenis='PULANG'"), 'Lupa absen pulang: shift ditutup otomatis (tanpa Superadmin), tercatat tanpa absen pulang', $tk);
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi='PULANG_OTOMATIS' AND entitas_id=$jd2")['c'] === 1 && (int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='PULANG_OTOMATIS' AND pengguna_id={$IDS['satpam2']}")['c'] === 1 && tick(t($D1, '10:02'))['pulang_otomatis'] === 0, 'Tercatat di audit + satpam diberi tahu; idempoten');
ok(aksi(beranda('satpam2', t($D1, '10:03')), 'ABSEN_PULANG') === null, 'Setelah ditutup, tombol absen pulang tidak muncul lagi');
ok(q1("SELECT status FROM jadwal WHERE id={$jd5['id']}")['status'] === 'MANGKIR', 'BR-04: tak absen 2 jam -> MANGKIR', $tk);

section('PENGATURAN (FR-48) & PENGGUNA (FR-04)');
lg('superadmin', t($D1, '10:59'));
$r = api('superadmin', 'PUT', 'superadmin/pengaturan', ['json' => ['proyek' => ['radius_m' => 5]]], t($D1, '11:00'));
ok($r['s'] === 422, 'Radius di luar rentang ditolak');
$r = api('superadmin', 'PUT', 'superadmin/pengaturan', ['json' => ['proyek' => ['radius_m' => 200], 'pengaturan' => ['laporan.akhir_buka_menit_sebelum' => 45]]], t($D1, '11:00'));
ok($r['s'] === 200 && (int) q1("SELECT radius_m r FROM proyek")['r'] === 200, 'Superadmin ubah radius & jam buka laporan akhir');
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi='PENGATURAN_DIUBAH' AND sebelum_json NOT LIKE '%lokasi.wajib_area%'")['c'] === 1, 'Perubahan pengaturan tercatat (nilai lama/baru)');
ok(api('superadmin', 'PUT', 'superadmin/pengaturan', ['json' => ['pengaturan' => ['kunci.ngawur' => 1]]], t($D1, '11:00'))['s'] === 422, 'Kunci pengaturan tak dikenal ditolak');
$r = api('superadmin', 'PUT', 'superadmin/pengguna/' . $IDS['satpam2'], ['json' => ['password' => 'baru12345']], t($D1, '11:01'));
ok($r['s'] === 200 && api('satpam2', 'GET', 'satpam/beranda', [], t($D1, '11:02'))['s'] === 401, 'Reset password mencabut sesi aktif');
ok(lg('satpam2', t($D1, '11:03'), 'baru12345')['s'] === 200, 'Login dengan password baru');


section('CRUD PENGGUNA (Superadmin)');
$T = t($D1, '11:10');
$sup = static fn (string $m, string $path, array $o = []) => api('superadmin', $m, 'superadmin/' . $path, $o, $T);
// --- foto profil: hanya Superadmin yang mengatur ---
$s2 = $IDS['satpam2'];
$txt = tempnam(sys_get_temp_dir(), 'ug'); file_put_contents($txt, 'bukan gambar');
ok($sup('POST', "pengguna/$s2/foto", ['form' => ['foto' => new CURLFile($txt, 'image/jpeg', 'x.jpg')]])['kode'] === 'FOTO_FORMAT' && $sup('POST', "pengguna/$s2/foto", ['form' => []])['kode'] === 'FOTO_WAJIB', 'Foto profil: file bukan gambar / kosong ditolak');
$r = $sup('POST', "pengguna/$s2/foto", ['form' => ['foto' => foto()]]); $fp = $r['d']['foto'] ?? '';
ok($r['s'] === 200 && preg_match('/^[a-f0-9]{24}\.jpg$/', $fp) && q1("SELECT foto_profil FROM pengguna WHERE id=$s2")['foto_profil'] === $fp, 'Superadmin memasang foto profil satpam', $r['j']);
$g = api('satpam2', 'GET', "pengguna/$s2/foto", [], $T); $dim = @getimagesizefromstring($g['raw']);
ok($g['s'] === 200 && $dim && $dim[0] === $dim[1] && $dim[0] <= 400, 'Satpam melihat foto profilnya (dipotong persegi ≤ 400 px)', $dim);
ok(api('satpam2', 'GET', 'satpam/beranda', [], $T)['d']['pengguna']['foto'] === $fp && api('satpam2', 'GET', 'auth/me', [], $T)['d']['pengguna']['foto'] === $fp, 'Beranda & profil satpam menyertakan foto');
ok(array_values(array_filter($sup('GET', 'pengguna')['d'], fn ($u) => (int) $u['id'] === $s2))[0]['foto'] === $fp && $sup('GET', "pengguna/$s2")['d']['foto'] === $fp, 'Daftar & detail pengguna admin menyertakan foto');
ok(api('satpam2', 'POST', "superadmin/pengguna/$s2/foto", ['form' => ['foto' => foto()]], $T)['s'] === 403 && api('satpam2', 'DELETE', "superadmin/pengguna/$s2/foto", [], $T)['s'] === 403, 'Satpam tidak bisa mengganti/menghapus foto profil (403)');
$r = $sup('POST', "pengguna/$s2/foto", ['form' => ['foto' => foto()]]); $fp2 = $r['d']['foto'] ?? '';
ok($fp2 && $fp2 !== $fp && api('satpam2', 'GET', "pengguna/$s2/foto", [], $T)['s'] === 200, 'Ganti foto: nama file baru (cache HP ikut berganti)');
ok($sup('DELETE', "pengguna/$s2/foto")['s'] === 200 && q1("SELECT foto_profil FROM pengguna WHERE id=$s2")['foto_profil'] === null && api('satpam2', 'GET', "pengguna/$s2/foto", [], $T)['s'] === 404, 'Hapus foto profil → kembali ke inisial (404)');
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi LIKE 'PENGGUNA_FOTO_%' AND entitas_id=$s2")['c'] === 3, 'Perubahan foto profil tercatat di audit_log');
$sup('POST', "pengguna/$s2/foto", ['form' => ['foto' => foto()]]); // biarkan terpasang untuk uji tampilan
$r = $sup('POST', 'pengguna', ['json' => ['username' => 'crud.satu', 'peran' => 'SATPAM', 'password' => 'rahasia1']]);
ok($r['s'] === 422 && $r['kode'] === 'NAMA', 'Buat: nama wajib');
$r = $sup('POST', 'pengguna', ['json' => ['username' => 'crud.satu', 'nama' => 'Budi Santoso', 'peran' => 'SATPAM', 'password' => 'rahasia1', 'no_hp' => 'abc']]);
ok($r['s'] === 422 && $r['kode'] === 'NO_HP', 'Buat: nomor HP tidak valid ditolak');
$r = $sup('POST', 'pengguna', ['json' => ['username' => 'Crud Satu!', 'nama' => 'Budi Santoso', 'peran' => 'SATPAM', 'password' => 'rahasia1']]);
ok($r['s'] === 422 && $r['kode'] === 'USERNAME', 'Buat: format username divalidasi');
$r = $sup('POST', 'pengguna', ['json' => ['username' => 'crud.satu', 'nama' => 'Budi Santoso', 'peran' => 'SATPAM', 'password' => 'rahasia1', 'no_hp' => '0812-3456-7890']]);
ok($r['s'] === 201, 'Buat pengguna lengkap (nama, HP, peran, password)'); $cid = $r['d']['id'];
$r = $sup('POST', 'pengguna', ['json' => ['username' => 'crud.satu', 'nama' => 'Lain', 'peran' => 'SATPAM', 'password' => 'rahasia1']]);
ok($r['s'] === 409 && $r['kode'] === 'USERNAME_ADA', 'Buat: username ganda ditolak');
$r = $sup('POST', 'pengguna', ['json' => ['username' => 'crud.admin', 'nama' => 'Siti Admin', 'peran' => 'SUPERADMIN', 'password' => 'pendek']]);
ok($r['s'] === 422 && $r['kode'] === 'PASSWORD', 'Buat: password superadmin min. 8 karakter');
ok($sup('POST', 'pengguna', ['json' => ['username' => 'crud.admin', 'nama' => 'Siti Admin', 'peran' => 'ADMIN', 'password' => 'Rahasia#123']])['kode'] === 'PERAN', 'Buat: peran ADMIN sudah tidak ada (ditolak)');

$r = $sup('GET', 'pengguna?cari=budi');
ok($r['s'] === 200 && count($r['d']) === 1 && $r['d'][0]['username'] === 'crud.satu' && $r['d'][0]['no_hp'] === '0812-3456-7890', 'Daftar: cari nama');
ok(count($sup('GET', 'pengguna?cari=0812')['d']) === 1, 'Daftar: cari nomor HP');
ok(count($sup('GET', 'pengguna?cari=%25')['d']) === 0, 'Daftar: karakter % diperlakukan harfiah (bukan wildcard)');
$semua = $sup('GET', 'pengguna')['d'];
ok(count(array_filter($sup('GET', 'pengguna?peran=SATPAM')['d'], fn ($x) => $x['peran'] !== 'SATPAM')) === 0 && count($semua) > count($sup('GET', 'pengguna?peran=SATPAM')['d']), 'Daftar: filter peran');
$db->query("UPDATE pengguna SET aktif=0 WHERE id=$cid"); $nonaktif = $sup('GET', 'pengguna?status=nonaktif')['d'];
ok(count($nonaktif) >= 1 && $nonaktif[0]['username'] !== 'superadmin', 'Daftar: filter status nonaktif'); $db->query("UPDATE pengguna SET aktif=1 WHERE id=$cid");

$r = $sup('GET', "pengguna/$cid");
ok($r['s'] === 200 && $r['d']['nama'] === 'Budi Santoso' && array_key_exists('login_terakhir', $r['d']) && $r['d']['jadwal_total'] === 0, 'Detail pengguna (profil, perangkat, riwayat login)');
ok($sup('GET', 'pengguna/999999')['s'] === 404, 'Detail: tidak ada = 404');

// login sekali supaya punya sesi + perangkat
$rl = http('POST', 'auth/login', ['json' => ['username' => 'crud.satu', 'password' => 'rahasia1'], 'now' => $T]); $tokC = $rl['d']['token'] ?? ''; $devC = $rl['d']['device_token'] ?? '';
ok($rl['s'] === 200, 'Akun baru bisa login');
$r = $sup('PUT', "pengguna/$cid", ['json' => ['nama' => 'Budi S.', 'no_hp' => '', 'username' => 'crud.budi']]);
ok($r['s'] === 200, 'Ubah: nama, hapus HP, ganti username');
$d = $sup('GET', "pengguna/$cid")['d'];
ok($d['nama'] === 'Budi S.' && $d['no_hp'] === null && $d['username'] === 'crud.budi', 'Ubah tersimpan');
ok($sup('PUT', "pengguna/$cid", ['json' => ['username' => 'satpam1']])['kode'] === 'USERNAME_ADA', 'Ubah: username milik orang lain ditolak');
ok($sup('PUT', "pengguna/$cid", ['json' => ['nama' => 'ab']])['kode'] === 'NAMA', 'Ubah: nama terlalu pendek ditolak');
ok(http('GET', 'satpam/beranda', ['token' => $tokC, 'device' => $devC, 'now' => $T])['s'] === 401, 'Ganti username mencabut sesi aktif');
$rl = http('POST', 'auth/login', ['json' => ['username' => 'crud.budi', 'password' => 'rahasia1'], 'device' => $devC, 'now' => $T]); $tokC = $rl['d']['token'] ?? '';
ok($rl['s'] === 200, 'Login dengan username baru');
$r = $sup('PUT', "pengguna/$cid", ['json' => ['peran' => 'SUPERADMIN']]);
ok($r['s'] === 200, 'Ubah peran SATPAM → SUPERADMIN');
ok(http('GET', 'satpam/beranda', ['token' => $tokC, 'device' => $devC, 'now' => $T])['s'] === 401, 'Ubah peran mencabut sesi');
ok((int) q1("SELECT COUNT(*) c FROM perangkat WHERE pengguna_id=$cid AND status='AKTIF'")['c'] === 0, 'Perangkat satpam direset saat bukan satpam lagi');
ok($sup('PUT', "pengguna/$cid", ['json' => ['peran' => 'KEPALA']])['kode'] === 'PERAN', 'Ubah: peran tak dikenal ditolak');

// perlindungan akun sendiri
ok($sup('PUT', 'pengguna/' . $IDS['superadmin'], ['json' => ['peran' => 'SATPAM']])['kode'] === 'DIRI_SENDIRI', 'Tak bisa mengubah peran akun sendiri');
ok($sup('PUT', 'pengguna/' . $IDS['superadmin'], ['json' => ['aktif' => 0]])['kode'] === 'DIRI_SENDIRI', 'Tak bisa menonaktifkan akun sendiri');
ok($sup('DELETE', 'pengguna/' . $IDS['superadmin'])['kode'] === 'DIRI_SENDIRI', 'Tak bisa menghapus akun sendiri');
ok(api('satpam2', 'DELETE', "superadmin/pengguna/$cid", [], $T)['s'] === 403 && api('satpam2', 'GET', 'superadmin/pengguna', [], $T)['s'] === 403, 'Satpam tidak bisa CRUD pengguna (403)');

// hapus
$r = $sup('POST', 'pengguna', ['json' => ['username' => 'crud.hapus', 'nama' => 'Dewi Hapus', 'peran' => 'SATPAM', 'password' => 'rahasia1']]); $hid = $r['d']['id'];
api('superadmin', 'PUT', 'admin/jadwal', ['json' => ['pengguna_id' => $hid, 'tanggal' => $D3, 'kode' => 'P']], t($D0, '06:20'));
$rl = http('POST', 'auth/login', ['json' => ['username' => 'crud.hapus', 'password' => 'rahasia1'], 'now' => $T]); $tokH = $rl['d']['token']; $devH = $rl['d']['device_token'];
$r = $sup('DELETE', "pengguna/$hid", ['json' => ['alasan' => 'Resign']]);
ok($r['s'] === 200, 'Hapus pengguna (soft delete)');
ok(http('GET', 'satpam/beranda', ['token' => $tokH, 'device' => $devH, 'now' => $T])['s'] === 401, 'Setelah dihapus: sesi langsung tidak berlaku');
ok(http('POST', 'auth/login', ['json' => ['username' => 'crud.hapus', 'password' => 'rahasia1'], 'device' => $devH, 'now' => $T])['s'] === 401, 'Setelah dihapus: tidak bisa login');
ok(count(array_filter($sup('GET', 'pengguna')['d'], fn ($x) => (int) $x['id'] === $hid)) === 0, 'Setelah dihapus: tidak muncul di daftar');
ok($sup('GET', "pengguna/$hid")['s'] === 404 && $sup('DELETE', "pengguna/$hid")['s'] === 404, 'Hapus ulang / detail = 404');
ok(q1("SELECT deleted_at FROM pengguna WHERE id=$hid")['deleted_at'] !== null, 'Baris tetap ada (riwayat terjaga), hanya ditandai terhapus');
ok(q1("SELECT status FROM jadwal WHERE pengguna_id=$hid AND tanggal='$D3'")['status'] === 'DIBATALKAN', 'Jadwal mendatang akun terhapus dibatalkan');
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi='PENGGUNA_DIHAPUS' AND entitas_id=$hid")['c'] === 1, 'Penghapusan tercatat di audit_log');
$r = $sup('POST', 'pengguna', ['json' => ['username' => 'crud.hapus', 'nama' => 'Dewi Baru', 'peran' => 'SATPAM', 'password' => 'rahasia1']]);
ok($r['s'] === 201, 'Username akun terhapus dapat dipakai ulang');

section('KONFIGURASI (rute & unit, katalog poin, aturan cek acak) — PRD §15.1');
$T = t($D1, '11:20');
$sup = static fn (string $m, string $path, array $o = []) => api('superadmin', $m, 'superadmin/' . $path, $o, $T);
// ---------- RUTE & UNIT ----------
$r = $sup('GET', 'rute');
ok($r['s'] === 200 && count($r['d']) === 2 && $r['d'][0]['ringkas']['aktif'] === 13 && $r['d'][1]['ringkas']['aktif'] === 13 && $r['d'][0]['ringkas']['unit'] === 10 && $r['d'][1]['ringkas']['unit'] === 9, 'Rute: 2 pos × 13 titik aktif (10 + 9 unit)');
$pos1 = $r['d'][0]['id']; $pos2 = $r['d'][1]['id']; $t1 = $r['d'][0]['titik'];
$idA1 = (int) array_values(array_filter($t1, fn ($x) => $x['unit_kode'] === 'A1'))[0]['id'];
$idA2 = (int) array_values(array_filter($t1, fn ($x) => $x['unit_kode'] === 'A2'))[0]['id'];
ok(array_slice(array_column($t1, 'nama'), 0, 4) === ['Swafoto berseragam di gerbang', 'Perimeter luar', 'Communal parking', 'Tampak depan A1'], 'Rute Pos 1 berurut sesuai seed');
$r = $sup('POST', 'rute/titik', ['json' => ['pos_id' => $pos1, 'tipe' => 'UNIT', 'kode_unit' => 'z9']]);
ok($r['s'] === 201 && $r['d']['urutan_rute'] === 14, 'Tambah unit (kode dinormalkan z9→Z9) ditambahkan di akhir rute'); $idZ9 = $r['d']['id'];
ok($sup('POST', 'rute/titik', ['json' => ['pos_id' => $pos1, 'tipe' => 'UNIT', 'kode_unit' => 'Z9']])['kode'] === 'UNIT_SUDAH_ADA', 'Tambah: unit ganda ditolak');
ok($sup('POST', 'rute/titik', ['json' => ['pos_id' => $pos1, 'tipe' => 'UNIT', 'kode_unit' => 'a b!']])['kode'] === 'KODE_UNIT', 'Tambah: format kode unit divalidasi');
ok($sup('POST', 'rute/titik', ['json' => ['pos_id' => $pos1, 'tipe' => 'UNIT', 'kode_unit' => 'B10']])['kode'] === 'UNIT_POS_LAIN', 'Tambah: unit milik pos lain ditolak');
ok($sup('POST', 'rute/titik', ['json' => ['pos_id' => $pos1, 'tipe' => 'AREA']])['kode'] === 'NAMA', 'Tambah area: nama wajib');
ok($sup('POST', 'rute/titik', ['json' => ['pos_id' => $pos1, 'tipe' => 'LAIN', 'nama' => 'xxx']])['kode'] === 'TIPE', 'Tambah: tipe tak dikenal ditolak');
ok($sup('POST', 'rute/titik', ['json' => ['pos_id' => 99999, 'tipe' => 'AREA', 'nama' => 'xxx']])['s'] === 404, 'Tambah: pos tidak ada = 404');
$r = $sup('POST', 'rute/titik', ['json' => ['pos_id' => $pos1, 'tipe' => 'AREA', 'nama' => 'Pos satpam dalam']]); $idArea = $r['d']['id'];
ok($r['s'] === 201 && $r['d']['urutan_rute'] === 15, 'Tambah titik area');
$r = $sup('PUT', "rute/titik/$idZ9", ['json' => ['kode_unit' => 'Z8']]);
ok($r['s'] === 200 && q1("SELECT u.kode, t.nama FROM titik_foto t JOIN unit u ON u.id=t.unit_id WHERE t.id=$idZ9") === ['kode' => 'Z8', 'nama' => 'Tampak depan Z8'], 'Ubah kode unit: nama bawaan ikut berganti');
ok($sup('PUT', "rute/titik/$idZ9", ['json' => ['kode_unit' => 'A1']])['kode'] === 'UNIT_SUDAH_ADA', 'Ubah: kode bentrok ditolak');
ok($sup('PUT', "rute/titik/$idZ9", ['json' => ['nama' => 'ab']])['kode'] === 'NAMA', 'Ubah: nama terlalu pendek ditolak');
ok($sup('PUT', "rute/titik/$idZ9", ['json' => []])['kode'] === 'KOSONG', 'Ubah: tanpa perubahan ditolak');
ok($sup('PUT', "rute/titik/$idA1", ['json' => ['aktif' => 0]])['s'] === 200, 'Nonaktifkan titik A1');
ok($sup('DELETE', "rute/titik/$idA2")['kode'] === 'TITIK_DIPAKAI', 'Hapus titik yang sudah ada di riwayat patroli ditolak (nonaktifkan saja)');
$ids = array_column($sup('GET', 'rute')['d'][0]['titik'], 'id'); $balik = array_reverse($ids);
ok($sup('PUT', "rute/pos/$pos1/urutan", ['json' => ['ids' => array_slice($ids, 1)]])['kode'] === 'URUTAN_TIDAK_VALID', 'Urutan: daftar tak lengkap ditolak');
ok($sup('PUT', "rute/pos/$pos1/urutan", ['json' => ['ids' => $balik]])['s'] === 200 && array_column($sup('GET', 'rute')['d'][0]['titik'], 'id') === $balik, 'Susun ulang seluruh rute (dibalik) tersimpan');
ok($sup('PUT', "rute/pos/$pos1/urutan", ['json' => ['ids' => $ids]])['s'] === 200 && array_column($sup('GET', 'rute')['d'][0]['titik'], 'id') === $ids, 'Susun ulang kembali ke urutan semula');
$r = $sup('DELETE', "rute/titik/$idArea"); ok($r['s'] === 200 && $r['d']['unit_dihapus'] === null, 'Hapus titik area yang belum pernah dipakai');
$r = $sup('DELETE', "rute/titik/$idZ9"); ok($r['s'] === 200 && $r['d']['unit_dihapus'] === 'Z8', 'Hapus titik unit baru: unitnya ikut terhapus (belum ada riwayat)');
ok(array_column(q("SELECT urutan_rute FROM titik_foto WHERE pos_id=$pos1 ORDER BY urutan_rute"), 'urutan_rute') === array_map('strval', range(1, 13)), 'Nomor urut dirapikan tanpa celah (1..13)');
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi LIKE 'RUTE_%'")['c'] >= 8, 'Perubahan rute tercatat di audit_log');
ok(api('satpam2', 'GET', 'superadmin/rute', [], $T)['s'] === 403 && api('satpam2', 'PUT', "superadmin/rute/titik/$idA1", ['json' => ['aktif' => 1]], $T)['s'] === 403, 'Satpam tidak bisa mengubah rute (403)');
// siapkan rute untuk uji integrasi patroli: tambah Z7 (aktif), A1 tetap NONAKTIF
$r = $sup('POST', 'rute/titik', ['json' => ['pos_id' => $pos1, 'tipe' => 'UNIT', 'kode_unit' => 'Z7']]); ok($r['s'] === 201, 'Tambah unit Z7 untuk uji patroli');

// ---------- KATALOG TEMUAN & POIN ----------
$r = $sup('GET', 'katalog'); ok($r['s'] === 200 && count($r['d']) === 21 && $r['d'][0]['kode'] === 'T-01' && $r['d'][20]['kode'] === 'T-21', 'Katalog: 21 jenis temuan berurut T-01..T-21 (PRD §13.3)');
$byKode = array_column($r['d'], null, 'kode'); $k7 = $byKode['T-07']; $k13 = $byKode['T-13'];
ok((float) $k7['poin'] === 2.0 && (int) $k7['usulan'] === 0 && (float) $k13['poin'] === 10.0 && (float) $byKode['T-20']['poin'] === 5.0 && (int) $byKode['T-08']['aktif'] === 0, 'Katalog = PRD §13.3 (T-07 −2, T-13 −10, T-20 −5; dikonfirmasi PO; T-08 nonaktif)');
ok($sup('PUT', 'katalog/' . $k7['id'], ['json' => ['poin' => -1]])['kode'] === 'POIN' && $sup('PUT', 'katalog/' . $k7['id'], ['json' => ['poin' => 101]])['kode'] === 'POIN' && $sup('PUT', 'katalog/' . $k7['id'], ['json' => ['poin' => 'abc']])['kode'] === 'POIN', 'Poin di luar 0–100 / bukan angka ditolak');
ok($sup('PUT', 'katalog/' . $k7['id'], ['json' => ['tingkat' => 'X']])['kode'] === 'TINGKAT' && $sup('PUT', 'katalog/' . $k7['id'], ['json' => ['aspek' => 'Z']])['kode'] === 'ASPEK' && $sup('PUT', 'katalog/' . $k7['id'], ['json' => []])['kode'] === 'KOSONG', 'Tingkat/aspek tak valid & tanpa perubahan ditolak');
$r = $sup('PUT', 'katalog/' . $k7['id'], ['json' => ['poin' => 3.5, 'tingkat' => 'SEDANG', 'konfirmasi' => true, 'alasan' => 'Disetujui PO']]);
$q = q1("SELECT poin,tingkat,usulan FROM katalog_temuan WHERE id={$k7['id']}");
ok($r['s'] === 200 && (float) $q['poin'] === 3.5 && $q['tingkat'] === 'SEDANG' && (int) $q['usulan'] === 0, 'Ubah poin & tingkat + konfirmasi PO menghapus tanda usulan');
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi='KATALOG_TEMUAN_DIUBAH' AND alasan='Disetujui PO'")['c'] === 1, 'Perubahan poin tercatat di audit (nilai lama/baru + alasan)');
ok($sup('PUT', 'katalog/' . $k7['id'], ['json' => ['konfirmasi' => false]])['s'] === 200 && (int) q1("SELECT usulan FROM katalog_temuan WHERE id={$k7['id']}")['usulan'] === 1, 'Tanda usulan dapat dipasang kembali');
ok($sup('PUT', 'katalog/99999', ['json' => ['poin' => 1]])['s'] === 404, 'Katalog: id tak ada = 404');
ok(api('satpam2', 'GET', 'superadmin/katalog', [], $T)['s'] === 403, 'Satpam tidak bisa membuka katalog (403)');

// ---------- INVENTARIS POS (CRUD Superadmin) ----------
$r = $sup('GET', 'inventaris'); $iv1 = $r['d'][0] ?? [];
ok($r['s'] === 200 && count($r['d']) === 2 && $iv1['kode'] === 'POS1' && count($iv1['barang']) === 10 && count($r['d'][1]['barang']) === 9, 'Inventaris: daftar barang Pos 1 (10) & Pos 2 (9)', $r['j']);
ok($sup('POST', 'inventaris', ['json' => ['pos_id' => $pos1, 'nama' => 'X', 'jumlah' => 1]])['kode'] === 'NAMA' && $sup('POST', 'inventaris', ['json' => ['pos_id' => $pos1, 'nama' => 'Radio HT', 'jumlah' => 0]])['kode'] === 'JUMLAH' && $sup('POST', 'inventaris', ['json' => ['pos_id' => 99999, 'nama' => 'Radio HT', 'jumlah' => 1]])['kode'] === 'POS', 'Inventaris: validasi nama/jumlah/pos');
$r = $sup('POST', 'inventaris', ['json' => ['pos_id' => $pos1, 'nama' => '  Radio   HT ', 'jumlah' => 2]]); $idHT = $r['d']['id'] ?? 0;
ok($r['s'] === 201 && q1("SELECT nama, jumlah, urutan FROM inventaris_pos WHERE id=$idHT") == ['nama' => 'Radio HT', 'jumlah' => '2', 'urutan' => '11'], 'Inventaris: tambah barang (nama dirapikan, urutan paling akhir)');
ok($sup('PUT', "inventaris/$idHT", ['json' => ['jumlah' => 3, 'aktif' => false]])['s'] === 200 && q1("SELECT jumlah, aktif FROM inventaris_pos WHERE id=$idHT") == ['jumlah' => '3', 'aktif' => '0'], 'Inventaris: ubah jumlah & nonaktifkan');
$idsInv = array_column($sup('GET', 'inventaris')['d'][0]['barang'], 'id');
ok($sup('PUT', "inventaris/pos/$pos1/urutan", ['json' => ['ids' => array_slice($idsInv, 1)]])['kode'] === 'URUTAN' && $sup('PUT', "inventaris/pos/$pos1/urutan", ['json' => ['ids' => array_reverse($idsInv)]])['s'] === 200 && array_column($sup('GET', 'inventaris')['d'][0]['barang'], 'id') === array_reverse($idsInv), 'Inventaris: susun ulang urutan');
ok($sup('DELETE', "inventaris/$idHT")['s'] === 200 && q1("SELECT id FROM inventaris_pos WHERE id=$idHT") === null && $sup('DELETE', "inventaris/$idHT")['s'] === 404, 'Inventaris: hapus barang');
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi LIKE 'INVENTARIS_%'")['c'] === 3, 'Perubahan inventaris tercatat di audit_log');
ok(api('satpam2', 'GET', 'superadmin/inventaris', [], $T)['s'] === 403 && api('satpam2', 'POST', 'superadmin/inventaris', ['json' => ['pos_id' => $pos1, 'nama' => 'Radio', 'jumlah' => 1]], $T)['s'] === 403, 'Satpam tidak bisa mengubah inventaris (403)');

// ---------- ATURAN CEK ACAK ----------
$r = $sup('GET', 'cek-aturan'); ok($r['s'] === 200 && count($r['d']) === 3 && (int) $r['d'][0]['maks_per_shift'] === 2, 'Aturan cek acak: 3 shift, default maks 2×/shift');
$m9 = $sup('PUT', 'cek-aturan/P', ['json' => ['maks_per_shift' => 9]]); $m25 = $sup('PUT', 'cek-aturan/P', ['json' => ['maks_per_shift' => 2.5]]);
ok($m9['kode'] === 'NILAI' && $m25['kode'] === 'NILAI', 'Maks per shift di luar 0–6 / bukan bilangan bulat ditolak', [$m9['j'], $m25['j']]);
ok($sup('PUT', 'cek-aturan/P', ['json' => ['mulai_offset_menit' => 700, 'selesai_offset_menit' => 600]])['kode'] === 'RENTANG', 'Awal rentang harus < akhir rentang');
ok($sup('PUT', 'cek-aturan/X', ['json' => ['maks_per_shift' => 1]])['s'] === 404 && $sup('PUT', 'cek-aturan/P', ['json' => []])['kode'] === 'KOSONG', 'Shift tak dikenal = 404; tanpa perubahan ditolak');
ok($sup('PUT', 'cek-aturan/P', ['json' => ['maks_per_shift' => 3]])['s'] === 200 && (int) q1("SELECT maks_per_shift m FROM cek_kehadiran_aturan WHERE kode_shift='P'")['m'] === 3, 'Ubah maks cek per shift Pagi → 3');
ok(api('satpam2', 'PUT', 'superadmin/cek-aturan/P', ['json' => ['maks_per_shift' => 1]], $T)['s'] === 403, 'Satpam tidak bisa mengubah aturan cek (403)');
ok($sup('PUT', 'pengaturan', ['json' => ['pengaturan' => ['cek_kehadiran.batas_respons_menit' => 7, 'penilaian.masa_adaptasi_sampai' => $D3]]])['s'] === 200, 'Pengaturan: batas respons cek = 7 menit, masa adaptasi = 2026-12-02');
ok(q1("SELECT nilai FROM pengaturan WHERE kunci='penilaian.masa_adaptasi_sampai'")['nilai'] === '"' . $D3 . '"', 'Tanggal masa adaptasi tersimpan');

// ---------- INTEGRASI: perubahan berlaku pada patroli & shift berikutnya ----------
lg('satpam5', t($D3, '07:30')); lg('satpam4', t($D3, '07:30'));
$b5 = beranda('satpam5', t($D3, '07:44')); $r = api('satpam5', 'POST', 'satpam/absen/masuk', ['form' => NEAR + ['jadwal_id' => $b5['jadwal']['id'], 'foto' => foto()]], t($D3, '07:45'));
ok($r['s'] === 200, 'Satpam5 (L, Pos 2) absen masuk D3');
$b4 = beranda('satpam4', t($D3, '07:49')); $r = api('satpam4', 'POST', 'satpam/absen/masuk', ['form' => NEAR + ['jadwal_id' => $b4['jadwal']['id'], 'foto' => foto()]], t($D3, '07:50'));
ok($r['s'] === 200, 'Satpam4 (P, Pos 1) absen masuk D3');
ok((int) q1("SELECT COUNT(*) c FROM cek_kehadiran WHERE pemicu='ACAK' AND jadwal_id={$b4['jadwal']['id']}")['c'] === 3, 'Cek acak shift Pagi kini 3× (aturan baru berlaku utk shift berikutnya)');
ok((int) q1("SELECT COUNT(*) c FROM cek_kehadiran WHERE pemicu='ACAK' AND jadwal_id={$b5['jadwal']['id']}")['c'] === 2, 'Shift Long tetap 2× (aturan per shift terpisah)');
$z = patroliPenuh('satpam4', t($D3, '08:06'), t($D3, '08:30'), 'AMAN', 1);
$ptr = api('satpam4', 'GET', 'satpam/patroli/' . $z['pid'], [], t($D3, '08:07'))['d'];
ok($z['m']['s'] === 201 && $ptr['total'] === 13, 'Patroli memakai rute BARU: tetap 13 titik (Z7 masuk, A1 nonaktif)');
$namaPatroli = array_column($ptr['titik'], 'nama_titik');
ok(in_array('Tampak depan Z7', $namaPatroli, true) && !in_array('Tampak depan A1', $namaPatroli, true), 'Unit baru Z7 ada di checklist, unit nonaktif A1 tidak ada');
ok($namaPatroli === array_column(q("SELECT nama FROM titik_foto WHERE pos_id=$pos1 AND aktif=1 ORDER BY urutan_rute"), 'nama'), 'Urutan checklist = urutan rute di Pengaturan');
ok($z['r']['s'] === 200, 'Patroli dengan rute baru dapat diselesaikan (13/13)', $z['r']['j']);
// batas respons: SATU angka dari Pengaturan (7 menit) juga untuk cek ACAK
$ac = q1("SELECT id FROM cek_kehadiran WHERE pemicu='ACAK' AND status='DIJADWALKAN' AND jadwal_id={$b4['jadwal']['id']} ORDER BY id LIMIT 1");
$db->query("UPDATE cek_kehadiran SET waktu_dijadwalkan='" . t($D3, '09:00') . "' WHERE id={$ac['id']}"); tick(t($D3, '09:01'));
$tg = q1("SELECT TIMESTAMPDIFF(MINUTE, dikirim_at, batas_at) m FROM cek_kehadiran_target WHERE cek_id={$ac['id']}");
ok($tg && (int) $tg['m'] === 7, 'Cek ACAK memakai batas respons dari Pengaturan (7 menit, bukan angka tersembunyi)', $tg);

section('PENILAIAN KINERJA — temuan otomatis, nilai, klarifikasi, keputusan GM (PRD §13)');
$T = t($D3, '09:30'); lg('superadmin', $T); lg('satpam1', $T);
$tm = static fn (string $u, string $kode) => q("SELECT t.* FROM temuan t WHERE t.pengguna_id={$GLOBALS['IDS'][$u]} AND t.kode='$kode' ORDER BY t.id");
ok(count($tm('satpam1', 'T-01')) === 1 && (float) $tm('satpam1', 'T-01')[0]['poin_efektif'] === 0.0, 'T-01: terlambat ≤ 15 menit tercatat otomatis, 0 poin');
ok(count($tm('satpam3', 'T-05')) === 1 && (float) $tm('satpam3', 'T-05')[0]['poin_efektif'] === 2.0, 'T-05: laporan terlambat (15.05) −2');
ok(count($tm('satpam3', 'T-20')) === 1 && (float) $tm('satpam3', 'T-20')[0]['poin_efektif'] === 5.0 && $tm('satpam3', 'T-20')[0]['aspek'] === 'A', 'T-20: tidak merespons cek kehadiran −5 (aspek A)');
ok(count($tm('satpam5', 'T-03')) === 1 && (float) $tm('satpam5', 'T-03')[0]['poin_efektif'] === 20.0, 'T-03: mangkir −20');
ok(count($tm('satpam3', 'T-06')) >= 2 && $tm('satpam3', 'T-06')[0]['rujukan_tipe'] === 'slot_laporan', 'T-06: laporan tidak dikirim −5 per laporan (setelah batas boleh terlambat)', count($tm('satpam3', 'T-06')));
$n06 = count($tm('satpam3', 'T-06')); tick(t($D3, '09:31'));
ok(count($tm('satpam3', 'T-06')) === $n06, 'Mesin temuan idempoten (tick ulang tidak menggandakan)');
ok(!q("SELECT 1 FROM temuan t JOIN slot_laporan s ON s.id=t.rujukan_id AND t.rujukan_tipe='slot_laporan' JOIN jadwal j ON j.id=s.jadwal_id WHERE t.kode='T-06' AND j.status='MANGKIR'"), 'Shift mangkir tidak ikut kena T-06 per laporan (sudah T-03)');
ok((int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='TEMUAN_BARU' AND pengguna_id={$IDS['satpam3']}")['c'] >= 3, 'Satpam diberi tahu setiap temuan baru');
$PER = (int) substr($D0, 8, 2) >= 26 ? date('Y-m', strtotime(substr($D0, 0, 8) . '01 +1 month')) : substr($D0, 0, 7);
$rk = api('superadmin', 'GET', "admin/penilaian?periode=$PER", [], $T);
ok($rk['s'] === 200 && $rk['d']['periode'] === $PER && str_starts_with($rk['d']['label'], '26 '), 'Rekap periode 26–25 (' . ($rk['d']['label'] ?? '?') . ')', $rk['j']);
$byU = array_column($rk['d']['rekap'] ?? [], null, 'username');
$cek = true; foreach ($byU as $u => $r) {
    $harap = 0; foreach (['A' => 20, 'B' => 30, 'C' => 20, 'D' => 15, 'E' => 15] as $a => $bobot) { $pot = (float) (q1("SELECT COALESCE(SUM(poin_efektif),0) p FROM temuan WHERE pengguna_id={$r['pengguna_id']} AND periode='$PER' AND status<>'DIBATALKAN' AND aspek='$a'")['p']); $harap += max(0, $bobot - $pot); }
    $kat = $harap >= 90 ? 'A' : ($harap >= 75 ? 'B' : ($harap >= 60 ? 'C' : 'D'));
    if (abs($r['total'] - $harap) > 0.001 || $r['kategori'] !== $kat) { $cek = false; echo "   $u: api {$r['total']}/{$r['kategori']} harap $harap/$kat\n"; }
}
ok($cek && count($byU) >= 5, 'Nilai = Σ max(0, bobot aspek − poin) per aspek; kategori A/B/C/D sesuai ambang 90/75/60');
ok($byU['satpam3']['total'] < 100 && $byU['satpam3']['jumlah_temuan'] >= 4, 'Satpam3 nilainya berkurang (' . $byU['satpam3']['total'] . ')');
lg('satpam3', $T); $ns = api('satpam3', 'GET', 'satpam/nilai', [], $T)['d'];
ok(abs($ns['nilai']['total'] - $byU['satpam3']['total']) < 0.001 && count($ns['temuan']) === $byU['satpam3']['jumlah_temuan'], 'Satpam melihat nilai & daftar temuannya sendiri (sama dengan rekap Superadmin)');
ok(isset(beranda('satpam3', $T)['nilai']['total']), 'Beranda satpam memuat ringkasan nilai periode berjalan');
// klarifikasi
$t20 = $tm('satpam3', 'T-20')[0]['id'];
ok(api('satpam3', 'POST', "satpam/temuan/$t20/klarifikasi", ['json' => ['narasi' => 'pendek']], $T)['kode'] === 'NARASI', 'Klarifikasi minimal 10 karakter');
ok(api('satpam1', 'POST', "satpam/temuan/$t20/klarifikasi", ['json' => ['narasi' => 'bukan temuan saya sendiri']], $T)['s'] === 404, 'Tidak bisa klarifikasi temuan orang lain');
$r = api('satpam3', 'POST', "satpam/temuan/$t20/klarifikasi", ['json' => ['narasi' => 'HP kehabisan baterai saat cek, sudah lapor kendala.']], $T);
ok($r['s'] === 201, 'Satpam mengajukan klarifikasi dalam 3 hari', $r['j']);
ok(api('satpam3', 'POST', "satpam/temuan/$t20/klarifikasi", ['json' => ['narasi' => 'klarifikasi kedua kalinya']], $T)['kode'] === 'SUDAH_DIAJUKAN', 'Klarifikasi hanya sekali per temuan');
$t01 = $tm('satpam1', 'T-01')[0]['id']; lg('satpam1', t($D3, '09:40'));
ok(api('satpam1', 'POST', "satpam/temuan/$t01/klarifikasi", ['json' => ['narasi' => 'macet di jalan raya pagi itu']], t($D3, '09:40'))['kode'] === 'LEWAT_BATAS', 'Lewat 3 hari: klarifikasi ditolak (dianggap menerima temuan)');
$ak = api('superadmin', 'GET', "admin/penilaian?periode=$PER", [], $T)['d']['klarifikasi'];
ok(count($ak) === 1 && (int) $ak[0]['temuan_id'] === (int) $t20, 'Klarifikasi masuk antrean keputusan Superadmin');
ok((int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='KLARIFIKASI_MASUK' AND pengguna_id={$IDS['superadmin']}")['c'] === 1, 'Superadmin dinotifikasi klarifikasi');
// keputusan GM
$sebelum = $byU['satpam3']['total'];
ok(api('superadmin', 'POST', "admin/temuan/$t20/keputusan", ['json' => ['aksi' => 'KURANGI', 'poin' => 9, 'alasan' => 'Kendala baterai dapat dimaklumi sebagian.']], $T)['kode'] === 'POIN', 'Kurangi: poin baru harus lebih kecil dari poin semula');
$r = api('superadmin', 'POST', "admin/temuan/$t20/keputusan", ['json' => ['aksi' => 'KURANGI', 'poin' => 2, 'alasan' => 'Kendala baterai dapat dimaklumi sebagian.']], $T);
ok($r['s'] === 200 && $r['d']['status'] === 'DIKURANGI' && $r['d']['poin'] == 2, 'GM mengurangi poin T-20 dari 5 menjadi 2', $r['j']);
$sesudah = api('superadmin', 'GET', "admin/penilaian/{$IDS['satpam3']}?periode=$PER", [], $T)['d'];
ok(abs($sesudah['nilai']['total'] - ($sebelum + 3)) < 0.001 && $sesudah['temuan'][array_search($t20, array_column($sesudah['temuan'], 'id'))]['keputusan']['aksi'] === 'KURANGI', 'Nilai satpam naik 3 poin; keputusan tampil di rincian');
ok(count(api('superadmin', 'GET', "admin/penilaian?periode=$PER", [], $T)['d']['klarifikasi']) === 0 && q1("SELECT status FROM klarifikasi WHERE temuan_id=$t20")['status'] === 'DIPUTUSKAN', 'Klarifikasi berstatus diputuskan');
$t05 = $tm('satpam3', 'T-05')[0]['id'];
$r = api('superadmin', 'POST', "admin/temuan/$t05/keputusan", ['json' => ['aksi' => 'BATALKAN']], $T);
ok($r['s'] === 200 && $r['d']['status'] === 'DIBATALKAN' && $r['d']['poin'] == 0 && q1("SELECT alasan FROM keputusan_temuan WHERE temuan_id=$t05 ORDER BY id DESC LIMIT 1")['alasan'] === 'Tanpa catatan', 'GM membatalkan temuan tanpa catatan (poin 0, jejak "Tanpa catatan")');
$err = ''; try { $db->query("DELETE FROM keputusan_temuan WHERE temuan_id=$t05"); } catch (mysqli_sql_exception $e) { $err = $e->getMessage(); }
ok($err !== '', 'Keputusan GM permanen (tidak bisa dihapus di DB)');
ok(api('satpam3', 'POST', "admin/temuan/$t05/keputusan", ['json' => ['aksi' => 'BATALKAN', 'alasan' => 'coba-coba membatalkan sendiri']], $T)['s'] === 403, 'Satpam tidak bisa memutuskan temuan');
// KEMBALIKAN KE 100 (per satpam) + urungkan
$n3 = api('superadmin', 'GET', "admin/penilaian/{$IDS['satpam3']}?periode=$PER", [], $T)['d'];
$berpoin = count(array_filter($n3['temuan'], fn ($x) => $x['status'] !== 'DIBATALKAN' && $x['poin'] > 0));
$kb = api('superadmin', 'POST', "admin/penilaian/{$IDS['satpam3']}/kembalikan?periode=$PER", ['json' => []], $T);
$n3b = api('superadmin', 'GET', "admin/penilaian/{$IDS['satpam3']}?periode=$PER", [], $T)['d'];
ok($kb['s'] === 200 && $berpoin > 0 && $kb['d']['jumlah_temuan'] === $berpoin && abs($kb['d']['nilai_sebelum'] - $n3['nilai']['total']) < 0.001 && $n3b['nilai']['total'] == 100, "Kembalikan ke 100: $berpoin temuan dibatalkan sekaligus, nilai " . $n3['nilai']['total'] . ' → 100', $kb['j']);
ok(count($n3b['temuan']) === count($n3['temuan']) && ($n3b['pengembalian']['id'] ?? 0) === $kb['d']['pemulihan_id'] && (int) q1("SELECT COUNT(*) c FROM keputusan_temuan WHERE alasan='Kembalikan ke 100: Tanpa catatan'")['c'] === $berpoin, 'Temuan tetap tercatat (Dibatalkan + keputusan per temuan) & tombol Urungkan tersedia');
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi='NILAI_DIKEMBALIKAN' AND entitas_id={$IDS['satpam3']}")['c'] === 1 && (int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='NILAI_DIKEMBALIKAN' AND pengguna_id={$IDS['satpam3']}")['c'] === 1, 'Satu entri audit NILAI_DIKEMBALIKAN + satpam diberi tahu');
ok(api('superadmin', 'POST', "admin/penilaian/{$IDS['satpam3']}/kembalikan?periode=$PER", ['json' => []], $T)['kode'] === 'SUDAH_100', 'Kembalikan lagi saat sudah 100 → ditolak dengan pesan jelas');
ok(api('satpam3', 'POST', "admin/penilaian/{$IDS['satpam3']}/kembalikan?periode=$PER", ['json' => []], $T)['s'] === 403, 'Hanya Superadmin');
$ur = api('superadmin', 'POST', "admin/penilaian/kembalikan/{$kb['d']['pemulihan_id']}/urungkan", ['json' => []], $T);
$n3c = api('superadmin', 'GET', "admin/penilaian/{$IDS['satpam3']}?periode=$PER", [], $T)['d'];
ok($ur['s'] === 200 && $ur['d']['temuan_dipulihkan'] === $berpoin && abs($n3c['nilai']['total'] - $n3['nilai']['total']) < 0.001 && $n3c['pengembalian'] === null, 'Urungkan: semua temuan berlaku lagi, nilai kembali ' . $n3['nilai']['total'], $ur['j']);
ok(array_column($n3c['temuan'], 'status', 'id') === array_column($n3['temuan'], 'status', 'id') && array_column($n3c['temuan'], 'poin', 'id') == array_column($n3['temuan'], 'poin', 'id'), 'Status & poin tiap temuan persis seperti sebelum dikembalikan (termasuk yang Dikurangi)');
ok(api('superadmin', 'POST', "admin/penilaian/kembalikan/{$kb['d']['pemulihan_id']}/urungkan", ['json' => []], $T)['kode'] === 'SUDAH_DIURUNGKAN', 'Urungkan dua kali ditolak');
// temuan manual + bukti
$png = $TMP . '/bukti.png'; $im = imagecreatetruecolor(640, 400); imagefill($im, 0, 0, imagecolorallocate($im, 30, 90, 160)); imagepng($im, $png);
$f0 = ['pengguna_id' => $IDS['satpam4'], 'kode' => 'T-11', 'waktu' => t($D3, '03:10'), 'narasi' => 'Kedapatan tidur di pos saat kunjungan manajemen pukul 03.10.'];
ok(api('superadmin', 'POST', 'admin/temuan', ['form' => ['sumber_bukti' => 'NGASAL'] + $f0], $T)['kode'] === 'SUMBER_BUKTI', 'Sumber bukti yang tidak dikenal ditolak');
ok(api('superadmin', 'POST', 'admin/temuan', ['form' => ['sumber_bukti' => 'CCTV', 'waktu' => t($D3, '23:59')] + $f0], $T)['kode'] === 'WAKTU', 'Waktu kejadian di masa depan ditolak');
// masa adaptasi (diisi s.d. D3 pada uji konfigurasi): temuan dicatat tetapi 0 poin
$ad = api('superadmin', 'POST', 'admin/temuan', ['form' => ['pengguna_id' => $IDS['satpam5'], 'kode' => 'T-17', 'waktu' => t($D3, '08:00')]], $T);
ok($ad['s'] === 201 && $ad['d']['poin'] == 0 && $ad['d']['masa_adaptasi'] === true && $ad['d']['poin_katalog'] == 3, 'Masa adaptasi: temuan tetap dicatat, poin 0', $ad['j']);
ok($ad['d']['sumber_bukti'] === null && $ad['d']['narasi'] === null, 'Temuan manual tanpa sumber bukti & uraian diterima (opsional)');
ok(api('superadmin', 'PUT', 'superadmin/pengaturan', ['json' => ['pengaturan' => ['penilaian.masa_adaptasi_sampai' => null]]], $T)['s'] === 200, 'Masa adaptasi diakhiri (dikosongkan)');
$r = api('superadmin', 'POST', 'admin/temuan', ['form' => ['sumber_bukti' => 'KESAKSIAN_MANAJEMEN', 'lampiran[]' => new CURLFile($png, 'image/png', 'bukti.png')] + $f0], $T);
ok($r['s'] === 201 && $r['d']['poin'] == 20 && $r['d']['sumber_bukti'] === 'KESAKSIAN_MANAJEMEN', 'Temuan manual T-11 (−20) + lampiran tangkapan layar PNG', $r['j']);
api('superadmin', 'POST', 'admin/temuan', ['form' => ['pengguna_id' => $IDS['satpam4'], 'kode' => 'T-10', 'waktu' => t($D3, '03:40'), 'sumber_bukti' => 'CCTV', 'narasi' => 'Pos 1 kosong 25 menit terekam CCTV gerbang.']], $T);
$n4 = api('superadmin', 'GET', "admin/penilaian/{$IDS['satpam4']}?periode=$PER", [], $T)['d'];
$asC = array_column($n4['nilai']['aspek'], null, 'kode')['C'];
ok($asC['skor'] == 0 && $asC['potong'] == 30, 'Skor aspek tidak bisa di bawah 0 (C: potong 30 dari bobot 20 → 0)');
$lamp = $n4['temuan'][array_search('T-11', array_column($n4['temuan'], 'kode'))]['lampiran'][0] ?? 0;
lg('satpam4', $T);
ok($lamp && api('satpam4', 'GET', "berkas/$lamp", [], $T)['s'] === 200 && api('satpam3', 'GET', "berkas/$lamp", [], $T)['s'] === 403, 'Satpam bisa melihat bukti temuannya sendiri, satpam lain tidak');
ok(api('satpam4', 'GET', 'admin/penilaian', [], $T)['s'] === 403, 'Satpam tidak bisa membuka rekap penilaian semua orang');
// tinjauan → temuan
$cekLuar = q1("SELECT id, pengguna_id FROM cek_kehadiran_target WHERE tinjauan_status='MENUNGGU' AND status='DIRESPONS' ORDER BY id LIMIT 1");
$r = api('superadmin', 'POST', "admin/tinjauan/cek/{$cekLuar['id']}", ['json' => ['keputusan' => 'TEMUAN']], $T); // catatan opsional
ok($r['s'] === 200 && $r['d']['temuan_id'] && q1("SELECT kode,poin_efektif FROM temuan WHERE id={$r['d']['temuan_id']}") === ['kode' => 'T-09', 'poin_efektif' => '5.00'], '"Jadikan temuan" dari antrean = temuan T-09 −5 berpoin', $r['j']);
$t09 = $r['d']['temuan_id'];
$un = api('superadmin', 'POST', "admin/tinjauan/cek/{$cekLuar['id']}/urungkan", ['json' => []], $T);
ok($un['s'] === 200 && q1("SELECT status FROM temuan WHERE id=$t09")['status'] === 'DIBATALKAN' && q1("SELECT tinjauan_status FROM cek_kehadiran_target WHERE id={$cekLuar['id']}")['tinjauan_status'] === 'MENUNGGU' && !q1("SELECT 1 FROM notifikasi WHERE tipe='TEMUAN_BARU' AND JSON_EXTRACT(data_json,'$.temuan_id')=$t09"), 'Urungkan "Jadikan temuan": temuan batal, kembali ke antrean, notifikasi satpam ditarik', $un['j']);
$r = api('superadmin', 'POST', "admin/tinjauan/cek/{$cekLuar['id']}", ['json' => ['keputusan' => 'TEMUAN']], $T);
ok($r['s'] === 200 && $r['d']['temuan_id'] && $r['d']['temuan_id'] !== $t09 && q1("SELECT status FROM temuan WHERE id={$r['d']['temuan_id']}")['status'] === 'AKTIF', 'Setelah diurungkan, "Jadikan temuan" lagi membuat temuan baru');
ok(str_starts_with(q1("SELECT judul FROM notifikasi WHERE tipe='TEMUAN_BARU' ORDER BY id DESC LIMIT 1")['judul'], 'Temuan: Lokasi tidak sesuai (−5)'), 'Teks notifikasi temuan: nama singkat + poin', q1("SELECT judul, isi FROM notifikasi WHERE tipe='TEMUAN_BARU' ORDER BY id DESC LIMIT 1"));
$tg = api('superadmin', 'GET', "admin/penilaian?periode=$PER", [], $T)['d'];
ok(count($tg['katalog']) === 20 && !in_array('T-08', array_column($tg['katalog'], 'kode'), true) && in_array('T-21', array_column($tg['katalog'], 'kode'), true), 'Katalog aktif = PRD §13.3 (T-21 ada; T-08 izin rekan nonaktif)');
ok(api('superadmin', 'POST', 'admin/penilaian/tutup', ['json' => ['periode' => $PER]], $T)['kode'] === 'BELUM_BERAKHIR', 'Tutup buku ditolak sebelum periode berakhir');
$dash = api('superadmin', 'GET', 'admin/dashboard', [], $T)['d'];
ok(count($dash['nilai']['satpam']) >= 5 && isset($dash['nilai']['satpam'][0]['kategori']), 'Dashboard Superadmin menampilkan nilai semua satpam');

section('RIWAYAT — filter, cari nama, CRUD dengan jejak (Superadmin)');
$T = t($D3, '09:50'); lg('superadmin', $T); lg('satpam4', $T);
$rw = static fn (string $j, array $q, ?string $now = null) => api('superadmin', 'GET', "admin/riwayat/$j?" . http_build_query($q), [], $now ?? $T);
$rst = array_column($rw('serah-terima', ['rentang' => 'tanggal', 'tanggal' => $D0])['d']['data'] ?? [], 'inventaris');
ok(in_array('2 tidak sesuai: Keranjang paket kurang (3/4), Kipas rusak', $rst, true) || (bool) array_filter($rst, fn ($x) => is_string($x) && str_starts_with($x, '2 tidak sesuai')), 'Riwayat serah terima: ringkasan inventaris', $rst);
$r = $rw('absensi', ['rentang' => 'tanggal', 'tanggal' => $D0]);
ok($r['s'] === 200 && $r['d']['jumlah'] >= 3 && $r['d']['label'] === "Tanggal $D0", 'Riwayat absensi tanggal tertentu (filter Tanggal tetap ada)', $r['j']);
$nSatu = count(array_filter($r['d']['data'], fn ($x) => $x['nama'] === 'Satpam Satu'));
$c = $rw('absensi', ['rentang' => 'tanggal', 'tanggal' => $D0, 'cari' => 'satu']);
ok($c['d']['jumlah'] === $nSatu && $nSatu > 0 && !array_filter($c['d']['data'], fn ($x) => $x['nama'] !== 'Satpam Satu'), 'Cari nama satpam ("satu") hanya menampilkan Satpam Satu');
ok($rw('absensi', ['rentang' => 'tanggal', 'tanggal' => $D0, 'cari' => '%'])['d']['jumlah'] === 0, 'Karakter % di pencarian diperlakukan harfiah');
$h = $rw('absensi', ['rentang' => 'hari'], t($D0, '23:00')); $m = $rw('absensi', ['rentang' => 'minggu'], t($D0, '23:00')); $b = $rw('absensi', ['rentang' => 'bulan'], t($D0, '23:00'));
ok($h['d']['label'] === 'Hari ini' && $h['d']['dari'] === $D0 && $m['d']['label'] === 'Minggu ini' && $m['d']['dari'] <= $D0 && $m['d']['sampai'] >= $D0 && date('N', strtotime($m['d']['dari'])) == 1, 'Filter Hari ini / Minggu ini (Senin–Minggu)', [$h['d']['dari'], $m['d']['dari'], $m['d']['sampai']]);
ok($b['d']['dari'] === substr($D0, 0, 8) . '01' && $b['d']['jumlah'] >= $h['d']['jumlah'] && $m['d']['jumlah'] >= $h['d']['jumlah'], 'Filter Bulan ini (tgl 1 – akhir bulan) mencakup hari ini');
ok(api('satpam4', 'GET', 'admin/riwayat/absensi', [], $T)['s'] === 403 && api('satpam4', 'PUT', 'admin/riwayat/absensi/1', ['json' => ['waktu_server' => t($D0, '07:00'), 'alasan' => 'coba ubah sendiri']], $T)['s'] === 403, 'CRUD riwayat hanya Superadmin (satpam 403)');
// UBAH: absen satpam1 08:05 (T-01, 0 poin) dikoreksi jadi 08:20 -> terlambat berat (T-02 −5)
$abs1 = q1("SELECT id FROM absensi WHERE pengguna_id={$IDS['satpam1']} AND jenis='MASUK' AND DATE(waktu_server)='$D0'")['id'];
ok(api('superadmin', 'PUT', "admin/riwayat/absensi/$abs1", ['json' => ['waktu_server' => t($D0, '23:59'), 'alasan' => 'uji waktu masa depan ditolak']], t($D0, '20:00'))['kode'] === 'WAKTU', 'Ubah: waktu di masa depan ditolak');
$r = api('superadmin', 'PUT', "admin/riwayat/absensi/$abs1", ['json' => ['waktu_server' => t($D0, '08:20')]], $T); // tanpa catatan (opsional)
ok($r['s'] === 200 && $r['d']['dikoreksi_at'], 'Koreksi jam absen tersimpan', $r['j']);
$a1 = q1("SELECT waktu_server,status_waktu,menit_terlambat FROM absensi WHERE id=$abs1");
ok($a1['waktu_server'] === t($D0, '08:20') && $a1['status_waktu'] === 'TERLAMBAT' && (int) $a1['menit_terlambat'] === 20, 'Status terlambat dihitung ulang (20 mnt dari jam mulai shift 08.00)');
ok(q1("SELECT status FROM temuan WHERE rujukan_tipe='absensi' AND rujukan_id=$abs1 AND kode='T-01'")['status'] === 'DIBATALKAN' && q1("SELECT poin_efektif FROM temuan WHERE rujukan_tipe='absensi' AND rujukan_id=$abs1 AND kode='T-02' AND status='AKTIF'")['poin_efektif'] === '5.00', 'Temuan ikut disesuaikan: T-01 dibatalkan, T-02 −5 dibuat');
$jj = api('superadmin', 'GET', "admin/riwayat/absensi/$abs1/jejak", [], $T)['d'];
ok(count($jj) === 1 && $jj[0]['aksi'] === 'UBAH' && str_starts_with($jj[0]['sebelum']['waktu_server'], "$D0 08:05") && $jj[0]['sesudah']['waktu_server'] === t($D0, '08:20') && $jj[0]['oleh'] === 'Superadmin (GM)' && $jj[0]['alasan'] === 'Tanpa catatan', 'Jejak menyimpan nilai lama → baru, siapa, dan "Tanpa catatan" bila catatan dikosongkan');
ok(api('superadmin', 'PUT', "admin/riwayat/absensi/$abs1", ['json' => ['waktu_server' => t($D0, '08:20'), 'alasan' => 'tidak ada perubahan apa pun']], $T)['kode'] === 'KOSONG', 'Ubah tanpa perubahan ditolak');
$err = ''; try { $db->query("UPDATE absensi SET waktu_server='" . t($D0, '07:00') . "' WHERE id=$abs1"); } catch (mysqli_sql_exception $e) { $err = $e->getMessage(); }
ok(str_contains($err, 'ABSENSI_BUKTI_IMMUTABLE'), 'Di luar aplikasi, bukti absensi tetap tidak bisa diubah langsung di DB');
$err = ''; try { $db->query('DELETE FROM koreksi_riwayat'); } catch (mysqli_sql_exception $e) { $err = $e->getMessage(); }
ok(str_contains($err, 'KOREKSI_IMMUTABLE'), 'Jejak koreksi permanen (tidak bisa dihapus)');
// HAPUS (batal) & PULIH
$r = api('superadmin', 'POST', "admin/riwayat/absensi/$abs1/batal", ['json' => ['alasan' => 'Data ganda saat uji coba sistem.']], $T);
ok($r['s'] === 200 && $r['d']['dibatalkan_at'], 'Hapus = dibatalkan (bukan dihapus permanen)');
ok(!array_filter($rw('absensi', ['rentang' => 'tanggal', 'tanggal' => $D0])['d']['data'], fn ($x) => (int) $x['id'] === (int) $abs1), 'Data yang dihapus hilang dari daftar riwayat');
$sb = array_values(array_filter($rw('absensi', ['rentang' => 'tanggal', 'tanggal' => $D0, 'batal' => 1])['d']['data'], fn ($x) => (int) $x['id'] === (int) $abs1));
ok(count($sb) === 1 && $sb[0]['dibatalkan_at'], '"Tampilkan yang dibatalkan" memperlihatkannya kembali');
ok(q1("SELECT COUNT(*) c FROM temuan WHERE rujukan_tipe='absensi' AND rujukan_id=$abs1 AND status='AKTIF'")['c'] == 0 && (int) q1("SELECT COUNT(*) c FROM absensi WHERE id=$abs1")['c'] === 1, 'Temuan berpoin terkait ikut dibatalkan; baris asli tetap ada di DB');
ok(api('superadmin', 'POST', "admin/riwayat/absensi/$abs1/batal", ['json' => ['alasan' => 'menghapus dua kali seharusnya ditolak']], $T)['kode'] === 'SUDAH_DIBATALKAN', 'Hapus dua kali ditolak');
ok(api('superadmin', 'PUT', "admin/riwayat/absensi/$abs1", ['json' => ['waktu_server' => t($D0, '08:00'), 'alasan' => 'mengubah data yang sudah dihapus']], $T)['kode'] === 'DIBATALKAN', 'Data dibatalkan tidak bisa diubah sebelum dipulihkan');
$r = api('superadmin', 'POST', "admin/riwayat/absensi/$abs1/pulih", ['json' => ['alasan' => 'Ternyata bukan data ganda, dipulihkan.']], $T);
ok($r['s'] === 200 && !$r['d']['dibatalkan_at'] && q1("SELECT poin_efektif FROM temuan WHERE rujukan_tipe='absensi' AND rujukan_id=$abs1 AND status='AKTIF'")['poin_efektif'] === '5.00', 'Pulihkan: data tampil lagi & temuan T-02 −5 dibuat ulang');
ok(count(api('superadmin', 'GET', "admin/riwayat/absensi/$abs1/jejak", [], $T)['d']) === 3, 'Jejak: UBAH → BATAL → PULIH');
// TAMBAH manual
$r = api('superadmin', 'POST', 'admin/riwayat/kendala', ['json' => ['pengguna_id' => $IDS['satpam2'], 'jenis' => 'HP_MATI', 'narasi' => 'HP mati total, lapor lewat telepon pos.', 'waktu' => t($D1, '02:10')]], $T); // tanpa catatan
ok($r['s'] === 201 && $r['d']['manual'] === true, 'Tambah kendala manual', $r['j']);
$sl = q1("SELECT s.id FROM slot_laporan s JOIN jadwal j ON j.id=s.jadwal_id WHERE j.pengguna_id={$IDS['satpam3']} AND j.tanggal='$D0' AND s.jam_lapor='" . t($D0, '20:00') . "'")['id'];
ok((int) q1("SELECT COUNT(*) c FROM temuan WHERE kode='T-06' AND rujukan_tipe='slot_laporan' AND rujukan_id=$sl AND status='AKTIF'")['c'] === 1, 'Prasyarat: slot 20.00 satpam3 punya T-06 (tidak dikirim)');
$op = api('superadmin', 'GET', "riwayat-opsi?pengguna_id={$IDS['satpam3']}&tanggal=$D0", [], $T); $op = api('superadmin', 'GET', "admin/riwayat-opsi?pengguna_id={$IDS['satpam3']}&tanggal=$D0", [], $T)['d'];
ok(in_array((int) $sl, array_map('intval', array_column($op['slot'], 'id')), true) && count($op['satpam']) >= 5, 'Form Tambah memuat daftar satpam & slot yang belum ada laporannya');
$r = api('superadmin', 'POST', 'admin/riwayat/laporan', ['json' => ['pengguna_id' => $IDS['satpam3'], 'slot_id' => $sl, 'kondisi' => 'AMAN', 'narasi' => 'Dilaporkan via WhatsApp karena aplikasi error.', 'waktu' => t($D0, '21:30'), 'alasan' => 'Laporan masuk lewat WhatsApp, dicatat manual.']], $T);
ok($r['s'] === 201 && $r['d']['manual'] === true, 'Tambah laporan manual untuk slot terlewat', $r['j']);
ok(q1("SELECT status FROM slot_laporan WHERE id=$sl")['status'] === 'TERLAMBAT' && q1("SELECT status FROM temuan WHERE kode='T-06' AND rujukan_tipe='slot_laporan' AND rujukan_id=$sl ORDER BY id LIMIT 1")['status'] === 'DIBATALKAN' && q1("SELECT poin_efektif FROM temuan WHERE kode='T-05' AND rujukan_tipe='slot_laporan' AND rujukan_id=$sl AND status='AKTIF'")['poin_efektif'] === '2.00', 'Slot jadi Terlambat: T-06 (−5) dibatalkan, diganti T-05 (−2)');
ok(api('superadmin', 'POST', 'admin/riwayat/laporan', ['json' => ['pengguna_id' => $IDS['satpam3'], 'slot_id' => $sl, 'waktu' => t($D0, '21:40'), 'alasan' => 'mencoba menambah laporan kedua']], $T)['kode'] === 'SUDAH_ADA', 'Satu slot tidak bisa punya dua laporan');
$jm = q1("SELECT id FROM jadwal WHERE pengguna_id={$IDS['satpam5']} AND tanggal='$D1'")['id'];
ok(q1("SELECT status FROM jadwal WHERE id=$jm")['status'] === 'MANGKIR' && (int) q1("SELECT COUNT(*) c FROM temuan WHERE kode='T-03' AND rujukan_id=$jm AND status='AKTIF'")['c'] === 1, 'Prasyarat: satpam5 shift L D1 tercatat mangkir (T-03 −20)');
ok(api('superadmin', 'POST', 'admin/riwayat/absensi', ['json' => ['pengguna_id' => $IDS['satpam5'], 'jadwal_id' => $jm, 'jenis' => 'PULANG', 'waktu' => t($D2, '08:01'), 'alasan' => 'pulang dulu tanpa masuk ditolak']], $T)['kode'] === 'BELUM_MASUK', 'Absen pulang manual ditolak bila belum ada absen masuk');
$r = api('superadmin', 'POST', 'admin/riwayat/absensi', ['json' => ['pengguna_id' => $IDS['satpam5'], 'jadwal_id' => $jm, 'jenis' => 'MASUK', 'waktu' => t($D1, '08:05'), 'alasan' => 'HP satpam rusak, hadir tepat waktu dikonfirmasi CCTV.']], $T);
ok($r['s'] === 201 && q1("SELECT status FROM jadwal WHERE id=$jm")['status'] === 'SELESAI', 'Absen masuk manual: jadwal mangkir menjadi hadir (shift sudah lewat → selesai)', $r['j']);
ok(q1("SELECT status FROM temuan WHERE kode='T-03' AND rujukan_id=$jm")['status'] === 'DIBATALKAN' && q1("SELECT berkas_id, manual FROM absensi WHERE id={$r['d']['id']}") === ['berkas_id' => null, 'manual' => '1'], 'T-03 mangkir dibatalkan otomatis; absen manual tanpa foto bertanda manual');
ok(api('superadmin', 'POST', 'admin/riwayat/absensi', ['json' => ['pengguna_id' => $IDS['satpam5'], 'jadwal_id' => $jm, 'jenis' => 'MASUK', 'waktu' => t($D1, '08:06'), 'alasan' => 'absen masuk ganda harus ditolak']], $T)['kode'] === 'SUDAH_ADA', 'Absen masuk ganda ditolak');
ok(api('superadmin', 'POST', 'admin/riwayat/patroli', ['json' => ['pengguna_id' => $IDS['satpam5'], 'alasan' => 'patroli manual tidak didukung']], $T)['s'] === 422 || api('superadmin', 'POST', 'admin/riwayat/patroli', ['json' => ['pengguna_id' => $IDS['satpam5'], 'alasan' => 'patroli manual tidak didukung']], $T)['s'] >= 400, 'Patroli tidak bisa ditambah manual');
// UBAH jenis lain
$k = q1("SELECT id FROM kendala WHERE manual=1 ORDER BY id DESC LIMIT 1")['id'];
$r = api('superadmin', 'PUT', "admin/riwayat/kendala/$k", ['json' => ['jenis' => 'SINYAL', 'alasan' => 'Salah pilih jenis saat mencatat.']], $T);
ok($r['s'] === 200 && q1("SELECT jenis FROM kendala WHERE id=$k")['jenis'] === 'SINYAL', 'Ubah kendala (data yang dulu terkunci) lewat jalur koreksi');
$stx = q1("SELECT id, paket_sisa FROM serah_terima ORDER BY id LIMIT 1");
$r = api('superadmin', 'PUT', "admin/riwayat/serah-terima/{$stx['id']}", ['json' => ['paket_sisa' => 9, 'alasan' => 'Salah hitung paket, dicek ulang di rak.']], $T);
ok($r['s'] === 200 && (int) q1("SELECT paket_sisa FROM serah_terima WHERE id={$stx['id']}")['paket_sisa'] === 9, 'Ubah angka serah terima');
$ptx = q1("SELECT id FROM patroli WHERE status='SELESAI' AND kondisi='ADA_TEMUAN' ORDER BY id LIMIT 1")['id'];
$r = api('superadmin', 'PUT', "admin/riwayat/patroli/$ptx", ['json' => ['narasi' => 'Pintu pagar samping A6 tidak terkunci; sudah dikunci (dikoreksi).', 'alasan' => 'Melengkapi narasi temuan.']], $T);
ok($r['s'] === 200 && q1("SELECT narasi FROM laporan WHERE patroli_id=$ptx")['narasi'] === 'Pintu pagar samping A6 tidak terkunci; sudah dikunci (dikoreksi).', 'Ubah narasi patroli ikut menyelaraskan laporannya');

section('EKSPOR EXCEL ABSENSI (penggajian)');
$T = t($D3, '10:10'); lg('superadmin', $T);
$ek = static fn (array $q, string $u = 'superadmin') => api($u, 'GET', 'admin/ekspor/absensi?' . http_build_query($q), [], $T);
ok($ek(['dari' => $D0, 'sampai' => $D3], 'satpam4')['s'] === 403, 'Ekspor hanya untuk Superadmin');
ok($ek(['dari' => $D3, 'sampai' => $D0])['kode'] === 'RENTANG' && $ek(['dari' => $D0, 'sampai' => date('Y-m-d', strtotime("$D0 +100 day"))])['kode'] === 'RENTANG' && $ek(['dari' => 'kemarin', 'sampai' => $D0])['kode'] === 'TANGGAL', 'Rentang tidak valid / > 93 hari ditolak');
$x = $ek(['dari' => $D0, 'sampai' => $D3]);
ok($x['s'] === 200 && str_contains($x['hdr'], 'spreadsheetml') && preg_match('/filename="absensi-satpam-' . $D0 . '-sd-' . $D3 . '\.xlsx"/', $x['hdr']) && str_starts_with($x['raw'], 'PK'), 'Unduh Excel (.xlsx) dengan nama berkas berisi rentang tanggal');
$fx = $TMP . '/ekspor.xlsx'; file_put_contents($fx, $x['raw']);
$book = \PhpOffice\PhpSpreadsheet\IOFactory::load($fx);
ok($book->getSheetNames() === ['Rekap', 'Detail Harian', 'Matriks'], 'Tiga sheet: Rekap, Detail Harian, Matriks');
$rekap = $book->getSheetByName('Rekap')->toArray(null, true, false, false);
$baris = []; foreach (array_slice($rekap, 4) as $rr) if ($rr[0] && $rr[0] !== 'TOTAL' && !str_starts_with((string) $rr[0], 'Catatan')) $baris[$rr[1]] = $rr;
$cek = true;
foreach (['satpam1', 'satpam2', 'satpam3', 'satpam4', 'satpam5'] as $u) {
    $jdw = (int) q1("SELECT COUNT(*) c FROM jadwal WHERE pengguna_id={$IDS[$u]} AND tanggal BETWEEN '$D0' AND '$D3' AND kode_shift<>'OFF' AND status<>'DIBATALKAN'")['c'];
    $hdr = (int) q1("SELECT COUNT(DISTINCT j.id) c FROM jadwal j JOIN absensi a ON a.jadwal_id=j.id AND a.jenis='MASUK' AND a.dibatalkan_at IS NULL WHERE j.pengguna_id={$IDS[$u]} AND j.tanggal BETWEEN '$D0' AND '$D3' AND j.kode_shift<>'OFF'")['c'];
    $mk = (int) q1("SELECT COUNT(*) c FROM jadwal j WHERE j.pengguna_id={$IDS[$u]} AND j.tanggal BETWEEN '$D0' AND '$D3' AND j.status='MANGKIR' AND NOT EXISTS (SELECT 1 FROM absensi a WHERE a.jadwal_id=j.id AND a.jenis='MASUK' AND a.dibatalkan_at IS NULL)")['c'];
    $r = $baris[$u] ?? null;
    if (!$r || (int) $r[2] !== $jdw || (int) $r[3] !== $hdr || (int) $r[12] !== $mk) { $cek = false; echo "   $u: excel " . json_encode($r ? [$r[2], $r[3], $r[12]] : null) . " db [$jdw,$hdr,$mk]\n"; }
}
ok($cek, 'Rekap per satpam cocok dengan database (shift terjadwal, hadir, mangkir)');
ok((int) ($baris['satpam5'][19] ?? 0) >= 1 && (int) ($baris['satpam4'][12] ?? 0) >= 1, 'Absen manual & mangkir terhitung di rekap');
ok((int) $baris['satpam1'][10] >= 1 && (int) $baris['satpam1'][11] >= 20, 'Terlambat > 15 menit & total menit terlambat (hasil koreksi riwayat) terhitung');
$det = $book->getSheetByName('Detail Harian')->toArray(null, true, false, false);
$nDet = count(array_filter(array_slice($det, 4), fn ($r) => $r[0]));
ok($nDet === (int) q1("SELECT COUNT(*) c FROM jadwal j JOIN pengguna u ON u.id=j.pengguna_id WHERE j.tanggal BETWEEN '$D0' AND '$D3' AND j.status<>'DIBATALKAN' AND u.peran='SATPAM'")['c'], "Detail Harian: satu baris per jadwal ($nDet)");
ok(count(array_filter(array_slice($det, 4), fn ($r) => str_contains((string) $r[13], 'manual'))) >= 1, 'Detail menandai absen manual di kolom Keterangan');
$mx = json_encode($book->getSheetByName('Matriks')->toArray(null, true, false, false));
ok(str_contains($mx, '"MK"') && str_contains($mx, 'OFF') && str_contains($mx, 'Keterangan:'), 'Matriks berisi kode hadir/terlambat/MK/OFF + legenda');
$x1 = $ek(['dari' => $D0, 'sampai' => $D3, 'pengguna_id' => $IDS['satpam3']]); file_put_contents($fx, $x1['raw']);
$r1 = array_filter(array_slice(\PhpOffice\PhpSpreadsheet\IOFactory::load($fx)->getSheetByName('Rekap')->toArray(null, true, false, false), 4), fn ($r) => $r[0] && $r[0] !== 'TOTAL' && !str_starts_with((string) $r[0], 'Catatan'));
ok(count($r1) === 1 && array_values($r1)[0][1] === 'satpam3' && str_contains($x1['hdr'], '-satpam3.xlsx'), 'Filter satu satpam: hanya baris satpam itu');
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi='EKSPOR_ABSENSI'")['c'] >= 2, 'Setiap ekspor tercatat di audit');

section('SAKLAR KUNCI PERANGKAT (masa pengembangan)');
$T2 = t($D1, '11:40');
ok(q1("SELECT nilai FROM pengaturan WHERE kunci='keamanan.kunci_perangkat'")['nilai'] === 'true', 'Bawaan seed: kunci perangkat AKTIF (aman untuk produksi)');
ok(http('GET', 'waktu')['d']['kunci_perangkat'] === true, '/waktu memberi tahu klien bahwa kunci aktif');
$r = http('POST', 'auth/login', ['json' => ['username' => 'satpam1', 'password' => 'uji-satpam-26'], 'now' => $T2]);
ok($r['s'] === 403 && $r['kode'] === 'PERANGKAT_TERKUNCI', 'Kunci aktif: login satpam dari HP lain ditolak');
ok(api('superadmin', 'PUT', 'superadmin/pengaturan', ['json' => ['pengaturan' => ['keamanan.kunci_perangkat' => false]]], $T2)['s'] === 200, 'Superadmin MEMATIKAN kunci perangkat');
ok(http('GET', 'waktu')['d']['kunci_perangkat'] === false, '/waktu: kunci mati');
$hp2 = http('POST', 'auth/login', ['json' => ['username' => 'satpam1', 'password' => 'uji-satpam-26'], 'now' => $T2]);
$hp3 = http('POST', 'auth/login', ['json' => ['username' => 'satpam1', 'password' => 'uji-satpam-26'], 'device' => str_repeat('b', 64), 'now' => $T2]);
ok($hp2['s'] === 200 && $hp3['s'] === 200 && empty($hp2['d']['device_token']), 'Kunci mati: login satpam yang sama dari 2 "HP" lain berhasil, tanpa mendaftarkan perangkat');
$aktifSebelum = (int) q1("SELECT COUNT(*) c FROM perangkat WHERE status='AKTIF' AND pengguna_id={$IDS['satpam1']}")['c'];
ok(http('GET', 'satpam/beranda', ['token' => $hp2['d']['token'], 'now' => $T2])['s'] === 200 && http('GET', 'satpam/beranda', ['token' => $hp3['d']['token'], 'now' => $T2])['s'] === 200, 'Kunci mati: kedua sesi dapat memakai aplikasi tanpa token perangkat');
ok($aktifSebelum <= 1, 'Tidak ada perangkat baru yang terdaftar saat kunci mati');
ok(api('superadmin', 'PUT', 'superadmin/pengaturan', ['json' => ['pengaturan' => ['keamanan.kunci_perangkat' => true]]], $T2)['s'] === 200, 'Superadmin MENYALAKAN kembali kunci perangkat');
ok(http('GET', 'satpam/beranda', ['token' => $hp2['d']['token'], 'now' => $T2])['kode'] === 'PERANGKAT_TERKUNCI', 'Kunci aktif lagi: sesi dari HP tak terdaftar langsung ditolak');
ok(http('POST', 'auth/login', ['json' => ['username' => 'satpam1', 'password' => 'uji-satpam-26'], 'now' => $T2])['kode'] === 'PERANGKAT_TERKUNCI', 'Kunci aktif lagi: login dari HP lain ditolak seperti semula');
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi='PENGATURAN_DIUBAH' AND sesudah_json LIKE '%kunci_perangkat%'")['c'] === 2, 'Mematikan/menyalakan kunci tercatat di audit');

section('TUTUP BUKU PERIODE (PRD §13.1/13.4)');
[, $akhirPer] = [null, $PER . '-25'];
$TB = date('Y-m-d', strtotime($akhirPer . ' +1 day')) . ' 09:00:00'; lg('superadmin', $TB);
$tid9 = (int) q1("SELECT id FROM temuan WHERE kode='T-02' OR kode='T-06' ORDER BY id LIMIT 1")['id'];
$db->query("INSERT INTO klarifikasi (proyek_id,temuan_id,pengguna_id,narasi,diajukan_at,status) SELECT proyek_id,id,pengguna_id,'uji antrean tutup buku',NOW(),'MENUNGGU' FROM temuan WHERE id=$tid9");
ok(api('superadmin', 'POST', 'admin/penilaian/tutup', ['json' => ['periode' => $PER]], $TB)['kode'] === 'KLARIFIKASI_MENUNGGU', 'Tutup buku ditolak bila masih ada klarifikasi belum diputuskan');
api('superadmin', 'POST', "admin/temuan/$tid9/keputusan", ['json' => ['aksi' => 'TETAP', 'alasan' => 'Bukti cukup, temuan tetap berlaku.']], $TB);
$r = api('superadmin', 'POST', 'admin/penilaian/tutup', ['json' => ['periode' => $PER]], $TB);
ok($r['s'] === 200 && $r['d']['ditutup'] >= 5, 'Tutup buku: nilai akhir, kategori, peringkat tersimpan', $r['j']);
$pb = q("SELECT pengguna_id,total,kategori,peringkat FROM penilaian_bulanan WHERE periode='$PER' AND status='DITUTUP' ORDER BY peringkat");
ok(count($pb) >= 5 && (int) $pb[0]['peringkat'] === 1 && (float) $pb[0]['total'] >= (float) end($pb)['total'], 'Peringkat 1 = nilai tertinggi');
$rx = api('superadmin', 'POST', 'admin/temuan', ['form' => ['pengguna_id' => $IDS['satpam1'], 'kode' => 'T-17', 'waktu' => t($D3, '10:00'), 'sumber_bukti' => 'ADUAN_PENGHUNI', 'narasi' => 'Aduan penghuni unit A2 soal sikap petugas.']], $TB);
ok($rx['kode'] === 'PERIODE_DITUTUP', 'Temuan baru untuk periode tertutup ditolak (trigger DB)');
$rx = api('superadmin', 'POST', "admin/temuan/$tid9/keputusan", ['json' => ['aksi' => 'BATALKAN', 'alasan' => 'mencoba mengubah setelah tutup buku']], $TB);
ok($rx['kode'] === 'PERIODE_DITUTUP', 'Keputusan setelah tutup buku ditolak');
ok(api('superadmin', 'POST', 'admin/penilaian/tutup', ['json' => ['periode' => $PER]], $TB)['kode'] === 'SUDAH_DITUTUP', 'Tutup buku dua kali ditolak');
$baru = api('superadmin', 'GET', 'admin/penilaian', [], $TB)['d'];
ok($baru['periode'] !== $PER && min(array_column($baru['rekap'], 'total')) == 100, 'Periode baru: semua satpam kembali 100 poin');
$kd = array_column(api('superadmin', 'GET', "admin/penilaian?periode=$PER", [], $TB)['d']['rekap'], null, 'username');
ok(str_contains($kd['satpam4']['tindak_lanjut'], 'SP') || $kd['satpam4']['kategori'] !== 'D', 'Tindak lanjut §13.4 untuk kategori D = Surat Peringatan (' . ($kd['satpam4']['kategori'] ?? '?') . ': ' . ($kd['satpam4']['tindak_lanjut'] ?? '') . ')');

// ===================================================================
section('STATISTIK CEK KEHADIRAN (FR-55)');
$st = api('superadmin', 'GET', "admin/cek-kehadiran/statistik?dari=$D0&sampai=$D1", [], $TB);
$sx = array_column($st['d']['satpam'] ?? [], null, 'nama');
ok($st['s'] === 200 && $st['d']['total']['jumlah'] === 3 && $st['d']['total']['direspons'] === 2 && $st['d']['total']['terlewat'] === 1, 'Total: 3 cek, 2 direspons, 1 terlewat', $st['j']);
ok(($sx['Satpam Dua']['jumlah'] ?? 0) === 2 && $sx['Satpam Dua']['persen_respons'] == 100 && $sx['Satpam Dua']['tercepat_detik'] === 120 && $sx['Satpam Dua']['terlama_detik'] === 300 && $sx['Satpam Dua']['rata_detik'] === 210 && $sx['Satpam Dua']['di_luar_area'] === 1, 'Per satpam: jumlah, % respons, rata-rata/tercepat/terlama, di luar area (Satpam Dua)', $sx['Satpam Dua'] ?? null);
ok(($sx['Satpam Tiga']['terlewat'] ?? 0) === 1 && $sx['Satpam Tiga']['persen_respons'] == 0 && $sx['Satpam Tiga']['rata_detik'] === null, 'Satpam yang tidak merespons: terlewat 1, 0%');
$x23 = api('superadmin', 'GET', "admin/cek-kehadiran/statistik?dari=$D2&sampai=$D3", [], $TB)['d'];
ok($x23['total']['jumlah'] === (int) q1("SELECT COUNT(*) c FROM cek_kehadiran_target WHERE dikirim_at >= '$D2' AND dikirim_at < '$D3' + INTERVAL 1 DAY")['c'], 'Rentang lain dihitung terpisah (D2–D3)', $x23);
ok(api('superadmin', 'GET', 'admin/cek-kehadiran/statistik?dari=kemarin', [], $TB)['kode'] === 'TANGGAL', 'Tanggal tidak valid ditolak');
ok(count(api('superadmin', 'GET', "admin/cek-kehadiran?pengguna_id={$IDS['satpam2']}&dari=$D0&sampai=$D1", [], $TB)['d']) === 2, 'Riwayat cek bisa difilter per satpam & tanggal');
lg('satpam1', $TB);
ok(api('satpam1', 'GET', 'admin/cek-kehadiran/statistik', [], $TB)['s'] === 403, 'Statistik hanya Superadmin');

section('SANKSI & SP (FR-42, BR-19/20)');
$sk = api('superadmin', 'GET', 'admin/sanksi', [], $TB);
$rk = array_column($sk['d']['rekomendasi'] ?? [], null, 'pengguna_id');
$k4 = $kd['satpam4']['kategori'];
$harap = ['C' => 'TEGURAN_TERTULIS', 'D' => 'SP1'][$k4] ?? null;
ok($sk['s'] === 200 && $harap && ($rk[$IDS['satpam4']]['tingkat'] ?? '') === $harap && str_contains(implode(' ', $rk[$IDS['satpam4']]['alasan']), 'kategori ' . $k4), "Rekomendasi dari nilai periode yang ditutup: kategori $k4 → " . ($harap ?? '?') . ' (C → teguran tertulis, D → SP 1)', $rk[$IDS['satpam4']] ?? $sk['j']);
ok(!array_filter($sk['d']['rekomendasi'], fn ($x) => in_array($kd[array_search($x['pengguna_id'], $IDS)]['kategori'] ?? '', ['A', 'B'], true) && !$x['temuan_ids']), 'Kategori A/B tanpa temuan baru: tidak ada rekomendasi');
// D: satpam4 dipaksa kategori D pada snapshot tutup buku → SP 1 (belum ada SP berlaku)
$db->query("UPDATE penilaian_bulanan SET kategori='D' WHERE pengguna_id={$IDS['satpam4']} AND periode='$PER'");
$rD = array_column(api('superadmin', 'GET', 'admin/sanksi', [], $TB)['d']['rekomendasi'], null, 'pengguna_id')[$IDS['satpam4']] ?? null;
ok(($rD['tingkat'] ?? '') === 'SP1' && str_contains(implode(' ', $rD['alasan']), 'kategori D'), 'Kategori D → SP 1', $rD);
$db->query("UPDATE penilaian_bulanan SET kategori='$k4' WHERE pengguna_id={$IDS['satpam4']} AND periode='$PER'");
// temuan periode berjalan untuk satpam1: ringan, ringan, ringan(ke-3 → sedang)
$TS = date('Y-m-d', strtotime($akhirPer . ' +1 day')) . ' 10:00:00';
$catat = static fn (string $kode, string $jam, string $nar, ?string $now = null) => api('superadmin', 'POST', 'admin/temuan', ['form' => ['pengguna_id' => $IDS['satpam1'], 'kode' => $kode, 'waktu' => substr($TS, 0, 11) . $jam, 'sumber_bukti' => 'KESAKSIAN_MANAJEMEN', 'narasi' => $nar]], $now ?? $TS);
$catat('T-17', '09:10', 'Seragam tidak lengkap saat apel pagi.');
$r1 = array_column(api('superadmin', 'GET', 'admin/sanksi', [], $TS)['d']['rekomendasi'], null, 'pengguna_id')[$IDS['satpam1']] ?? null;
ok(($r1['tingkat'] ?? '') === 'TEGURAN_LISAN', 'Ringan ke-1 dalam periode → teguran lisan', $r1);
$catat('T-14', '09:20', 'Buku tamu shift pagi tidak diisi lengkap.');
$r1 = array_column(api('superadmin', 'GET', 'admin/sanksi', [], $TS)['d']['rekomendasi'], null, 'pengguna_id')[$IDS['satpam1']] ?? null;
ok(($r1['tingkat'] ?? '') === 'TEGURAN_TERTULIS', 'Ringan ke-2 → teguran tertulis', $r1);
$catat('T-17', '09:30', 'Aduan penghuni A3: petugas tidak sopan.');
$r1 = array_column(api('superadmin', 'GET', 'admin/sanksi', [], $TS)['d']['rekomendasi'], null, 'pengguna_id')[$IDS['satpam1']] ?? null;
ok(($r1['tingkat'] ?? '') === 'SP1' && str_contains(implode(' ', $r1['alasan']), 'ringan ke-3'), 'Ringan ke-3 dalam satu periode dihitung sedang → SP 1', $r1);
$rc = $r1['rincian'];
ok(count($rc['pelanggaran']) >= 3 && $rc['poin'] == 9 && str_contains($rc['ringkas'], 'eragam/sikap/aduan penghuni 2x') && str_contains($rc['kenapa'][0], '3 pelanggaran ringan') && str_contains($rc['kenapa'][0], 'SP 1'), 'Rincian: ringkasan, total poin −9, dan alasan tingkat', $rc);
$p3 = end($rc['pelanggaran']);
ok($p3['poin'] == 3 && str_ends_with($p3['waktu_teks'], '09.30 WIB') && str_contains($p3['waktu_teks'], substr($TS, 0, 4)) && $p3['tingkat'] === 'Ringan ke-3 → dihitung sedang' && $p3['narasi'] === 'Aduan penghuni A3: petugas tidak sopan.' && $p3['bukti'] && str_contains($p3['klarifikasi']['teks'], 'Belum diajukan'), 'Rincian per pelanggaran: tanggal lengkap, poin, uraian, bukti, klarifikasi', $p3);
ok(abs(100 - $rc['nilai'][0]['kurang'] - $rc['nilai'][0]['total']) < 0.01 && array_sum(array_column($rc['nilai'][0]['aspek'], 'kurang')) == $rc['nilai'][0]['kurang'], 'Rincian nilai per aspek cocok dengan nilai akhir', $rc['nilai']);
$f = ['temuan_ids' => implode(',', $r1['temuan_ids']), 'pengguna_id' => $IDS['satpam1'], 'tingkat' => 'SP1', 'tanggal' => substr($TS, 0, 10), 'alasan' => 'Tiga pelanggaran ringan dalam satu periode.', 'temuan_id' => $r1['temuan_id'] ?? ''];
ok(api('superadmin', 'POST', 'admin/sanksi', ['form' => $f], $TS)['kode'] === 'NOMOR', 'SP wajib nomor surat');
ok(api('superadmin', 'POST', 'admin/sanksi', ['form' => ['tanggal' => date('Y-m-d', strtotime($TS . ' +1 day')), 'nomor' => '001/SP/UJI'] + $f], $TS)['kode'] === 'TANGGAL', 'Tanggal surat di masa depan ditolak');
ok(api('superadmin', 'POST', 'admin/sanksi', ['form' => ['temuan_ids' => '1', 'nomor' => '001/SP/UJI'] + $f], $TS)['kode'] === 'RINCIAN_BERUBAH', 'Dasar pelanggaran berubah sejak form dibuka → diminta periksa lagi');
$pdf = $TMP . '/sp.pdf'; file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
$r = api('superadmin', 'POST', 'admin/sanksi', ['form' => ['nomor' => '001/SP/UJI', 'surat' => new CURLFile($pdf, 'application/pdf', 'sp.pdf')] + $f], $TS);
$sp1 = $r['d']['id'] ?? 0;
ok($r['s'] === 201 && $r['d']['tingkat'] === 'SP1' && $r['d']['berlaku_sampai'] === date('Y-m-d', strtotime(substr($TS, 0, 10) . ' +6 months -1 day')) && $r['d']['status'] === 'BERLAKU' && $r['d']['berkas_mime'] === 'application/pdf', 'SP 1 tercatat: berlaku 6 bulan otomatis, scan PDF tersimpan', $r['j']);
ok((int) q1("SELECT COUNT(*) c FROM notifikasi WHERE tipe='SP_DICATAT' AND pengguna_id={$IDS['satpam1']}")['c'] === 1 && (int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi='SP_DICATAT'")['c'] === 1, 'Satpam diberi tahu; pencatatan masuk audit');
ok(!isset(array_column(api('superadmin', 'GET', 'admin/sanksi', [], $TS)['d']['rekomendasi'], null, 'pengguna_id')[$IDS['satpam1']]), 'Setelah dicatat, rekomendasi untuk temuan yang sama hilang');
lg('satpam1', $TS);
$ns = api('satpam1', 'GET', 'satpam/nilai', [], $TS)['d'];
ok(count($ns['sp']) === 1 && $ns['sp'][0]['label'] === 'SP 1' && $ns['sp'][0]['status'] === 'BERLAKU' && !isset($ns['sp'][0]['dicatat_oleh']), 'Satpam melihat SP miliknya di menu Nilai');
ok(count($ns['sp'][0]['rincian']['pelanggaran'] ?? []) === count($rc['pelanggaran']) && $ns['sp'][0]['rincian']['poin'] == 9, 'Satpam melihat rincian pelanggaran SP miliknya');
$tid = (int) end($rc['pelanggaran'])['id']; $db->query("UPDATE temuan SET poin_efektif=1 WHERE id=$tid");
$bekuan = array_column(api('superadmin', 'GET', 'admin/sanksi', [], $TS)['d']['daftar'], null, 'id')[$sp1]['rincian'];
ok(end($bekuan['pelanggaran'])['poin'] == 3, 'Rincian SP dibekukan: tidak berubah walau poin temuan diubah');
$db->query("UPDATE temuan SET poin_efektif=3 WHERE id=$tid");
$bk = api('satpam1', 'GET', 'berkas/' . $ns['sp'][0]['berkas_id'], [], $TS);
ok($bk['s'] === 200 && str_starts_with($bk['raw'], '%PDF'), 'Satpam dapat membuka scan surat SP miliknya');
lg('satpam2', $TS, 'baru12345'); // password satpam2 diganti di uji CRUD pengguna
$b2x = api('satpam2', 'GET', 'berkas/' . $ns['sp'][0]['berkas_id'], [], $TS);
ok($b2x['s'] === 403, 'Satpam lain tidak dapat membuka surat SP orang lain', [$b2x['s'], $b2x['kode']]);
// pelanggaran sedang saat SP 1 berlaku → SP 2
$TS2 = substr($TS, 0, 11) . '10:30:00';
$catat('T-12', '10:20', 'Tidak menanyai tamu yang masuk ke area unit B8.', $TS2);
$r1 = array_column(api('superadmin', 'GET', 'admin/sanksi', [], $TS2)['d']['rekomendasi'], null, 'pengguna_id')[$IDS['satpam1']] ?? null;
ok(($r1['tingkat'] ?? '') === 'SP2' && ($r1['sp_berlaku']['tingkat'] ?? '') === 'SP1' && $r1['potongan_gaji_persen'] === 10, 'Pelanggaran sedang saat SP 1 berlaku → naik ke SP 2 (+ usulan potong gaji 10%)', $r1);
ok(count(array_filter($r1['rincian']['pelanggaran'], fn ($x) => str_starts_with((string) $x['sudah_ditindak'], 'SP 1'))) >= 3 && $r1['rincian']['poin'] == 5, 'Pelanggaran lama tampil berlabel sudah ditindak dan tidak ikut total poin baru', $r1['rincian']);
$f2 = ['pengguna_id' => $IDS['satpam1'], 'tingkat' => 'SP2', 'tanggal' => substr($TS, 0, 10), 'nomor' => '002/SP/UJI', 'alasan' => 'Pelanggaran sedang saat SP 1 berlaku.'];
ok(api('superadmin', 'POST', 'admin/sanksi', ['form' => $f2 + ['potongan_gaji_persen' => 45]], $TS)['s'] === 201, 'SP 2 dengan potong gaji 45% tercatat');
$r = api('superadmin', 'POST', 'admin/sanksi', ['form' => ['tingkat' => 'TEGURAN_TERTULIS', 'nomor' => '', 'potongan_gaji_persen' => 10] + $f2], $TS);
ok($r['s'] === 422 && $r['kode'] === 'POTONGAN_MAKS', 'BR-20: total potongan gaji per bulan maksimal 50% (45 + 10 ditolak)', $r['j']);
$tx = $TMP . '/x.txt'; file_put_contents($tx, 'bukan surat');
ok(api('superadmin', 'POST', "admin/sanksi/$sp1/surat", ['form' => ['surat' => new CURLFile($tx, 'text/plain', 'x.txt')]], $TS)['kode'] === 'BERKAS_FORMAT', 'Unggah surat: hanya PDF/JPEG/PNG');
$r = api('superadmin', 'POST', "admin/sanksi/$sp1/surat", ['form' => ['surat' => foto()]], $TS);
ok($r['s'] === 200 && $r['d']['berkas_mime'] === 'image/jpeg' && q1("SELECT retensi_sampai FROM berkas WHERE id={$r['d']['berkas_id']}")['retensi_sampai'] === null, 'Ganti surat dengan foto scan (tidak ikut dihapus otomatis)');
$r = api('superadmin', 'POST', "admin/sanksi/$sp1/batal", ['json' => []], $TS);
ok(($r['d']['alasan_batal'] ?? '') === 'Tanpa catatan', 'Pembatalan SP: catatan opsional (tercatat "Tanpa catatan")', $r['j']);
$pl = api('superadmin', 'POST', "admin/sanksi/$sp1/pulih", ['json' => []], $TS);
ok($pl['s'] === 200 && $pl['d']['status'] === 'BERLAKU' && !q1("SELECT 1 FROM notifikasi WHERE tipe='SP_DIBATALKAN' AND JSON_EXTRACT(data_json,'$.sp_id')=$sp1"), 'Urungkan pembatalan SP: berlaku lagi, notifikasi pembatalan ditarik', $pl['j']);
$r = api('superadmin', 'POST', "admin/sanksi/$sp1/batal", ['json' => []], $TS);
ok($r['s'] === 200 && $r['d']['status'] === 'DIBATALKAN' && (int) q1("SELECT COUNT(*) c FROM sp WHERE id=$sp1")['c'] === 1, 'SP dibatalkan (salah catat): baris tetap ada, status Dibatalkan');
$dft = api('superadmin', 'GET', 'admin/sanksi', [], $TS)['d']['daftar'];
ok(!array_filter($dft, fn ($x) => $x['id'] === $sp1) && array_filter(api('superadmin', 'GET', 'admin/sanksi?batal=1', [], $TS)['d']['daftar'], fn ($x) => $x['id'] === $sp1), 'Daftar menyembunyikan yang dibatalkan kecuali diminta');
ok(api('satpam1', 'GET', 'admin/sanksi', [], $TS)['s'] === 403 && api('satpam1', 'POST', 'admin/sanksi', ['form' => $f2], $TS)['s'] === 403, 'Sanksi hanya Superadmin');

section('REKAP EXCEL KINERJA PER SATPAM & PERIODE (FR-46)');
$x = api('superadmin', 'GET', "admin/ekspor/penilaian?periode=$PER", [], $TS);
ok($x['s'] === 200 && str_contains($x['hdr'], 'spreadsheetml') && str_contains($x['hdr'], "rekap-kinerja-$PER.xlsx"), 'Unduh Excel rekap kinerja periode', substr($x['raw'], 0, 200));
$xf = $TMP . '/rekap.xlsx'; file_put_contents($xf, $x['raw']);
$wb = \PhpOffice\PhpSpreadsheet\IOFactory::load($xf);
ok($wb->getSheetNames() === ['Rekap Kinerja', 'Temuan', 'SP & Teguran'], 'Tiga sheet: Rekap Kinerja, Temuan, SP & Teguran', $wb->getSheetNames());
$ws = $wb->getSheet(0); $hdr = $ws->rangeToArray('A4:' . $ws->getHighestColumn() . '4')[0]; $baris = [];
for ($i = 5; $ws->getCell("A$i")->getValue(); $i++) { $baris[$ws->getCell("A$i")->getValue()] = array_combine($hdr, $ws->rangeToArray("A$i:" . $ws->getHighestColumn() . $i)[0]); }
$pbx = array_column(q("SELECT u.nama_lengkap n, b.total, b.peringkat FROM penilaian_bulanan b JOIN pengguna u ON u.id=b.pengguna_id WHERE b.periode='$PER'"), null, 'n');
ok(count($baris) === count($pbx) && !array_filter($pbx, fn ($v, $n) => abs((float) ($baris[$n]['Nilai'] ?? -1) - (float) $v['total']) > 0.001 || (int) $baris[$n]['Peringkat'] !== (int) $v['peringkat'], ARRAY_FILTER_USE_BOTH), 'Nilai & peringkat di Excel = hasil tutup buku', [array_map(fn ($b) => $b['Nilai'], $baris), $pbx]);
ok((int) $baris['Satpam Dua']['Laporan tertunda (sinyal)'] === 1 && (int) $baris['Satpam Dua']['Cek kehadiran'] === 2 && (int) $baris['Satpam Tiga']['Terlewat'] === 1, 'Kolom laporan tertunda & cek kehadiran terisi', [$baris['Satpam Dua'] ?? null]);
$nT = (int) q1("SELECT COUNT(*) c FROM temuan WHERE periode='$PER'")['c']; $ws2 = $wb->getSheet(1); $nX = 0; for ($i = 5; $ws2->getCell("C$i")->getValue(); $i++) $nX++;
ok($nX === $nT && $nT > 0, "Sheet Temuan memuat semua temuan periode ($nT)");
$x1 = api('superadmin', 'GET', "admin/ekspor/penilaian?periode=$PER&pengguna_id={$IDS['satpam3']}", [], $TS);
ok($x1['s'] === 200 && str_contains($x1['hdr'], "rekap-kinerja-$PER-satpam3.xlsx"), 'Ekspor satu satpam');
ok(api('satpam1', 'GET', "admin/ekspor/penilaian?periode=$PER", [], $TS)['s'] === 403, 'Ekspor hanya Superadmin');
ok((int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi='EKSPOR_PENILAIAN'")['c'] >= 2, 'Ekspor tercatat di audit');

section('NOTIFIKASI: bersihkan, teks rapi');
ok(!q1("SELECT 1 FROM notifikasi WHERE HEX(CONCAT(judul, IFNULL(isi,''))) REGEXP 'C3A2(E2|C2)'") && !q1("SELECT 1 FROM notifikasi WHERE judul REGEXP 'T-[0-9]{2}:' OR isi LIKE 'T-__:%'"), 'Tidak ada teks rusak / kode teknis di awal notifikasi');
$n1 = (int) q1("SELECT COUNT(*) c FROM notifikasi WHERE pengguna_id={$IDS['satpam1']}")['c'];
$bs = api('satpam1', 'POST', 'satpam/notifikasi/bersihkan', ['json' => []], $TS);
ok($n1 > 0 && $bs['s'] === 200 && $bs['d']['dihapus'] === $n1 && api('satpam1', 'GET', 'satpam/notifikasi', [], $TS)['d']['daftar'] === [], 'Satpam: "Bersihkan" menghapus semua notifikasinya sendiri', $bs['j']);
$n3 = (int) q1("SELECT COUNT(*) c FROM notifikasi WHERE pengguna_id={$IDS['satpam3']}")['c'];
$pd3 = api('superadmin', 'GET', "superadmin/pengguna/{$IDS['satpam3']}", [], $TS)['d'];
$bs = api('superadmin', 'POST', "superadmin/pengguna/{$IDS['satpam3']}/notifikasi/bersihkan", ['json' => []], $TS);
ok($n3 > 0 && $pd3['jumlah_notifikasi'] === $n3 && $bs['d']['dihapus'] === $n3 && (int) q1("SELECT COUNT(*) c FROM notifikasi WHERE pengguna_id={$IDS['satpam3']}")['c'] === 0, 'Superadmin: bersihkan notifikasi satu satpam (jumlahnya tampil di detail pengguna)');
$bs = api('superadmin', 'POST', 'superadmin/notifikasi/bersihkan', ['json' => []], $TS);
ok($bs['s'] === 200 && (int) q1("SELECT COUNT(*) c FROM notifikasi n JOIN pengguna p ON p.id=n.pengguna_id WHERE p.peran='SATPAM'")['c'] === 0 && (int) q1("SELECT COUNT(*) c FROM audit_log WHERE aksi='NOTIFIKASI_DIBERSIHKAN'")['c'] === 2, 'Superadmin: bersihkan notifikasi semua satpam (tercatat di audit)');
$db->query("INSERT INTO notifikasi (proyek_id,pengguna_id,tipe,judul,dibuat_at) VALUES (1,{$IDS['satpam1']},'UJI','lama', '$TS' - INTERVAL 20 DAY),(1,{$IDS['satpam1']},'UJI','baru', '$TS')");
$nl = api('satpam1', 'GET', 'satpam/notifikasi', [], $TS)['d']['daftar'];
ok(count($nl) === 1 && $nl[0]['judul'] === 'baru', 'Notifikasi lebih dari 14 hari terhapus otomatis');
ok(api('satpam1', 'POST', 'superadmin/notifikasi/bersihkan', ['json' => []], $TS)['s'] === 403, 'Bersihkan notifikasi satpam lain hanya Superadmin');

section('PENGINGAT SEBELUM TUGAS & HAMPIR TERLAMBAT');
$DZ = date('Y-m-d', strtotime('+40 day', DASAR)); $S1 = $IDS['satpam1'];
$posZ = (int) q1("SELECT id FROM pos WHERE kode='POS1'")['id'];
$db->query("INSERT INTO jadwal (proyek_id,pengguna_id,tanggal,kode_shift,pos_id,mulai_at,selesai_at,status) VALUES (1,$S1,'$DZ','P',$posZ,'$DZ 08:00:00','$DZ 20:00:00','TERJADWAL')");
$jz = (int) $db->insert_id;
$ing = fn (string $k) => q("SELECT judul, prioritas FROM notifikasi WHERE pengguna_id=$S1 AND tipe='PENGINGAT' AND kunci_ganti='ingat:$k'");
tick(t($DZ, '07:49'));
ok($ing("masuk:$jz") === [], 'Belum 10 menit sebelum shift: belum ada pengingat absen');
$tk = tick(t($DZ, '07:51')); tick(t($DZ, '07:55'));
$x = $ing("masuk:$jz");
ok(count($x) === 1 && $x[0]['judul'] === 'Segera absen masuk' && $x[0]['prioritas'] === 'TINGGI' && $tk['pengingat'] === 1, '10 menit sebelum shift: pengingat absen masuk dikirim SEKALI', [$x, $tk]);
$db->query("UPDATE jadwal SET status='BERTUGAS' WHERE id=$jz");
$sz = (int) (q1("SELECT id FROM slot_laporan WHERE jadwal_id=$jz AND patroli=1 AND jam_lapor='$DZ 14:00:00'")['id'] ?? 0);
ok($sz > 0, 'Slot patroli 14.00 shift uji tersedia');
$db->query("UPDATE slot_laporan SET status='TEPAT_WAKTU' WHERE jadwal_id=$jz AND id<>$sz"); // hanya slot 14.00 yang diuji
$cz = (int) q1("SELECT id FROM cek_kehadiran ORDER BY id LIMIT 1")['id'];
$db->query("INSERT INTO cek_kehadiran_target (proyek_id,cek_id,pengguna_id,jadwal_id,pos_id,dikirim_at,batas_at) VALUES (1,$cz,$S1,$jz,$posZ,'$DZ 10:00:00','$DZ 10:10:00')");
$tz = (int) $db->insert_id;
tick(t($DZ, '10:04'));
ok($ing("cek:$tz") === [], 'Cek kehadiran: belum separuh waktu, belum diingatkan');
tick(t($DZ, '10:05'));
$x = $ing("cek:$tz");
ok(count($x) === 1 && $x[0]['judul'] === 'Cek kehadiran: sisa 5 menit', 'Cek kehadiran: separuh waktu lewat -> pengingat "sisa 5 menit"', $x);
$db->query("UPDATE cek_kehadiran_target SET status='DIRESPONS' WHERE id=$tz");
tick(t($DZ, '13:51'));
$x = $ing("patroli:$sz");
ok(count($x) === 1 && $x[0]['judul'] === 'Patroli 14.00 sebentar lagi' && q1("SELECT pengingat_at FROM slot_laporan WHERE id=$sz")['pengingat_at'] !== null, '10 menit sebelum patroli: pengingat dikirim', $x);
tick(t($DZ, '14:14'));
ok($ing("patroli-mulai:$sz") === [], 'Patroli baru lewat 14 menit: belum diingatkan "belum dimulai"');
tick(t($DZ, '14:15'));
ok(count($ing("patroli-mulai:$sz")) === 1, '15 menit lewat jam patroli & belum dimulai: pengingat TINGGI');
tick(t($DZ, '14:51')); tick(t($DZ, '14:52'));
$x = $ing("patroli-telat:$sz");
ok(count($x) === 1 && $x[0]['judul'] === 'Patroli 14.00 hampir terlambat', '10 menit sebelum batas kirim: pengingat hampir terlambat (sekali)', $x);
$bkZ = (int) q1("SELECT nilai FROM pengaturan WHERE kunci='laporan.akhir_buka_menit_sebelum'")['nilai'];
$bukaZ = date('Y-m-d H:i:s', strtotime("$DZ 20:00:00") - $bkZ * 60);
tick(date('Y-m-d H:i:s', strtotime($bukaZ) - 11 * 60));
ok($ing("akhir:$jz") === [], 'Laporan akhir: belum 10 menit sebelum dibuka');
tick(date('Y-m-d H:i:s', strtotime($bukaZ) - 10 * 60));
$x = $ing("akhir:$jz");
ok(count($x) === 1 && $x[0]['judul'] === 'Laporan akhir dibuka pukul ' . date('H.i', strtotime($bukaZ)), '10 menit sebelum laporan akhir dibuka: pengingat dikirim', $x);
tick(t($DZ, '19:50'));
ok(count($ing("akhir-telat:$jz")) === 1, '10 menit sebelum shift selesai & laporan akhir belum dikirim: pengingat TINGGI');
$db->query("UPDATE pengaturan SET nilai='0' WHERE kunci IN ('pengingat.sebelum_menit','pengingat.hampir_telat_menit','pengingat.patroli_belum_mulai_menit')");
$db->query("UPDATE jadwal SET status='TERJADWAL' WHERE id=$jz"); $db->query("DELETE FROM pengingat_terkirim");
ok(tick(t($DZ, '07:51'))['pengingat'] === 0, 'Pengaturan 0 = pengingat mati');
$db->query("UPDATE pengaturan SET nilai=CASE kunci WHEN 'pengingat.patroli_belum_mulai_menit' THEN '15' ELSE '10' END WHERE kunci LIKE 'pengingat.%'");

section('GILIRAN PATROLI: Pos 2 menunggu sampai Pos 1 selesai, batas digeser, pemberitahuan giliran');
$DY = date('Y-m-d', strtotime('+45 day', DASAR)); $DY1 = date('Y-m-d', strtotime('+46 day', DASAR)); $S3 = $IDS['satpam3'];
$pos2Z = (int) q1("SELECT id FROM pos WHERE kode='POS2'")['id'];
$db->query("UPDATE jadwal SET status='SELESAI' WHERE pengguna_id IN ($S1,$S3) AND status='BERTUGAS'");
$db->query("INSERT INTO jadwal (proyek_id,pengguna_id,tanggal,kode_shift,pos_id,mulai_at,selesai_at,status) VALUES (1,$S1,'$DY','P',$posZ,'$DY 08:00:00','$DY 20:00:00','BERTUGAS')"); $jy1 = (int) $db->insert_id;
$db->query("INSERT INTO jadwal (proyek_id,pengguna_id,tanggal,kode_shift,pos_id,mulai_at,selesai_at,status) VALUES (1,$S3,'$DY','L',$pos2Z,'$DY 08:00:00','$DY1 08:00:00','BERTUGAS')"); $jy3 = (int) $db->insert_id;
tick(t($DY, '07:00'));
$db->query("INSERT INTO status_petugas (jadwal_id,proyek_id,pengguna_id,pos_id) VALUES ($jy1,1,$S1,$posZ),($jy3,1,$S3,$pos2Z)");
$sy1 = (int) q1("SELECT id FROM slot_laporan WHERE jadwal_id=$jy1 AND jam_lapor='$DY 14:00:00'")['id'];
$sy3 = (int) q1("SELECT id FROM slot_laporan WHERE jadwal_id=$jy3 AND jam_lapor='$DY 14:00:00'")['id'];
$db->query("UPDATE slot_laporan SET status='TEPAT_WAKTU' WHERE jadwal_id IN ($jy1,$jy3) AND id NOT IN ($sy1,$sy3)");
lg('satpam1', t($DY, '13:55')); lg('satpam3', t($DY, '13:55'));
$ingG = fn (int $u, string $k) => q("SELECT judul FROM notifikasi WHERE pengguna_id=$u AND kunci_ganti='ingat:$k'");
$bY = api('satpam3', 'GET', 'satpam/beranda', [], t($DY, '14:05'));
ok($sy1 > 0 && $sy3 > 0 && (aksi($bY['d'] ?? [], 'MULAI_PATROLI')['aktif'] ?? null) === false, 'Pos 2 menunggu Pos 1 (14.05)', $bY['d']['aksi_utama'] ?? $bY['j']);
$tk = tick(t($DY, '14:05'));
ok(($tk['giliran']['menunggu'] ?? 0) === 1 && q1("SELECT batas_kirim_at b FROM slot_laporan WHERE id=$sy3")['b'] === t($DY, '15:05'), 'Selama menunggu giliran, batas kirim Pos 2 digeser (tidak dinilai terlambat)', $tk);
ok($ingG($S3, "patroli-mulai:$sy3") === [] && tick(t($DY, '14:20')) && $ingG($S3, "patroli-mulai:$sy3") === [], 'Pos 2 yang menunggu giliran tidak diingatkan "belum dimulai"');
ok(str_contains($ingG($S1, "patroli-mulai:$sy1")[0]['judul'] ?? '', 'belum dimulai') && (int) q1("SELECT COUNT(*) c FROM notifikasi WHERE pengguna_id=$S1 AND kunci_ganti='ingat:patroli-mulai:$sy1' AND isi LIKE '%Pos 2 menunggu%'")['c'] === 1, 'Pos 1 diingatkan bahwa Pos 2 menunggu giliran');
tick(t($DY, '14:45'));
ok(aksi(beranda('satpam3', t($DY, '14:46')), 'MULAI_PATROLI')['aktif'] === false && $ingG($S3, "giliran:$sy3") === [], 'Tanpa batas waktu: Pos 1 belum patroli 45 menit, Pos 2 tetap menunggu');
$m1 = api('satpam1', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $sy1]], t($DY, '14:47'));
tick(t($DY, '14:48'));
ok($m1['s'] === 201 && q1("SELECT batas_kirim_at b FROM slot_laporan WHERE id=$sy3")['b'] === t($DY, '15:48') && q1("SELECT batas_kirim_at b FROM slot_laporan WHERE id=$sy1")['b'] === t($DY, '15:00'), 'Batas kirim Pos 2 terus digeser selama menunggu; batas Pos 1 tetap');
uploadTitik('satpam1', $m1['d']['id'], $m1['d']['titik'], t($DY, '14:47'));
$r1 = api('satpam1', 'POST', "satpam/patroli/{$m1['d']['id']}/selesai", ['json' => ['kondisi' => 'AMAN', 'paket_belum_diambil' => 0, 'klien_uuid' => uuid()]], t($DY, '14:59'));
ok($r1['s'] === 200 && count($ingG($S3, "giliran:$sy3")) === 1 && $ingG($S3, "giliran:$sy3")[0]['judul'] === 'Sekarang giliran Anda patroli', 'Pos 1 selesai: HP Pos 2 langsung diberi tahu "Sekarang giliran Anda"', $r1['j']);
tick(t($DY, '15:00')); tick(t($DY, '15:01'));
ok(count($ingG($S3, "giliran:$sy3")) === 1 && aksi(beranda('satpam3', t($DY, '15:01')), 'MULAI_PATROLI')['aktif'] === true, 'Pemberitahuan giliran hanya sekali; tombol Pos 2 aktif');
$m3 = api('satpam3', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $sy3]], t($DY, '15:02'));
uploadTitik('satpam3', $m3['d']['id'], $m3['d']['titik'], t($DY, '15:02'));
$r3 = api('satpam3', 'POST', "satpam/patroli/{$m3['d']['id']}/selesai", ['json' => ['kondisi' => 'AMAN', 'paket_belum_diambil' => 0, 'klien_uuid' => uuid()]], t($DY, '15:30'));
ok($r3['s'] === 200 && $r3['d']['status_waktu'] === 'TEPAT_WAKTU', 'Pos 2 patroli 15.02–15.30 tetap TEPAT WAKTU (waktu menunggu tidak dihitung)', $r3['j']);
// Pengaman: Pos 1 tidak bertugas -> Pos 2 tidak terkunci
$db->query("UPDATE slot_laporan SET status='MENUNGGU' WHERE jadwal_id IN ($jy1,$jy3) AND jam_lapor='$DY 20:00:00'");
$db->query("UPDATE jadwal SET status='SELESAI' WHERE id=$jy1");
ok(aksi(beranda('satpam3', t($DY, '20:05')), 'MULAI_PATROLI')['aktif'] === true, 'Pengaman: petugas Pos 1 tidak bertugas -> Pos 2 langsung boleh patroli');
$db->query("UPDATE jadwal SET status='BERTUGAS' WHERE id=$jy1");
$sy1a = (int) q1("SELECT id FROM slot_laporan WHERE jadwal_id=$jy1 AND jam_lapor='$DY 08:00:00'")['id'];
$db->query("INSERT INTO patroli (proyek_id,slot_laporan_id,jadwal_id,pengguna_id,pos_id,status,mulai_at,batas_selesai_at) VALUES (1,$sy1a,$jy1,$S1,$posZ,'BERJALAN','$DY 20:00:00','$DY 20:30:00')"); // anggap Pos 1 sedang patroli pukul 20.00
$m1 = ['s' => 201];
$aOn = aksi(beranda('satpam3', t($DY, '20:05')), 'MULAI_PATROLI');
$db->query("UPDATE pengaturan SET nilai='0' WHERE kunci='patroli.giliran_aktif'");
$aOff = aksi(beranda('satpam3', t($DY, '20:05')), 'MULAI_PATROLI');
ok($m1['s'] === 201 && $aOn['aktif'] === false && $aOff['aktif'] === true, 'Pengaturan patroli.giliran_aktif = 0: aturan giliran mati', [$aOn, $aOff]);
$db->query("UPDATE pengaturan SET nilai='1' WHERE kunci='patroli.giliran_aktif'");

// ===================================================================
section('CEK KEHADIRAN: TIDAK BENTROK PATROLI + BUKTI NOTIFIKASI');
// $S1 (Pos 1) & $S3 (Pos 2) bertugas pada $DY; semua patroli & cek lama ditutup dulu
$bersih = static function () use ($db) {
    $db->query("UPDATE patroli SET status='SELESAI' WHERE status='BERJALAN'");
    $db->query("UPDATE cek_kehadiran SET status='DIBATALKAN' WHERE status IN ('DIJADWALKAN','AKTIF')");
    $db->query("UPDATE cek_kehadiran_target SET status='DIRESPONS' WHERE status='MENUNGGU'");
};
$bersih();
foreach (['satpam1', 'satpam3', 'superadmin'] as $u) lg($u, t($DY, '16:00'));
$sl = (int) q1("SELECT s.id FROM slot_laporan s WHERE s.jadwal_id=$jy1 AND NOT EXISTS (SELECT 1 FROM patroli p WHERE p.slot_laporan_id=s.id) ORDER BY s.jam_lapor LIMIT 1")['id'];
$db->query("INSERT INTO patroli (proyek_id,slot_laporan_id,jadwal_id,pengguna_id,pos_id,status,mulai_at,batas_selesai_at) VALUES (1,$sl,$jy1,$S1,$posZ,'BERJALAN','$DY 16:00:00','$DY 16:30:00')");
$pt = $db->insert_id;
$db->query("UPDATE pengguna SET no_hp='081200000003' WHERE id=$S3");
$picu = static fn (string $jam) => api('superadmin', 'POST', 'admin/cek-kehadiran', ['json' => []], t($DY, $jam));
$c1 = $picu('16:05');
ok($c1['s'] === 201 && $c1['d']['target'] === 1 && array_column($c1['d']['dilewati'], 'pengguna_id') == [$S1] && $c1['d']['dilewati'][0]['kode'] === 'PATROLI', 'Picu manual: yang sedang patroli dilewati, rekannya tetap dicek', $c1['j']);
$c2 = $picu('16:06');
ok($c2['s'] === 409 && $c2['kode'] === 'SEMUA_SIBUK' && str_contains($c2['j']['pesan'], 'sedang patroli') && str_contains($c2['j']['pesan'], 'masih berjalan'), 'Semua sibuk (patroli / dicek): picu ditolak dengan alasan', $c2['j']);
$ks = array_column(api('superadmin', 'GET', 'admin/cek-kehadiran/kesiapan', [], t($DY, '16:06'))['d'], null, 'pengguna_id');
ok($ks[$S1]['sibuk']['kode'] === 'PATROLI' && $ks[$S3]['sibuk']['kode'] === 'CEK_BERJALAN' && !$ks[$S1]['bisa_dicek'], 'Panel kesiapan: alasan tiap petugas', $ks);
ok(api('satpam3', 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => 1]], t($DY, '16:06'))['s'] === 423, 'Sebaliknya: patroli tidak bisa dimulai saat sedang dicek');
// cek acak ditunda selama patroli, dipicu setelah selesai
$db->query("INSERT INTO cek_kehadiran (proyek_id,pemicu,jadwal_id,status,waktu_dijadwalkan) VALUES (1,'ACAK',$jy1,'DIJADWALKAN','$DY 16:07:00')"); $ca = $db->insert_id;
$tk = tick(t($DY, '16:08'));
ok(($tk['cek']['ditunda'] ?? 0) === 1 && q1("SELECT status FROM cek_kehadiran WHERE id=$ca")['status'] === 'DIJADWALKAN', 'Cek acak saat patroli ditunda, bukan dibatalkan', $tk);
$db->query("UPDATE patroli SET status='SELESAI' WHERE id=$pt");
$tk = tick(t($DY, '16:09'));
$ta = q1("SELECT * FROM cek_kehadiran_target WHERE cek_id=$ca");
ok(($tk['cek']['dipicu'] ?? 0) === 1 && $ta && (int) $ta['pengguna_id'] === $S1, 'Patroli selesai: cek acak yang tertunda langsung dipicu', $tk);
// push diulang tanpa menumpuk; berhenti setelah terbukti
$jn = static fn () => (int) q1("SELECT COUNT(*) c FROM notifikasi WHERE kunci_ganti='cek:$ca'")['c'];
$tk = tick(t($DY, '16:10'));
ok(($tk['cek']['dikirim_ulang'] ?? 0) === 2 && $jn() === 1, 'Belum terbukti sampai: push diulang tiap menit, daftar notifikasi tidak menumpuk', $tk);
api('satpam3', 'POST', "satpam/cek-kehadiran/{$ta['id']}/tampil", ['json' => []], t($DY, '16:10'));
ok(q1("SELECT layar_at l FROM cek_kehadiran_target WHERE id={$ta['id']}")['l'] === null, 'Bukti layar tidak bisa dikirim atas nama satpam lain');
api('satpam1', 'POST', "satpam/cek-kehadiran/{$ta['id']}/tampil", ['json' => []], t($DY, '16:10'));
$tk = tick(t($DY, '16:11'));
ok(($tk['cek']['dikirim_ulang'] ?? 0) === 1, 'Layar cek tampil di HP = terbukti sampai, kirim ulang berhenti', $tk);
tick(t($DY, '16:12'));
ok(str_contains(q1("SELECT isi FROM notifikasi WHERE tipe='CEK_BELUM_SAMPAI' ORDER BY id DESC LIMIT 1")['isi'] ?? '', '081200000003'), 'Separuh waktu tanpa bukti: Superadmin diminta menelepon');
// terlewat: dengan bukti -> T-20 berjejak; tanpa bukti -> tinjauan
$t3 = (int) q1("SELECT id FROM cek_kehadiran_target WHERE cek_id={$c1['d']['id']}")['id'];
tick(t($DY, '16:25'));
$n1 = q1("SELECT narasi FROM temuan WHERE dedupe_key='T-20:cek:{$ta['id']}'");
ok($n1 && str_contains($n1['narasi'], 'layar cek tampil 16.10'), 'Terlewat DENGAN bukti: T-20 otomatis, narasi memuat jejak', $n1);
ok(!q1("SELECT 1 FROM temuan WHERE dedupe_key='T-20:cek:$t3'") && q1("SELECT tinjauan_status s FROM cek_kehadiran_target WHERE id=$t3")['s'] === 'MENUNGGU', 'Terlewat TANPA bukti: tidak ada temuan otomatis, masuk Tinjauan');
$ib = array_values(array_filter(api('superadmin', 'GET', 'admin/dashboard', [], t($DY, '16:26'))['d']['inbox'], fn ($x) => $x['kunci'] === "cek:$t3"));
ok(($ib[0]['kode'] ?? '') === 'T-20' && str_contains($ib[0]['detail'], 'tidak terbukti'), 'Kotak masuk admin menjelaskan sebabnya', $ib);
$r = api('superadmin', 'POST', "admin/tinjauan/cek/$t3", ['json' => ['keputusan' => 'TEMUAN']], t($DY, '16:26'));
ok($r['s'] === 200 && q1("SELECT kode FROM temuan WHERE id=" . (int) $r['d']['temuan_id'])['kode'] === 'T-20', '"Jadikan temuan" untuk cek terlewat = T-20', $r['j']);
// patroli dibiarkan terbuka lewat batas tidak menghindarkan cek
$db->query("UPDATE patroli SET status='BERJALAN', batas_selesai_at='$DY 16:30:00' WHERE id=$pt");
$c3 = $picu('16:31');
ok($c3['s'] === 201 && $c3['d']['target'] === 2, 'Patroli lewat batas 30 menit: boleh dicek lagi', $c3['j']);
$bersih();

section('NOTIFIKASI HP WAJIB SEBELUM ABSEN MASUK');
$siapPush = (bool) (api('satpam1', 'GET', 'auth/me', [], t($DY, '16:40'))['d']['vapid_public'] ?? null);
if (!$siapPush) { echo "  (dilewati: VAPID belum diisi di .env)\n"; }
else {
    $db->query("UPDATE pengaturan SET nilai='1' WHERE kunci='notifikasi.wajib_absen'");
    $db->query("UPDATE push_subscription SET aktif=0");
    $u = 'satpam1'; $now = t($DY, '16:40');
    ok(beranda($u, $now)['notif_hp'] === ['tersedia' => true, 'aktif' => false, 'dikecualikan' => false, 'wajib' => true], 'Beranda memberi tahu notifikasi wajib & belum aktif');
    $masuk = static fn () => api($u, 'POST', 'satpam/absen/masuk', ['form' => NEAR + ['jadwal_id' => 0, 'foto' => foto(), 'klien_uuid' => uuid()]], $now)['kode'];
    ok($masuk() === 'NOTIFIKASI_WAJIB', 'Absen masuk ditolak bila notifikasi HP mati');
    $kc = api('superadmin', 'PUT', "admin/cek-kehadiran/kesiapan/$S1", ['json' => ['dikecualikan' => true]], $now);
    ok($kc['s'] === 200 && $masuk() === 'JADWAL_TIDAK_ADA', 'Dikecualikan Superadmin: gerbang notifikasi terbuka', $kc['j']);
    api('superadmin', 'PUT', "admin/cek-kehadiran/kesiapan/$S1", ['json' => ['dikecualikan' => false]], $now);
    $ep = 'https://127.0.0.1:9/push/' . uuid();
    $sb = ['json' => ['subscription' => ['endpoint' => $ep, 'keys' => ['p256dh' => 'uji', 'auth' => 'uji']]]];
    ok(api($u, 'POST', 'satpam/push/subscribe', $sb, $now)['d']['tersimpan'] === true && $masuk() === 'JADWAL_TIDAK_ADA', 'Langganan tersimpan: gerbang notifikasi terbuka');
    $sid = (int) q1("SELECT id FROM push_subscription WHERE endpoint='$ep'")['id'];
    // bukti dari service worker
    $db->query("INSERT INTO cek_kehadiran (proyek_id,pemicu,jadwal_id,status,dikirim_at) VALUES (1,'MANUAL',NULL,'AKTIF','$now')"); $cb = $db->insert_id;
    $db->query("INSERT INTO cek_kehadiran_target (proyek_id,cek_id,pengguna_id,jadwal_id,pos_id,dikirim_at,batas_at,push_antre_at) VALUES (1,$cb,$S1,$jy1,$posZ,'$now','$DY 16:50:00','$now')"); $tb = $db->insert_id;
    preg_match('/^ug\.vapidPrivate\s*=\s*[\'"]?([^\'"\s]+)/m', file_get_contents($ROOT . '/.env'), $mk);
    $tok = "$sid.$tb." . substr(hash_hmac('sha256', "bukti:$sid:$tb", $mk[1]), 0, 32);
    http('POST', 'push/bukti', ['json' => ['t' => "$sid.$tb." . str_repeat('0', 32), 'j' => 'TAMPIL'], 'now' => t($DY, '16:41')]);
    ok(q1("SELECT tampil_at x FROM cek_kehadiran_target WHERE id=$tb")['x'] === null, 'Bukti palsu (tanda tangan salah) diabaikan');
    http('POST', 'push/bukti', ['json' => ['t' => $tok, 'j' => 'TAMPIL'], 'now' => t($DY, '16:41')]);
    http('POST', 'push/bukti', ['json' => ['t' => $tok, 'j' => 'DIBUKA'], 'now' => t($DY, '16:42')]);
    $x = q1("SELECT tampil_at, dibuka_at FROM cek_kehadiran_target WHERE id=$tb");
    ok($x === ['tampil_at' => t($DY, '16:41'), 'dibuka_at' => t($DY, '16:42')] && api($u, 'GET', 'satpam/push/status', [], $now)['d']['terakhir_tampil_at'] === t($DY, '16:42'), 'Bukti tampil & dibuka dari HP tercatat', $x);
    $db->query("UPDATE push_subscription SET aktif=0, mati_at='$now' WHERE id=$sid");
    ok(api($u, 'POST', 'satpam/push/subscribe', $sb, $now)['d']['perbarui'] === true, 'Langganan yang sudah mati tidak dihidupkan lagi: HP diminta membuat yang baru');
    ok(api($u, 'POST', 'satpam/push/tes', ['json' => []], $now)['kode'] === 'NOTIFIKASI_MATI', 'Tes notifikasi ditolak bila HP belum aktif');
}

section('ARSIP PATROLI & MENGOSONGKAN FOTO');
$arsipCmd = static function (string $now) use ($ROOT, $PHPBIN): array {
    $o = array_values(array_filter(explode("\n", trim((string) shell_exec('cd ' . escapeshellarg($ROOT) . ' && env CI_ENVIRONMENT=development UG_DB=urbanguard_test UG_UPLOADS=uploads-test UG_NOW=' . escapeshellarg($now) . ' ' . escapeshellarg($PHPBIN) . ' spark ug:arsip 2>&1')))));
    return json_decode(end($o) ?: '[]', true) ?: ['raw' => $o];
};
$perA = (int) date('d', strtotime($D0)) >= 26 ? date('Y-m', strtotime(date('Y-m-01', strtotime($D0)) . ' +1 month')) : date('Y-m', strtotime($D0));
$awalA = date('Y-m-26', strtotime($perA . '-01 -1 month'));
$ke = min(3, intdiv((int) round((strtotime($D0) - strtotime($awalA)) / 86400), 7));
$dariA = date('Y-m-d', strtotime("$awalA +" . (7 * $ke) . ' days'));
$sampaiA = $ke === 3 ? "$perA-25" : date('Y-m-d', strtotime("$dariA +6 days"));
$wA = "pa.mulai_at>='$dariA' AND pa.mulai_at<'$sampaiA' + INTERVAL 1 DAY";
$TA = t(date('Y-m-d', strtotime("$sampaiA +2 days")), '08:00');
lg('superadmin', t($D0, '23:00'));
ok(api('superadmin', 'POST', 'admin/arsip', ['json' => ['dari' => $dariA]], t($D0, '23:00'))['kode'] === 'BELUM_SELESAI', 'Minggu berjalan belum bisa diarsipkan');
lg('superadmin', $TA); lg('satpam1', $TA);
$db->query("UPDATE patroli SET status='BERJALAN' WHERE id=(SELECT id FROM (SELECT MAX(pa.id) id FROM patroli pa WHERE $wA) x)");
ok(api('superadmin', 'POST', 'admin/arsip', ['json' => ['dari' => $dariA]], $TA)['kode'] === 'MASIH_BERJALAN', 'Ditolak bila masih ada patroli berjalan');
$db->query("UPDATE patroli pa SET status='SELESAI' WHERE $wA AND status='BERJALAN'");
ok(api('satpam1', 'GET', 'admin/arsip', [], $TA)['s'] === 403 && http('GET', 'admin/arsip')['s'] === 401, 'Arsip hanya untuk Superadmin');
ok(api('superadmin', 'POST', 'admin/arsip', ['json' => ['dari' => date('Y-m-d', strtotime("$dariA +1 day"))]], $TA)['s'] === 422, 'Tanggal di luar pembagian minggu ditolak');
// satu patroli aman, satu ada temuan; satu foto diputar, satu foto juga menjadi lampiran bukti
$pA = q("SELECT pa.id FROM patroli pa WHERE $wA AND EXISTS (SELECT 1 FROM foto_patroli f WHERE f.patroli_id=pa.id AND f.berkas_id IS NOT NULL) ORDER BY pa.id LIMIT 2");
[$pAman, $pTemuan] = [(int) $pA[0]['id'], (int) $pA[1]['id']];
$db->query("UPDATE patroli SET kondisi='AMAN', tinjauan_status='TIDAK_PERLU', narasi='=1+1' WHERE id=$pAman"); $db->query("UPDATE patroli SET kondisi='ADA_TEMUAN' WHERE id=$pTemuan");
$db->query("DELETE FROM temuan WHERE (rujukan_tipe='patroli' AND rujukan_id=$pAman) OR (rujukan_tipe='slot_laporan' AND rujukan_id=(SELECT slot_laporan_id FROM patroli WHERE id=$pAman))");
$fA = q("SELECT f.berkas_id id, b.path_relatif p FROM foto_patroli f JOIN berkas b ON b.id=f.berkas_id WHERE f.patroli_id=$pAman AND f.jenis='TITIK' ORDER BY f.id");
$db->query("UPDATE berkas SET rotasi=270 WHERE id={$fA[0]['id']}");
$db->query("INSERT INTO lampiran (proyek_id,pemilik_tipe,pemilik_id,berkas_id) VALUES (1,'KEJADIAN',1,{$fA[1]['id']})");
$jmlA = (int) q1("SELECT COUNT(DISTINCT b.id) n FROM foto_patroli f JOIN patroli pa ON pa.id=f.patroli_id JOIN berkas b ON b.id=f.berkas_id WHERE $wA")['n'];
$bA = api('superadmin', 'POST', 'admin/arsip', ['json' => ['dari' => $dariA]], $TA); $aid = (int) ($bA['d']['id'] ?? 0);
ok($bA['s'] === 201 && api('superadmin', 'POST', 'admin/arsip', ['json' => ['dari' => $dariA]], $TA)['kode'] === 'SEDANG_DIBUAT', 'Arsip diantrekan, tidak bisa dobel', $bA['j']);
$db->query("UPDATE arsip SET status='DIBUAT', percobaan=1 WHERE id=$aid"); // proses terputus (server restart)
$j1 = $arsipCmd($TA); $a1 = q1("SELECT * FROM arsip WHERE id=$aid");
ok(($j1['dibuat'] ?? 0) === 1 && $a1['status'] === 'SIAP' && (int) $a1['jumlah_foto'] === $jmlA, "ZIP selesai dibuat walau sempat terputus ($jmlA foto)", [$j1, $a1]);
$zipA = "$ROOT/writable/arsip-uploads-test/{$a1['nama_file']}";
ok(is_file($zipA) && hash_file('sha256', $zipA) === $a1['sha256'] && ! glob("$ROOT/writable/arsip-uploads-test/tmp-*"), 'Sidik ZIP benar, berkas sementara bersih');
$z = new ZipArchive(); $z->open($zipA); $nm = []; for ($i = 0; $i < $z->numFiles; $i++) { $nm[] = $z->getNameIndex($i); }
$fz = array_values(array_filter($nm, static fn ($n) => str_starts_with($n, 'foto/')));
ok(count($fz) === $jmlA && count(array_unique($fz)) === $jmlA && ! array_diff(['rekap-patroli.xlsx', 'buka-galeri.html', 'BACA-SAYA.txt'], $nm), 'Isi ZIP: semua foto + rekap Excel + galeri');
$putar = array_values(array_filter($fz, static fn ($n) => str_contains($n, "-P$pAman/01-")))[0]; $polos = array_values(array_filter($fz, static fn ($n) => str_contains($n, "-P$pAman/02-")))[0];
$tmpZ = "$TMP/putar.jpg"; file_put_contents($tmpZ, $z->getFromName($putar)); $ex = @exif_read_data($tmpZ); $gz = @imagecreatefromjpeg($tmpZ);
$asliA = file_get_contents("$ROOT/writable/{$fA[0]['p']}");
ok(($ex['Orientation'] ?? 0) === 8 && $gz && str_ends_with(file_get_contents($tmpZ), substr($asliA, 2)), 'Foto yang diputar diberi tanda EXIF; piksel aslinya utuh', $ex['Orientation'] ?? null);
ok($z->getFromName($polos) === file_get_contents("$ROOT/writable/{$fA[1]['p']}"), 'Foto lain disalin persis sama');
$html = $z->getFromName('buka-galeri.html'); preg_match_all('/<img [^>]*src="([^"]+)"/', $html, $mi);
ok(count($mi[1]) === $jmlA && ! array_diff($mi[1], $fz), 'Galeri menunjuk ke foto yang ada di dalam ZIP');
file_put_contents("$TMP/r.xlsx", $z->getFromName('rekap-patroli.xlsx')); $zx = new ZipArchive(); $zx->open("$TMP/r.xlsx"); $sh1 = $zx->getFromName('xl/worksheets/sheet1.xml');
ok($sh1 && ! str_contains($sh1, '<f>') && str_contains((string) $zx->getFromName('xl/sharedStrings.xml'), '=1+1'), 'Excel terbaca; narasi berawalan "=" tetap teks, bukan rumus');
$z->close();
ok(q1("SELECT COUNT(*) n FROM notifikasi WHERE tipe='ARSIP_SIAP'")['n'] >= 1, 'Superadmin diberi tahu arsip siap');
// unduh lewat tautan sementara
$ln = api('superadmin', 'POST', "admin/arsip/$aid/tautan", ['json' => []], $TA)['d']; $pu = str_replace('/api/v1/', '', $ln['path']);
$un = http('GET', $pu, ['now' => $TA]);
ok($un['s'] === 200 && hash('sha256', $un['raw']) === $a1['sha256'] && str_contains($un['hdr'], $a1['nama_file']), 'Unduhan utuh lewat tautan sementara');
ok(http('GET', $pu, ['now' => date('Y-m-d H:i:s', strtotime("$TA +11 minutes"))])['s'] === 404 && http('GET', "arsip/$aid/unduh/" . str_repeat('a', 48), ['now' => $TA])['s'] === 404, 'Tautan kedaluwarsa / token palsu ditolak');
// hapus foto
$hf = static fn (array $j, string $w) => api('superadmin', 'POST', "admin/arsip/$aid/hapus-foto", ['json' => $j], $w);
ok($hf(['sha256' => $a1['sha256']], $TA)['kode'] === 'KONFIRMASI' && $hf(['sha256' => str_repeat('0', 64), 'konfirmasi' => 'HAPUS'], $TA)['kode'] === 'ZIP_BEDA', 'Tanpa ketik HAPUS / ZIP berbeda: ditolak');
$db->query("UPDATE pengaturan SET nilai='90' WHERE kunci='arsip.hapus_min_hari'");
ok($hf(['sha256' => $a1['sha256'], 'konfirmasi' => 'HAPUS'], $TA)['kode'] === 'BELUM_BOLEH', 'Batas umur dari Pengaturan dihormati bila dinyalakan');
$db->query("UPDATE pengaturan SET nilai='0' WHERE kunci='arsip.hapus_min_hari'");
ok(is_file("$ROOT/writable/{$fA[0]['p']}") && (int) q1("SELECT COUNT(*) n FROM berkas WHERE dihapus_at IS NOT NULL")['n'] === 0, 'Selama ditolak, tidak ada foto yang hilang');
$dA = api('superadmin', 'GET', "admin/arsip?periode=$perA", [], $TA)['d']; $mA = array_values(array_filter($dA['minggu'], static fn ($m) => $m['dari'] === $dariA))[0];
$rowsP = q1("SELECT COUNT(*) n FROM patroli")['n'];
$hr = $hf(['sha256' => $a1['sha256'], 'konfirmasi' => 'HAPUS'], $TA);
$hilang = q("SELECT b.id, b.path_relatif p, f.patroli_id FROM berkas b JOIN foto_patroli f ON f.berkas_id=b.id WHERE b.dihapus_at IS NOT NULL");
ok($hr['s'] === 200 && $hr['d']['dihapus'] === $mA['arsip']['bisa_dihapus'] && count($hilang) === $hr['d']['dihapus'] && $hr['d']['dihapus'] > 0 && $hr['d']['gagal'] === 0, 'Foto terhapus sesuai jumlah yang ditampilkan', $hr['j']);
clearstatcache(); // file dihapus oleh proses server, bukan proses uji ini
$masih = array_values(array_filter(array_merge(array_map(static fn ($x) => "$ROOT/writable/{$x['p']}", $hilang), [$zipA]), 'is_file'));
ok(! $masih, 'File foto & ZIP benar-benar hilang dari disk server', $masih);
ok(in_array($fA[0]['id'], array_column($hilang, 'id')) && ! in_array($fA[1]['id'], array_column($hilang, 'id')) && is_file("$ROOT/writable/{$fA[1]['p']}"), 'Foto yang menjadi lampiran bukti dilindungi');
ok(! in_array($pTemuan, array_column($hilang, 'patroli_id')) && $hr['d']['dilindungi'] === $jmlA - $hr['d']['dihapus'], 'Foto patroli yang ada temuannya dilindungi');
$adaFile = q("SELECT path_relatif p FROM berkas WHERE dihapus_at IS NULL AND jenis='FOTO'");
ok(! array_filter($adaFile, static fn ($x) => ! is_file("$ROOT/writable/{$x['p']}")), 'Semua foto lain (absen, cek, paket, minggu lain) masih utuh');
ok(q1("SELECT COUNT(*) n FROM patroli")['n'] === $rowsP, 'Data patroli tidak berkurang');
$dp = api('superadmin', 'GET', "admin/patroli/$pAman", [], $TA)['d']; $t0 = array_values(array_filter($dp['titik'], static fn ($x) => $x['diarsipkan']));
ok(count($t0) > 0 && $t0[0]['berkas_id'] === null && $t0[0]['terfoto'] === true && $dp['terisi'] === count(array_filter($dp['titik'], static fn ($x) => $x['terfoto'])), 'Rincian patroli: foto ditandai "diarsipkan", jumlah foto terisi tetap');
ok(api('superadmin', 'POST', 'admin/arsip', ['json' => ['dari' => $dariA]], $TA)['kode'] === 'SUDAH_DIKOSONGKAN', 'Arsip yang fotonya sudah dihapus tidak bisa ditimpa');
ok($hf(['sha256' => $a1['sha256'], 'konfirmasi' => 'HAPUS'], $TA)['kode'] === 'KOSONG', 'Hapus kedua kali aman (tidak ada yang tersisa)');
ok((int) q1("SELECT COUNT(*) n FROM audit_log WHERE aksi='ARSIP_FOTO_DIHAPUS'")['n'] === 1, 'Penghapusan tercatat di audit');
// ZIP lama dibersihkan, fotonya tetap
$db->query("UPDATE arsip SET zip_dihapus_at=NULL, siap_at='$TA' - INTERVAL 8 DAY WHERE id=$aid");
ok(($arsipCmd($TA)['zip_dibersihkan'] ?? 0) === 1 && ! array_filter($adaFile, static fn ($x) => ! is_file("$ROOT/writable/{$x['p']}")), 'ZIP kedaluwarsa dibersihkan tanpa menyentuh foto');
$TI = "$perA-27 09:05:00"; $db->query("DELETE FROM pengingat_terkirim WHERE kunci LIKE 'arsip:%'");
ok(($arsipCmd($TI)['diingatkan'] ?? 0) === 1 && ($arsipCmd($TI)['diingatkan'] ?? 1) === 0, 'Pengingat arsip tanggal 26–30 dikirim sekali');

// ===================================================================
echo "\n\033[1mHASIL: $pass lulus, $fail gagal\033[0m\n";
if ($fail) { echo "Gagal:\n - " . implode("\n - ", $gagal) . "\n"; }
exit($fail ? 1 : 0);
