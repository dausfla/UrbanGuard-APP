<?php
/**
 * Mengisi data DUMMY ±14 hari "seolah sistem sudah berjalan" (2 satpam, hanya Pos 1).
 * Semua lewat API asli + jam simulasi (X-UG-Now) sehingga aturan bisnis tetap berlaku.
 *
 * PAKAI HANYA DI DEV: butuh server non-production dengan UG_NO_THROTTLE=1 (login dipanggil ratusan kali):
 *   env CI_ENVIRONMENT=development UG_NO_THROTTLE=1 php spark serve --port 8090
 *   UG_BASE=http://localhost:8090 php tools/isi-dummy.php
 * Aman diulang hanya pada DB kosong (jalankan setelah ug:seed-users --demo --satpam=2).
 */
date_default_timezone_set('Asia/Jakarta');
mt_srand(20261125); // hasil dapat diulang
$BASE = getenv('UG_BASE') ?: 'http://localhost:8090';
$ROOT = dirname(__DIR__);
$TMP  = $ROOT . '/writable/tmp-dummy';
@mkdir($TMP, 0775, true);
$db = new mysqli('127.0.0.1', 'root', '', 'urbanguard', 3306);
$db->query("SET time_zone='+07:00'");

const PUSAT_LAT = -6.5674757;   // Pos 1 Casa Nawasena (pin Google Maps); ubah lewat Superadmin → Pengaturan → Area absen
const PUSAT_LNG = 106.7299187;
$JUMLAH_HARI = 14;

/* ---------------- alat dasar ---------------- */
function q(string $sql): array { global $db; $r = $db->query($sql); return $r instanceof mysqli_result ? $r->fetch_all(MYSQLI_ASSOC) : []; }
function q1(string $sql): ?array { return q($sql)[0] ?? null; }
function uuid(): string { $d = random_bytes(16); $d[6] = chr(ord($d[6]) & 0x0f | 0x40); $d[8] = chr(ord($d[8]) & 0x3f | 0x80); return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4)); }
function addSec(string $ts, int $s): string { return date('Y-m-d H:i:s', strtotime($ts) + $s); }
function addMin(string $ts, int $m): string { return addSec($ts, $m * 60); }
function hm(string $d, string $hm, int $s = 0): string { return addSec("$d $hm:00", $s); }
function geoDekat(): array { return ['lat' => round(PUSAT_LAT + mt_rand(-35, 35) / 100000, 7), 'lng' => round(PUSAT_LNG + mt_rand(-35, 35) / 100000, 7), 'akurasi' => mt_rand(6, 22)]; }
function geoJauh(): array { return ['lat' => round(PUSAT_LAT + 0.0036, 7), 'lng' => PUSAT_LNG, 'akurasi' => 18]; }
$GLOBALS['log'] = [];
function say(string $m): void { echo $m . "\n"; }

function http(string $method, string $path, array $o = []): array
{
    global $BASE;
    $ch = curl_init($BASE . '/api/v1/' . ltrim($path, '/'));
    $h = ['Accept: application/json'];
    if (!empty($o['token'])) $h[] = 'Authorization: Bearer ' . $o['token'];
    if (!empty($o['device'])) $h[] = 'X-Device-Token: ' . $o['device'];
    if (!empty($o['now'])) $h[] = 'X-UG-Now: ' . $o['now'];
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 90];
    if (isset($o['json'])) { $h[] = 'Content-Type: application/json'; $opt[CURLOPT_POSTFIELDS] = json_encode($o['json']); }
    elseif (isset($o['form'])) { $opt[CURLOPT_POSTFIELDS] = $o['form']; }
    $opt[CURLOPT_HTTPHEADER] = $h; curl_setopt_array($ch, $opt);
    $raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode((string) $raw, true);
    return ['s' => $code, 'd' => $j['data'] ?? null, 'kode' => $j['kode'] ?? null, 'pesan' => $j['pesan'] ?? null, 'j' => $j];
}
$TOK = []; $DEV = [];
$PASS = ['superadmin' => 'Demo#Uji-2026'];
function lg(string $u, ?string $now = null): void
{
    global $TOK, $DEV, $PASS;
    $r = http('POST', 'auth/login', ['json' => ['username' => $u, 'password' => $PASS[$u] ?? 'uji-satpam-26', 'info_perangkat' => 'dummy-' . $u], 'device' => $DEV[$u] ?? null, 'now' => $now]);
    if ($r['s'] !== 200) { fwrite(STDERR, "LOGIN GAGAL $u @ $now: " . json_encode($r['j']) . "\n"); exit(3); }
    $TOK[$u] = $r['d']['token']; if (!empty($r['d']['device_token'])) $DEV[$u] = $r['d']['device_token'];
}
function api(string $u, string $m, string $path, array $o = [], ?string $now = null): array
{
    global $TOK, $DEV;
    return http($m, $path, $o + ['token' => $TOK[$u] ?? null, 'device' => $DEV[$u] ?? null, 'now' => $now]);
}
function aksi(array $b, string $kode): ?array { foreach ($b['semua_aksi'] ?? [] as $a) if ($a['kode'] === $kode) return $a; return null; }
function tick(string $now): void
{
    global $ROOT;
    shell_exec('cd ' . escapeshellarg($ROOT) . ' && env CI_ENVIRONMENT=development UG_NOW=' . escapeshellarg($now) . ' ' . escapeshellarg(PHP_BINARY) . ' spark ug:tick >/dev/null 2>&1');
}
function perlu(array $r, string $apa): array
{
    if ($r['s'] >= 400) { say("   ! $apa gagal: " . ($r['kode'] ?? $r['s']) . ' ' . ($r['pesan'] ?? '')); }
    return $r;
}

/* ---------------- foto dummy (GD): rumah/unit & selfie, unik per panggilan ---------------- */
function fotoDummy(string $label, string $jenis = 'unit'): CURLFile
{
    global $TMP;
    $w = 160; $h = 120; $im = imagecreatetruecolor($w, $h);
    $hue = crc32($label . $jenis) % 360; $base = [(int) (110 + 90 * sin(deg2rad($hue))), (int) (130 + 80 * sin(deg2rad($hue + 120))), (int) (150 + 80 * sin(deg2rad($hue + 240)))];
    for ($y = 0; $y < $h; $y++) { $k = $y / $h; imageline($im, 0, $y, $w, $y, imagecolorallocate($im, (int) ($base[0] * (1 - .3 * $k)), (int) ($base[1] * (1 - .3 * $k)), (int) ($base[2] * (1 - .3 * $k)))); }
    $c = fn ($r, $g, $b) => imagecolorallocate($im, $r, $g, $b);
    if ($jenis === 'unit') {
        imagefilledrectangle($im, 0, 92, $w, $h, $c(86, 128, 74));                                      // halaman
        imagefilledrectangle($im, 38, 48, 122, 94, $c(235, 226, 205));                                  // badan rumah
        imagefilledpolygon($im, [30, 50, 130, 50, 80, 20], $c(160, 70, 55));                            // atap
        imagefilledrectangle($im, 72, 66, 88, 94, $c(110, 74, 48));                                     // pintu
        imagefilledrectangle($im, 46, 58, 62, 72, $c(150, 196, 230)); imagefilledrectangle($im, 98, 58, 114, 72, $c(150, 196, 230));
    } elseif ($jenis === 'selfie') {
        imagefilledrectangle($im, 30, 86, 130, $h, $c(36, 72, 120));                                    // seragam
        imagefilledellipse($im, 80, 58, 52, 62, $c(224, 178, 140));                                     // wajah
        imagefilledrectangle($im, 52, 30, 108, 44, $c(30, 30, 40));                                     // topi/rambut
        imagefilledellipse($im, 68, 56, 5, 5, $c(30, 30, 30)); imagefilledellipse($im, 92, 56, 5, 5, $c(30, 30, 30));
        imagearc($im, 80, 70, 24, 14, 20, 160, $c(120, 50, 50));
    } else { // area / rak / perimeter
        imagefilledrectangle($im, 10, 40, 150, 100, $c(190, 170, 140));
        for ($i = 0; $i < 4; $i++) imageline($im, 10, 52 + $i * 14, 150, 52 + $i * 14, $c(120, 100, 80));
        for ($i = 0; $i < 6; $i++) imagefilledrectangle($im, 16 + $i * 22, 44 + mt_rand(0, 30), 32 + $i * 22, 60 + mt_rand(0, 30), $c(mt_rand(120, 230), mt_rand(120, 230), mt_rand(60, 200)));
    }
    imagestring($im, 3, 6, 4, substr(preg_replace('/[^A-Za-z0-9 .\-]/', '', $label), 0, 24), $c(255, 255, 255));
    for ($i = 0; $i < 60; $i++) imagesetpixel($im, mt_rand(0, $w - 1), mt_rand(0, $h - 1), $c(mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255))); // unik
    $big = imagecreatetruecolor(640, 480); imagecopyresampled($big, $im, 0, 0, 0, 0, 640, 480, $w, $h);
    $f = $TMP . '/' . bin2hex(random_bytes(6)) . '.jpg'; imagejpeg($big, $f, 72);
    return new CURLFile($f, 'image/jpeg', 'foto.jpg');
}

/* ---------------- aksi satpam ---------------- */
function absen(string $u, string $jenis, string $now, array $geo): array
{
    lg($u, $now);
    $b = api($u, 'GET', 'satpam/beranda', [], $now)['d'];
    $form = $geo + ['foto' => fotoDummy($u . ' ' . $jenis, 'selfie'), 'klien_uuid' => uuid(), 'klien_diambil_at' => $now];
    if ($jenis === 'masuk') $form['jadwal_id'] = $b['jadwal']['id'];
    return perlu(api($u, 'POST', "satpam/absen/$jenis", ['form' => $form], $now), "absen $jenis $u $now");
}
function serahTerimaKirim(string $u, string $now): array
{
    lg($u, $now);
    $masuk = mt_rand(2, 9); $diambil = mt_rand(0, $masuk + 3); $sisa = max(0, $masuk + mt_rand(0, 4) - $diambil);
    return perlu(api($u, 'POST', 'satpam/serah-terima', ['form' => [
        'paket_masuk' => $masuk, 'paket_diambil' => $diambil, 'paket_sisa' => $sisa, 'pintu_kamar_dibukakan' => mt_rand(0, 3), 'jumlah_tamu' => mt_rand(2, 14),
        'kejadian' => ['Tidak ada kejadian.', 'Ada tamu penghuni A4, tertib.', 'Lampu koridor B8 berkedip, sudah dilaporkan teknisi.', 'Tidak ada kejadian.'][mt_rand(0, 3)],
        'pesan' => ['Aman terkendali.', 'Tolong cek lampu taman besok.', 'Kunci gudang ada di laci pos.', ''][mt_rand(0, 3)],
        'foto_rak' => fotoDummy('Rak paket', 'area'), 'klien_uuid' => uuid(), 'klien_diambil_at' => $now,
    ]], $now), "serah terima $u $now");
}
function terima(string $u, string $now, string $status = 'DITERIMA', string $catatan = ''): array
{
    lg($u, $now);
    $st = api($u, 'GET', 'satpam/serah-terima', [], $now)['d']['sebagai_baru'] ?? null;
    if (!$st) { say("   ! tidak ada serah terima untuk $u @ $now"); return ['s' => 404]; }
    return perlu(api($u, 'POST', "satpam/serah-terima/{$st['id']}/konfirmasi", ['json' => ['status' => $status, 'catatan' => $catatan]], $now), "terima $u");
}
/** Alur sederhana: MULAI PATROLI (tanpa izin rekan) → 13 foto → selesai. $rekan tidak dipakai lagi. */
function patroli(string $u, string $rekan, string $tMinta, int $menit, string $kondisi = 'AMAN', ?string $narasi = null, int $paket = 0): ?array
{
    $tMulai = $tMinta; lg($u, $tMulai);
    $b = api($u, 'GET', 'satpam/beranda', [], $tMulai)['d']; $a = aksi($b, 'MULAI_PATROLI');
    if (!$a || !$a['aktif']) { say("   ! patroli $u @ $tMulai tak bisa dimulai: " . json_encode($a['alasan'] ?? 'tak ada aksi')); return null; }
    $m = perlu(api($u, 'POST', 'satpam/patroli/mulai', ['json' => ['slot_id' => $a['data']['slot_id']]], $tMulai), 'mulai patroli'); if ($m['s'] >= 400) return null;
    $pid = $m['d']['id']; $n = count($m['d']['titik']);
    foreach ($m['d']['titik'] as $i => $t) {
        $ti = addSec($tMulai, (int) (($i + 1) * $menit * 60 / ($n + 1)) + mt_rand(0, 15));
        $jenis = preg_match('/^Swafoto/i', $t['nama_titik']) ? 'selfie' : ($t['unit_kode'] ? 'unit' : 'area');
        perlu(api($u, 'POST', "satpam/patroli/$pid/foto", ['form' => geoDekat() + ['titik_id' => $t['id'], 'foto' => fotoDummy($t['unit_kode'] ?: $t['nama_titik'], $jenis), 'klien_uuid' => uuid(), 'klien_diambil_at' => $ti]], $ti), 'foto titik');
    }
    if ($kondisi === 'ADA_TEMUAN') {
        perlu(api($u, 'POST', "satpam/patroli/$pid/foto", ['form' => geoDekat() + ['jenis' => 'TEMUAN', 'foto' => fotoDummy('TEMUAN', 'area'), 'klien_uuid' => uuid()]], addSec($tMulai, $menit * 60 - 30)), 'foto temuan');
    }
    $tSel = addSec($tMulai, $menit * 60);
    $r = perlu(api($u, 'POST', "satpam/patroli/$pid/selesai", ['json' => ['kondisi' => $kondisi, 'narasi' => $narasi, 'paket_belum_diambil' => $paket, 'klien_uuid' => uuid()]], $tSel), 'selesai patroli');
    return ['selesai' => $tSel, 'r' => $r];
}
function kendala(string $u, string $now, string $jenis, string $narasi): void { lg($u, $now); perlu(api($u, 'POST', 'satpam/kendala', ['json' => ['jenis' => $jenis, 'narasi' => $narasi, 'klien_uuid' => uuid()]], $now), 'kendala'); }

/** Proses cek kehadiran acak (dan sisipan kejadian) untuk satu shift, urut waktu, sampai $sampai. */
function prosesCek(string $u, int $jadwalId, string $sampai, array $ekstra = [], array $abaikanKe = [], array $luarAreaKe = []): void
{
    $ev = [];
    foreach (q("SELECT id, waktu_dijadwalkan t FROM cek_kehadiran WHERE jadwal_id=$jadwalId AND pemicu='ACAK' AND status='DIJADWALKAN' ORDER BY t") as $i => $r) $ev[] = ['t' => $r['t'], 'tipe' => 'cek', 'id' => (int) $r['id'], 'urut' => $i];
    foreach ($ekstra as $x) $ev[] = ['t' => $x[0], 'tipe' => 'fn', 'fn' => $x[1]];
    usort($ev, fn ($a, $b) => strcmp($a['t'], $b['t']));
    foreach ($ev as $e) {
        if ($e['t'] > $sampai) continue;
        if ($e['tipe'] === 'fn') { ($e['fn'])(); continue; }
        tick(addSec($e['t'], 60));
        $tg = q1("SELECT id FROM cek_kehadiran_target WHERE cek_id={$e['id']}"); if (!$tg) continue;
        if (in_array($e['urut'], $abaikanKe, true) || mt_rand(1, 100) <= 5) { tick(addMin($e['t'], 11)); continue; } // tidak merespons → TERLEWAT
        $tResp = addSec($e['t'], mt_rand(110, 420)); if ($tResp > $sampai) continue;
        lg($u, $tResp);
        perlu(api($u, 'POST', "satpam/cek-kehadiran/{$tg['id']}/respons", ['form' => (in_array($e['urut'], $luarAreaKe, true) ? geoJauh() : geoDekat()) + ['foto' => fotoDummy($u . ' cek', 'selfie'), 'klien_uuid' => uuid(), 'klien_diambil_at' => $tResp]], $tResp), 'respons cek');
    }
}

/* =================================================================== */
$sekarang = date('Y-m-d H:i:s'); $hariIni = date('Y-m-d');
$awal = date('Y-m-d', strtotime("-$JUMLAH_HARI day"));
say("Mengisi data dummy: $awal s.d. $hariIni (sekarang $sekarang)");
if ((int) q1('SELECT COUNT(*) c FROM absensi')['c'] > 0) { fwrite(STDERR, "ABORT: DB sudah berisi absensi. Jalankan pada DB kosong.\n"); exit(2); }
$id = []; foreach (q("SELECT id,username FROM pengguna WHERE deleted_at IS NULL") as $r) $id[$r['username']] = (int) $r['id'];
foreach (['superadmin', 'satpam1', 'satpam2'] as $k) if (!isset($id[$k])) { fwrite(STDERR, "ABORT: akun $k tidak ada.\n"); exit(2); }

// 1. Pengaturan + jadwal (satpam1 = Pagi, satpam2 = Malam, setiap hari, dari $awal sampai +7 hari)
lg('superadmin');
perlu(api('superadmin', 'PUT', 'superadmin/pengaturan', ['json' => ['proyek' => ['pusat_lat' => PUSAT_LAT, 'pusat_lng' => PUSAT_LNG, 'radius_m' => 150], 'pengaturan' => ['notifikasi.wajib_absen' => 0]]]), 'geofence');
$tJadwal = hm($awal, '00:05');
for ($d = $awal; $d <= date('Y-m-d', strtotime('+7 day')); $d = date('Y-m-d', strtotime("$d +1 day"))) {
    if ($d > $awal) perlu(api('superadmin', 'PUT', 'admin/jadwal', ['json' => ['pengguna_id' => $id['satpam1'], 'tanggal' => $d, 'kode' => 'P']], $tJadwal), "jadwal P $d");
    perlu(api('superadmin', 'PUT', 'admin/jadwal', ['json' => ['pengguna_id' => $id['satpam2'], 'tanggal' => $d, 'kode' => 'M']], $tJadwal), "jadwal M $d");
}
say('Jadwal dibuat.');

// 2. Skenario khusus per selisih hari dari hari ini
$SK = [
    -12 => ['absen1' => '08:02:10'],                                   // satpam1 terlambat ±12 menit (ringan)
    -10 => ['absen2_jauh' => true],                                    // satpam2 absen di luar area
    -9  => ['catatan_tambahan' => true],                               // koreksi laporan dengan catatan tambahan
    -8  => ['temuan' => 'Lampu jalan di depan unit A3 mati sejak malam, sudah dilaporkan ke teknisi dan area ditandai.'],
    -7  => ['terima_catatan' => 'Rak paket belum rapi, sudah saya rapikan dan hitung ulang.'],
    -6  => ['patroli_menit' => 7],                                     // patroli terlalu singkat
    -5  => ['absen1' => '08:12:40'],                                   // satpam1 terlambat >15 menit
    -4  => ['cek_manual' => '11:00'],                                  // Admin memicu cek kehadiran mendadak
    -3  => ['kendala1' => ['14:20', 'SINYAL', 'Sinyal XL hilang di area pos sejak siang, laporan tetap dikirim lewat wifi pos.']],
    -2  => ['awal2_terlambat' => true, 'kendala2' => ['22:10', 'HP_MATI', 'Baterai HP habis, sempat mati 15 menit, sudah dicas di pos.']],
    -1  => ['patroli_menit' => 8, 'cek_luar_area' => true, 'absen2_jauh' => false],
];

for ($off = -($JUMLAH_HARI - 1); $off <= 0; $off++) {
    $d = date('Y-m-d', strtotime("$hariIni $off day")); $sk = $SK[$off] ?? []; $hariIniSim = $off === 0;
    $batas = $hariIniSim ? addMin($sekarang, -2) : '9999-12-31 00:00:00';
    say("\n== $d" . ($sk ? ' (skenario: ' . implode(',', array_keys($sk)) . ')' : ''));

    // ---------- malam sebelumnya: hari pertama satpam2 masuk sendirian (go-live) ----------
    if ($off === -($JUMLAH_HARI - 1)) {
        $dm = date('Y-m-d', strtotime("$d -1 day")); absen('satpam2', 'masuk', hm($dm, '19:44'), geoDekat()); say('   go-live: satpam2 absen masuk malam ' . $dm);
    }

    // ---------- PAGI: serah terima M → P ----------
    $a1 = isset($sk['absen1']) ? "$d {$sk['absen1']}" : hm($d, '07:' . mt_rand(36, 49), mt_rand(0, 59));
    if ($a1 <= $batas) {
        $r = absen('satpam1', 'masuk', $a1, geoDekat()); $tSt = max(addMin($a1, 3), hm($d, '07:' . mt_rand(52, 56)));
        serahTerimaKirim('satpam2', $tSt); $tAcc = addSec($tSt, mt_rand(100, 260));
        $tc = $sk['terima_catatan'] ?? null; terima('satpam1', $tAcc, $tc ? 'DITERIMA_DENGAN_CATATAN' : 'DITERIMA', $tc ?? '');
        $tMinta = max(addMin($tAcc, 2), hm($d, '08:0' . mt_rand(0, 4), mt_rand(0, 50)));
        $menit = $sk['patroli_menit'] ?? mt_rand(14, 23); $kondisi = isset($sk['temuan']) ? 'ADA_TEMUAN' : 'AMAN';
        $p = patroli('satpam1', 'satpam2', $tMinta, $menit, $kondisi, $sk['temuan'] ?? null, mt_rand(0, 6));
        if ($p) {
            absen('satpam2', 'pulang', addMin($p['selesai'], mt_rand(3, 7)), geoDekat());
            if (!empty($sk['catatan_tambahan'])) {
                $lap = api('satpam1', 'GET', 'satpam/laporan', [], addMin($p['selesai'], 20))['d'][0]['id'] ?? null;
                if ($lap) perlu(api('satpam1', 'POST', "satpam/laporan/$lap/catatan", ['json' => ['narasi' => 'Koreksi: jumlah paket belum diambil sebenarnya 4, bukan 3.', 'klien_uuid' => uuid()]], addMin($p['selesai'], 25)), 'catatan tambahan');
            }
        }
        // ---------- SIANG: cek kehadiran acak + kejadian ----------
        $j1 = (int) q1("SELECT id FROM jadwal WHERE pengguna_id={$id['satpam1']} AND tanggal='$d'")['id']; $ekstra = []; $luar = [];
        if (isset($sk['cek_manual'])) $ekstra[] = [hm($d, $sk['cek_manual']), function () use ($d, $sk) {
            lg('superadmin', hm($d, $sk['cek_manual'])); perlu(api('superadmin', 'POST', 'admin/cek-kehadiran', ['json' => ['catatan' => 'Pengecekan mendadak siang hari']], hm($d, $sk['cek_manual'])), 'cek manual');
            $tg = q1("SELECT id FROM cek_kehadiran_target ORDER BY id DESC LIMIT 1"); $tr = hm($d, $sk['cek_manual'], 170); lg('satpam1', $tr);
            perlu(api('satpam1', 'POST', "satpam/cek-kehadiran/{$tg['id']}/respons", ['form' => geoDekat() + ['foto' => fotoDummy('satpam1 cek', 'selfie'), 'klien_uuid' => uuid()]], $tr), 'respons cek manual');
        }];
        if (isset($sk['kendala1'])) $ekstra[] = [hm($d, $sk['kendala1'][0]), fn () => kendala('satpam1', hm($d, $sk['kendala1'][0]), $sk['kendala1'][1], $sk['kendala1'][2])];
        if (!empty($sk['cek_luar_area'])) $luar = [0];
        $ekstra[] = [hm($d, '09:05'), fn () => tick(hm($d, '09:05'))];
        $ekstra[] = [hm($d, '15:05'), fn () => tick(hm($d, '15:05'))]; // slot Area 14.00 lewat batas → 'belum masuk'
        prosesCek('satpam1', $j1, min(hm($d, '19:30'), $batas), $ekstra, [], $luar);
        tick(min(hm($d, '19:30'), $batas));
    }

    // ---------- MALAM: serah terima P → M ----------
    $jauh = !empty($sk['absen2_jauh']);
    $a2 = hm($d, '19:' . mt_rand(36, 49), mt_rand(0, 59));
    if ($a2 <= $batas) {
        absen('satpam2', 'masuk', $a2, $jauh ? geoJauh() : geoDekat()); $tSt = max(addMin($a2, 3), hm($d, '19:' . mt_rand(51, 56)));
        serahTerimaKirim('satpam1', $tSt); $tAcc = addSec($tSt, mt_rand(100, 260));
        if ($tAcc <= $batas) {
            terima('satpam2', $tAcc, 'DITERIMA');
            $terlambat = !empty($sk['awal2_terlambat']);
            $tMinta = $terlambat ? hm($d, '20:48') : max(addMin($tAcc, 2), hm($d, '20:0' . mt_rand(0, 4), mt_rand(0, 50)));
            if ($tMinta <= $batas) {
                $p = patroli('satpam2', 'satpam1', $tMinta, mt_rand(14, 23), 'AMAN', null, mt_rand(0, 6));
                if ($p) {
                    absen('satpam1', 'pulang', addMin($p['selesai'], mt_rand(3, 8)), geoDekat());
                    $dn = date('Y-m-d', strtotime("$d +1 day")); $j2 = (int) q1("SELECT id FROM jadwal WHERE pengguna_id={$id['satpam2']} AND tanggal='$d'")['id']; $ek2 = [];
                    if (isset($sk['kendala2'])) $ek2[] = [hm($d, $sk['kendala2'][0]), fn () => kendala('satpam2', hm($d, $sk['kendala2'][0]), $sk['kendala2'][1], $sk['kendala2'][2])];
                    prosesCek('satpam2', $j2, min(hm($dn, '07:20'), $batas), $ek2);
                    tick(min(hm($d, '21:05'), $batas)); tick(min(hm($dn, '03:05'), $batas));
                }
            }
        }
    }
    say('   selesai ' . $d);
}

// 3. Tinjauan Superadmin: yang lama sudah diputuskan, yang baru (≤ 2 hari) dibiarkan menunggu
say("\n== Keputusan tinjauan Superadmin");
lg('superadmin');
$batasTinjau = date('Y-m-d H:i:s', strtotime('-2 day'));
foreach (q("SELECT id FROM absensi WHERE tinjauan_status='MENUNGGU' AND waktu_server < '$batasTinjau'") as $r) perlu(api('superadmin', 'POST', "admin/tinjauan/absensi/{$r['id']}", ['json' => ['keputusan' => 'TERIMA', 'catatan' => 'GPS HP meleset, dikonfirmasi petugas via telepon.']]), 'tinjau absen');
foreach (q("SELECT id FROM patroli WHERE tinjauan_status='MENUNGGU' AND mulai_at < '$batasTinjau'") as $r) perlu(api('superadmin', 'POST', "admin/tinjauan/patroli/{$r['id']}", ['json' => ['keputusan' => 'TEMUAN', 'catatan' => 'Patroli hanya 7 menit, foto unit tidak sesuai rute. Ditegur lisan.']]), 'tinjau patroli');

// 4. Kerapian akhir: tick nyata, notifikasi lama dianggap terbaca, perangkat dummy dilepas agar Anda bisa login sendiri
tick(date('Y-m-d H:i:s'));
$db->query("UPDATE notifikasi SET dibaca_at = dibuat_at WHERE dibuat_at < NOW() - INTERVAL 1 DAY AND dibaca_at IS NULL");
$db->query("UPDATE sesi_login SET dicabut_at = NOW() WHERE dicabut_at IS NULL");
$db->query("UPDATE perangkat SET status='DIRESET', direset_at=NOW(), alasan_reset='Data dummy selesai diisi' WHERE status='AKTIF'");
$ringkas = q1("SELECT (SELECT COUNT(*) FROM absensi) absensi,(SELECT COUNT(*) FROM patroli) patroli,(SELECT COUNT(*) FROM laporan) laporan,(SELECT COUNT(*) FROM serah_terima) serah_terima,(SELECT COUNT(*) FROM foto_patroli WHERE berkas_id IS NOT NULL) foto_patroli,(SELECT COUNT(*) FROM cek_kehadiran_target) cek,(SELECT COUNT(*) FROM kendala) kendala,(SELECT COUNT(*) FROM berkas) berkas");
say("\nRINGKASAN: " . json_encode($ringkas));
