/* Urban Guard — UI bersama: tema (terang/gelap/otomatis malam), suara & getar, dialog, toast, ikon. */
(function () {
  'use strict';
  const UG = window.UG; const LS = window.localStorage;
  const ui = (UG.ui = {});

  /* ---------- tema ---------- */
  ui.tema = {
    get mode() { return LS.getItem('ug_tema') || 'auto'; },
    malam() { const j = +UG.clock.fmt().substring(11, 13); return j >= 18 || j < 6; }, // 18.00–05.59 WIB
    efektif() { const m = this.mode; if (m !== 'auto') return m; return (window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches) || this.malam() ? 'dark' : 'light'; },
    terapkan() { const e = this.efektif(); document.documentElement.dataset.theme = e; const m = document.querySelector('meta[name=theme-color]'); if (m) m.content = e === 'dark' ? '#0c2f50' : '#0f4c81'; },
    putar() { const o = ['auto', 'light', 'dark']; LS.setItem('ug_tema', o[(o.indexOf(this.mode) + 1) % 3]); this.terapkan(); },
    label() { return { auto: 'Otomatis (malam gelap)', light: 'Terang', dark: 'Gelap' }[this.mode]; },
  };
  ui.tema.terapkan(); setInterval(() => ui.tema.terapkan(), 60000);

  /* ---------- suara & getar (aktif setelah ada sentuhan pertama — aturan browser) ---------- */
  ui.bunyi = {
    ctx: null, get aktif() { return LS.getItem('ug_bunyi') !== '0'; }, set aktif(v) { LS.setItem('ug_bunyi', v ? '1' : '0'); },
    buka() { try { this.ctx = this.ctx || new (window.AudioContext || window.webkitAudioContext)(); if (this.ctx.state === 'suspended') this.ctx.resume(); } catch { /* tanpa audio */ } },
    nada(f, t0, d, v = 0.25) { const c = this.ctx; if (!c) return; const o = c.createOscillator(), g = c.createGain(); o.type = 'sine'; o.frequency.value = f; g.gain.setValueAtTime(0, c.currentTime + t0); g.gain.linearRampToValueAtTime(v, c.currentTime + t0 + 0.02); g.gain.linearRampToValueAtTime(0, c.currentTime + t0 + d); o.connect(g).connect(c.destination); o.start(c.currentTime + t0); o.stop(c.currentTime + t0 + d + 0.05); },
    /** jenis: 'izin' (2 nada), 'cek' (alarm 3×), 'ok' */
    peringatan(jenis) {
      if (!this.aktif) return; this.buka();
      if (jenis === 'cek') { [0, 0.45, 0.9].forEach((t) => { this.nada(880, t, 0.3, 0.35); this.nada(660, t + 0.15, 0.25, 0.35); }); navigator.vibrate?.([400, 150, 400, 150, 600]); }
      else if (jenis === 'izin') { this.nada(660, 0, 0.18); this.nada(990, 0.2, 0.28); navigator.vibrate?.([200, 100, 200]); }
      else { this.nada(740, 0, 0.12, 0.15); navigator.vibrate?.(60); }
    },
  };
  ['pointerdown', 'keydown'].forEach((e) => document.addEventListener(e, () => ui.bunyi.buka(), { once: true, passive: true }));

  /* ---------- dialog & toast (pengganti confirm/prompt/alert) ---------- */
  document.addEventListener('alpine:init', () => {
    Alpine.store('dlg', {
      buka: false, tipe: 'confirm', judul: '', pesan: '', nilai: '', label: '', ya: 'Ya', tidak: 'Batal', bahaya: false, min: 0, multiline: false, pilihan: [], _res: null,
      _mulai(o) { Object.assign(this, { judul: '', pesan: '', nilai: '', label: '', ya: 'Ya', tidak: 'Batal', bahaya: false, min: 0, multiline: false, pilihan: [] }, o); this.buka = true; return new Promise((r) => (this._res = r)); },
      /** Catatan sekali ketuk: ketuk lagi untuk menghapus. */
      pilih(p) { this.nilai = this.nilai.trim() === p ? '' : p; },
      konfirmasi(o) { return this._mulai({ ...o, tipe: 'confirm' }); },
      isian(o) { return this._mulai({ ...o, tipe: 'prompt' }); },
      selesai(v) { this.buka = false; const r = this._res; this._res = null; r && r(v); },
      get valid() { return this.tipe === 'confirm' || this.nilai.trim().length >= this.min; },
    });
    Alpine.store('toast', {
      pesan: '', tipe: 'ok', aksi: null, _t: null,
      /** aksi = { label, fn } → tombol di dalam toast (mis. "Urungkan"). */
      tampil(m, t = 'ok', ms = 4500, aksi = null) { this.pesan = m; this.tipe = t; this.aksi = aksi; clearTimeout(this._t); this._t = setTimeout(() => { this.pesan = ''; this.aksi = null; }, ms); },
      jalankan() { const a = this.aksi; this.pesan = ''; this.aksi = null; clearTimeout(this._t); a && a.fn(); },
    });
    /** Avatar: foto profil bila ada, selain itu inisial. Pakai: x-data="ava" x-effect="set(id, foto, nama)". */
    Alpine.data('ava', () => ({
      src: null, ini: '?', _k: '',
      set(id, foto, nama) {
        this.ini = UG.inisial(nama); const k = id + ':' + (foto || '');
        if (k === this._k) return; this._k = k; this.src = null;
        if (id && foto) UG.fotoUrl(id, foto).then((u) => { if (this._k === k) this.src = u; });
      },
    }));
    UG.toast = (m, t, ms, aksi) => Alpine.store('toast').tampil(m, t, ms, aksi);
    UG.konfirmasi = (o) => Alpine.store('dlg').konfirmasi(o);
    UG.isian = (o) => Alpine.store('dlg').isian(o);
  });

  /* ---------- format ---------- */
  UG.hms = (d) => { d = Math.max(0, d | 0); const h = Math.floor(d / 3600), m = Math.floor((d % 3600) / 60), s = d % 60; const p = (n) => String(n).padStart(2, '0'); return h ? `${h}:${p(m)}:${p(s)}` : `${p(m)}:${p(s)}`; };
  UG.inisial = (n) => (n || '?').split(/\s+/).filter((x) => /^\p{L}/u.test(x)).slice(0, 2).map((x) => x[0]).join('').toUpperCase() || '?';
  UG.salam = () => { const j = +UG.clock.fmt().substring(11, 13); return j < 11 ? 'Selamat pagi' : j < 15 ? 'Selamat siang' : j < 18 ? 'Selamat sore' : 'Selamat malam'; };
  /* ---------- rasa aplikasi native ---------- */
  /** Getar halus saat tombol utama disentuh (mengikuti saklar "Suara & getar"). */
  ui.getar = (ms = 8) => { try { if (ui.bunyi.aktif) navigator.vibrate?.(ms); } catch { /* tidak didukung */ } };
  document.addEventListener('pointerdown', (e) => { if (e.pointerType !== 'mouse' && e.target.closest?.('.btn-giant,.nav-b button,.shutter,.seg button,.btn-primary,.list-row')) ui.getar(); }, { passive: true });

  const tampak = (el) => el && getComputedStyle(el).display !== 'none';
  /** Ada lapisan terbuka (kamera, lembar bawah, dialog, foto diperbesar)? */
  ui.lapisanTerbuka = () => !!(window.Alpine?.store('cam')?.buka) || [...document.querySelectorAll('.scrim')].some(tampak);

  /**
   * Tombol KEMBALI (Android / gestur iOS) berperilaku seperti aplikasi: menutup kamera/lembar/dialog dulu,
   * lalu kembali ke layar utama. Di layar utama, Kembali keluar aplikasi seperti biasa.
   */
  ui.navigasi = ({ diAkar, keAkar }) => {
    if (ui._navigasi) return; ui._navigasi = true;   // init() Alpine bisa terpanggil dua kali
    let abaikan = false, jadwal = 0;
    const bukanAkar = () => ui.lapisanTerbuka() || !diAkar();
    const sinkron = () => {
      jadwal = 0; if (abaikan) return;                 // masih menunggu history.back() sebelumnya selesai
      const punya = !!history.state?.ug;
      if (bukanAkar() && !punya) history.pushState({ ug: 1 }, '');
      else if (!bukanAkar() && punya) { abaikan = true; history.back(); }
    };
    const nanti = () => { if (!jadwal) jadwal = requestAnimationFrame(() => setTimeout(sinkron, 30)); };
    new MutationObserver(nanti).observe(document.body, { attributes: true, attributeFilter: ['style', 'class'], subtree: true, childList: true });
    window.addEventListener('popstate', () => {
      if (abaikan) { abaikan = false; nanti(); return; }
      const cam = window.Alpine?.store('cam');
      if (cam?.buka) cam.batal();
      else if (ui.lapisanTerbuka()) window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
      else if (!diAkar()) keAkar();
      nanti();
    });
    nanti();
  };

  /** Tarik layar ke bawah untuk menyegarkan (di posisi paling atas). */
  ui.tarikSegarkan = ({ aktif, segarkan }) => {
    if (!('ontouchstart' in window) || ui._tarik) return; ui._tarik = true;
    const el = document.createElement('div'); el.className = 'ptr'; el.setAttribute('aria-hidden', 'true');
    el.innerHTML = '<svg class="i"><use href="#i-refresh"/></svg>'; document.body.appendChild(el);
    let y0 = null, dy = 0, sibuk = false;
    const pasang = (t, o) => { el.style.transform = `translate(-50%, ${t}px) rotate(${t * 4}deg)`; el.style.opacity = o; };
    const reset = () => { el.classList.remove('tarik'); el.style.transform = ''; el.style.opacity = ''; };
    window.addEventListener('touchstart', (e) => { y0 = !sibuk && window.scrollY <= 0 && e.touches.length === 1 && aktif() && !ui.lapisanTerbuka() ? e.touches[0].clientY : null; dy = 0; }, { passive: true });
    window.addEventListener('touchmove', (e) => {
      if (y0 === null) return; dy = e.touches[0].clientY - y0;
      if (dy <= 0 || window.scrollY > 0) { if (dy < 0) { y0 = null; reset(); } return; }
      el.classList.add('tarik'); const t = Math.min(96, dy * 0.5); pasang(t - 56, Math.min(1, t / 60));
    }, { passive: true });
    window.addEventListener('touchend', async () => {
      if (y0 === null) return; const jalan = dy * 0.5 >= 64; y0 = null;
      if (!jalan) { reset(); return; }
      sibuk = true; el.classList.remove('tarik'); el.classList.add('putar'); pasang(14, 1); ui.getar(12);
      try { await segarkan(); } catch { /* galat ditangani pemanggil */ } finally { sibuk = false; el.classList.remove('putar'); reset(); }
    });
  };

  UG.tglPendek = (s) => (s ? new Date(s.replace(' ', 'T') + '+07:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short' }) : '');
})();
