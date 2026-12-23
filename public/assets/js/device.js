/* Urban Guard — perangkat: kamera dalam aplikasi (TANPA galeri), kompres <=300 KB, watermark, GPS. */
(function () {
  'use strict';
  const UG = window.UG;
  const MAKS_BYTE = 300 * 1024;

  UG.geo = {
    terakhir: null, // lokasi terakhir yang berhasil (dipakai bila GPS belum terkunci)
    /** Selalu resolve; bila GPS gagal -> null (server menandai "di luar area" untuk ditinjau). */
    get: () => new Promise((res) => {
      if (!navigator.geolocation) return res({ lat: null, lng: null, akurasi: null, galat: 'GPS tidak tersedia' });
      navigator.geolocation.getCurrentPosition(
        (p) => { const g = { lat: +p.coords.latitude.toFixed(7), lng: +p.coords.longitude.toFixed(7), akurasi: +p.coords.accuracy.toFixed(1) }; UG.geo.terakhir = { ...g, t: Date.now() }; res(g); },
        (e) => res({ lat: null, lng: null, akurasi: null, galat: e.code === 1 ? 'Izin lokasi ditolak' : 'Lokasi tidak ditemukan' }),
        { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 }
      );
    }),
    /** Tunggu GPS paling lama `ms`; lewat dari itu pakai lokasi terakhir (<= 5 mnt) atau tanpa lokasi (lokasi tidak wajib). */
    cepat(janji, ms = 2000) {
      return Promise.race([janji, new Promise((r) => setTimeout(() => {
        const t = UG.geo.terakhir;
        r(t && Date.now() - t.t < 300000 ? { lat: t.lat, lng: t.lng, akurasi: t.akurasi } : { lat: null, lng: null, akurasi: null, galat: 'GPS belum terkunci' });
      }, ms))]);
    },
  };

  function toBlob(canvas, q) { return new Promise((r) => canvas.toBlob(r, 'image/jpeg', q)); }

  UG.kamera = {
    stream: null, facing: null, _tunda: null, _raf: 0,
    async mulai(video, facing) {
      clearTimeout(this._tunda);
      if (this.stream && this.facing === facing && this.stream.getVideoTracks().some((t) => t.readyState === 'live')) {
        // Pakai ulang kamera yang masih menyala (patroli: foto titik berikutnya langsung siap)
        if (video.srcObject !== this.stream) video.srcObject = this.stream;
        await video.play().catch(() => {});
        for (let i = 0; i < 40 && !(video.videoWidth > 0 && video.readyState >= 2); i++) await new Promise((r) => setTimeout(r, 50));
        if (video.videoWidth > 0) return;
      }
      this.henti();
      if (!navigator.mediaDevices?.getUserMedia) throw { pesan: 'Kamera tidak didukung. Gunakan Chrome terbaru dengan HTTPS.' };
      try {
        this.stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: facing }, width: { ideal: 1280 }, height: { ideal: 960 } } });
      } catch (e) {
        throw { pesan: e.name === 'NotAllowedError' ? 'Izin kamera ditolak. Aktifkan izin kamera di pengaturan Chrome.' : 'Kamera tidak dapat dibuka.' };
      }
      this.facing = facing;
      video.srcObject = this.stream; video.play().catch(() => {}); // siap/tidaknya dinilai dari frame di bawah
      for (let i = 0; i < 60 && !(video.videoWidth > 0 && video.readyState >= 2); i++) await new Promise((r) => setTimeout(r, 50)); // tunggu frame pertama
      if (!(video.videoWidth > 0)) throw { pesan: 'Kamera belum menghasilkan gambar. Coba lagi.' };
    },
    henti() { clearTimeout(this._tunda); if (this.stream) { this.stream.getTracks().forEach((t) => t.stop()); this.stream = null; } },
    /** Matikan kamera bila tidak dipakai lagi dalam `ms` (hemat baterai, lampu kamera padam). */
    hentiNanti(ms = 20000) { clearTimeout(this._tunda); this._tunda = setTimeout(() => this.henti(), ms); },
    /** Tampilan langsung digambar ke kanvas: di sebagian HP elemen <video> tampil hitam padahal frame-nya ada
        (jepret tetap berhasil). Jalur gambarnya sama dengan jepret, jadi yang terlihat = yang terfoto. */
    tayang(video, kanvas) {
      this.hentiTayang(); const g = kanvas.getContext('2d'); let lalu = -1e9;
      const jeda = UG.ringan ? 45 : 30, maks = UG.ringan ? 640 : 960; // HP lama: ~20 gambar/dtk & ukuran lebih kecil
      const gambar = (t) => {
        this._raf = requestAnimationFrame(gambar);
        const vw = video.videoWidth, vh = video.videoHeight;
        if (t - lalu < jeda || !vw || !vh || video.readyState < 2) return; lalu = t;
        const s = Math.min(1, maks / Math.max(vw, vh)), w = Math.round(vw * s), h = Math.round(vh * s);
        if (kanvas.width !== w || kanvas.height !== h) { kanvas.width = w; kanvas.height = h; }
        g.drawImage(video, 0, 0, w, h);
      };
      gambar(performance.now());
    },
    hentiTayang() { cancelAnimationFrame(this._raf); this._raf = 0; },
    /** Salin frame kamera apa adanya (sebelum diputar & diberi watermark). */
    ambilFrame(video) {
      const vw = video.videoWidth, vh = video.videoHeight;
      if (!vw || !vh) throw new Error('kamera belum siap');
      return UG.putarKanvas(video, vw, vh, 0);
    },
    /** Frame -> tegakkan (rot searah jarum jam) -> watermark -> kompres iteratif sampai <= 300 KB. */
    async susun(frame, rot, baris) {
      const f = rot ? UG.putarKanvas(frame, frame.width, frame.height, rot) : frame;
      let sisi = 1280, q = 0.82, blob;
      for (let i = 0; i < 9; i++) {
        const s = Math.min(1, sisi / Math.max(f.width, f.height));
        const c = document.createElement('canvas'); c.width = Math.round(f.width * s); c.height = Math.round(f.height * s);
        const g = c.getContext('2d'); g.drawImage(f, 0, 0, c.width, c.height);
        const fs = Math.max(13, Math.round(Math.min(c.width, c.height) / 38)); const lh = Math.round(fs * 1.3); const h = lh * baris.length + 10;
        g.fillStyle = 'rgba(0,0,0,.55)'; g.fillRect(0, c.height - h, c.width, h);
        g.fillStyle = '#fff'; g.font = `600 ${fs}px sans-serif`; g.textBaseline = 'top';
        baris.forEach((t, k) => g.fillText(t, 8, c.height - h + 5 + k * lh, c.width - 16));
        blob = await toBlob(c, q); c.width = c.height = 0;
        if (blob.size <= MAKS_BYTE) break;
        if (q > 0.5) q -= 0.1; else sisi = Math.round(sisi * 0.85);
      }
      if (f !== frame) f.width = f.height = 0;
      return blob;
    },
  };

  /* Cara HP dipegang, dari sensor gravitasi: aplikasi terkunci potret, jadi foto dari HP mendatar perlu ditegakkan sendiri.
     sudut = putaran HP berlawanan jarum jam dari posisi tegak (0/90/180/270). */
  UG.posisiHp = {
    sudut: 0, _t: 0, _f: null, _cb: null,
    baca(x, y) {
      if (x == null || y == null || Math.hypot(x, y) < 3.5) return; // HP rebah / menunduk ke lantai: pakai posisi jelas terakhir
      const ax = Math.abs(x), ay = Math.abs(y); let s = this.sudut;
      if (ax > ay * 1.3) s = x > 0 ? 90 : 270; else if (ay > ax * 1.3) { if (y > 0) s = 0; else if (y < -6) s = 180; else return; } else return;
      this._t = Date.now(); if (s !== this.sudut) { this.sudut = s; this._cb?.(); }
    },
    mulai(cb) {
      this._cb = cb; if (Date.now() - this._t > 60000) this.sudut = 0;
      if (this._f || !window.DeviceMotionEvent) return;
      this._f = (e) => { const a = e.accelerationIncludingGravity; if (a) this.baca(a.x, a.y); };
      window.addEventListener('devicemotion', this._f);
    },
    henti() { if (this._f) window.removeEventListener('devicemotion', this._f); this._f = null; this._cb = null; },
    /** Sudut terhadap LAYAR: bila layar ikut berputar, video kamera sudah ditegakkan browser. */
    relatif() { return (((this.sudut - (screen.orientation?.angle || 0)) % 360) + 360) % 360; },
    /** Putaran (searah jarum jam) agar foto tegak; kamera depan menghadap balik sehingga arahnya terbalik. */
    putaranFoto(depan) { const r = this.relatif(); return depan ? r : (360 - r) % 360; },
  };

  /* Komponen kamera global: UG.ambilFoto({judul, baris:[...], depan:true}) -> {blob, url, lat, lng, akurasi, diambil} | null */
  document.addEventListener('alpine:init', () => {
    Alpine.store('cam', {
      buka: false, siap: false, tahap: 'live', judul: '', petunjuk: '', facing: 'environment', galat: '', url: null, sibuk: false, gps: '', _res: null, _opt: null, _blob: null, _geo: null, pegang: 0, _frame: null, _baris: [], _rot: 0, _no: 0,
      async ambil(opt) {
        this._opt = opt; this.judul = opt.judul || 'Ambil Foto'; this.petunjuk = opt.petunjuk || ''; this.facing = opt.depan ? 'user' : 'environment';
        this.galat = ''; this.siap = false; this.tahap = 'live'; this.url = null; this.gps = 'Mencari lokasi…'; this.buka = true;
        UG.posisiHp.mulai(() => { this.pegang = UG.posisiHp.relatif(); }); this.pegang = UG.posisiHp.relatif();
        this._geo = UG.geo.get().then((g) => { this.gps = g.lat != null ? `Lokasi ±${Math.round(g.akurasi)} m` : (g.galat || 'Lokasi tidak ada'); return g; });
        const hasil = new Promise((r) => { this._res = r; }); // dipasang dulu: Batal saat kamera masih dibuka tetap berfungsi
        await Alpine.nextTick(); await this._nyalakan();
        return hasil;
      },
      async _nyalakan() {
        const v = document.getElementById('ugVideo'), no = ++this._no; this.galat = ''; this.siap = false; UG.kamera.hentiTayang();
        try {
          await UG.kamera.mulai(v, this.facing);
          if (no !== this._no) return;
          if (!this.buka) return UG.kamera.henti(); // sudah dibatalkan selagi kamera dibuka
          UG.kamera.tayang(v, document.getElementById('ugLihat')); this.siap = true;
        } catch (e) { if (no === this._no) this.galat = e.pesan || 'Kamera tidak dapat dibuka. Coba lagi.'; }
      },
      /** Kembali dari aplikasi lain / layar terkunci: sistem sering memutus kamera -> nyalakan ulang. */
      pulih() { if (this.buka && this.tahap === 'live' && (this.siap || this.galat)) { UG.kamera.henti(); this._nyalakan(); } },
      async jepret() {
        if (this.sibuk || !this.siap) return; this.sibuk = true;
        try {
          const depan = (UG.kamera.stream?.getVideoTracks()[0]?.getSettings?.().facingMode || this.facing) === 'user';
          this._rot = UG.posisiHp.putaranFoto(depan); this._frame = UG.kamera.ambilFrame(document.getElementById('ugVideo'));
          this._baris = [UG.clock.fmt() + ' WIB', ...(this._opt.baris || [])].filter(Boolean);
          await this.susun(); this.tahap = 'pratinjau'; UG.kamera.hentiTayang(); UG.kamera.hentiNanti();
        } catch (e) { this.galat = 'Gagal mengambil foto.'; } finally { this.sibuk = false; }
      },
      async susun() { this._blob = await UG.kamera.susun(this._frame, this._rot, this._baris); if (this.url) URL.revokeObjectURL(this.url); this.url = URL.createObjectURL(this._blob); },
      /** Cadangan bila sensor salah / tidak ada: putar 90° searah jarum jam. */
      async putar() { if (this.sibuk || !this._frame) return; this.sibuk = true; try { this._rot = (this._rot + 90) % 360; await this.susun(); } catch { this.galat = 'Gagal memutar foto.'; } finally { this.sibuk = false; } },
      /** Pratinjau ikut cara HP dipegang (seperti putar otomatis), supaya foto terlihat tegak oleh yang memegang. */
      /* WAJIB objek, bukan teks: :style berupa teks menimpa seluruh atribut style termasuk display:none dari x-show,
         sehingga begitu HP dimiringkan gambar pratinjau (kosong, hitam) muncul menutupi tampilan kamera. */
      gayaPratinjau() { return { transform: this.pegang ? `${this.pegang % 180 ? 'translate(-50%,-50%) ' : ''}rotate(${this.pegang}deg)` : '' }; },
      _tutup() { UG.posisiHp.henti(); UG.kamera.hentiTayang(); if (this._frame) this._frame.width = this._frame.height = 0; this._frame = null; this.buka = false; },
      async flip() { this.facing = this.facing === 'user' ? 'environment' : 'user'; await this._nyalakan(); },
      async ulang() { if (this.url) URL.revokeObjectURL(this.url); this.url = null; this.tahap = 'live'; await this._nyalakan(); },
      async pakai() {
        this.sibuk = true; const g = await UG.geo.cepat(this._geo); this.sibuk = false; // dulu menunggu GPS s.d. 12 dtk -> layar diam
        const r = this._res; this._res = null; this._tutup();
        r({ blob: this._blob, url: this.url, ...g, diambil: UG.clock.fmt() });
      },
      batal() { UG.kamera.henti(); this._tutup(); const r = this._res; this._res = null; if (this.url) URL.revokeObjectURL(this.url); r && r(null); },
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) Alpine.store('cam').pulih(); });
    UG.ambilFoto = (opt) => Alpine.store('cam').ambil(opt);
  });

  /** Susun FormData upload foto + GPS + idempotensi. */
  UG.formFoto = (hasil, nama, extra = {}) => {
    const f = new FormData();
    f.append(nama, hasil.blob, 'foto.jpg');
    if (hasil.lat != null) { f.append('lat', hasil.lat); f.append('lng', hasil.lng); f.append('akurasi', hasil.akurasi); }
    f.append('klien_diambil_at', hasil.diambil);
    Object.entries(extra).forEach(([k, v]) => v != null && f.append(k, v));
    return f;
  };
})();
