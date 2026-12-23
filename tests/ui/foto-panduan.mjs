// Memotret layar aplikasi untuk Panduan Pengguna (public/assets/panduan/*.jpg).
// Menjalankan SATU hari kerja lengkap (jam simulasi) di Chrome asli terhadap DB salinan (urbanguard_panduan).
// Jalankan: tests/ui/panduan.sh
import puppeteer from 'puppeteer-core';
import fs from 'node:fs';
import path from 'node:path';

const BASE = process.env.UG_BASE || 'http://localhost:8091';
const OUT = path.join(process.env.UG_ROOT, 'public/assets/panduan'); fs.mkdirSync(OUT, { recursive: true });
const CHROME = process.env.UG_CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const D0 = new Date().toLocaleDateString('sv-SE', { timeZone: 'Asia/Jakarta' });
const D1 = new Date(Date.now() + 86400e3).toLocaleDateString('sv-SE', { timeZone: 'Asia/Jakarta' });
const at = (hm) => `${D1} ${hm}:00`;
const HP = { width: 390, height: 844, deviceScaleFactor: 2, isMobile: true, hasTouch: true };
const DESK = { width: 1280, height: 760, deviceScaleFactor: 1 };
// Password akun di salinan DB asli TIDAK ditulis di kode: isi lewat environment (lihat tests/ui/panduan.sh).
const PW_SA = process.env.UG_PW_SUPERADMIN, PW_SATPAM = process.env.UG_PW_SATPAM;
if (!PW_SA || !PW_SATPAM) { console.error('Isi UG_PW_SUPERADMIN dan UG_PW_SATPAM (password robby & ilham harus sama untuk skrip ini).'); process.exit(2); }
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const PERM = ['geolocation', 'camera', 'notifications'];
let n = 0;

async function api(method, p, { token, now, json } = {}) {
  json = json ?? undefined;
  const h = { Accept: 'application/json' }; if (token) h.Authorization = 'Bearer ' + token; if (now) h['X-UG-Now'] = now; if (json) h['Content-Type'] = 'application/json';
  const r = await fetch(`${BASE}/api/v1/${p}`, { method, headers: h, body: json ? JSON.stringify(json) : undefined }); return r.json().catch(() => null);
}
async function tap(page, teks, { exact = false, tunggu = 300 } = {}) {
  const info = await page.evaluate((t, exact) => {
    const vis = (e) => { const r = e.getBoundingClientRect(); const cs = getComputedStyle(e); return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none'; };
    const els = [...document.querySelectorAll('button,a,[role=button],[role=switch]')].filter(vis);
    const el = els.find((e) => { const x = e.textContent.replace(/\s+/g, ' ').trim(); return exact ? x === t : x.includes(t); }) || els.find((e) => (e.getAttribute('aria-label') || '') === t);
    if (!el) return null; el.scrollIntoView({ block: 'center' }); const r = el.getBoundingClientRect(); const cx = r.left + r.width / 2, cy = r.top + r.height / 2; const top = document.elementFromPoint(cx, cy);
    return { cx, cy, tertutup: !(top && (top === el || el.contains(top))), disabled: el.disabled === true };
  }, teks, exact);
  if (!info) throw new Error('elemen tidak ada: ' + teks); if (info.tertutup) throw new Error('"' + teks + '" tertutup'); if (info.disabled) throw new Error('"' + teks + '" nonaktif');
  await page.mouse.click(info.cx, info.cy); await sleep(tunggu);
}
async function tapSel(page, sel, tunggu = 300) {
  await page.waitForFunction((s) => { const e = document.querySelector(s); return e && !e.disabled; }, { timeout: 9000, polling: 80 }, sel);
  const i = await page.evaluate((s) => { const e = document.querySelector(s); e.scrollIntoView({ block: 'center' }); const r = e.getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; }, sel);
  await page.mouse.click(i.x, i.y); await sleep(tunggu);
}
const ada = (page, t, ms = 9000) => page.waitForFunction((t) => document.body.innerText.replace(/\s+/g, ' ').includes(t), { timeout: ms, polling: 100 }, t).then(() => true).catch(() => false);
const siapKamera = (page) => page.waitForFunction(() => { const c = document.querySelector('.cam'); const v = document.getElementById('ugVideo'); return c && getComputedStyle(c).display !== 'none' && v && v.videoWidth > 0; }, { timeout: 9000, polling: 100 });
async function shot(page, nama, opsi = {}) { await sleep(opsi.tunggu ?? 500); await page.screenshot({ path: path.join(OUT, nama + '.jpg'), type: 'jpeg', quality: 80, fullPage: !!opsi.penuh }); n++; console.log('  📸 ' + nama); }
async function jepretPakai(page) { await siapKamera(page); await tapSel(page, '.shutter'); await ada(page, 'Pakai foto'); await tap(page, 'Pakai foto', { tunggu: 800 }); }
async function segarkan(page, hm) { await page.setExtraHTTPHeaders({ 'X-UG-Now': at(hm) }); await page.evaluate(() => UG.clock.sync()); await page.evaluate(() => Alpine.$data(document.body).refresh()); await sleep(700); }
async function halaman(ctx, vp, hm) {
  const p = await ctx.newPage(); await p.setViewport(vp); await p.evaluateOnNewDocument(() => localStorage.setItem('ug_tema', 'light'));
  await p.setGeolocation({ latitude: -6.5944, longitude: 106.7892, accuracy: 10 }).catch(() => {}); if (hm) await p.setExtraHTTPHeaders({ 'X-UG-Now': at(hm) }); return p;
}
async function masuk(p, u, pw) { await p.goto(BASE + '/', { waitUntil: 'networkidle0' }); await sleep(400); await p.type('#u', u); await p.type('#p', pw); await tap(p, 'Masuk', { exact: true, tunggu: 900 }); }

/** Siapkan: robby (shift Malam hari ini) sudah absen masuk pukul 19.45, sehingga besok pagi ia menyerahkan pos ke ilham. */
async function siapkan() {
  const lg = await api('POST', 'auth/login', { now: `${D0} 19:40:00`, json: { username: 'robby', password: PW_SATPAM } });
  const tok = lg.data.token; const b = await api('GET', 'satpam/beranda', { token: tok, now: `${D0} 19:40:00` });
  const f = new FormData(); f.append('jadwal_id', b.data.jadwal.id); f.append('lat', '-6.5944'); f.append('lng', '106.7892');
  f.append('foto', new Blob([fs.readFileSync(process.env.UG_JPG)], { type: 'image/jpeg' }), 'f.jpg');
  const r = await (await fetch(`${BASE}/api/v1/satpam/absen/masuk`, { method: 'POST', headers: { Accept: 'application/json', Authorization: 'Bearer ' + tok, 'X-UG-Now': `${D0} 19:45:00` }, body: f })).json();
  if (!r.ok) throw new Error('persiapan absen satpam2 gagal: ' + JSON.stringify(r));
}
if (process.env.BAGIAN !== 'admin') await siapkan();

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', '--no-first-run', '--autoplay-policy=no-user-gesture-required'] });
try {
  if (process.env.BAGIAN !== 'admin') {
  /* ============ SATPAM ============ */
  console.log('Satpam');
  const c2 = await browser.createBrowserContext();                       // satpam2 — awalnya TANPA izin (untuk foto panduan awal)
  const c1 = await browser.createBrowserContext(); await c1.overridePermissions(BASE, PERM);
  const S1 = await halaman(c1, HP, '07:30');
  await S1.goto(BASE + '/', { waitUntil: 'networkidle0' }); await sleep(500); await shot(S1, 'login');

  const S2 = await halaman(c2, HP, '07:30'); await masuk(S2, 'robby', PW_SATPAM); await ada(S2, 'Rekan') || await ada(S2, 'Siapkan');
  await sleep(900); await shot(S2, 'beranda-onboarding');
  await c2.overridePermissions(BASE, PERM); await S2.reload({ waitUntil: 'networkidle0' }); await sleep(700);

  await masuk(S1, 'ilham', PW_SATPAM); await segarkan(S1, '07:40'); await ada(S1, 'ABSEN MASUK');
  await shot(S1, 'beranda-absen');
  await tap(S1, 'ABSEN MASUK'); await siapKamera(S1); await sleep(600); await shot(S1, 'kamera');
  await tapSel(S1, '.shutter'); await ada(S1, 'Pakai foto'); await shot(S1, 'kamera-pratinjau'); await tap(S1, 'Pakai foto', { tunggu: 1000 });
  await ada(S1, 'Absen masuk tercatat'); await sleep(900); await shot(S1, 'beranda-standby');

  // --- serah terima dari petugas lama (satpam2, Malam) ---
  await segarkan(S2, '07:52'); await ada(S2, 'KIRIM LAPORAN AKHIR'); await shot(S2, 'beranda-akhir');
  await tap(S2, 'KIRIM LAPORAN AKHIR'); await ada(S2, 'Paket masuk');
  for (let i = 0; i < 5; i++) await tap(S2, 'Tambah', { tunggu: 60 });                      // paket masuk 5
  await S2.evaluate(() => { const d = Alpine.$data(document.body); d.akhir.paket_diambil = 3; d.akhir.paket_sisa = 2; d.akhir.pintu_kamar_dibukakan = 1; d.akhir.jumlah_tamu = 6; d.akhir.kejadian = 'Tidak ada kejadian.'; d.akhir.pesan = 'Lampu taman dekat unit A3 berkedip.'; });
  await tap(S2, 'Foto rak paket'); await jepretPakai(S2); await sleep(700); await shot(S2, 'akhir-form');
  await tap(S2, 'Kirim laporan akhir'); await ada(S2, 'Laporan akhir terkirim');
  // --- petugas lama langsung bisa pulang (tidak menunggu DITERIMA) ---
  await segarkan(S2, '07:53'); await ada(S2, 'ABSEN PULANG'); await sleep(400); await shot(S2, 'beranda-pulang');
  await tap(S2, 'ABSEN PULANG'); await jepretPakai(S2); await ada(S2, 'Absen pulang tercatat');

  await segarkan(S1, '07:56'); await ada(S1, 'CEK & TERIMA'); await shot(S1, 'beranda-terima');
  await tap(S1, 'CEK & TERIMA'); await ada(S1, 'Dari'); await sleep(900); await shot(S1, 'terima', { penuh: false });
  await tap(S1, 'DITERIMA', { exact: true, tunggu: 900 }); await ada(S1, 'Serah terima diterima');

  // --- patroli terpandu ---
  await segarkan(S1, '08:05'); await ada(S1, 'MULAI PATROLI'); await shot(S1, 'beranda-mulai');
  await tap(S1, 'MULAI PATROLI'); await ada(S1, 'Patroli ·'); await sleep(600); await shot(S1, 'patroli');
  await tap(S1, 'Ambil foto'); await siapKamera(S1); await sleep(500); await shot(S1, 'patroli-kamera');
  for (let i = 0; i < 6; i++) { await tapSel(S1, '.shutter'); await ada(S1, 'Pakai foto'); await tap(S1, 'Pakai foto', { tunggu: 700 }); await sleep(900); if (i < 5) await siapKamera(S1); }
  await tapSel(S1, '.cam-bot .btn', 500).catch(() => {});                                    // Batal → kembali ke layar patroli
  await sleep(700); await shot(S1, 'patroli-tengah');

  // dasbor Superadmin saat patroli berjalan
  const c3 = await browser.createBrowserContext(); await c3.overridePermissions(BASE, PERM);
  const A = await halaman(c3, DESK, '08:12'); await masuk(A, 'superadmin', PW_SA); await ada(A, 'Petugas bertugas'); await sleep(1200);
  await shot(A, 'admin-dashboard');

  await S1.evaluate(() => { document.querySelector('.cam') && 0; }); await tap(S1, 'Ambil foto');
  for (let i = 0; i < 8; i++) { if (!(await siapKamera(S1).then(() => true).catch(() => false))) break; await tapSel(S1, '.shutter'); await ada(S1, 'Pakai foto'); await tap(S1, 'Pakai foto', { tunggu: 700 }); await sleep(900); }
  await S1.evaluate(() => { Alpine.$data(document.body).pf.paket = 2; }); await sleep(500); await shot(S1, 'patroli-lengkap');
  await segarkan(S1, '08:25'); await tap(S1, 'Selesai & kirim laporan'); await ada(S1, 'Patroli selesai'); await sleep(1000); await shot(S1, 'beranda-selesai');


  // --- cek kehadiran ---
  const sa = (await api('POST', 'auth/login', { now: at('09:55'), json: { username: 'superadmin', password: PW_SA } })).data.token;
  const rc = await api('POST', 'admin/cek-kehadiran', { token: sa, now: at('10:00'), json: {} }); if (!rc?.ok) throw new Error('cek manual gagal: ' + JSON.stringify(rc));
  await segarkan(S1, '10:01'); await ada(S1, 'CEK KEHADIRAN'); await sleep(500); await shot(S1, 'cek-kehadiran');
  await tapSel(S1, '.overlay-cek button'); await jepretPakai(S1); await ada(S1, 'Kehadiran terverifikasi');

  await segarkan(S1, '10:05'); await sleep(600); await shot(S1, 'beranda-jaga');

  // --- menu lain ---
  await tap(S1, 'Saya', { exact: true }); await sleep(700); await shot(S1, 'pengaturan-satpam');
  await tap(S1, 'Laporkan kendala'); await ada(S1, 'Jenis kendala'); await S1.type('#kn', 'Sinyal XL hilang sejak siang, laporan tetap dikirim lewat wifi pos.'); await sleep(300); await shot(S1, 'kendala');
  await tap(S1, 'Jadwal'); await sleep(900); await shot(S1, 'jadwal-saya');
  await tap(S1, 'Beranda', { exact: true }); await sleep(500); await tapSel(S1, '.sb-lonceng'); await sleep(900); await shot(S1, 'notifikasi');

  }

  /* ============ SUPERADMIN (data dummy 14 hari, waktu nyata) ============ */
  console.log('Admin');
  const c4 = await browser.createBrowserContext(); await c4.overridePermissions(BASE, PERM);
  const B = await c4.newPage(); await B.setViewport(DESK); await B.evaluateOnNewDocument(() => localStorage.setItem('ug_tema', 'light'));
  await masuk(B, 'superadmin', PW_SA); await ada(B, 'Petugas bertugas'); await sleep(900);
  const buka = async (k) => { await B.evaluate((k) => Alpine.$data(document.body).buka(k), k); await sleep(1100); };
  await buka('dashboard'); await shot(B, 'admin-dashboard-live');
  await buka('jadwal'); await shot(B, 'admin-jadwal');
  await B.evaluate(() => { const d = Alpine.$data(document.body); d.pilihSel(d.jd.g.satpam[0], 27); }); await sleep(500); await shot(B, 'admin-jadwal-edit'); await B.keyboard.press('Escape');
  await buka('foto'); await B.evaluate(async () => { const d = Alpine.$data(document.body); d.fu.unit = 'A1'; d.fu.dari = '2026-11-17'; d.fu.sampai = '2026-11-18'; await d.cariFoto(); }); await sleep(1500); await shot(B, 'admin-foto-unit');
  await buka('riwayat'); await B.evaluate(async () => { const d = Alpine.$data(document.body); d.rw.jenis = 'patroli'; d.rw.rentang = 'tanggal'; d.rw.tanggal = '2026-11-17'; await d.muatRiwayat(); }); await sleep(900); await shot(B, 'admin-riwayat');
  await B.evaluate(async () => { const d = Alpine.$data(document.body); await d.detailPatroli(d.rw.data.find((x) => x.kondisi === 'ADA_TEMUAN')?.id || d.rw.data[0].id); }); await sleep(1800); await shot(B, 'admin-patroli-detail'); await B.keyboard.press('Escape');
  await B.evaluate(() => { Alpine.$data(document.body).rw.pat = null; });
  await buka('tinjauan'); await shot(B, 'admin-tinjauan');
  await buka('cek'); await shot(B, 'admin-cek');
  await buka('pengguna'); await shot(B, 'admin-pengguna');
  await B.waitForFunction(() => Alpine.$data(document.body).pengguna.length > 0, { timeout: 9000 }); await B.evaluate(async () => { const d = Alpine.$data(document.body); await d.bukaDetail(d.pengguna.find((u) => u.username === 'ilham' || u.peran === 'SATPAM').id); }); await sleep(900); await shot(B, 'admin-pengguna-detail');
  await B.evaluate(() => { Alpine.$data(document.body).pd = null; Alpine.$data(document.body).bukaForm(); }); await sleep(500); await shot(B, 'admin-pengguna-form');
  await B.evaluate(() => { Alpine.$data(document.body).pg.buka = false; });
  await buka('rute'); await B.waitForFunction(() => Alpine.$data(document.body).rute?.length === 2, { timeout: 9000 }); await sleep(600); await shot(B, 'admin-rute');
  await B.evaluate(() => { const d = Alpine.$data(document.body); d.bukaTitik(d.rute[0]); d.rt.kode_unit = 'B2'; }); await sleep(500); await shot(B, 'admin-rute-form'); await B.evaluate(() => { Alpine.$data(document.body).rt.buka = false; });
  await buka('katalog'); await B.waitForFunction(() => Alpine.$data(document.body).kat?.length === 20, { timeout: 9000 }); await sleep(500); await shot(B, 'admin-katalog');
  await B.evaluate(() => { const d = Alpine.$data(document.body); d.bukaKatalog(d.kat.find((k) => k.kode === 'T-07')); }); await sleep(500); await shot(B, 'admin-katalog-form'); await B.evaluate(() => { Alpine.$data(document.body).kf.buka = false; });
  await buka('pengaturan'); await B.waitForFunction(() => Alpine.$data(document.body).ca?.length === 3, { timeout: 9000 }); await sleep(500); await shot(B, 'admin-pengaturan');
  await B.evaluate(() => { [...document.querySelectorAll('.card-title')].find((e) => e.textContent.includes('Cek kehadiran acak')).scrollIntoView({ block: 'start' }); window.scrollBy(0, -80); }); await sleep(500); await shot(B, 'admin-pengaturan-cek');

  const M = await c4.newPage(); await M.setViewport(HP); await M.evaluateOnNewDocument(() => localStorage.setItem('ug_tema', 'light')); await M.goto(BASE + '/admin', { waitUntil: 'networkidle0' }); await sleep(1500); await shot(M, 'admin-hp');
  await tap(M, 'Menu', { exact: true }); await sleep(500); await shot(M, 'admin-hp-menu');
} catch (e) { console.error('GAGAL:', e.message); process.exitCode = 1; }
await browser.close();
console.log(`Selesai: ${n} screenshot di public/assets/panduan/`);
