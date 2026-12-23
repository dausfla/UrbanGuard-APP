/* Urban Guard — inti klien: API, penyimpanan, jam server. Tanpa dependensi. */
(function () {
  'use strict';
  const BASE = (document.querySelector('meta[name=ug-base]')?.content || '/').replace(/\/$/, '');
  const API = BASE + '/api/v1';
  const LS = window.localStorage;
  const UG = (window.UG = { BASE });
  /* Mode ringan otomatis untuk HP Android lama (RAM <= 4 GB atau <= 4 inti): efek dimatikan, tampilan kamera lebih hemat. Mutu foto tetap. */
  UG.ringan = /Android/i.test(navigator.userAgent) && ((navigator.deviceMemory || 4) <= 4 || (navigator.hardwareConcurrency || 4) <= 4);
  document.documentElement.classList.toggle('ringan', UG.ringan);

  /* ---------- penyimpanan: token perangkat dicadangkan ke IndexedDB ---------- */
  const idb = {
    open: () => new Promise((res, rej) => {
      const r = indexedDB.open('ug', 2);
      r.onupgradeneeded = () => { const d = r.result; if (!d.objectStoreNames.contains('kv')) d.createObjectStore('kv'); if (!d.objectStoreNames.contains('antre')) d.createObjectStore('antre', { keyPath: 'id' }); };
      r.onsuccess = () => res(r.result); r.onerror = () => rej(r.error);
    }),
    async get(k) { try { const d = await this.open(); return await new Promise((res) => { const q = d.transaction('kv').objectStore('kv').get(k); q.onsuccess = () => res(q.result); q.onerror = () => res(null); }); } catch { return null; } },
    async set(k, v) { try { const d = await this.open(); d.transaction('kv', 'readwrite').objectStore('kv').put(v, k); } catch { /* abaikan */ } },
  };
  UG.store = {
    get token() { return LS.getItem('ug_token'); }, set token(v) { v ? LS.setItem('ug_token', v) : LS.removeItem('ug_token'); },
    get device() { return LS.getItem('ug_device'); }, set device(v) { if (v) { LS.setItem('ug_device', v); idb.set('device', v); } },
    get user() { try { return JSON.parse(LS.getItem('ug_user')); } catch { return null; } }, set user(v) { v ? LS.setItem('ug_user', JSON.stringify(v)) : LS.removeItem('ug_user'); },
  };
  UG.init = async () => { if (!LS.getItem('ug_device')) { const d = await idb.get('device'); if (d) LS.setItem('ug_device', d); } await UG.clock.sync(); await UG.antre.muat(); };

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
  /**
   * opt.antre = { label, kunci, meta } → FR-49: bila tidak ada sinyal (atau sinyal terlalu lemah sampai batas waktu),
   * permintaan disimpan di HP dan dikirim otomatis nanti; hasilnya { tertunda: true, item }.
   * Permintaan dengan kunci yang sama dan masih ada di antrean langsung diantrekan agar urutannya terjaga.
   */
  UG.api = async (method, path, opt = {}) => {
    if (opt.antre && UG.antre.ada(opt.antre.kunci)) { const item = await UG.antre.tambah(method, path, opt); UG.antre.kirim(); return { tertunda: true, item }; }
    const h = headers(); let body;
    if (opt.form) { body = opt.form instanceof FormData ? opt.form : Object.entries(opt.form).reduce((f, [k, v]) => (v == null ? f : (f.append(k, v), f)), new FormData()); }
    else if (opt.json !== undefined) { h['Content-Type'] = 'application/json'; body = JSON.stringify(opt.json); }
    let res, waktuHabis = null; const ctl = opt.batasMs ? new AbortController() : null;
    if (ctl) { waktuHabis = setTimeout(() => ctl.abort(), opt.batasMs); if (opt.signal) opt.signal.addEventListener('abort', () => ctl.abort()); }
    try { res = await fetch(API + '/' + path.replace(/^\//, ''), { method, headers: h, body, signal: ctl ? ctl.signal : opt.signal }); }
    catch (e) {
      if (e.name === 'AbortError' && !(ctl && !opt.signal?.aborted)) throw e;
      if (opt.antre) { const item = await UG.antre.tambah(method, path, opt); return { tertunda: true, item }; }
      throw { kode: 'OFFLINE', pesan: e.name === 'AbortError' ? 'Sinyal terlalu lemah. Coba lagi.' : 'Tidak ada sinyal. Coba lagi.', status: 0, extra: {} };
    } finally { if (waktuHabis) clearTimeout(waktuHabis); }
    const j = await res.json().catch(() => null);
    if (res.ok && j && j.ok) return j.data;
    const err = { kode: j?.kode || 'ERROR', pesan: j?.pesan || 'Terjadi kesalahan (' + res.status + ')', status: res.status, extra: j || {} };
    if (res.status === 401 && (err.kode === 'BELUM_LOGIN' || err.kode === 'SESI_TIDAK_VALID')) ev('ug:logout', err);
    if (res.status === 401 && err.kode === 'PASSWORD_REQUIRED') ev('ug:unlock', err);
    if (res.status === 403 && err.kode === 'PERANGKAT_TERKUNCI' && UG.store.token) ev('ug:logout', err);
    if (res.status === 423 && err.kode === 'CEK_KEHADIRAN_AKTIF') ev('ug:cek', err);
    throw err;
  };
  /* ---------- FR-49 antrean kirim (mode sinyal lemah) ----------
     Item: { id, urut, uid, method, path, jenis:'form'|'json', isi, label, kunci, meta, dibuat, coba, galat }.
     Dikirim berurutan (FIFO) dengan tertunda=1 & klien_at=waktu dibuat (jam HP tersinkron server). */
  const tx = async (mode, fn) => { const d = await idb.open(); return new Promise((res, rej) => { const t = d.transaction('antre', mode); const r = fn(t.objectStore('antre')); t.oncomplete = () => res(r?.result); t.onerror = () => rej(t.error); }); };
  let seq = 0, jalan = null;
  UG.antre = {
    item: [], gagal: [],
    async muat() { try { const all = await tx('readonly', (st) => st.getAll()); this.item = (all || []).sort((a, b) => a.urut - b.urut); } catch { this.item = []; } ev('ug:antre', { jumlah: this.jumlah() }); return this.item; },
    milikSaya() { const u = UG.store.user?.id; return this.item.filter((x) => x.uid === u); },
    jumlah(kunci) { return this.milikSaya().filter((x) => !kunci || x.kunci === kunci).length; },
    ada(kunci) { return !!kunci && this.jumlah(kunci) > 0; },
    async tambah(method, path, opt) {
      const dibuat = UG.clock.fmt(); let jenis, isi;
      if (opt.form) { jenis = 'form'; const f = opt.form instanceof FormData ? opt.form : null; isi = f ? [...f.entries()].map(([k, v]) => (v instanceof Blob ? [k, v, v.name || 'foto.jpg'] : [k, v])) : Object.entries(opt.form).filter(([, v]) => v != null); isi.push(['tertunda', '1'], ['klien_at', dibuat]); }
      else { jenis = 'json'; isi = { ...(opt.json || {}), tertunda: 1, klien_at: dibuat }; }
      const it = { id: UG.uuid(), urut: Date.now() * 1000 + (seq++ % 1000), uid: UG.store.user?.id, method, path, jenis, isi, label: opt.antre.label || path, kunci: opt.antre.kunci || null, meta: opt.antre.meta || {}, dibuat, coba: 0, galat: null };
      await tx('readwrite', (st) => st.put(it)); this.item.push(it); ev('ug:antre', { jumlah: this.jumlah(), baru: it }); return it;
    },
    async hapus(id) { await tx('readwrite', (st) => st.delete(id)); this.item = this.item.filter((x) => x.id !== id); },
    /** Kirim semua item milik pengguna ini, berurutan. Berhenti saat sinyal hilang / server sibuk; item yang DITOLAK server dipindah ke daftar gagal. */
    kirim() {
      if (jalan) return jalan;
      jalan = (async () => {
        let terkirim = 0;
        for (let it = this.milikSaya()[0]; it && UG.store.token; it = this.milikSaya()[0]) { // item yang masuk selama mengirim ikut terkirim
          const opt = { batasMs: 60000 };
          if (it.jenis === 'form') { const f = new FormData(); it.isi.forEach(([k, v, n]) => (v instanceof Blob ? f.append(k, v, n) : f.append(k, v))); opt.form = f; } else opt.json = it.isi;
          try {
            const hasil = await UG.api(it.method, it.path, opt);
            await this.hapus(it.id); terkirim++; ev('ug:antre', { jumlah: this.jumlah(), terkirim: it, hasil });
          } catch (e) {
            if (e?.status === 0 || [401, 423, 429].includes(e?.status) || (e?.status >= 500 && ++it.coba < 8)) break; // coba lagi nanti
            await this.hapus(it.id); this.gagal.unshift({ ...it, isi: null, galat: e?.pesan || 'Ditolak server' }); this.gagal = this.gagal.slice(0, 20);
            ev('ug:antre', { jumlah: this.jumlah(), gagal: it, pesan: e?.pesan });
          }
        }
        return terkirim;
      })().finally(() => { jalan = null; });
      return jalan;
    },
  };
  window.addEventListener('online', () => { if (UG.antre.jumlah()) UG.antre.kirim(); });
  setInterval(() => { if (UG.antre.jumlah() && navigator.onLine !== false) UG.antre.kirim(); }, 20000);

  const cacheBlob = new Map();
  UG.blobUrl = async (id) => {
    if (cacheBlob.has(id)) return cacheBlob.get(id);
    const r = await fetch(API + '/berkas/' + id + '?a=1', { headers: headers() }); // ?a=1: lewati salinan lama di cache HTTP (sebelum ada arah foto)
    if (!r.ok) return null;
    return simpanBlob(id, await r.blob(), +(r.headers.get('X-Rotasi') || 0));
  };
  /* Foto kerja: arah tampil disimpan server (X-Rotasi), diputar di sini; file asli tetap utuh. */
  const asli = new Map(), idDari = new Map(); // id -> {blob, rot}, url -> id
  const simpanBlob = async (id, blob, rot) => {
    const u = URL.createObjectURL(rot ? await UG.putarBlob(blob, rot) : blob);
    asli.set(id, { blob, rot }); idDari.set(u, id); cacheBlob.set(id, u); return u;
  };
  UG.putarBlob = async (blob, rot) => {
    const im = new Image(), u = URL.createObjectURL(blob);
    try {
      im.src = u; await im.decode();
      const c = UG.putarKanvas(im, im.naturalWidth, im.naturalHeight, rot);
      return (await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.92))) || blob;
    } catch { return blob; } finally { URL.revokeObjectURL(u); }
  };
  /** Gambar sumber ke kanvas baru, diputar `rot` derajat searah jarum jam. */
  UG.putarKanvas = (src, w, h, rot) => {
    const c = document.createElement('canvas'), t = rot % 180 !== 0; c.width = t ? h : w; c.height = t ? w : h;
    const g = c.getContext('2d'); g.translate(c.width / 2, c.height / 2); g.rotate((rot * Math.PI) / 180); g.drawImage(src, -w / 2, -h / 2, w, h); return c;
  };
  /** Dari URL blob ke berkas: {id, src terbaru, bisa diputar}. */
  UG.infoFoto = (url) => { const id = idDari.get(url); return id == null ? null : { id, src: cacheBlob.get(id), gambar: /^image\//.test(asli.get(id).blob.type) }; };
  /** Putar 90° searah jarum jam dan simpan permanen (Superadmin). Semua gambar foto ini di layar ikut berubah. */
  UG.putarFoto = async (id) => {
    const a = asli.get(id), rot = (a.rot + 90) % 360;
    await UG.api('POST', 'admin/berkas/' + id + '/putar', { json: { rotasi: rot } });
    const u = await simpanBlob(id, a.blob, rot);
    document.querySelectorAll('img[src^="blob:"]').forEach((im) => { if (idDari.get(im.src) === id) im.src = u; });
    return u;
  };

  /** Foto profil (versi = nama file, berubah tiap diganti → cache aman). */
  UG.fotoUrl = async (id, v) => {
    const k = 'p' + id + ':' + v;
    if (cacheBlob.has(k)) return cacheBlob.get(k);
    const r = await fetch(API + '/pengguna/' + id + '/foto?v=' + encodeURIComponent(v), { headers: headers() }).catch(() => null);
    if (!r || !r.ok) return null;
    const u = URL.createObjectURL(await r.blob()); cacheBlob.set(k, u); return u;
  };

  /* ---------- push ---------- */
  UG.push = {
    didukung: () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window,
    status: () => (UG.push.didukung() ? Notification.permission : 'unsupported'),
    iphone: () => /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1),
    /** Saran bila push tidak didukung (iPhone: hanya lewat Safari + Tambahkan ke Layar Utama, iOS 16.4+). */
    saran: () => (UG.push.iphone()
      ? 'Di iPhone: buka alamat ini di Safari → tombol Bagikan → Tambahkan ke Layar Utama, lalu buka aplikasi dari ikon itu.'
      : 'Gunakan Google Chrome versi terbaru di Android.'),
    async aktifkan(vapid, subscribeUrl) {
      if (!UG.push.didukung()) throw { pesan: 'Notifikasi belum bisa di peramban ini. ' + UG.push.saran() };
      if (!vapid) throw { pesan: 'Notifikasi push sedang tidak tersedia. Hubungi Superadmin.' };
      const izin = await Notification.requestPermission();
      if (izin !== 'granted') throw { pesan: 'Izin notifikasi ditolak. Aktifkan lewat pengaturan Chrome.' };
      await UG.push.daftar(vapid, subscribeUrl);
    },
    /** Pastikan HP ini punya langganan yang hidup & tercatat di server; yang mati atau berkunci lama diganti baru. */
    async daftar(vapid, subscribeUrl) {
      const reg = await navigator.serviceWorker.ready;
      const pad = '='.repeat((4 - (vapid.length % 4)) % 4); const raw = atob((vapid + pad).replace(/-/g, '+').replace(/_/g, '/'));
      const key = Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
      const baru = () => reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
      const kirim = (s) => UG.api('POST', subscribeUrl, { json: { subscription: s.toJSON() } });
      let sub = await reg.pushManager.getSubscription();
      const kunci = sub?.options?.applicationServerKey;
      if (kunci && String(new Uint8Array(kunci)) !== String(key)) { await sub.unsubscribe(); sub = null; }
      if (!sub) sub = await baru();
      if ((await kirim(sub))?.perbarui) { await sub.unsubscribe(); await kirim(await baru()); }
    },
  };

  /* ---------- service worker ---------- */
  if ('serviceWorker' in navigator) window.addEventListener('load', () => navigator.serviceWorker.register(BASE + '/sw.js').catch(() => {}));
  UG.esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
})();
