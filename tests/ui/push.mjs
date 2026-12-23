// Uji push SUNGGUHAN (server → layanan push Google → service worker → bukti kembali ke server). Butuh internet & VAPID di .env.
// Jalankan: UG_SKRIP=push.mjs tests/ui/chrome.sh   (profil Chrome sementara, bukan incognito: incognito tidak mendukung push)
import puppeteer from 'puppeteer-core';
import { execSync } from 'node:child_process';
const BASE = process.env.UG_BASE, CHROME = process.env.UG_CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
let gagal = 0; const ok = (c, l, d = '') => { if (!c) gagal++; console.log((c ? '  ✓ ' : '  ✗ ') + l + (c ? '' : ' ' + d)); };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
execSync(process.env.UG_RESET, { stdio: 'pipe', shell: '/bin/zsh' });
const browser = await puppeteer.launch({ executablePath: CHROME, headless: true, timeout: 60000, args: ['--no-first-run'], ignoreDefaultArgs: ['--disable-background-networking'] });
try {
  await browser.defaultBrowserContext().overridePermissions(BASE, ['notifications']);
  const p = await browser.newPage(); await p.goto(BASE + '/', { waitUntil: 'load' });
  await p.waitForSelector('#u', { visible: true }); await p.type('#u', 'satpam1'); await p.type('#p', 'uji-satpam-26'); await p.keyboard.press('Enter');
  const data = (f) => p.evaluate(f);
  const tunggu = async (f, ms = 25000) => { const t = Date.now(); while (Date.now() - t < ms) { if (await data(f)) return true; await sleep(300); } return false; };
  ok(await tunggu(() => Alpine.$data(document.body).b?.notif_hp?.aktif === true), 'izin ada: langganan push didaftarkan otomatis saat aplikasi dibuka', JSON.stringify(await data(() => Alpine.$data(document.body).b?.notif_hp)));
  await data(() => { Alpine.$data(document.body).tesNotif(); });
  ok(await tunggu(() => ['ok', 'gagal'].includes(Alpine.$data(document.body).tes)) && (await data(() => Alpine.$data(document.body).tes)) === 'ok', 'tes notifikasi: push asli tampil dan buktinya kembali ke server', await data(() => Alpine.$data(document.body).tes));
  const judul = await data(async () => (await (await navigator.serviceWorker.ready).getNotifications()).map((n) => n.title));
  ok(judul.includes('Tes notifikasi berhasil'), 'notifikasi benar-benar ada di perangkat', JSON.stringify(judul));
} finally { await browser.close(); }
process.exit(gagal ? 1 : 0);
