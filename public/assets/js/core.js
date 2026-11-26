/* Urban Guard — inti klien: API, penyimpanan, jam server. Tanpa dependensi. */
(function () {
  'use strict';
  const BASE = (document.querySelector('meta[name=ug-base]')?.content || '/').replace(/\/$/, '');
  const API = BASE + '/api/v1';
  const LS = window.localStorage;
  const UG = (window.UG = { BASE });

  /* ---------- penyimpanan: token perangkat dicadangkan ke IndexedDB ---------- */
  const idb = {
    open: () => new Promise((res, rej) => { const r = indexedDB.open('ug', 1); r.onupgradeneeded = () => r.result.createObjectStore('kv'); r.onsuccess = () => res(r.result); r.onerror = () => rej(r.error); }),
    async get(k) { try { const d = await this.open(); return await new Promise((res) => { const q = d.transaction('kv').objectStore('kv').get(k); q.onsuccess = () => res(q.result); q.onerror = () => res(null); }); } catch { return null; } },
    async set(k, v) { try { const d = await this.open(); d.transaction('kv', 'readwrite').objectStore('kv').put(v, k); } catch { /* abaikan */ } },
  };
  UG.store = {
    get token() { return LS.getItem('ug_token'); }, set token(v) { v ? LS.setItem('ug_token', v) : LS.removeItem('ug_token'); },
    get device() { return LS.getItem('ug_device'); }, set device(v) { if (v) { LS.setItem('ug_device', v); idb.set('device', v); } },
    get user() { try { return JSON.parse(LS.getItem('ug_user')); } catch { return null; } }, set user(v) { v ? LS.setItem('ug_user', JSON.stringify(v)) : LS.removeItem('ug_user'); },
  };
  UG.init = async () => { if (!LS.getItem('ug_device')) { const d = await idb.get('device'); if (d) LS.setItem('ug_device', d); } await UG.clock.sync(); };

  /* ---------- jam server (semua cap waktu = waktu server, WIB) ---------- */
  const fmtWib = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
  UG.clock = {
    offset: 0,
    async sync() {
      try { const t0 = Date.now(); const r = await fetch(API + '/waktu', { cache: 'no-store' }); const j = await r.json(); const t1 = Date.now(); this.offset = j.data.epoch * 1000 - (t0 + t1) / 2; UG.info = j.data; } catch { /* pakai jam HP */ }
    },
    now() { return new Date(Date.now() + this.offset); },
    fmt(d = this.now()) { return fmtWib.format(d).replace('T', ' '); },
    parse(s) { return s ? new Date(s.replace(' ', 'T') + '+07:00') : null; },
    detikKe(s) { return s ? Math.round((this.parse(s).getTime() - this.now().getTime()) / 1000) : null; },
    jam(s) { return s ? s.substring(11, 16) : ''; },
  };
  UG.mmss = (d) => { d = Math.max(0, d | 0); const m = String(Math.floor(d / 60)).padStart(2, '0'); return m + ':' + String(d % 60).padStart(2, '0'); };
  UG.uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => { const r = (Math.random() * 16) | 0; return (c === 'x' ? r : (r & 3) | 8).toString(16); }));

  /* ---------- API ---------- */
  const ev = (n, d) => window.dispatchEvent(new CustomEvent(n, { detail: d }));
  function headers(extra = {}) {
    const h = { Accept: 'application/json', ...extra };
    if (UG.store.token) h.Authorization = 'Bearer ' + UG.store.token;
    if (UG.store.device) h['X-Device-Token'] = UG.store.device;
    return h;
  }
  UG.api = async (method, path, opt = {}) => {
    const h = headers(); let body;
    if (opt.form) { body = opt.form instanceof FormData ? opt.form : Object.entries(opt.form).reduce((f, [k, v]) => (v == null ? f : (f.append(k, v), f)), new FormData()); }
    else if (opt.json !== undefined) { h['Content-Type'] = 'application/json'; body = JSON.stringify(opt.json); }
    let res;
    try { res = await fetch(API + '/' + path.replace(/^\//, ''), { method, headers: h, body, signal: opt.signal }); }
    catch (e) { if (e.name === 'AbortError') throw e; throw { kode: 'OFFLINE', pesan: 'Tidak ada sinyal. Coba lagi.', status: 0, extra: {} }; }
    const j = await res.json().catch(() => null);
    if (res.ok && j && j.ok) return j.data;
    const err = { kode: j?.kode || 'ERROR', pesan: j?.pesan || 'Terjadi kesalahan (' + res.status + ')', status: res.status, extra: j || {} };
    if (res.status === 401 && (err.kode === 'BELUM_LOGIN' || err.kode === 'SESI_TIDAK_VALID')) ev('ug:logout', err);
    if (res.status === 401 && err.kode === 'PASSWORD_REQUIRED') ev('ug:unlock', err);
    if (res.status === 403 && err.kode === 'PERANGKAT_TERKUNCI' && UG.store.token) ev('ug:logout', err);
    if (res.status === 423 && err.kode === 'CEK_KEHADIRAN_AKTIF') ev('ug:cek', err);
    throw err;
  };
  const cacheBlob = new Map();
  UG.blobUrl = async (id) => {
    if (cacheBlob.has(id)) return cacheBlob.get(id);
    const r = await fetch(API + '/berkas/' + id, { headers: headers() });
    if (!r.ok) return null;
    const u = URL.createObjectURL(await r.blob()); cacheBlob.set(id, u); return u;
  };

  /* ---------- push ---------- */
  UG.push = {
    didukung: () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window,
    status: () => (UG.push.didukung() ? Notification.permission : 'unsupported'),
    async aktifkan(vapid, subscribeUrl) {
      if (!UG.push.didukung()) throw { pesan: 'Peramban ini tidak mendukung notifikasi push.' };
      if (!vapid) throw { pesan: 'Notifikasi push belum dikonfigurasi di server.' };
      const izin = await Notification.requestPermission();
      if (izin !== 'granted') throw { pesan: 'Izin notifikasi ditolak. Aktifkan lewat pengaturan Chrome.' };
      const reg = await navigator.serviceWorker.ready;
      const pad = '='.repeat((4 - (vapid.length % 4)) % 4); const raw = atob((vapid + pad).replace(/-/g, '+').replace(/_/g, '/'));
      const key = Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
      const sub = (await reg.pushManager.getSubscription()) || (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key }));
      await UG.api('POST', subscribeUrl, { json: { subscription: sub.toJSON() } });
    },
  };

  /* ---------- service worker ---------- */
  if ('serviceWorker' in navigator) window.addEventListener('load', () => navigator.serviceWorker.register(BASE + '/sw.js').catch(() => {}));
  UG.esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
})();
