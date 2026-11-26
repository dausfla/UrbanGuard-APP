// Memeriksa halaman /panduan: semua gambar termuat, tanpa overflow, tautan daftar isi valid.
import puppeteer from 'puppeteer-core';
import path from 'node:path';
const BASE = process.env.UG_BASE || 'http://localhost:8080';
const OUT = path.join(process.env.UG_ROOT, 'writable/shots'); 
const b = await puppeteer.launch({ executablePath: process.env.UG_CHROME || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
let gagal = 0;
for (const [nama, vp] of Object.entries({ hp: { width: 390, height: 844, deviceScaleFactor: 2, isMobile: true, hasTouch: true }, tablet: { width: 820, height: 1180, deviceScaleFactor: 1, isMobile: true }, laptop: { width: 1366, height: 800, deviceScaleFactor: 1 } })) {
  const p = await b.newPage(); await p.setViewport(vp); const err = []; p.on('pageerror', (e) => err.push(e.message)); p.on('requestfailed', (r) => err.push('gagal: ' + r.url()));
  await p.goto(BASE + '/panduan', { waitUntil: 'networkidle0' });
  await p.evaluate(async () => { for (const i of document.images) i.loading = 'eager'; window.scrollTo(0, document.body.scrollHeight); await new Promise((r) => setTimeout(r, 1500)); window.scrollTo(0, 0); });
  await new Promise((r) => setTimeout(r, 800));
  const r = await p.evaluate((W) => {
    const rusak = [...document.images].filter((i) => !(i.complete && i.naturalWidth > 0)).map((i) => i.src.split('/').pop());
    const tautan = [...document.querySelectorAll('.toc a')].map((a) => a.getAttribute('href')).filter((h) => !document.querySelector(h));
    return { gambar: document.images.length, rusak, tautanRusak: tautan, overflow: Math.max(document.documentElement.scrollWidth, document.body.scrollWidth) - W, judul: document.querySelectorAll('section h2').length };
  }, vp.width);
  const ok = !r.rusak.length && !r.tautanRusak.length && r.overflow <= 1 && !err.length; if (!ok) gagal++;
  console.log(`${ok ? '✓' : '✗'} ${nama}: ${r.gambar} gambar, ${r.judul} bagian, rusak=${r.rusak.length}, tautan rusak=${r.tautanRusak.length}, overflow=${r.overflow}px ${err.join(' | ')}`);
  await p.screenshot({ path: path.join(OUT, `panduan-${nama}.png`) });
  if (nama === 'laptop') { await p.evaluate(() => document.querySelector('#s-patroli').scrollIntoView()); await new Promise((r) => setTimeout(r, 500)); await p.screenshot({ path: path.join(OUT, 'panduan-laptop-patroli.png') }); }
  await p.close();
}
await b.close(); process.exit(gagal ? 1 : 0);
