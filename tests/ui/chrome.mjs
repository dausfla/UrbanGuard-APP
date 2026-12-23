// Uji visual & responsif di Chrome ASLI (kamera palsu, GPS tiruan). Hasil: writable/shots/*.png
// Jalankan: tests/ui/chrome.sh [nama-viewport ...]
import puppeteer from 'puppeteer-core';
import { execSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const BASE = process.env.UG_BASE || 'http://localhost:8089';
const ROOT = process.env.UG_ROOT; const OUT = path.join(ROOT, 'writable/shots'); fs.mkdirSync(OUT, { recursive: true });
const CHROME = process.env.UG_CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const D0 = new Date().toLocaleDateString('sv-SE', { timeZone: 'Asia/Jakarta' });
const at = (hm) => `${D0} ${hm}:00`;
const VIEWPORTS = {
  'hp-kecil': { width: 360, height: 640, deviceScaleFactor: 2, isMobile: true, hasTouch: true },
  'hp': { width: 412, height: 915, deviceScaleFactor: 2.5, isMobile: true, hasTouch: true },
  'hp-landscape': { width: 740, height: 360, deviceScaleFactor: 2, isMobile: true, hasTouch: true },
  'tablet': { width: 820, height: 1180, deviceScaleFactor: 2, isMobile: true, hasTouch: true },
  'laptop': { width: 1366, height: 768, deviceScaleFactor: 1 },
  'layar-lebar': { width: 1920, height: 1080, deviceScaleFactor: 1 },
};
const pilih = process.argv.slice(2).filter((a) => VIEWPORTS[a]); const daftar = pilih.length ? pilih : Object.keys(VIEWPORTS);
let pass = 0, fail = 0; const gagal = [];
const ok = (c, l, d = '') => { if (c) { pass++; console.log('  \x1b[32m✓\x1b[0m ' + l); } else { fail++; gagal.push(l); console.log('  \x1b[31m✗ ' + l + '\x1b[0m ' + d); } };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function api(method, p, { token, device, now, json, form } = {}) {
  const h = { Accept: 'application/json' }; if (token) h.Authorization = 'Bearer ' + token; if (device) h['X-Device-Token'] = device; if (now) h['X-UG-Now'] = now;
  let body; if (json) { h['Content-Type'] = 'application/json'; body = JSON.stringify(json); } else if (form) { body = new FormData(); for (const [k, v] of Object.entries(form)) body.append(k, v); }
  const r = await fetch(`${BASE}/api/v1/${p}`, { method, headers: h, body }); const j = await r.json().catch(() => null); return { s: r.status, j, d: j?.data };
}
const JPG = fs.readFileSync(process.env.UG_JPG); const foto = () => new Blob([JPG], { type: 'image/jpeg' });
function resetDb() { execSync(process.env.UG_RESET, { stdio: 'pipe', shell: '/bin/zsh' }); }

async function siapkanData() {
  const sa = (await api('POST', 'auth/login', { json: { username: 'superadmin', password: 'Demo#Uji-2026' } })).d;
  const id = Object.fromEntries((await api('GET', 'superadmin/pengguna', { token: sa.token })).d.map((u) => [u.username, u.id]));
  for (const [u, k] of [['satpam1', 'P'], ['satpam3', 'L'], ['satpam2', 'M']]) await api('PUT', 'admin/jadwal', { token: sa.token, json: { pengguna_id: id[u], tanggal: D0, kode: k } });
  const s3 = (await api('POST', 'auth/login', { json: { username: 'satpam3', password: 'uji-satpam-26' }, now: at('07:30') })).d;
  const b3 = (await api('GET', 'satpam/beranda', { token: s3.token, device: s3.device_token, now: at('07:40') })).d;
  await api('POST', 'satpam/absen/masuk', { token: s3.token, device: s3.device_token, now: at('07:45'), form: { jadwal_id: b3.jadwal.id, foto: foto(), lat: -6.2005, lng: 106.816666 } });
  return { sa, s3, id };
}

/* ---------- alat halaman ---------- */
async function tap(page, teks, { exact = false, opsi = {} } = {}) {
  const info = await page.evaluate((t, exact) => {
    const vis = (e) => { const r = e.getBoundingClientRect(); const cs = getComputedStyle(e); return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none'; };
    const els = [...document.querySelectorAll('button,a,[role=button],[role=switch]')].filter(vis);
    const cocok = els.filter((e) => { const x = e.textContent.replace(/\s+/g, ' ').trim(); return exact ? x === t : x.includes(t); });
    const el = cocok.find((e) => !e.disabled) || cocok[0] || els.find((e) => (e.getAttribute('aria-label') || '') === t); // utamakan tombol yang aktif
    if (!el) return null; el.scrollIntoView({ block: 'center', inline: 'center' });
    const r = el.getBoundingClientRect(); const cx = r.left + r.width / 2, cy = r.top + r.height / 2; const top = document.elementFromPoint(cx, cy);
    return { cx, cy, w: r.width, h: r.height, tertutup: !(top && (top === el || el.contains(top))), top: top ? top.tagName + '.' + (top.className || '').toString().substring(0, 40) : null, disabled: el.disabled === true };
  }, teks, exact);
  if (!info) throw new Error('elemen tidak ada: ' + teks);
  if (info.tertutup) throw new Error(`"${teks}" tertutup elemen lain (${info.top})`);
  if (opsi.cek && info.disabled) throw new Error(`"${teks}" nonaktif`);
  await page.mouse.click(info.cx, info.cy); await sleep(opsi.tunggu ?? 250); return info;
}
async function tapSel(page, sel, tunggu = 250) {
  await page.waitForFunction((sel) => { const e = document.querySelector(sel); return e && !e.disabled; }, { timeout: 8000, polling: 80 }, sel).catch(() => {});
  const info = await page.evaluate((sel) => { const el = document.querySelector(sel); if (!el) return null; const r = el.getBoundingClientRect(); const cx = r.left + r.width / 2, cy = r.top + r.height / 2; const top = document.elementFromPoint(cx, cy); return { cx, cy, tertutup: !(top && (top === el || el.contains(top))), top: top && top.tagName, disabled: el.disabled === true }; }, sel);
  if (!info) throw new Error('selektor tidak ada: ' + sel); if (info.tertutup) throw new Error(sel + ' tertutup ' + info.top); if (info.disabled) throw new Error(sel + ' nonaktif');
  await page.mouse.click(info.cx, info.cy); await sleep(tunggu); return info;
}
async function tapDalam(page, barisTeks, tombolTeks, tunggu = 400) {
  const info = await page.evaluate((b, t) => {
    const vis = (e) => { const r = e.getBoundingClientRect(); const cs = getComputedStyle(e); return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none'; };
    for (const baris of document.querySelectorAll('tr, .rute-row')) {   // baris tabel / baris rute saja
      if (!vis(baris) || !baris.textContent.includes(b)) continue;
      for (const el of baris.querySelectorAll('button')) {
        if (!vis(el)) continue; const lab = (el.getAttribute('aria-label') || '') + '|' + el.textContent.replace(/\s+/g, ' ').trim(); if (!lab.includes(t)) continue;
        el.scrollIntoView({ block: 'center' }); const r = el.getBoundingClientRect(); const cx = r.left + r.width / 2, cy = r.top + r.height / 2; const top = document.elementFromPoint(cx, cy);
        return { cx, cy, tertutup: !(top && (top === el || el.contains(top))), disabled: el.disabled === true };
      }
    } return null;
  }, barisTeks, tombolTeks);
  if (!info) throw new Error('tombol "' + tombolTeks + '" pada baris "' + barisTeks + '" tidak ada'); if (info.tertutup) throw new Error('"' + tombolTeks + '" tertutup'); if (info.disabled) throw new Error('"' + tombolTeks + '" nonaktif');
  await page.mouse.click(info.cx, info.cy); await sleep(tunggu);
}
const teksAda = (page, t) => page.evaluate((t) => document.body.innerText.replace(/\s+/g, ' ').includes(t), t);
const tunggu = async (page, fn, arg, ms = 8000) => { try { await page.waitForFunction(fn, { timeout: ms, polling: 100 }, arg); return true; } catch { return false; } };
const tungguTeks = (page, t, ms) => tunggu(page, (t) => document.body.innerText.replace(/\s+/g, ' ').includes(t), t, ms);
const shot = async (page, nama, penuh = false) => { await sleep(350); await page.screenshot({ path: path.join(OUT, nama + '.png'), fullPage: penuh }); };
let LEBAR = 0;
async function audit(page, label) {
  const r = await page.evaluate((W) => {
    const de = document.documentElement; const out = { overflowX: Math.max(de.scrollWidth, document.body.scrollWidth) - W, kecil: [], terpotong: [] };
    for (const e of document.querySelectorAll('button,a[href],input,select,textarea,[role=switch]')) {
      const r = e.getBoundingClientRect(), cs = getComputedStyle(e); if (!r.width || !r.height || cs.visibility === 'hidden' || cs.display === 'none') continue;
      if (e.closest('[x-cloak]')) continue;
      if ((r.height < 40 || r.width < 40) && !(e.tagName === 'A' && r.width > 40) && !e.classList.contains('sr')) out.kecil.push((e.getAttribute('aria-label') || e.textContent.trim().substring(0, 24) || e.tagName) + ` ${Math.round(r.width)}x${Math.round(r.height)}`);
      let sc = e.parentElement, dalamScroll = false; while (sc) { const o = getComputedStyle(sc).overflowX; if ((o === 'auto' || o === 'scroll') && sc.scrollWidth > sc.clientWidth) { dalamScroll = true; break; } sc = sc.parentElement; }
      if (!dalamScroll && (r.right > W + 1 || r.left < -1)) out.terpotong.push((e.textContent.trim().substring(0, 24) || e.tagName) + ` x:${Math.round(r.left)}..${Math.round(r.right)}`);
    }
    return out;
  }, LEBAR);
  ok(r.overflowX <= 1, `${label}: tanpa scroll horizontal`, `lebih ${r.overflowX}px`);
  ok(r.terpotong.length === 0, `${label}: tak ada kontrol keluar layar`, r.terpotong.slice(0, 4).join(' | '));
  if (r.kecil.length) console.log(`   ⚠ ${label}: target sentuh < 40px: ${r.kecil.slice(0, 6).join(' | ')}`);
  return r;
}

/** Tidak ada yang tertumpuk: (1) kontrol tidak tertutup elemen lain (diperiksa sambil menggulir; di posisi paling bawah
 *  navigasi bawah tidak boleh menutupi konten), (2) anak-anak dalam baris/kepala kartu tidak saling menimpa. */
async function tumpang(page, label) {
  const r = await page.evaluate(async () => {
    const tutup = new Set(), timpa = new Set();
    const vis = (e) => { const b = e.getBoundingClientRect(), cs = getComputedStyle(e); return b.width > 1 && b.height > 1 && cs.visibility !== 'hidden' && cs.display !== 'none' && !e.closest('[x-cloak],.scrim:not([style*="display: block"])'); };
    const nama = (e) => (e.getAttribute('aria-label') || e.textContent.trim().replace(/\s+/g, ' ').substring(0, 28) || e.tagName);
    const tetap = (e) => !!e.closest('.a2-tab,.a2-top,.a2-subnav,.toast');
    const H = innerHeight, maks = document.documentElement.scrollHeight - H;
    for (let y = 0; ; y = Math.min(maks, y + H * 0.6)) {
      scrollTo(0, y); await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
      const akhir = y >= maks;
      for (const e of document.querySelectorAll('.a2-main button,.a2-main a[href],.a2-main input,.a2-main select,.a2-tab button')) {
        if (!vis(e) || tetap(e) && !e.closest('.a2-tab')) continue;
        const b = e.getBoundingClientRect(); const cx = b.left + b.width / 2, cy = b.top + b.height / 2;
        if (cy < 0 || cy > H || cx < 0 || cx > innerWidth) continue;
        const t = document.elementFromPoint(cx, cy); if (!t || t === e || e.contains(t) || t.contains(e)) continue;
        if (!tetap(e) && tetap(t) && (!akhir || !t.closest('.a2-tab'))) continue; // bar menempel saat menggulir wajar; di bawah, navigasi bawah tidak boleh menutupi
        if (t.closest('.a2-hasil,.toast')) continue;
        tutup.add(nama(e) + ' ⟵ ' + (t.className || t.tagName).toString().substring(0, 30));
      }
      if (akhir) break;
    }
    scrollTo(0, 0);
    for (const box of document.querySelectorAll('.a2-row,.a2-h,.a2-person,.a2-top,.a2-tools,.a2-kpi,.a2-best .kv,.a2-next,.a2-big,.a2-who,.a2-act,.row')) {
      if (!vis(box)) continue;
      const kids = [...box.children].filter(vis).map((k) => [k, k.getBoundingClientRect()]);
      for (let i = 0; i < kids.length; i++) for (let j = i + 1; j < kids.length; j++) {
        const [a, A] = kids[i], [b, B] = kids[j];
        const w = Math.min(A.right, B.right) - Math.max(A.left, B.left), h = Math.min(A.bottom, B.bottom) - Math.max(A.top, B.top);
        if (w > 2 && h > 2) timpa.add(nama(a) + ' × ' + nama(b));
      }
    }
    return { tutup: [...tutup], timpa: [...timpa] };
  });
  ok(r.tutup.length === 0, `${label}: tidak ada tombol yang tertutup elemen lain`, r.tutup.slice(0, 4).join(' | '));
  ok(r.timpa.length === 0, `${label}: tidak ada elemen yang saling menimpa`, r.timpa.slice(0, 4).join(' | '));
}

/** Semua tombol utuh di layar & teksnya tidak terpotong, pada lebar viewport ini dan HP tersempit (320 px). */
async function tombolRapi(page, label, vp) {
  for (const w of vp.width < 500 ? [vp.width, 320] : [vp.width]) {
    await page.setViewport({ ...vp, width: w }); await sleep(250);
    const buruk = await page.evaluate(() => { const lapis = [...document.querySelectorAll('.cam')].find((e) => getComputedStyle(e).display !== 'none') || document; return [...lapis.querySelectorAll('button')].filter((b) => b.offsetParent !== null || b.getClientRects().length).filter((b) => !b.closest('.chips')).map((b) => { const r = b.getBoundingClientRect(); return { t: (b.innerText || b.ariaLabel || '').trim().replace(/\s+/g, ' ').slice(0, 30), l: Math.round(r.left), r: Math.round(r.right), h: r.height, lebih: b.scrollWidth - b.clientWidth }; }).filter((x) => x.h > 0 && (x.l < 0 || x.r > innerWidth + 1 || x.lebih > 1)); });
    ok(buruk.length === 0, `${label} (${w}px): semua tombol utuh di layar`, JSON.stringify(buruk));
    if (w === 320) await shot(page, `320-${label.replace(/\W+/g, '-')}`);
  }
  await page.setViewport(vp); await sleep(150);
}

/* =================== JALANKAN =================== */
const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', '--no-first-run', '--disable-features=Translate', '--autoplay-policy=no-user-gesture-required'] });
{ // HP lama: sintaks/CSS yang tidak dikenal Chrome < 87 mematikan aplikasi atau merusak layar kamera
  const as = path.join(ROOT, 'public/assets'), langgar = [];
  for (const d of ['js', 'css']) for (const f of fs.readdirSync(path.join(as, d))) if ((d === 'js' ? /\|\|=|\?\?=|&&=|\.replaceAll\(|\.at\(|structuredClone/ : /[;{\s]inset:/).test(fs.readFileSync(path.join(as, d, f), 'utf8'))) langgar.push(f);
  ok(!langgar.length, 'aset ramah Chrome lama (tanpa ||=, replaceAll, inset, dst.)', langgar.join());
}
for (const nama of daftar) {
  let ctxA;
  console.log(`\n\x1b[1m=== ${nama} (${VIEWPORTS[nama].width}x${VIEWPORTS[nama].height})\x1b[0m`);
  LEBAR = VIEWPORTS[nama].width; resetDb(); const { sa, s3, id } = await siapkanData();
  const ctx = await browser.createBrowserContext(); await ctx.overridePermissions(BASE, ['geolocation', 'camera', 'notifications']);
  const page = await ctx.newPage(); await page.setViewport(VIEWPORTS[nama]); await page.setGeolocation({ latitude: -6.2005, longitude: 106.816666, accuracy: 10 });
  const galat = []; page.on('pageerror', (e) => galat.push('pageerror: ' + e.message)); page.on('console', (m) => { if (m.type() === 'error' && !/favicon|debugbar|Push API in incognito|Failed to load resource.*(401|423|409|422)|ERR_INTERNET_DISCONNECTED/.test(m.text())) galat.push('console: ' + m.text().substring(0, 200)); });
  await page.setExtraHTTPHeaders({ 'X-UG-Now': at('07:40') });
  try {
    await page.goto(BASE + '/', { waitUntil: 'networkidle0' }); await sleep(400);
    await shot(page, `${nama}-01-login`); await audit(page, 'login');
    await page.type('#u', 'satpam1'); await page.type('#p', 'uji-satpam-26'); await tap(page, 'Masuk', { exact: true, opsi: { tunggu: 600 } });
    ok(await tungguTeks(page, 'ABSEN MASUK'), 'login → beranda dengan tombol ABSEN MASUK');
    const kunci = await page.evaluate(() => ({ tombol: [...document.querySelectorAll('.sb-now .btn-giant')].map((b) => b.textContent.trim()), terkunci: document.querySelectorAll('.sb-tugas li.nanti, .sb-tugas li.terkunci').length, baris: document.querySelectorAll('.sb-tugas li').length, teks: document.querySelector('.sb-tugas')?.innerText || '' }));
    ok(kunci.tombol.length === 1 && /ABSEN MASUK/.test(kunci.tombol[0]) && kunci.terkunci === 4 && kunci.baris === 5, 'sebelum waktunya: hanya SATU tombol besar (ABSEN MASUK); tugas lain jadi baris terkunci', JSON.stringify(kunci).substring(0, 300));
    ok(/Pukul 08:00/.test(kunci.teks) && /Laporan akhir/i.test(kunci.teks), 'daftar tugas ringkas menampilkan jam buka tiap tugas');
    ok(await page.evaluate(() => !!document.querySelector('.sb-head .sb-foto .avatar') && /satpam/i.test(document.querySelector('.sb-head .sb-nama').innerText) && !!document.querySelector('.sb-lonceng')), 'kepala beranda: foto/inisial, nama, lonceng notifikasi');
    // foto profil dipasang Superadmin → tampil di kepala beranda
    const fp = await page.evaluate(async (tok) => { const c = document.createElement('canvas'); c.width = 300; c.height = 200; const g = c.getContext('2d'); g.fillStyle = '#c0392b'; g.fillRect(0, 0, 300, 200); const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.9)); const fd = new FormData(); fd.append('foto', blob, 'p.jpg'); const r = await fetch(UG.BASE + '/api/v1/superadmin/pengguna/' + UG.store.user.id + '/foto', { method: 'POST', headers: { Authorization: 'Bearer ' + tok }, body: fd }); return r.status; }, sa.token);
    await page.evaluate(() => Alpine.$data(document.body).refresh());
    ok(fp === 200 && await tunggu(page, () => { const im = document.querySelector('.sb-head .sb-foto .avatar img'); return im && im.complete && im.naturalWidth === 200 && im.naturalHeight === 200 && getComputedStyle(im).display !== 'none'; }), 'foto profil dari Superadmin tampil di kepala beranda (dipotong persegi)', String(fp));
    await shot(page, `${nama}-02b-beranda-tugas-terkunci`, true); await audit(page, 'beranda (tugas terkunci)');
    await shot(page, `${nama}-02-beranda-absen`); await audit(page, 'beranda (absen)');
    // --- kamera asli (palsu) ---
    await tap(page, 'ABSEN MASUK');
    ok(await tunggu(page, () => { const v = document.getElementById('ugVideo'); return v && v.videoWidth > 0 && v.readyState >= 2; }), 'getUserMedia membuka kamera (video mengalir)');
    // tampilan langsung harus terlihat walau elemen <video> sendiri tampil hitam (kasus HP satpam)
    const lihat = () => page.evaluate(() => { const k = document.getElementById('ugLihat'); if (!k || getComputedStyle(k).display === 'none' || !k.width) return null; const d = k.getContext('2d').getImageData(0, 0, k.width, k.height).data; let terang = 0, sidik = 0; for (let i = 0; i < d.length; i += 4) { if (d[i] + d[i + 1] + d[i + 2] > 60) terang++; sidik = (sidik * 31 + d[i] + d[i + 1] * 3 + d[i + 2] * 7) | 0; } const r = k.getBoundingClientRect(); return { terang: terang / (d.length / 4), sidik, penuh: ((c) => Math.abs(r.width - c.width) < 1 && Math.abs(r.height - c.height) < 1)(document.querySelector('.cam').getBoundingClientRect()), ukuran: [r.width, r.height, innerWidth, innerHeight], atas: document.elementsFromPoint(innerWidth / 2, innerHeight / 2).filter((e) => /^(CANVAS|VIDEO)$/.test(e.tagName))[0]?.id }; });
    await tunggu(page, () => Alpine.store('cam').siap); const l1 = await lihat(); await sleep(500); const l2 = await lihat();
    ok(l1 && l2 && l1.terang > 0.5 && l1.penuh && l1.atas === 'ugLihat' && l1.sidik !== l2.sidik, 'tampilan langsung kamera tidak hitam & bergerak (kanvas di atas video)', JSON.stringify([l1, l2]));
    // HP digerakkan (sensor berubah) saat kamera hidup: pratinjau foto tidak boleh muncul menutupi kamera
    const tutup = await page.evaluate(async () => {
      const im = document.querySelector('.cam img.prev'), h = [];
      for (const [x, y] of [[9.8, 0], [0, 9.8], [-9.8, 0], [0, 9.8]]) { window.dispatchEvent(Object.assign(new Event('devicemotion'), { accelerationIncludingGravity: { x, y, z: 0 } })); await new Promise((r) => setTimeout(r, 80)); h.push(getComputedStyle(im).display); }
      return h;
    });
    ok(tutup.every((d) => d === 'none'), 'HP dimiringkan saat memotret: tampilan kamera tidak tertutup pratinjau kosong', tutup.join());
    await page.evaluate(() => { UG.kamera.henti(); document.dispatchEvent(new Event('visibilitychange')); }); await tunggu(page, () => Alpine.store('cam').siap);
    const l3 = await lihat(); await sleep(500); const l4 = await lihat();
    ok(l3 && l4 && l4.terang > 0.5 && l3.sidik !== l4.sidik, 'kamera diputus sistem lalu kembali ke aplikasi: tampilan hidup lagi', JSON.stringify([l3, l4]));
    await tombolRapi(page, 'kamera', VIEWPORTS[nama]); await shot(page, `${nama}-03-kamera`); await audit(page, 'kamera');
    const infoTap = await tapSel(page, '.shutter');
    ok(await tungguTeks(page, 'Pakai foto'), 'jepret → pratinjau muncul', JSON.stringify(await page.evaluate(() => ({ galat: Alpine.store('cam').galat, tahap: Alpine.store('cam').tahap, sibuk: Alpine.store('cam').sibuk })))+' '+galat.join('|')+' tap='+JSON.stringify(infoTap)+' manual='+JSON.stringify(await page.evaluate(async () => { try { await Alpine.store('cam').jepret(); return {tahap: Alpine.store('cam').tahap, galat: Alpine.store('cam').galat}; } catch (e) { return String(e); } })));
    // --- foto tegak otomatis: sensor gravitasi ditiru ---
    const sensor = await page.evaluate(async () => {
      const P = UG.posisiHp, h = {}, gerak = (x, y) => window.dispatchEvent(Object.assign(new Event('devicemotion'), { accelerationIncludingGravity: { x, y, z: 0 } }));
      const layar = screen.orientation?.angle || 0; gerak(0, 9.8); h.tegak = P.sudut; gerak(9.8, 0); h.kiri = P.sudut; gerak(0.5, 1); h.rebah = P.sudut; gerak(-9.8, 0); h.kanan = P.sudut; gerak(0, -9.8); h.balik = P.sudut;
      // kamera belakang, sisi kanan HP di atas: bagian "atas" pemandangan ada di kanan frame -> harus pindah ke atas
      gerak(9.8, 0); const c = document.createElement('canvas'); c.width = 300; c.height = 400; const g = c.getContext('2d'); g.fillStyle = '#00f'; g.fillRect(0, 0, 300, 400); g.fillStyle = '#f00'; g.fillRect(200, 0, 100, 400);
      const px = (k, x, y) => { const d = k.getContext('2d').getImageData(x, y, 1, 1).data; return d[0] > d[2] ? 'merah' : 'biru'; };
      const b = UG.putarKanvas(c, 300, 400, (360 - 90) % 360); h.belakang = [b.width, b.height, px(b, 200, 20), px(b, 200, 280)].join();
      h.rot = layar === 0 ? [P.putaranFoto(false), P.putaranFoto(true)].join() : '270,90';
      const blob = await UG.kamera.susun(c, 270, ['uji']); const im = await createImageBitmap(blob); h.susun = im.width + 'x' + im.height; return h;
    });
    ok(sensor.tegak === 0 && sensor.kiri === 90 && sensor.rebah === 90 && sensor.kanan === 270 && sensor.balik === 180, 'sensor: posisi HP terbaca; saat rebah memakai posisi terakhir', JSON.stringify(sensor));
    ok(sensor.belakang === '400,300,merah,biru' && sensor.rot === '270,90' && sensor.susun === '400x300', 'HP mendatar: foto ditegakkan jadi lanskap', JSON.stringify(sensor));
    await sleep(200); await shot(page, `${nama}-04b-pratinjau-mendatar`);
    await page.evaluate(() => window.dispatchEvent(Object.assign(new Event('devicemotion'), { accelerationIncludingGravity: { x: 0, y: 9.8, z: 0 } })));
    const ukur = () => page.evaluate(async () => { const im = await createImageBitmap(Alpine.store('cam')._blob); return [im.width, im.height, Alpine.store('cam')._rot]; });
    const u0 = await ukur(); await tap(page, 'Putar', { tunggu: 100 }); await tunggu(page, () => !Alpine.store('cam').sibuk && Alpine.store('cam')._rot !== 0); const u1 = await ukur();
    ok(u1[0] === u0[1] && u1[1] === u0[0] && u1[2] === (u0[2] + 90) % 360, 'pratinjau: tombol Putar memutar foto 90°', JSON.stringify([u0, u1]));
    await page.evaluate(async () => { for (let i = 0; i < 3; i++) await Alpine.store('cam').putar(); });
    await tombolRapi(page, 'pratinjau foto', VIEWPORTS[nama]); await shot(page, `${nama}-04-pratinjau`);
    await tap(page, 'Pakai foto', { tunggu: 900 });
    ok(await tungguTeks(page, 'Absen masuk tercatat') || await tunggu(page, () => /JAGA POS/.test(document.body.innerText)), 'foto dikompres & terkirim → absen tercatat');
    const ukuran = execSync(`${process.env.UG_MYSQLQ} "SELECT MAX(ukuran_byte) FROM berkas WHERE kategori='ABSEN'"`, { shell: '/bin/zsh' }).toString().trim();
    ok(+ukuran > 0 && +ukuran <= 300 * 1024, `foto tersimpan ≤ 300 KB (${Math.round(+ukuran / 1024)} KB)`);
    await sleep(1200); await shot(page, `${nama}-05-beranda-standby`); await audit(page, 'beranda (standby)');
    ok(await page.evaluate(() => /tugas shift ini/i.test(document.querySelector('.sb-tugas')?.innerText || '') && document.querySelectorAll('.sb-tugas li').length === 5 && document.querySelectorAll('.sb-tugas li.selesai').length === 1), 'beranda: kartu "Tugas shift ini" (5 tugas, absen masuk selesai)', JSON.stringify(await page.evaluate(() => [...document.querySelectorAll('.tugas-list li')].map((l) => l.className + ':' + l.innerText.replace(/\s+/g, ' ').substring(0, 40)))));
    ok(!(await teksAda(page, 'Izin Pos')), 'menu "Izin Pos" sudah tidak ada');
    // --- patroli terpandu: langsung, tanpa izin rekan ---
    await page.setExtraHTTPHeaders({ 'X-UG-Now': at('08:05') }); await page.evaluate(() => UG.clock.sync()); await page.evaluate(() => Alpine.$data(document.body).refresh());
    ok(await tungguTeks(page, 'MULAI PATROLI') && !(await teksAda(page, 'IZIN')), 'beranda 08.05: MULAI PATROLI langsung (tanpa minta izin)');
    ok(await page.evaluate(() => /MULAI PATROLI/.test(document.querySelector('.sb-now .btn-giant')?.innerText || '') && !!document.querySelector('.sb-tugas li.aktif') && document.querySelectorAll('.sb-tugas li.nanti, .sb-tugas li.terkunci').length >= 2), 'tugas yang sudah waktunya jadi tombol besar; tugas berikutnya tetap tampil terkunci');
    await tombolRapi(page, 'beranda mulai patroli', VIEWPORTS[nama]); await shot(page, `${nama}-06-mulai-patroli`); await audit(page, 'beranda (mulai patroli)');
    await tap(page, 'MULAI PATROLI'); ok(await tungguTeks(page, 'Patroli ·') , 'layar patroli terpandu terbuka');
    await tombolRapi(page, 'patroli', VIEWPORTS[nama]); await shot(page, `${nama}-07-patroli`); await audit(page, 'patroli');
    // kamera berantai otomatis: tiap titik -> jepret -> pakai
    await tap(page, 'Ambil foto'); let n = 0;
    for (; n < 14; n++) {
      if (!(await tunggu(page, () => { const c = document.querySelector('.cam'); return c && getComputedStyle(c).display !== 'none' && document.getElementById('ugVideo').videoWidth > 0; }, null, 6000))) break;
      if (n === 10) await page.setOfflineMode(true); // FR-49: 3 titik terakhir tanpa sinyal
      if (n === 1) { await shot(page, `${nama}-08-kamera-patroli`); }
      await tapSel(page, '.shutter'); await tungguTeks(page, 'Pakai foto'); await tap(page, 'Pakai foto', { tunggu: 700 });
      await sleep(900);
    }
    ok(n === 13, `kamera berantai otomatis memfoto 13 titik, 3 di antaranya tanpa sinyal (${n})`);
    ok(await tunggu(page, () => Alpine.$data(document.body).p?.siap_selesai === true), 'checklist 13/13 lengkap (termasuk foto yang menunggu sinyal)'); await sleep(500);
    ok(await page.evaluate(() => document.querySelectorAll('.chip.tunda').length === 3 && Alpine.$data(document.body).p.tertunda === 3 && UG.antre.jumlah() === 3), 'FR-49: 3 foto tersimpan di HP, chip bergaris putus-putus');
    await shot(page, `${nama}-09-patroli-lengkap`); await audit(page, 'patroli lengkap (tertunda)');
    await page.evaluate(() => { const d = Alpine.$data(document.body); d.pf.paket = 2; });
    await tap(page, 'Selesai & kirim laporan');
    ok(await tungguTeks(page, 'laporan patroli disimpan di HP'), 'FR-49: tanpa sinyal, laporan patroli disimpan di HP');
    ok(await tungguTeks(page, '4 data tersimpan di HP') && await teksAda(page, 'Kirim sekarang'), 'beranda: banner "4 data tersimpan di HP" + tombol Kirim sekarang');
    await sleep(500); await shot(page, `${nama}-09b-beranda-antrean`); await audit(page, 'beranda (antrean sinyal lemah)');
    await page.setOfflineMode(false);
    ok(await tunggu(page, () => UG.antre.jumlah() === 0, null, 25000), 'sinyal kembali → antrean terkirim otomatis');
    const tunda = execSync(`${process.env.UG_MYSQLQ} "SELECT CONCAT((SELECT tertunda FROM laporan ORDER BY id DESC LIMIT 1),'/',(SELECT COUNT(*) FROM berkas WHERE tertunda=1))"`, { shell: '/bin/zsh' }).toString().trim();
    ok(tunda === '1/3', 'server: laporan & 3 foto ditandai tertunda (' + tunda + ')');
    ok(await tunggu(page, () => !document.body.innerText.includes('data tersimpan di HP')), 'banner antrean hilang setelah terkirim');
    await page.setExtraHTTPHeaders({ 'X-UG-Now': at('08:31') }); await page.evaluate(() => UG.clock.sync()); await sleep(1500); await shot(page, `${nama}-10-beranda-selesai`, true); await audit(page, 'beranda (selesai)');
    // --- cek kehadiran ---
    await api('POST', 'admin/cek-kehadiran', { token: sa.token, now: at('08:30'), json: {} });
    await page.evaluate(() => Alpine.$data(document.body).refresh()); ok(await tungguTeks(page, 'CEK KEHADIRAN'), 'overlay CEK KEHADIRAN tampil'); await shot(page, `${nama}-11-cek`); await audit(page, 'cek kehadiran');
    await tapSel(page, '.overlay-cek button'); await tunggu(page, () => document.getElementById('ugVideo')?.videoWidth > 0); await tapSel(page, '.shutter'); await tungguTeks(page, 'Pakai foto'); await tap(page, 'Pakai foto', { tunggu: 900 });
    ok(await tungguTeks(page, 'Kehadiran terverifikasi'), 'respons cek kehadiran terkirim');
    // --- giliran patroli: slot Pos 1 sudah lewat batas → Pos 2 boleh; Pos 1 melihat kartu "Tunggu giliran" ---
    execSync(`${process.env.UG_MYSQLQ} "UPDATE slot_laporan SET status='TIDAK_DIKIRIM' WHERE pengguna_id=${id.satpam1} AND jam_lapor='${at('14:00')}'"`, { shell: '/bin/zsh' });
    const b3g = (await api('GET', 'satpam/beranda', { token: s3.token, device: s3.device_token, now: at('14:31') })).d;
    const m3g = await api('POST', 'satpam/patroli/mulai', { token: s3.token, device: s3.device_token, now: at('14:32'), json: { slot_id: (b3g.aksi_utama || []).find((a) => a.kode === 'MULAI_PATROLI')?.data?.slot_id } });
    await page.setExtraHTTPHeaders({ 'X-UG-Now': at('14:33') }); await page.evaluate(() => UG.clock.sync()); await page.evaluate(() => Alpine.$data(document.body).refresh());
    ok(m3g.s === 201 && await tunggu(page, () => { const k = document.querySelector('.sb-now'); return /Tunggu giliran patroli/.test(k?.innerText || '') && /sedang patroli sejak pukul 14\.32/.test(k.innerText) && !k.querySelector('.btn-giant') && /Tunggu giliran/.test(document.querySelector('.sb-tugas li.tunggu')?.innerText || ''); }), 'giliran: saat satpam Pos 2 patroli, Pos 1 melihat kartu "Tunggu giliran patroli" (tanpa tombol)');
    await sleep(300); await shot(page, `${nama}-16a-tunggu-giliran`); await audit(page, 'beranda (tunggu giliran)');
    execSync(`${process.env.UG_MYSQLQ} "UPDATE patroli SET status='DIBATALKAN', dibatalkan_at=NOW() WHERE id=${m3g.d?.id || 0}"`, { shell: '/bin/zsh' });
    // --- FR-20: patroli Pos 1 pukul 14.00 → pengingat tutup gerbang ---
    await page.setExtraHTTPHeaders({ 'X-UG-Now': at('14:35') }); await page.evaluate(() => UG.clock.sync()); await page.evaluate(() => Alpine.$data(document.body).refresh());
    await tungguTeks(page, 'MULAI PATROLI'); await tap(page, 'MULAI PATROLI');
    ok(await tungguTeks(page, 'Tutup gerbang') && await teksAda(page, 'Patroli pukul 14.00'), 'FR-20: layar patroli 14.00 menampilkan pengingat tutup gerbang');
    await sleep(400); await shot(page, `${nama}-16-patroli-tutup-gerbang`); await audit(page, 'patroli (tutup gerbang)');
    await page.evaluate(() => { const d = Alpine.$data(document.body); d.view = 'beranda'; d.p = null; }); await sleep(300);
    // --- layar lain ---
    await tap(page, 'Saya', { exact: true }); await sleep(500);
    ok(await page.evaluate(() => { const k = document.querySelector('.sb-nilai'); return !!k && /100/.test(k.innerText) && /nilai saya/i.test(k.innerText); }) && await teksAda(page, 'Foto diatur oleh Superadmin'), 'halaman Saya: foto, "Foto diatur oleh Superadmin", kartu Nilai (mulai 100)');
    await tapSel(page, '.sb-nilai', 400); ok(await tungguTeks(page, 'Nilai per aspek') && await teksAda(page, 'Temuan saya'), 'layar Nilai Saya: per aspek + daftar temuan');
    await sleep(400); await shot(page, `${nama}-15-nilai`); await audit(page, 'nilai saya');
    if (VIEWPORTS[nama].width < 1000 || true) { // tombol navigasi bawah tidak boleh bergeser saat ditekan/diklik
      const pos = () => page.evaluate(() => [...document.querySelectorAll('.nav-b button')].filter((e) => e.getBoundingClientRect().width).map((e) => { const r = e.getBoundingClientRect(), s = e.querySelector('svg').getBoundingClientRect(); return [r.left, r.top, r.width, s.left, s.top, s.width].map(Math.round).join(','); }).join('|'));
      const awal = await pos(); const jd = await page.evaluateHandle(() => [...document.querySelectorAll('.nav-b button')].find((e) => /Jadwal/.test(e.textContent)));
      const bx = await jd.boundingBox(); await page.mouse.move(bx.x + bx.width / 2, bx.y + bx.height / 2); await page.mouse.down(); await sleep(100); const tekan = await pos(); await page.mouse.up(); await sleep(700); const sesudah = await pos();
      ok(awal && awal === tekan && awal === sesudah, 'tombol navigasi bawah tidak bergeser saat ditekan & sesudah diklik', JSON.stringify({ awal, tekan, sesudah }).substring(0, 300));
      await page.evaluate(() => { Alpine.$data(document.body).view = 'beranda'; }); await sleep(400);
    }
    // --- Laporan Akhir: cek inventaris pos ---
    await page.evaluate(() => { const d = Alpine.$data(document.body); d.akhir = { ...d.akhir, pos1: true, rak: new Blob(['x']), rakUrl: null, inv: [{ id: 1, nama: 'Keranjang paket', jumlah: 4 }, { id: 2, nama: 'Kipas', jumlah: 1 }, { id: 3, nama: 'Senter besar', jumlah: 1 }].map((b) => ({ ...b, kondisi: null, catatan: '' })) }; d.view = 'akhir'; }); await sleep(500);
    const kirimMati = () => page.evaluate(() => [...document.querySelectorAll('.sticky-bar button')].find((b) => /Kirim laporan akhir/.test(b.textContent))?.disabled);
    ok(await kirimMati() === true && await teksAda(page, 'Lengkapi cek inventaris pos'), 'laporan akhir: tombol kirim terkunci sebelum inventaris dicek');
    await page.evaluate(() => document.querySelector('section .seg[aria-label="Kondisi Kipas"]').scrollIntoView({ block: 'center' })); await sleep(300);
    await tapSel(page, 'section .seg[aria-label="Kondisi Kipas"] button.bad', 300); await page.type('input[aria-label="Catatan Kipas"]', 'Patah');
    ok(await page.evaluate(() => [...document.querySelectorAll('[data-uji=inv-qty]')].map((e) => e.textContent).join() + (document.querySelector('output[x-text="b.ada"]') ? '+stepper' : '')) === '4 buah,1 buah,1 buah', 'laporan akhir: jumlah barang dari Superadmin tampil, satpam tidak mengisi angka');
    await tap(page, 'Sisanya lengkap'); await sleep(300); await tombolRapi(page, 'laporan akhir', VIEWPORTS[nama]); await shot(page, `${nama}-11b-akhir-inventaris`); await audit(page, 'laporan akhir inventaris');
    ok(await kirimMati() === false && await page.evaluate(() => Alpine.$data(document.body).akhir.inv.map((b) => b.kondisi).join()) === 'LENGKAP,RUSAK,LENGKAP', 'laporan akhir: Rusak + catatan, sisanya Semua lengkap → tombol kirim aktif');
    await page.evaluate(() => { Alpine.$data(document.body).view = 'beranda'; }); await sleep(400);
    ok(await page.evaluate(() => [...document.querySelectorAll('.nav-b button')].filter((e) => e.getBoundingClientRect().width).map((e) => e.textContent.trim()).join(',')) === 'Beranda,Jadwal,Nilai,Saya', 'menu bawah tinggal 4: Beranda, Jadwal, Nilai, Saya');
    for (const [t, key] of [['Jadwal', 'jadwal'], ['Saya', 'saya']]) { await tap(page, t, { exact: true }); await sleep(500); await shot(page, `${nama}-12-${key}`); await audit(page, key); }
    // notifikasi lewat lonceng di beranda
    await tap(page, 'Beranda', { exact: true }); await sleep(400); await tapSel(page, '.sb-lonceng', 700);
    ok(await page.evaluate(() => Alpine.$data(document.body).view === 'notif'), 'lonceng di beranda membuka Notifikasi'); await shot(page, `${nama}-12-notif`); await audit(page, 'notif');
    ok(await page.evaluate(() => Alpine.$data(document.body).notif.length > 0) && await teksAda(page, 'Bersihkan'), 'notifikasi: daftar + tombol Bersihkan');
    await tap(page, 'Bersihkan', { exact: true, opsi: { tunggu: 800 } });
    ok(await tunggu(page, () => Alpine.$data(document.body).notif.length === 0 && /Belum ada notifikasi/.test(document.body.innerText)), 'notifikasi: Bersihkan mengosongkan daftar');
    // kendala lewat halaman Saya
    await tap(page, 'Saya', { exact: true }); await sleep(400); await tap(page, 'Laporkan kendala'); await sleep(500);
    ok(await page.evaluate(() => Alpine.$data(document.body).view === 'kendala') && await teksAda(page, 'Kirim kendala'), 'Saya → Laporkan kendala membuka form kendala'); await shot(page, `${nama}-12-kendala`); await audit(page, 'kendala');
    // --- rasa aplikasi native: tombol Kembali, animasi, tarik-untuk-segarkan ---
    await page.evaluate(() => history.back()); await sleep(500);
    ok(await page.evaluate(() => Alpine.$data(document.body).view === 'saya'), 'tombol Kembali dari Kendala → Saya', await page.evaluate(() => Alpine.$data(document.body).view));
    await page.evaluate(() => history.back()); await sleep(500);
    ok(await page.evaluate(() => Alpine.$data(document.body).view === 'beranda' && location.pathname === '/'), 'tombol Kembali dari Saya → Beranda');
    await tap(page, 'Jadwal'); await sleep(400); await page.evaluate(() => history.back()); await sleep(500);
    ok(await page.evaluate(() => Alpine.$data(document.body).view === 'beranda'), 'tombol Kembali dari Jadwal → Beranda');
    ok(await page.evaluate(() => !history.state?.ug), 'di Beranda tidak ada entri riwayat tambahan (Kembali = keluar seperti aplikasi)');
    ok(await page.evaluate(() => getComputedStyle(document.querySelector('.page')).animationName === 'ug-masuk'), 'perpindahan layar beranimasi');
    if (VIEWPORTS[nama].hasTouch) {
      await page.evaluate(() => window.scrollTo(0, 0)); await page.evaluate(() => { window.__seg = 0; const d = Alpine.$data(document.body); const asli = d.refresh.bind(d); d.refresh = async (x) => { window.__seg++; return asli(x); }; });
      const t = await page.touchscreen.touchStart(200, 240); for (let y = 260; y <= 460; y += 20) { await t.move(200, y); await sleep(16); } await t.end(); await sleep(900);
      ok(await page.evaluate(() => window.__seg >= 1), 'tarik layar ke bawah → beranda disegarkan');
    }
    // mode gelap
    await page.evaluate(() => { localStorage.setItem('ug_tema', 'dark'); UG.ui.tema.terapkan(); }); await page.keyboard.press('Escape'); await tap(page, 'Beranda'); await sleep(300); await shot(page, `${nama}-14-beranda-gelap`);
    await page.evaluate(() => { localStorage.setItem('ug_tema', 'auto'); UG.ui.tema.terapkan(); });

    // ================= ADMIN =================
    console.log('  — admin —');
    ctxA = await browser.createBrowserContext(); await ctxA.overridePermissions(BASE, ['geolocation', 'camera', 'notifications']);
    const A = await ctxA.newPage(); await A.setViewport(VIEWPORTS[nama]); await A.setExtraHTTPHeaders({ 'X-UG-Now': at('09:00') });
    A.on('pageerror', (e) => galat.push('admin pageerror: ' + e.message)); A.on('console', (m) => { if (m.type() === 'error' && !/favicon|debugbar|Push API in incognito|Failed to load resource.*(401|423|409|422)|ERR_INTERNET_DISCONNECTED/.test(m.text())) galat.push('admin console: ' + m.text().substring(0, 200)); });
    await A.goto(BASE + '/admin', { waitUntil: 'networkidle0' }); await sleep(600);
    ok(new URL(A.url()).pathname === '/', '/admin tanpa login → dikembalikan ke pintu utama (/)');
    await shot(A, `${nama}-20-login-umum`); await audit(A, 'login umum');
    await A.type('#u', 'superadmin'); await A.type('#p', 'Demo#Uji-2026'); await tap(A, 'Masuk', { exact: true, opsi: { tunggu: 700 } });
    ok(await tunggu(A, () => location.pathname === '/admin'), 'login superadmin di halaman yang sama → otomatis ke /admin');
    ok(await tungguTeks(A, 'Perlu tindakan') && await tungguTeks(A, 'Bertugas sekarang') && await tungguTeks(A, 'Kehadiran 7 hari'), 'beranda superadmin baru: Perlu tindakan, Bertugas sekarang, Kehadiran 7 hari');
    // foto profil di panel admin: akun sendiri (samping) & satpam yang bertugas
    const fpA = await A.evaluate(async () => { const c = document.createElement('canvas'); c.width = c.height = 240; const g = c.getContext('2d'); g.fillStyle = '#2e86de'; g.fillRect(0, 0, 240, 240); const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.9)); const fd = new FormData(); fd.append('foto', blob, 'a.jpg'); return (await fetch(UG.BASE + '/api/v1/superadmin/pengguna/' + UG.store.user.id + '/foto', { method: 'POST', headers: { Authorization: 'Bearer ' + UG.store.token }, body: fd })).status; });
    await A.reload({ waitUntil: 'networkidle0' }); await tungguTeks(A, 'Bertugas sekarang');
    const tampil = (sel) => A.evaluate((sel) => [...document.querySelectorAll(sel)].some((im) => im.complete && im.naturalWidth > 0 && im.getBoundingClientRect().width > 0), sel);
    ok(fpA === 200 && await tunggu(A, () => [...document.querySelectorAll('.a2-me .a2-av img, .a2-akun img')].some((im) => im.complete && im.naturalWidth === 240 && im.getBoundingClientRect().width > 0)), 'foto profil Superadmin tampil di panel admin (setelah dimuat ulang, tanpa login ulang)', String(fpA));
    ok(await tunggu(A, () => !![...document.querySelectorAll('.a2-duty .a2-av img')].find((im) => im.complete && im.naturalWidth > 0)) || !(await tampil('.a2-duty .a2-person')), 'foto satpam tampil di "Bertugas sekarang"');
    ok(await A.evaluate(() => { const d = Alpine.$data(document.body); return Array.isArray(d.d.inbox) && d.d.minggu.hari.length === 7 && d.d.hari_ini && d.d.nilai.satpam[0].aspek.length === 5; }), 'beranda: data kotak masuk, 7 hari, hari ini, aspek nilai dari API');
    ok(await A.evaluate(() => !/Tampilan:/.test(document.querySelector('.a2-side')?.innerText || '') && !!document.querySelector('.a2-top [aria-label^="Tampilan"]')), 'ikon tema di navbar, tidak ada item Tampilan di sidebar');
    await A.goto(BASE + '/', { waitUntil: 'networkidle0' }); await sleep(600);
    ok(new URL(A.url()).pathname === '/admin', 'membuka / saat login sebagai superadmin → diarahkan ke /admin');
    await sleep(900); await shot(A, `${nama}-21-admin-dashboard`, true); await audit(A, 'admin dashboard'); await tumpang(A, 'beranda');
    ok(await tungguTeks(A, 'Nilai satpam') && await A.evaluate(() => (Alpine.$data(document.body).d.nilai?.satpam || []).length >= 3), 'dashboard: kartu nilai semua satpam');
    await A.evaluate(() => Alpine.$data(document.body).buka('penilaian')); ok(await tunggu(A, () => Alpine.$data(document.body).nl.data?.rekap?.length >= 3), 'tab Penilaian Kinerja: rekap semua satpam');
    ok(await A.evaluate(() => /26 \S+ – 25 /.test(document.body.innerText) && /tindak lanjut/i.test(document.body.innerText) && [...document.querySelectorAll('.rekap-hp,.rekap-tbl')].filter((e) => getComputedStyle(e).display !== 'none').length === 1), 'rekap menampilkan periode 26–25 & tindak lanjut');
    await sleep(500); await shot(A, `${nama}-41-admin-penilaian`); await audit(A, 'admin penilaian');
    await A.evaluate(async () => { const d = Alpine.$data(document.body); await d.bukaNilai(d.nl.data.rekap[0].pengguna_id); return true; }); ok(await tungguTeks(A, 'Temuan ('), 'rincian nilai satu satpam terbuka'); await sleep(400);
    await shot(A, `${nama}-42-admin-nilai-detail`); await audit(A, 'rincian nilai');
    await A.evaluate(() => { Alpine.$data(document.body).nl.detail = null; Alpine.$data(document.body).bukaCatat(); }); await sleep(400);
    ok(await A.evaluate(() => document.querySelectorAll('#tf-k option').length >= 21 && document.querySelectorAll('#tf-b option').length === 8), 'form catat temuan: 20 jenis aktif + 7 sumber bukti');
    await shot(A, `${nama}-43-admin-catat-temuan`); await audit(A, 'form catat temuan'); await A.evaluate(() => { Alpine.$data(document.body).nl.form.buka = false; }); await sleep(200);
    // FR-46 rekap Excel penilaian
    ok(await teksAda(A, 'Ekspor Excel'), 'penilaian: tombol Ekspor Excel');
    const xp = await A.evaluate(async () => { const d = Alpine.$data(document.body); const r = await fetch(UG.BASE + '/api/v1/admin/ekspor/penilaian?periode=' + d.nl.periode, { headers: { Authorization: 'Bearer ' + UG.store.token } }); const b = await r.arrayBuffer(); return { ct: r.headers.get('Content-Type'), cd: r.headers.get('Content-Disposition'), pk: String.fromCharCode(...new Uint8Array(b.slice(0, 2))) }; });
    ok(/spreadsheet/.test(xp.ct) && /rekap-kinerja-\d{4}-\d{2}\.xlsx/.test(xp.cd) && xp.pk === 'PK', 'penilaian: rekap kinerja .xlsx terunduh', JSON.stringify(xp));
    // FR-42 sanksi & SP
    await A.evaluate(() => Alpine.$data(document.body).buka('sanksi')); ok(await tunggu(A, () => Alpine.$data(document.body).sk?.satpam?.length >= 3) && await tungguTeks(A, 'Rekomendasi sanksi'), 'tab Sanksi & SP: rekomendasi + daftar');
    await sleep(400); await shot(A, `${nama}-49-admin-sanksi`); await audit(A, 'admin sanksi'); await tumpang(A, 'sanksi');
    await A.evaluate(() => Alpine.$data(document.body).bukaSp()); await sleep(400);
    ok(await A.evaluate(() => document.querySelectorAll('#sp-t option').length === 5 && !!document.querySelector('#sp-f')), 'form SP: 5 tingkat + unggah surat');
    await A.evaluate(() => { const f = Alpine.$data(document.body).spf; f.tingkat = 'SP1'; f.tanggal = '2026-12-01'; }); await sleep(200);
    ok(await teksAda(A, 'Berlaku 6 bulan: sampai 31 Mei 2027'), 'form SP: masa berlaku 6 bulan dihitung otomatis');
    await shot(A, `${nama}-50-admin-form-sp`); await audit(A, 'form SP'); await A.evaluate(() => { Alpine.$data(document.body).spf.buka = false; }); await sleep(200);
    const lebar = VIEWPORTS[nama].width;
    const buka = (k) => A.evaluate((k) => Alpine.$data(document.body).buka(k), k);
    await tap(A, 'Tim', { exact: true }); ok(await tunggu(A, () => Alpine.$data(document.body).tab === 'jadwal' && Alpine.$data(document.body).jd.g), 'navigasi nyata: grup Tim → Jadwal (' + (lebar >= 1000 ? 'sidebar' : 'navigasi bawah') + ')');
    await tap(A, 'Pengguna', { exact: true }); ok(await tunggu(A, () => Alpine.$data(document.body).tab === 'pengguna'), 'sub-menu grup Tim: Pengguna');
    await tap(A, 'Kinerja'); ok(await tunggu(A, () => Alpine.$data(document.body).tab === 'penilaian') && await A.evaluate(() => document.querySelectorAll('.a2-subnav .a2-seg button').length === 3), 'grup Kinerja: sub-menu Penilaian · Sanksi & SP · Tinjauan');
    await shot(A, `${nama}-51-admin-kinerja`); await audit(A, 'grup kinerja'); await tumpang(A, 'penilaian');
    await sleep(500); await shot(A, `${nama}-22-admin-jadwal`); await audit(A, 'admin jadwal');
    await A.evaluate(() => Alpine.$data(document.body).pilihSel(Alpine.$data(document.body).jd.g.satpam[0], +new Date().toLocaleDateString('sv-SE', { timeZone: 'Asia/Jakarta' }).substring(8)));
    await sleep(400); await shot(A, `${nama}-23-admin-jadwal-edit`); await A.keyboard.press('Escape');
    await buka('tinjauan'); await sleep(700); await shot(A, `${nama}-24-admin-tinjauan`); await audit(A, 'admin tinjauan');
    // pop-up tinjauan: Lihat foto → foto + Terima/Jadikan temuan di tempat, lanjut otomatis
    const nAntre = await A.evaluate(() => Alpine.$data(document.body).antreTj.length);
    ok(nAntre >= 1, 'antrean tinjauan berisi item uji (' + nAntre + ')');
    await tap(A, 'Lihat foto', { exact: true, opsi: { tunggu: 900 } });
    ok(await tunggu(A, () => { const d = Alpine.$data(document.body); return d.tp && d.tab === 'tinjauan' && (d.tpX.sub !== 'patroli' || [...document.querySelectorAll('.tp-sheet .galeri img')].some((im) => im.complete && im.naturalWidth > 0)); }), 'Lihat foto membuka POP-UP (tetap di halaman Tinjauan), foto tampil');
    ok(await tunggu(A, () => [...document.querySelectorAll('.tp-sheet .avatar img')].some((im) => im.complete && im.naturalWidth > 0)), 'pop-up tinjauan: foto profil satpam tampil');
    await sleep(400); await shot(A, `${nama}-24b-admin-tinjau-popup`); await audit(A, 'pop-up tinjauan');
    const xUji = await A.evaluate(() => { const x = Alpine.$data(document.body).tpX; return { sub: x.sub, id: x.id }; });
    await A.type('.tp-aksi input', 'Dicek, sinyal pos lemah'); await sleep(200);
    await tap(A, 'Terima dengan catatan', { opsi: { tunggu: 900 } });
    const tbl = { patroli: 'patroli', absensi: 'absensi', cek: 'cek_kehadiran_target' }[xUji.sub];
    ok(await tunggu(A, () => !Alpine.$data(document.body).tp?.sibuk, null, 5000) && execSync(`${process.env.UG_MYSQLQ} "SELECT CONCAT((SELECT tinjauan_status FROM ${tbl} WHERE id=${xUji.id}),'|',(SELECT alasan FROM audit_log WHERE aksi='TINJAUAN_TERIMA' AND entitas_tipe='${tbl}' AND entitas_id=${xUji.id} ORDER BY id DESC LIMIT 1))"`, { shell: '/bin/zsh' }).toString().trim() === 'DITERIMA|Dicek, sinyal pos lemah', 'pop-up: Terima dengan catatan tersimpan di server');
    ok(await A.evaluate((n) => { const d = Alpine.$data(document.body); return n > 1 ? d.tp && d.tp.daftar.length === n - 1 : !d.tp; }, nAntre), nAntre > 1 ? 'pop-up lanjut otomatis ke antrean berikutnya' : 'antrean habis → pop-up tertutup otomatis');
    await A.evaluate(() => { Alpine.$data(document.body).tp = null; }); await sleep(200);
    await tapSel(A, '.toast .toast-aksi', 1200);
    ok(await tunggu(A, () => /Diurungkan/.test(document.body.innerText), null, 5000) && execSync(`${process.env.UG_MYSQLQ} "SELECT tinjauan_status FROM ${tbl} WHERE id=${xUji.id}"`, { shell: '/bin/zsh' }).toString().trim() === 'MENUNGGU', 'Urungkan mengembalikan item ke antrean');
    await buka('foto'); await tunggu(A, () => Alpine.$data(document.body).units.length > 0);
    await A.evaluate(async () => { const d = Alpine.$data(document.body); d.fu.unit = 'A1'; await d.cariFoto(); }); await sleep(900); await shot(A, `${nama}-25-admin-foto`); await audit(A, 'admin foto unit');
    ok(await A.evaluate(() => Alpine.$data(document.body).fu.hasil?.jumlah) === 1, 'pencarian foto unit A1 → 1 foto');
    await A.evaluate(async () => { const d = Alpine.$data(document.body); d.buka('riwayat'); d.rw.jenis = 'patroli'; await d.muatRiwayat(); await d.detailPatroli(d.rw.data[0].id); }); await sleep(1500); await shot(A, `${nama}-26-admin-patroli-detail`); await audit(A, 'detail patroli');
    await A.evaluate(() => { Alpine.$data(document.body).rw.pat = null; }); await sleep(200); await shot(A, `${nama}-27-admin-riwayat`); await audit(A, 'admin riwayat'); await tumpang(A, 'riwayat');
    // --- Riwayat: filter, cari nama, CRUD dengan jejak ---
    await A.evaluate(async () => { const d = Alpine.$data(document.body); d.rw.jenis = 'absensi'; d.rw.rentang = 'hari'; d.rw.cari = ''; await d.muatRiwayat(); }); await sleep(400);
    ok(await A.evaluate(() => Alpine.$data(document.body).rw.data.length >= 1 && /Hari ini/.test(document.body.innerText)), 'riwayat: filter Hari ini menampilkan absensi');
    // detail absensi: foto masuk benar-benar tampil
    await tap(A, 'Detail', { exact: true, opsi: { tunggu: 600 } });
    ok(await tunggu(A, () => { const i = document.querySelector('.ad-foto img'); return i && i.complete && i.naturalWidth > 100 && getComputedStyle(i).display !== 'none'; }), 'riwayat absensi: tombol Detail menampilkan foto absen masuk');
    ok(await teksAda(A, 'dari Pos 1') && await A.evaluate(() => !!document.querySelector('a[href*="google.com/maps"]')), 'detail absensi: jarak dari Pos 1 + tautan Google Maps');
    await shot(A, `${nama}-52-admin-detail-absensi`); await audit(A, 'detail absensi');
    await A.evaluate(() => { Alpine.$data(document.body).ad = null; }); await sleep(250);
    await tapDalam(A, '', 'Bulan ini').catch(async () => { await A.evaluate(() => { const b = [...document.querySelectorAll('.rw-rentang button')].find((x) => /Bulan/.test(x.textContent)); b.click(); }); });
    ok(await tunggu(A, () => Alpine.$data(document.body).rw.info?.label === 'Bulan ini'), 'riwayat: tombol "Bulan ini" mengganti rentang');
    await A.click('.rw-cari input'); await A.type('.rw-cari input', 'satu');
    ok(await tunggu(A, () => { const d = Alpine.$data(document.body).rw.data; return d.length >= 1 && d.every((x) => /Satu/.test(x.nama)); }), 'riwayat: cari nama satpam menyaring baris');
    await shot(A, `${nama}-44-admin-riwayat-filter`); await audit(A, 'riwayat filter');
    await A.evaluate(() => { const d = Alpine.$data(document.body); d.bukaUbahRiwayat(d.rw.data[0]); }); await sleep(400);
    ok(await A.evaluate(() => !!document.querySelector('#rf-waktu_server') && !!document.querySelector('#rf-al')), 'riwayat: form UBAH (jam absen + alasan wajib)');
    await shot(A, `${nama}-45-admin-riwayat-ubah`); await audit(A, 'riwayat ubah');
    await A.evaluate(() => { const d = Alpine.$data(document.body); d.rf.v.waktu_server = d.rf.v.waktu_server.substring(0, 14) + '00'; d.rf.v.alasan = 'Koreksi jam dari rekaman CCTV gerbang.'; }); await tap(A, 'Simpan koreksi', { opsi: { tunggu: 1200 } });
    ok(await tunggu(A, () => !Alpine.$data(document.body).rf.buka && Alpine.$data(document.body).rw.data.some((x) => x.dikoreksi_at)), 'riwayat: koreksi tersimpan & baris bertanda "dikoreksi"');
    await A.evaluate(() => { const d = Alpine.$data(document.body); return d.jejakRiwayat(d.rw.data.find((x) => x.dikoreksi_at)); }); await sleep(500);
    ok(await tungguTeks(A, 'Dikoreksi') && await A.evaluate(() => /→/.test(document.body.innerText)), 'riwayat: Jejak menampilkan nilai lama → baru'); await shot(A, `${nama}-46-admin-riwayat-jejak`);
    await A.evaluate(() => { Alpine.$data(document.body).rw.jejak = null; }); await sleep(200);
    await A.evaluate(async () => { const d = Alpine.$data(document.body); d.rw.cari = ''; d.rw.jenis = 'kendala'; await d.muatRiwayat(); return true; }); await sleep(300);
    await A.evaluate(() => Alpine.$data(document.body).bukaTambahRiwayat()); await sleep(800);
    ok(await A.evaluate(() => document.querySelectorAll('#rf-s option').length >= 4 && !!document.querySelector('#rf-k')), 'riwayat: form TAMBAH (pilih satpam, jenis, waktu, alasan)');
    await shot(A, `${nama}-47-admin-riwayat-tambah`); await audit(A, 'riwayat tambah'); await A.evaluate(() => { Alpine.$data(document.body).rf.buka = false; }); await sleep(200);
    // --- Ekspor Excel absensi (penggajian) ---
    await A.evaluate(async () => { const d = Alpine.$data(document.body); d.rw.jenis = 'absensi'; await d.muatRiwayat(); return true; }); await sleep(300);
    await tap(A, 'Ekspor Excel', { opsi: { tunggu: 600 } });
    ok(await A.evaluate(() => { const e = Alpine.$data(document.body).ek; return e.buka && /^\d{4}-\d{2}-26$/.test(e.dari) && /^\d{4}-\d{2}-25$/.test(e.sampai) && e.satpam.length >= 3; }), 'ekspor: lembar terbuka, rentang bawaan periode 26–25, daftar satpam');
    await shot(A, `${nama}-48-admin-ekspor`); await audit(A, 'ekspor excel');
    const ex = await A.evaluate(async () => { const e = Alpine.$data(document.body).ek; const r = await fetch(UG.BASE + '/api/v1/admin/ekspor/absensi?dari=' + e.dari + '&sampai=' + e.sampai, { headers: { Authorization: 'Bearer ' + UG.store.token } }); const b = await r.arrayBuffer(); return { ct: r.headers.get('Content-Type'), cd: r.headers.get('Content-Disposition'), pk: String.fromCharCode(...new Uint8Array(b.slice(0, 2))) }; });
    ok(/spreadsheet/.test(ex.ct) && /absensi-satpam-.*\.xlsx/.test(ex.cd) && ex.pk === 'PK', 'ekspor: berkas .xlsx terunduh', JSON.stringify(ex));
    await A.evaluate(() => { Alpine.$data(document.body).ek.buka = false; }); await sleep(200);
    // --- putar foto di dashboard: tersimpan permanen ---
    const idF = +execSync(`${process.env.UG_MYSQLQ} "SELECT MIN(berkas_id) FROM foto_patroli WHERE berkas_id IS NOT NULL"`, { shell: '/bin/zsh' }).toString().trim();
    const dim = () => A.evaluate(async () => { const im = new Image(); im.src = Alpine.$data(document.body).zoom.src; await im.decode(); return [im.naturalWidth, im.naturalHeight]; });
    await A.evaluate(async (id) => { const u = await UG.blobUrl(id); Alpine.$data(document.body).besar(u, 'Uji putar'); }, idF); await sleep(300); const d0 = await dim();
    await tapSel(A, '.zoom-putar'); await tunggu(A, () => !Alpine.$data(document.body).zoom?.sibuk); await sleep(200); const d1 = await dim();
    await shot(A, `${nama}-27b-admin-putar`); await audit(A, 'foto besar');
    const rotDb = +execSync(`${process.env.UG_MYSQLQ} "SELECT rotasi FROM berkas WHERE id=${idF}"`, { shell: '/bin/zsh' }).toString().trim();
    ok(d1[0] === d0[1] && d1[1] === d0[0] && rotDb === 90, 'dashboard: Putar foto berubah di layar & tersimpan di server', JSON.stringify([d0, d1, rotDb]));
    await A.evaluate(() => { Alpine.$data(document.body).zoom = null; });
    await buka('cek'); ok(await tunggu(A, () => Alpine.$data(document.body).ck.stat?.satpam?.some((r) => r.nama === 'Satpam Satu' && r.direspons === 1)), 'FR-55: statistik cek kehadiran per satpam'); await sleep(400); await shot(A, `${nama}-28-admin-cek`); await audit(A, 'admin cek'); await tumpang(A, 'cek kehadiran');
    // aksi langsung + Urungkan (tanpa dialog)
    ok(await tunggu(A, () => { const k = document.querySelector('[data-uji=kesiapan]'); return k && k.querySelectorAll('tbody tr').length >= 3 && k.textContent.includes('Bisa dicek'); }), 'kesiapan petugas: bisa dicek / notifikasi HP tampil');
    // semua petugas sibuk → tombol mati (server tetap memeriksa ulang)
    ok(await A.evaluate(async () => { const d = Alpine.$data(document.body), asli = d.ck.siap; d.ck.siap = asli.map((x) => ({ ...x, bisa_dicek: false, sibuk: x.bertugas ? { kode: 'PATROLI', alasan: 'sedang patroli', sampai_at: '2026-01-01 10:00:00' } : null })); await Alpine.nextTick(); const b = [...document.querySelectorAll('button')].find((x) => x.textContent.includes('petugas yang bisa dicek')); const mati = b.disabled; d.ck.siap = asli; await Alpine.nextTick(); return mati && !b.disabled; }), 'semua petugas patroli/dicek: tombol picu mati, hidup lagi setelah selesai');
    await tap(A, 'Picu cek kehadiran untuk petugas yang bisa dicek', { opsi: { tunggu: 900 } });
    ok(await tunggu(A, () => !!document.querySelector('.toast .toast-aksi') && !Alpine.store('dlg').buka), 'picu cek: langsung jalan, toast menawarkan Urungkan (tanpa dialog konfirmasi)');
    await tapSel(A, '.toast .toast-aksi', 900);
    ok(await tungguTeks(A, 'Diurungkan'), 'Urungkan di toast membatalkan cek kehadiran');
    if (lebar < 1000) { await tap(A, 'Akun & menu', { exact: true }); await sleep(400); await shot(A, `${nama}-29-admin-menu`); await A.keyboard.press('Escape'); }
    // superadmin
    await A.evaluate(() => Alpine.$data(document.body).keluar()); ok(await tunggu(A, () => location.pathname === '/'), 'keluar → kembali ke pintu utama'); await sleep(500);
    await A.type('#u', 'superadmin'); await A.type('#p', 'Demo#Uji-2026'); await tap(A, 'Masuk', { exact: true, opsi: { tunggu: 700 } });
    ok(await tunggu(A, () => location.pathname === '/admin') && await tungguTeks(A, 'Perlu tindakan'), 'superadmin login di pintu yang sama → /admin');
    await buka('pengguna'); await sleep(700); await shot(A, `${nama}-30-admin-pengguna`); await audit(A, 'admin pengguna');
    // --- CRUD pengguna lewat UI ---
    const barisPengguna = () => A.evaluate(() => Alpine.$data(document.body).pengguna.map((u) => u.username));
    await A.type('input[aria-label="Cari pengguna"]', 'satpam1'); await sleep(900);
    ok((await barisPengguna()).join() === 'satpam1', 'pengguna: pencarian menyaring daftar');
    await A.click('input[aria-label="Cari pengguna"]', { clickCount: 3 }); await A.keyboard.press('Backspace'); await sleep(900);
    ok((await barisPengguna()).length >= 6, 'pengguna: hapus kata kunci → daftar penuh kembali');
    ok(await A.evaluate(() => [...document.querySelectorAll('#pf-r option')].map((o) => o.value).join() === 'SATPAM,SUPERADMIN'), 'pilihan peran hanya Satpam & Superadmin');
    await tap(A, 'Tambah pengguna'); await sleep(300);
    await A.type('#pf-n', 'Rudi Hartono'); await A.type('#pf-u', 'rudi.h'); await A.type('#pf-h', '081200001111'); await A.type('#pf-p', 'rudi12345'); await sleep(200);
    await shot(A, `${nama}-31-admin-pengguna-form`); await audit(A, 'form pengguna');
    await tap(A, 'Simpan', { exact: true, opsi: { cek: true, tunggu: 900 } });
    ok(await tunggu(A, () => Alpine.$data(document.body).pengguna.some((u) => u.username === 'rudi.h')), 'pengguna: TAMBAH lewat form → muncul di daftar');
    await tap(A, 'Kelola', { tunggu: 400 }).catch(() => {}); // buka detail baris pertama (Superadmin) lalu tutup
    await A.evaluate(() => { const d = Alpine.$data(document.body); d.pd = null; }); await sleep(200);
    const idRudi = await A.evaluate(() => Alpine.$data(document.body).pengguna.find((u) => u.username === 'rudi.h').id);
    await A.evaluate((id) => Alpine.$data(document.body).bukaDetail(id), idRudi); await sleep(700);
    ok(await tungguTeks(A, 'Rudi Hartono') && await tungguTeks(A, 'Hapus akun'), 'pengguna: DETAIL menampilkan profil + aksi');
    await shot(A, `${nama}-35-admin-pengguna-detail`); await audit(A, 'detail pengguna');
    await tap(A, 'Ubah data'); await sleep(300); await A.click('#pf-n', { clickCount: 3 }); await A.type('#pf-n', 'Rudi H. Santoso'); await tap(A, 'Simpan', { exact: true, opsi: { tunggu: 900 } });
    ok(await tunggu(A, () => Alpine.$data(document.body).pengguna.some((u) => u.nama === 'Rudi H. Santoso')), 'pengguna: UBAH nama tersimpan');
    await tap(A, 'Hapus akun'); await sleep(300); await shot(A, `${nama}-36-admin-pengguna-hapus`);
    await tapSel(A, '#dlg .btn-bad', 900);
    ok(await tunggu(A, () => !Alpine.$data(document.body).pengguna.some((u) => u.username === 'rudi.h')), 'pengguna: HAPUS lewat dialog konfirmasi → hilang dari daftar');
    await sleep(300);
    // --- rute & unit, katalog poin, cek acak (PRD §15.1) ---
    await buka('rute'); await tunggu(A, () => Alpine.$data(document.body).rute?.length === 2); await sleep(500);
    ok(await A.evaluate(() => { const r = Alpine.$data(document.body).rute; return r[0].ringkas.aktif === 13 && r[1].ringkas.aktif === 13; }), 'rute: 2 pos × 13 titik aktif tampil');
    await shot(A, `${nama}-37-admin-rute`); await audit(A, 'admin rute');
    await tap(A, 'Tambah titik'); await sleep(300); await A.type('#rt-k', 'z5'); await sleep(150); await shot(A, `${nama}-38-admin-rute-form`); await audit(A, 'form titik');
    await tap(A, 'Simpan', { exact: true, opsi: { cek: true, tunggu: 900 } });
    ok(await tunggu(A, () => Alpine.$data(document.body).rute[0].titik.length === 14), 'rute: TAMBAH unit Z5 lewat form → 14 titik');
    await A.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await sleep(300);
    await tapDalam(A, 'Tampak depan Z5', 'Naikkan');
    ok(await tunggu(A, () => Alpine.$data(document.body).rute[0].titik.findIndex((t) => t.unit_kode === 'Z5') === 12), 'rute: GESER naik mengubah urutan rute');
    await tapDalam(A, 'Tampak depan Z5', 'Nonaktifkan');
    ok(await tunggu(A, () => Alpine.$data(document.body).rute[0].ringkas.aktif === 13), 'rute: NONAKTIFKAN titik → aktif kembali 13');
    await tapDalam(A, 'Tampak depan Z5', 'Hapus'); await sleep(300); await tapSel(A, '#dlg .btn-bad', 900);
    ok(await tunggu(A, () => Alpine.$data(document.body).rute[0].titik.length === 13), 'rute: HAPUS titik baru lewat dialog → kembali 13');
    await buka('inventaris'); ok(await tunggu(A, () => Alpine.$data(document.body).inv?.length === 2), 'inventaris: 2 pos tampil'); await sleep(400);
    ok(await A.evaluate(() => { const v = Alpine.$data(document.body).inv; return v[0].barang.length === 10 && v[1].barang.length === 9; }), 'inventaris: Pos 1 = 10 barang, Pos 2 = 9 barang');
    await shot(A, `${nama}-38b-admin-inventaris`); await audit(A, 'admin inventaris');
    await tap(A, 'Tambah barang'); await sleep(300); await A.type('#iv-n', 'Radio HT'); await sleep(150); await audit(A, 'form inventaris');
    await tap(A, 'Simpan', { exact: true, opsi: { cek: true, tunggu: 900 } });
    ok(await tunggu(A, () => Alpine.$data(document.body).inv[0].barang.length === 11), 'inventaris: TAMBAH barang lewat form');
    await tapDalam(A, 'Radio HT', 'Hapus'); await sleep(300); await tapSel(A, '#dlg .btn-bad', 900);
    ok(await tunggu(A, () => Alpine.$data(document.body).inv[0].barang.length === 10), 'inventaris: HAPUS barang lewat dialog');
    await buka('katalog'); await tunggu(A, () => Alpine.$data(document.body).kat?.length === 20); await sleep(400); await shot(A, `${nama}-39-admin-katalog`); await audit(A, 'admin katalog');
    await tapDalam(A, 'T-07', 'Ubah'); await sleep(300); await A.click('#kf-p', { clickCount: 3 }); await A.type('#kf-p', '3'); await shot(A, `${nama}-40-admin-katalog-form`); await audit(A, 'form katalog');
    await tap(A, 'Simpan', { exact: true, opsi: { tunggu: 900 } });
    ok(await tunggu(A, () => { const k = Alpine.$data(document.body).kat.find((x) => x.kode === 'T-07'); return Number(k.poin) === 3 && Number(k.usulan) === 0; }), 'katalog: UBAH poin T-07 tersimpan (katalog sudah dikonfirmasi PO)');
    await buka('pengaturan'); await tunggu(A, () => Alpine.$data(document.body).ca?.length === 3); await sleep(500);
    ok(await A.evaluate(() => !!document.querySelector('input[type=date][aria-label="penilaian.masa_adaptasi_sampai"]')), 'pengaturan: kolom TANGGAL untuk masa adaptasi');
    await A.evaluate(() => { Alpine.$data(document.body).ca.find((a) => a.kode_shift === 'P').maks_per_shift = 3; });
    await tapDalam(A, 'Pagi (P)', 'Simpan', 900);
    const pm = await A.evaluate(async () => (await UG.api('GET', 'superadmin/cek-aturan')).find((a) => a.kode_shift === 'P').maks_per_shift); const tst = await A.evaluate(() => Alpine.store('toast').pesan + ' | ' + JSON.stringify(Alpine.$data(document.body).msg));
    ok(pm == 3, 'pengaturan: UBAH maks cek acak per shift Pagi → 3 tersimpan', 'maks=' + pm + ' toast=' + tst);
    await buka('pengaturan'); await sleep(800); await shot(A, `${nama}-32-admin-pengaturan`, true); await audit(A, 'admin pengaturan'); await tumpang(A, 'pengaturan');
    await A.evaluate(() => { localStorage.setItem('ug_tema', 'dark'); UG.ui.tema.terapkan(); Alpine.$data(document.body).buka('dashboard'); }); await sleep(900); await shot(A, `${nama}-33-admin-dashboard-gelap`);
    await A.evaluate(() => { localStorage.setItem('ug_tema', 'light'); UG.ui.tema.terapkan(); }); await sleep(600); await shot(A, `${nama}-34-admin-dashboard-terang`, true); await tumpang(A, 'beranda terang');
    ok(await A.evaluate(() => getComputedStyle(document.body).backgroundColor === 'rgb(235, 235, 238)' && getComputedStyle(document.querySelector('.a2-card')).backgroundColor === 'rgb(255, 255, 255)'), 'mode terang: warna panel monokrom terang');
    await A.evaluate(() => { localStorage.setItem('ug_tema', 'auto'); UG.ui.tema.terapkan(); });
    // --- arsip patroli: buat → unduh → cocokkan ZIP → hapus foto dari server ---
    const sqlA = (q) => execSync(`${process.env.UG_MYSQLQ} "${q}"`, { shell: '/bin/zsh' }).toString().trim();
    sqlA("UPDATE patroli SET mulai_at=mulai_at - INTERVAL 14 DAY, status=IF(status='BERJALAN','SELESAI',status), kondisi='AMAN', tinjauan_status='TIDAK_PERLU' WHERE dibatalkan_at IS NULL");
    const tglA = sqlA("SELECT DATE(MIN(p.mulai_at)) FROM patroli p JOIN foto_patroli f ON f.patroli_id=p.id WHERE f.berkas_id IS NOT NULL AND p.dibatalkan_at IS NULL");
    await buka('arsip'); ok(await tunggu(A, () => Alpine.$data(document.body).ar.data?.minggu.length === 4), 'arsip: 4 minggu per periode tampil');
    const adaA = await A.evaluate(async (t) => { const d = Alpine.$data(document.body); for (const p of d.ar.data.periode_opsi) { d.ar.periode = p.periode; await d.ambilArsip(); if (d.ar.data.minggu.some((m) => m.dari <= t && t <= m.sampai)) return true; } return false; }, tglA);
    const mingguA = () => A.evaluate((t) => { const m = Alpine.$data(document.body).ar.data.minggu.find((x) => x.dari <= t && t <= x.sampai); return m && JSON.parse(JSON.stringify(m)); }, tglA);
    const ketukA = (teks) => A.evaluate(([t, teks]) => { const d = Alpine.$data(document.body); const i = d.ar.data.minggu.findIndex((x) => x.dari <= t && t <= x.sampai); const b = [...document.querySelectorAll('.ar-minggu')[i].querySelectorAll('button')].find((x) => x.offsetParent && x.textContent.includes(teks)); b?.click(); return !!b; }, [tglA, teks]);
    await sleep(400); await shot(A, `${nama}-49-admin-arsip`, true); await audit(A, 'admin arsip'); await tumpang(A, 'arsip');
    ok(adaA && await ketukA('Buat arsip') && await tunggu(A, (t) => Alpine.$data(document.body).ar.data.minggu.find((x) => x.dari <= t && t <= x.sampai).arsip?.status === 'ANTRE', tglA), 'arsip: tombol Buat arsip mengantrekan pembuatan');
    execSync(process.env.UG_ARSIP, { shell: '/bin/zsh' });
    ok(await tunggu(A, (t) => Alpine.$data(document.body).ar.data.minggu.find((x) => x.dari <= t && t <= x.sampai).arsip?.status === 'SIAP', tglA, 12000), 'arsip: status berubah sendiri menjadi siap');
    const mA = await mingguA(); await sleep(300); await shot(A, `${nama}-50-admin-arsip-siap`, true); await audit(A, 'arsip siap');
    const nA = await A.evaluate(async (m) => { const r = await UG.api('POST', 'admin/arsip/' + m.arsip.id + '/tautan', { json: {} }); const f = await fetch(UG.BASE + r.path); return [f.status, (await f.arrayBuffer()).byteLength, m.arsip.ukuran_byte]; }, mA);
    ok(nA[0] === 200 && nA[1] === nA[2], 'arsip: ZIP terunduh utuh lewat tautan sementara', JSON.stringify(nA));
    ok(await ketukA('Hapus foto dari server') && await tunggu(A, () => !!document.querySelector('#ar-f')), 'arsip: lembar hapus foto terbuka'); await sleep(300);
    const matiA = () => A.evaluate(() => document.querySelector('#ar-f').closest('form').querySelector('.btn-block').disabled);
    const zipA = `${process.env.UG_ARSIP_DIR}/${mA.arsip.nama_file}`, inA = await A.$('#ar-f');
    await inA.uploadFile(process.env.UG_JPG); await tunggu(A, () => Alpine.$data(document.body).ar.hapus.cek === 'beda');
    await A.evaluate(() => { const h = Alpine.$data(document.body).ar.hapus; h.dua = true; h.ketik = 'hapus'; }); await sleep(150);
    ok(await matiA() && /bukan arsip/.test(await A.evaluate(() => Alpine.$data(document.body).ar.hapus.err)), 'arsip: file yang salah ditolak, tombol hapus tetap mati');
    await inA.uploadFile(zipA); ok(await tunggu(A, () => Alpine.$data(document.body).ar.hapus.cek === 'cocok'), 'arsip: ZIP yang benar dikenali'); await sleep(200);
    await shot(A, `${nama}-51-admin-arsip-hapus`); await audit(A, 'hapus foto arsip');
    ok(!(await matiA()), 'arsip: tombol hapus aktif setelah ketiga syarat terpenuhi');
    await A.evaluate(() => { document.querySelector('#ar-f').closest('form').querySelector('.btn-block').click(); });
    ok(await tunggu(A, (t) => { const d = Alpine.$data(document.body); return !d.ar.hapus && !!d.ar.data.minggu.find((x) => x.dari <= t && t <= x.sampai).arsip?.foto_dihapus_at; }, tglA) && +sqlA('SELECT COUNT(*) FROM berkas WHERE dihapus_at IS NOT NULL') === mA.arsip.bisa_dihapus, 'arsip: foto dihapus sesuai jumlah yang ditampilkan');
    const idP = +sqlA('SELECT f.patroli_id FROM foto_patroli f JOIN berkas b ON b.id=f.berkas_id WHERE b.dihapus_at IS NOT NULL LIMIT 1');
    await A.evaluate((id) => { Alpine.$data(document.body).detailPatroli(id); }, idP);
    ok(await tunggu(A, () => [...document.querySelectorAll('.g-arsip')].some((e) => e.offsetParent)), 'rincian patroli: foto terhapus bertanda "Sudah diarsipkan"'); await sleep(300);
    await shot(A, `${nama}-52-admin-patroli-diarsipkan`); await A.evaluate(() => { Alpine.$data(document.body).rw.pat = null; });
    ok(galat.length === 0, 'tanpa galat JavaScript di console', galat.slice(0, 3).join(' | '));
  } catch (e) { ok(false, 'alur satpam tuntas', e.message); await shot(page, `${nama}-ERR`).catch(() => {}); }
  await ctx.close(); await ctxA?.close?.();
}
await browser.close();
console.log(`\nHASIL CHROME: ${pass} lulus, ${fail} gagal`); if (fail) console.log('Gagal:\n - ' + gagal.join('\n - '));
process.exit(fail ? 1 : 0);
