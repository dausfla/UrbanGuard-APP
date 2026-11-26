// Mengukur posisi tombol navigasi bawah sebelum, saat ditekan, dan sesudah diklik (deteksi tombol "bergeser").
// Jalankan: UG_SKRIP=ukur-nav.mjs zsh tests/ui/chrome.sh
import puppeteer from 'puppeteer-core';
import { execSync } from 'node:child_process';

if (process.env.UG_RESET) execSync(process.env.UG_RESET, { stdio: 'pipe', shell: '/bin/zsh' }); // DB uji baru
const BASE = process.env.UG_BASE || 'http://localhost:8089';
const b = await puppeteer.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
const VP = { hp: { width: 390, height: 844, deviceScaleFactor: 2, isMobile: true, hasTouch: true }, laptop: { width: 1366, height: 768 } };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const posisi = (p) => p.evaluate(() => [...document.querySelectorAll('.nav-b button')].filter((e) => e.getBoundingClientRect().width).map((e) => {
  const r = e.getBoundingClientRect(), s = e.querySelector('svg').getBoundingClientRect(), nav = e.closest('.nav-b').getBoundingClientRect();
  return `${e.textContent.trim().replace(/\d+$/, '')}: tombol ${Math.round(r.left)},${Math.round(r.top)} ${Math.round(r.width)}x${Math.round(r.height)} | ikon ${Math.round(s.left)},${Math.round(s.top)} | nav ${Math.round(nav.left)},${Math.round(nav.top)},${Math.round(nav.width)}`;
}));
let bergeser = 0;
for (const [nama, vp] of Object.entries(VP)) {
  for (const [u, pw] of [[nama === 'hp' ? 'satpam1' : 'satpam2', 'uji-satpam-26'], ['superadmin', 'Demo#Uji-2026']]) {
    const ctx = await b.createBrowserContext(); const p = await ctx.newPage(); await p.setViewport(vp);
    await p.goto(BASE + '/', { waitUntil: 'networkidle0' }); await p.type('#u', u); await p.type('#p', pw); await p.keyboard.press('Enter'); await p.waitForFunction(() => [...document.querySelectorAll('.nav-b button')].some((e) => e.getBoundingClientRect().width), { timeout: 8000 }).catch(() => {}); await sleep(800);
    const n = (await posisi(p)).length;
    if (!n) { console.log(`${nama} ${u}: (nav bawah tidak tampil)`, JSON.stringify(await p.evaluate(() => ({ url: location.pathname, view: window.Alpine && Alpine.$data(document.body).view, nav: [...document.querySelectorAll('.nav-b')].map((e) => e.className + ':' + getComputedStyle(e).display), err: document.querySelector('.err')?.innerText })))) ; await ctx.close(); continue; }
    const catat = [];
    for (let i = 0; i < n; i++) {
      const sebelum = await posisi(p);
      const el = (await p.$$('.nav-b button'))[i]; const box = await el.boundingBox(); if (!box) continue;
      await p.mouse.move(box.x + box.width / 2, box.y + box.height / 2); await p.mouse.down(); await sleep(120);
      const tekan = await posisi(p); await p.mouse.up(); await sleep(900);
      await p.keyboard.press('Escape'); await sleep(350);
      if (await p.evaluate(() => location.pathname !== '/' && location.pathname !== '/admin')) break;
      const sesudah = await posisi(p);
      tekan.forEach((x, k) => { if (x !== sebelum[k]) catat.push(`saat menekan #${i}: ${sebelum[k]}  ->  ${x}`); });
      sesudah.forEach((x, k) => { if (x !== sebelum[k]) catat.push(`setelah klik #${i}: ${sebelum[k]}  ->  ${x}`); });
    }
    bergeser += catat.length;
    console.log(`${nama} ${u}: ${catat.length ? 'BERGESER\n   ' + catat.slice(0, 10).join('\n   ') : 'stabil'}`);
    await ctx.close();
  }
}
await b.close();
process.exit(bergeser ? 1 : 0);
