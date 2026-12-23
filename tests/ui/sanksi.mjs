// Rincian pelanggaran di balik sanksi: Beranda GM, kartu rekomendasi, form SP, riwayat, dan HP satpam, di semua ukuran layar.
// Jalankan: UG_SKRIP=sanksi.mjs tests/ui/chrome.sh
import puppeteer from 'puppeteer-core';
import { execSync } from 'node:child_process';
import fs from 'node:fs';
const BASE = process.env.UG_BASE, CHROME = process.env.UG_CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const OUT = process.env.UG_ROOT + '/writable/shots'; fs.mkdirSync(OUT, { recursive: true });
const D0 = new Date(Date.now() + 7 * 3600e3).toISOString().substring(0, 10), NOW = D0 + ' 11:00:00';
const LAYAR = { '320': [320, 640], hp: [412, 915], landscape: [740, 360], tablet: [820, 1180], laptop: [1366, 768], lebar: [1920, 1080] };
let lulus = 0, gagal = 0; const ok = (c, l, d = '') => { c ? lulus++ : gagal++; console.log((c ? '  ✓ ' : '  ✗ ') + l + (c ? '' : ' ' + d)); };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
async function api(m, p, { token, device, json, form } = {}) {
  const h = { Accept: 'application/json', 'X-UG-Now': NOW }; if (token) h.Authorization = 'Bearer ' + token; if (device) h['X-Device-Token'] = device;
  let body; if (json) { h['Content-Type'] = 'application/json'; body = JSON.stringify(json); } else if (form) { body = new FormData(); for (const [k, v] of Object.entries(form)) body.append(k, v); }
  const r = await fetch(`${BASE}/api/v1/${p}`, { method: m, headers: h, body }); const j = await r.json(); if (!r.ok) throw new Error(p + ': ' + j.pesan); return j.data;
}
execSync(process.env.UG_RESET, { stdio: 'pipe', shell: '/bin/zsh' });
const sa = await api('POST', 'auth/login', { json: { username: 'superadmin', password: 'Demo#Uji-2026' } });
const uid = +(await api('GET', 'superadmin/pengguna', { token: sa.token })).find((u) => u.username === 'satpam1').id;
await api('PUT', 'admin/jadwal', { token: sa.token, json: { pengguna_id: uid, tanggal: D0, kode: 'P' } });
const foto = () => new Blob([fs.readFileSync(process.env.UG_JPG)], { type: 'image/jpeg' });
for (const [kode, jam, narasi, lamp] of [['T-17', '08:22', 'Tidak memakai sepatu dinas saat apel pagi.', 1], ['T-14', '09:10', 'Buku tamu tidak diisi lengkap.'], ['T-17', '10:05', 'Aduan penghuni unit A3 yang sudah dikonfirmasi manajemen.']])
  await api('POST', 'admin/temuan', { token: sa.token, form: { pengguna_id: uid, kode, waktu: `${D0} ${jam}`, sumber_bukti: 'CCTV', narasi, ...(lamp ? { 'lampiran[]': foto() } : {}) } });
const st = await api('POST', 'auth/login', { json: { username: 'satpam1', password: 'uji-satpam-26' } });
const tm = (await api('GET', 'satpam/nilai', { token: st.token, device: st.device_token })).temuan;
await api('POST', `satpam/temuan/${tm[0].id}/klarifikasi`, { token: st.token, device: st.device_token, json: { narasi: 'Saya sudah minta maaf kepada penghuni.' } }).catch((e) => ok(false, 'klarifikasi uji', e.message));

const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, timeout: 60000, args: ['--no-first-run'] });
const galat = [];
async function masuk(u, p, device) {
  const c = await browser.createBrowserContext(), h = await c.newPage(); await h.setExtraHTTPHeaders({ 'X-UG-Now': NOW }); h.on('pageerror', (e) => galat.push(e.message)); h.on('console', (m) => /Alpine/.test(m.text()) && galat.push(m.text()));
  await h.goto(BASE + '/', { waitUntil: 'load' }); if (device) await h.evaluate((d) => { UG.store.device = d; }, device); await h.waitForSelector('#u', { visible: true }); await h.type('#u', u); await h.type('#p', p); await h.keyboard.press('Enter'); await sleep(2500); return h;
}
const tunggu = async (h, f, a, ms = 12000) => { const t = Date.now(); while (Date.now() - t < ms) { if (await h.evaluate(f, a).catch(() => false)) return true; await sleep(150); } return false; };
/** Potret + tanpa gulir samping + tidak ada isi rincian/tombol yang keluar layar. */
async function semua(h, label, siap) {
  for (const [n, [width, height]] of Object.entries(LAYAR)) {
    await h.setViewport({ width, height }); // tanpa isMobile: menggantinya memuat ulang halaman
    await sleep(250); if (siap) { await h.evaluate(siap, uid); await sleep(250); }
    const r = await h.evaluate((W) => ({ x: Math.max(document.documentElement.scrollWidth, document.body.scrollWidth) - W, n: [...document.querySelectorAll('.langgar')].filter((e) => e.offsetParent).length,
      luar: [...document.querySelectorAll('.rincian *, .rincian ~ button, .sheet button')].filter((e) => { const b = e.getBoundingClientRect(); return b.width && (b.right > W + 1 || b.left < -1); }).map((e) => e.className || e.tagName).slice(0, 3) }), width);
    ok(r.x <= 1 && !r.luar.length && r.n >= 3, `${label} @${width}: rapi, ${r.n} pelanggaran tampil`, JSON.stringify(r));
    await h.screenshot({ path: `${OUT}/sanksi-${label.replace(/\W+/g, '-')}-${n}.png` });
  }
}
try {
  const A = await masuk('superadmin', 'Demo#Uji-2026'); await tunggu(A, () => location.pathname === '/admin' && window.Alpine && Alpine.$data(document.body).d);
  ok(await tunggu(A, () => /3x|2x/.test(document.body.innerText) && /−9 poin · terakhir/.test(document.body.innerText)), 'Beranda: ringkasan, total poin, tanggal terakhir');
  await A.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.textContent === 'Lihat detail').click()); await sleep(300);
  await semua(A, 'beranda detail'); await A.evaluate(() => { const d = Alpine.$data(document.body); d.spd = null; d.buka('sanksi'); });
  await tunggu(A, (u) => Alpine.$data(document.body).sk?.rekomendasi?.some((r) => r.pengguna_id === u), uid); await sleep(400);
  const t = await A.evaluate(() => document.body.innerText);
  for (const [l, re] of Object.entries({ tanggal: /\w+, \d+ \w+ \d{4}, 08\.22 WIB/, poin: /−3 poin/, nilai: /100 − 9 = 91/, shift: /Pagi, 08\.00–20\.00/, uraian: /sepatu dinas/, bukti: /Rekaman CCTV · T-17/, klarifikasi: /Menunggu keputusan: “Saya sudah minta maaf/, alasan: /3 pelanggaran ringan dalam satu periode dihitung sedang → SP 1/, peringatan: /1 klarifikasi belum diputuskan/ })) ok(re.test(t), 'kartu: ' + l);
  await semua(A, 'kartu', () => document.querySelector('.rincian')?.scrollIntoView());
  await A.evaluate((u) => { const d = Alpine.$data(document.body); d.bukaSp(d.sk.rekomendasi.find((r) => r.pengguna_id === u)); }, uid); await sleep(400);
  ok(await A.evaluate(() => { const f = Alpine.$data(document.body).spf; return /1\. .*WIB \(−3 poin\): Tidak memakai/.test(f.alasan) && f.tingkat === 'SP1' && document.querySelector('#sp-s').value === f.pengguna_id; }), 'form: teks pelanggaran, tingkat, dan satpam terisi', await A.evaluate(() => Alpine.$data(document.body).spf.alasan));
  await semua(A, 'form');
  ok(await A.evaluate(() => { const d = Alpine.$data(document.body), f = d.spf, u = f.pengguna_id; f.pengguna_id = '0'; d.gantiSatpamSp(); const b = !f.rek && !f.alasan && !f.temuan_id; d.bukaSp(d.sk.rekomendasi.find((r) => String(r.pengguna_id) === u)); return b; }), 'form: ganti satpam mengosongkan rincian orang lain'); await sleep(300);
  await A.evaluate(() => { Alpine.$data(document.body).spf.nomor = '009/SP/UJI'; Alpine.$data(document.body).simpanSp(); });
  ok(await tunggu(A, () => !Alpine.$data(document.body).spf.buka && Alpine.$data(document.body).sk.daftar.length === 1 && !Alpine.$data(document.body).sk.rekomendasi.length), 'SP tersimpan, rekomendasi hilang', await A.evaluate(() => Alpine.$data(document.body).spf.err)); await sleep(300);
  await A.evaluate(() => [...document.querySelectorAll('button')].find((b) => b.textContent === 'Detail').click()); await sleep(300); await semua(A, 'riwayat detail');
  // pengurangan melebihi bobot aspek: total poin ≠ pengurangan nilai, harus dijelaskan
  const uid2 = +(await api('GET', 'superadmin/pengguna', { token: sa.token })).find((u) => u.username === 'satpam2').id;
  for (const kode of ['T-11', 'T-10']) await api('POST', 'admin/temuan', { token: sa.token, form: { pengguna_id: uid2, kode, waktu: `${D0} 09:30` } });
  await A.evaluate(() => { const d = Alpine.$data(document.body); d.spd = null; d.muatSanksi(); });
  ok(await tunggu(A, () => /100 − 20 = 80/.test(document.body.innerText) && /−30 poin, tetapi nilai aspek ini hanya bisa berkurang maksimal 20/.test(document.body.innerText)), 'kartu: batas pengurangan per aspek dijelaskan');
  const P = await masuk('satpam1', 'uji-satpam-26', st.device_token); await tunggu(P, () => Alpine.$data(document.body).b);
  await sleep(1500); await P.evaluate(() => { const d = Alpine.$data(document.body); d.view = 'nilai'; d.muatNilai(); }); // tidak menunggu janji di halaman: login pertama bisa memuat ulang halaman
  ok(await tunggu(P, () => Alpine.$data(document.body).nl?.sp?.length === 1), 'HP satpam: SP termuat', await P.evaluate(() => location.pathname + ' ' + document.body.innerText.slice(0, 200))); await sleep(400);
  ok(await P.evaluate(() => [...document.querySelectorAll('summary')].some((e) => /Lihat rincian pelanggaran/.test(e.textContent) && e.offsetParent)), 'HP satpam: tombol rincian SP');
  await semua(P, 'satpam', () => { document.querySelectorAll('details').forEach((e) => { e.open = true; }); document.querySelector('.langgar')?.scrollIntoView(); });
  ok(!galat.length, 'tanpa galat JavaScript', galat.slice(0, 3).join(' | '));
} catch (e) { ok(false, 'alur tuntas', e.stack); } finally { await browser.close(); }
console.log(`HASIL SANKSI: ${lulus} lulus, ${gagal} gagal`); process.exit(gagal ? 1 : 0);
