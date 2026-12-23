/* Urban Guard — aplikasi satpam (satu layar kontekstual). Aturan bisnis ada di SERVER; klien hanya menampilkan. */
document.addEventListener('alpine:init', () => {
  Alpine.data('satpam', () => ({
    UG, view: 'login', loading: false, busy: false, err: '', b: null, jamServer: '', now: new Date(), sheet: false, online: navigator.onLine,
    f: { username: '', password: '', tampil: false }, push: 'unsupported', vapid: null, installEvt: null, bunyi: UG.ui.bunyi.aktif,
    cek: null, cekErr: '', p: null, pf: { kondisi: 'AMAN', narasi: '', paket: 0 }, autoNext: localStorage.getItem('ug_auto') !== '0',
    st: null, stFoto: null, catat: false, catatan: '', perm: { camera: 'prompt', geolocation: 'prompt', notifications: 'default' },
    akhir: { inv: [], pos1: false, paket_masuk: 0, paket_diambil: 0, paket_sisa: 0, pintu_kamar_dibukakan: 0, jumlah_tamu: 0, kejadian: '', pesan: '', rak: null, rakUrl: null },
    kd: { jenis: 'HP_MATI', narasi: '' }, antre: 0, antreGagal: [], nl: null, nlPeriode: '', jadwal: [], notif: [], notifBaru: 0, _uuid: {}, _seen: {}, _gagal: 0, _sinkron: 0, tes: '',

    /* ---------- siklus hidup ---------- */
    async init() {
      await UG.init();
      window.addEventListener('ug:logout', (e) => { this.bersih(); this.err = e.detail?.pesan || ''; this.view = 'login'; });
      window.addEventListener('ug:unlock', () => { this.f.password = ''; this.err = ''; this.view = 'unlock'; });
      window.addEventListener('ug:cek', () => this.refresh());
      window.addEventListener('ug:antre', (e) => this.diAntre(e.detail || {}));
      this.antre = UG.antre.jumlah();
      window.addEventListener('online', () => { this.online = true; this.refresh(); });
      window.addEventListener('offline', () => (this.online = false));
      window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); this.installEvt = e; });
      document.addEventListener('visibilitychange', () => { if (!document.hidden) { UG.clock.sync(); this.refresh(); } });
      setInterval(() => { this.now = UG.clock.now(); this.jamServer = UG.clock.fmt(this.now).substring(11, 19) + ' WIB'; if (this.cek) this.cek.sisa = UG.clock.detikKe(this.cek.batas_at); }, 1000);
      setInterval(() => { if (!document.hidden && ['beranda', 'patroli'].includes(this.view) && !this.busy && !Alpine.store('cam').buka) this.refresh(true); }, 5000);
      this.push = UG.push.status(); this.cekIzin();
      UG.ui.navigasi({ diAkar: () => ['beranda', 'login', 'unlock'].includes(this.view), keAkar: () => { this.view = this.view === 'kendala' ? 'saya' : 'beranda'; this.p = null; this.refresh(true); } });
      UG.ui.tarikSegarkan({ aktif: () => ['beranda', 'jadwal', 'notif', 'nilai', 'saya'].includes(this.view), segarkan: () => (this.view === 'jadwal' ? this.bukaJadwal() : this.view === 'notif' ? this.bukaNotif() : this.view === 'nilai' ? this.muatNilai() : this.refresh()) });
      if (UG.store.token && UG.store.user && UG.store.user.peran !== 'SATPAM') { location.replace('/admin'); return; }
      if (UG.store.token) { this.view = 'beranda'; await this.refresh(); } else this.view = 'login';
    },
    bersih() { UG.store.token = null; UG.store.user = null; this.b = null; this.cek = null; this.p = null; this._seen = {}; },
    keluar() { UG.api('POST', 'auth/logout').catch(() => {}).finally(() => { this.bersih(); this.f.password = ''; this.view = 'login'; }); },
    ok(m) { UG.toast(m, 'ok'); }, bad(m) { UG.toast(m, 'bad', 6000); },
    uuidUntuk(k) { return (this._uuid[k] = this._uuid[k] || UG.uuid()); }, selesaiUuid(k) { delete this._uuid[k]; },

    /* ---------- login ---------- */
    async login() {
      this.loading = true; this.err = '';
      try {
        const r = await UG.api('POST', 'auth/login', { json: { username: this.f.username.trim().toLowerCase(), password: this.f.password, info_perangkat: (navigator.userAgentData?.platform || '') + ' ' + navigator.userAgent.substring(0, 120) } });
        if (r.device_token) UG.store.device = r.device_token;
        UG.store.token = r.token; UG.store.user = r.pengguna;
        if (r.pengguna.peran !== 'SATPAM') { location.replace('/admin'); return; } // satu pintu: admin/superadmin diarahkan ke panel
        this.f.password = ''; this.view = 'beranda';
        const me = await UG.api('GET', 'auth/me').catch(() => null); this.vapid = me?.vapid_public || null;
        await this.refresh();
      } catch (e) { this.err = e.pesan; this.f.password = ''; } finally { this.loading = false; }
    },
    async unlock() {
      this.loading = true; this.err = '';
      try { await UG.api('POST', 'auth/unlock', { json: { password: this.f.password } }); this.f.password = ''; this.view = 'beranda'; await this.refresh(); }
      catch (e) { this.err = e.pesan; this.f.password = ''; } finally { this.loading = false; }
    },

    /* ---------- beranda ---------- */
    async refresh(diam) {
      if (!UG.store.token) return;
      if (UG.antre.jumlah()) await UG.antre.kirim(); // FR-49: kirim dulu isian yang tertunda agar beranda sesuai
      try {
        const b = await UG.api('GET', 'satpam/beranda');
        this.online = true; this._gagal = 0;
        this.b = b; const adaCek = !!b.cek_kehadiran; this.cek = adaCek ? { ...b.cek_kehadiran } : null;
        if (this.cek) { this.cek.sisa = UG.clock.detikKe(this.cek.batas_at); if (!this._seen['cek' + this.cek.target_id]) { this._seen['cek' + this.cek.target_id] = 1; UG.ui.bunyi.peringatan('cek'); }
          const k = 'layar' + this.cek.target_id; // bukti: layar cek kehadiran sudah tampil di HP
          if (!document.hidden && !this._seen[k]) { this._seen[k] = 1; UG.api('POST', 'satpam/cek-kehadiran/' + this.cek.target_id + '/tampil', { json: {} }).catch(() => { delete this._seen[k]; }); } }
        this.sinkronPush();
        if (diam && Date.now() - (this._notifT || 0) < 30000) return; // penyegaran otomatis: angka lonceng cukup tiap 30 dtk (hemat kuota & baterai)
        this._notifT = Date.now();
        const n = await UG.api('GET', 'satpam/notifikasi').catch(() => null); if (n) this.notifBaru = n.belum_dibaca;
      } catch (e) { if (e.kode === 'OFFLINE') { if (++this._gagal >= 2) this.online = false; } else if (!diam && e.kode !== 'PASSWORD_REQUIRED') this.bad(e.pesan); }
    },
    get sisaSlot() { return this.b?.slot_berikutnya ? UG.clock.detikKe(this.b.slot_berikutnya.jam_lapor) : 0; },
    get progresSlot() { const s = this.sisaSlot; return s <= 0 ? 1 : Math.min(1, Math.max(0, 1 - s / 3600)); },
    get sisaCek() { return Math.max(0, this.cek?.sisa ?? 0); },
    get sisaPatroli() { return this.p?.batas_selesai_at ? UG.clock.detikKe(this.p.batas_selesai_at) : 0; },
    posLabel: (k) => String(k || '').replace(/^POS(\d)/i, 'Pos $1'),
    get statusDiri() { if (!this.b) return ''; if (this.b.status_diri) return this.labelStatus(this.b.status_diri); return this.b.jadwal && this.b.jadwal.status === 'TERJADWAL' ? 'BELUM ABSEN' : 'TIDAK BERTUGAS'; },
    namaShift: (k) => ({ L: 'Long', P: 'Pagi', M: 'Malam' }[k] || k || ''),
    labelStatus: (s) => ({ STANDBY: 'JAGA POS', PATROLI: 'SEDANG PATROLI', DI_LUAR_POS: 'DI LUAR POS' }[s] || 'TIDAK BERTUGAS'),
    /** Penjelasan singkat di bawah tombol besar: apa yang akan terjadi bila ditekan. */
    subAksi(a) {
      const d = a.data || {};
      return {
        CEK_KEHADIRAN: 'Swafoto sekarang, sebelum waktu habis',
        ABSEN_MASUK: 'Swafoto berseragam di pos',
        MULAI_PATROLI: 'Patroli pukul ' + (d.jam || '') + ' · foto tiap titik sambil keliling',
        LANJUT_PATROLI: 'Patroli sedang berjalan · lanjutkan foto',
        TERIMA_SERAH_TERIMA: 'Baca catatan dari petugas sebelumnya',
        KIRIM_LAPORAN_AKHIR: 'Ringkasan shift · sesudah ini boleh pulang',
        ABSEN_PULANG: 'Swafoto, lalu selesai. Terima kasih!',
      }[a.kode] || '';
    },
    /* ---------- tugas shift: semua tombol tampil, yang belum waktunya terkunci ---------- */
    /** Pengguna yang login (foto dari beranda terbaru agar ganti foto oleh Superadmin langsung terlihat). */
    get me() { const u = UG.store.user || {}, p = this.b?.pengguna; return { id: p?.id ?? u.id, nama: p?.nama || u.nama || '', foto: p ? p.foto : u.foto }; },
    get tugasAktifSemua() { return (this.b?.tugas || []).filter((t) => t.status === 'AKTIF'); },
    get tugasAktif() { return (this.b?.tugas || []).find((t) => t.status === 'AKTIF') || null; },
    get tugasTunggu() { return (this.b?.tugas || []).find((t) => t.status === 'TUNGGU') || null; },
    get tugasBerikut() { const n = this.now; return (this.b?.tugas || []).find((t) => t.status === 'NANTI' && t.buka_at && UG.clock.parse(t.buka_at) > n) || null; },
    get tugasSelesai() { return (this.b?.tugas || []).filter((t) => t.status === 'SELESAI').length; },
    sisaTugas(t) { this.now; return Math.max(0, UG.clock.detikKe(t.buka_at)); },
    sisaBuka(t) { this.now; return Math.max(0, UG.clock.detikKe(t.data?.buka_otomatis_at)); },
    labelTombol: (t) => ({ ABSEN_MASUK: 'ABSEN MASUK', MULAI_PATROLI: 'MULAI PATROLI', LANJUT_PATROLI: 'LANJUTKAN PATROLI', TERIMA_SERAH_TERIMA: 'CEK & TERIMA SERAH TERIMA', KIRIM_LAPORAN_AKHIR: 'KIRIM LAPORAN AKHIR', ABSEN_PULANG: 'ABSEN PULANG' }[t.kode] || t.label),
    ketKanan(t) { return { SELESAI: t.selesai_at ? UG.clock.jam(t.selesai_at) : 'Selesai', AKTIF: 'Sekarang', NANTI: t.jam ? 'Pukul ' + t.jam : '', TERKUNCI: 'Terkunci', TUNGGU: 'Tunggu giliran', TERLEWAT: 'Terlewat' }[t.status] || ''; },
    ketTugas(t) {
      if (t.status === 'AKTIF') return t.kode === 'ABSEN_PULANG' && t.data?.tanpa_laporan_akhir ? 'Laporan akhir belum dikirim.' : '';
      if (t.status === 'SELESAI') return t.alasan || '';
      if (t.status === 'TUNGGU') return ''; // rinciannya sudah di kartu SEKARANG
      const m = /^Terbuka pukul \d\d:\d\d(?: \((.*)\))?$/.exec(t.alasan || ''); // jam sudah tampil di kanan: cukup info tambahannya
      if (m) return m[1] ? m[1].charAt(0).toUpperCase() + m[1].slice(1) : '';
      return t.alasan || '';
    },
    tglIndo: (t) => new Date(t + 'T00:00:00+07:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long' }),
    warna: (k) => ({ ABSEN_MASUK: 'gb-ok', ABSEN_PULANG: 'gb-main', MULAI_PATROLI: 'gb-info', LANJUT_PATROLI: 'gb-info', TERIMA_SERAH_TERIMA: 'gb-warn', KIRIM_LAPORAN_AKHIR: 'gb-main' }[k] || 'gb-main'),
    ikon: (k) => '#i-' + ({ ABSEN_MASUK: 'camera', ABSEN_PULANG: 'logout', MULAI_PATROLI: 'play', LANJUT_PATROLI: 'play', TERIMA_SERAH_TERIMA: 'file', KIRIM_LAPORAN_AKHIR: 'send', CEK_KEHADIRAN: 'pin' }[k] || 'check'),

    /** Bungkus aksi: cegah klik ganda, tampilkan galat server apa adanya, segarkan beranda. */
    async jalan(fn) {
      if (this.busy) return; this.busy = true;
      try { return await fn(); } catch (e) { if (e && e.pesan) this.bad(e.pesan); else if (e && e.name !== 'AbortError') console.error(e); }
      finally { this.busy = false; await this.refresh(true); }
    },
    async aksi(a) {
      return this.jalan(async () => {
        const d = a.data, nama = UG.store.user?.nama || '', pos = this.b.jadwal?.pos?.kode || '';
        switch (a.kode) {
          case 'ABSEN_MASUK': case 'ABSEN_PULANG': {
            const masuk = a.kode === 'ABSEN_MASUK';
            if (masuk && this.notifMati && this.b.notif_hp.wajib) { await this.aktifkanPush(); if (this.notifMati) return; }
            if (!masuk && d.tanpa_laporan_akhir && !(await UG.konfirmasi({ judul: 'Laporan akhir belum dikirim', pesan: 'Sebaiknya tekan KIRIM LAPORAN AKHIR dulu. Kalau tetap pulang, laporan akhir tercatat tidak dikirim.', ya: 'Tetap absen pulang', tidak: 'Kembali', bahaya: true }))) return;
            const h = await UG.ambilFoto({ judul: masuk ? 'Absen masuk' : 'Absen pulang', petunjuk: 'Swafoto berseragam', depan: true, baris: [nama + ' · ' + pos, masuk ? 'ABSEN MASUK' : 'ABSEN PULANG'] });
            if (!h) return;
            const k = a.kode + (d.jadwal_id || '');
            const r = await UG.api('POST', masuk ? 'satpam/absen/masuk' : 'satpam/absen/pulang', { form: UG.formFoto(h, 'foto', { jadwal_id: d.jadwal_id, klien_uuid: this.uuidUntuk(k) }) });
            this.selesaiUuid(k);
            this.ok(masuk ? (r.status_waktu === 'TEPAT_WAKTU' ? 'Absen masuk tercatat.' : 'Absen masuk tercatat (terlambat ' + r.menit_terlambat + ' mnt).') : 'Absen pulang tercatat. Selamat beristirahat.');
            return;
          }
          case 'MULAI_PATROLI': { const r = await UG.api('POST', 'satpam/patroli/mulai', { json: { slot_id: d.slot_id } }); this.bukaPatroli(r); return; }
          case 'LANJUT_PATROLI': this.bukaPatroli(await UG.api('GET', 'satpam/patroli/' + d.patroli_id)); return;
          case 'TERIMA_SERAH_TERIMA': await this.bukaTerima(); return;
          case 'KIRIM_LAPORAN_AKHIR': this.akhir = { inv: (d.inventaris || []).map((b) => ({ ...b, kondisi: null, catatan: '' })), pos1: true /* paket wajib di semua pos */, paket_masuk: 0, paket_diambil: 0, paket_sisa: 0, pintu_kamar_dibukakan: 0, jumlah_tamu: 0, kejadian: '', pesan: '', rak: null, rakUrl: null }; this.view = 'akhir'; return;
          case 'CEK_KEHADIRAN': await this._cekRespons(); return; // tanpa jalan() bersarang
        }
      });
    },

    /* ---------- cek kehadiran ---------- */
    cekRespons() { return this.jalan(() => this._cekRespons()); },
    async _cekRespons() {
      this.cekErr = '';
      const h = await UG.ambilFoto({ judul: 'Cek kehadiran', petunjuk: 'Swafoto di lokasi Anda sekarang', depan: true, baris: [UG.store.user?.nama + ' · CEK KEHADIRAN'] });
      if (!h) return;
      try { await UG.api('POST', 'satpam/cek-kehadiran/' + this.cek.target_id + '/respons', { form: UG.formFoto(h, 'foto', { klien_uuid: this.uuidUntuk('cek' + this.cek.target_id) }) }); this.selesaiUuid('cek' + this.cek.target_id); this.cek = null; this.ok('Kehadiran terverifikasi. Terima kasih.'); }
      catch (e) { this.cekErr = e.pesan; if (e.status === 410 || e.status === 409) this.cek = null; throw e; }
    },

    /* ---------- patroli terpandu ---------- */
    bukaPatroli(p) { this.p = this.gabungAntre(p); this.pf = { kondisi: p.kondisi || 'AMAN', narasi: '', paket: 0 }; this.view = 'patroli'; this.gulirChip(); },

    /* ---------- FR-49 mode sinyal lemah ---------- */
    /** Tampilkan foto patroli yang masih di antrean HP sebagai sudah diambil (ditandai "tertunda"). */
    gabungAntre(p) {
      if (!p) return p;
      const q = UG.antre.milikSaya().filter((x) => x.kunci === 'patroli:' + p.id);
      if (!q.length) return p;
      const titik = p.titik.map((t) => ({ ...t })); const temuan = [...p.foto_temuan];
      q.forEach((x) => { if (x.meta.titik_id) { const t = titik.find((y) => y.id === x.meta.titik_id); if (t) { t.terfoto = true; t.tertunda = true; } } else if (x.meta.jenis === 'TEMUAN') temuan.push({ id: 'q' + x.id, jenis: 'TEMUAN', tertunda: true }); });
      const terisi = titik.filter((t) => t.terfoto).length;
      return { ...p, titik, foto_temuan: temuan, terisi, siap_selesai: terisi === titik.length && titik.length > 0, tertunda: q.length };
    },
    diAntre(d) {
      this.antre = UG.antre.jumlah(); this.antreGagal = UG.antre.gagal.filter((x) => x.uid === UG.store.user?.id);
      if (d.gagal) this.bad('Data tertunda ditolak server: ' + d.gagal.label + ' — ' + (d.pesan || '') );
      if (d.terkirim && !this.antre) this.ok('Semua data tertunda sudah terkirim.');
      if (d.terkirim && this.view === 'patroli' && this.p && d.terkirim.kunci === 'patroli:' + this.p.id && d.hasil?.titik) this.p = this.gabungAntre(d.hasil);
    },
    kirimAntre() { return UG.antre.kirim().then((n) => { this.refresh(true); if (!n && this.antre) this.bad('Belum ada sinyal. Data tetap aman di HP dan akan dikirim otomatis.'); }); },
    get idxNext() { return this.p ? this.p.titik.findIndex((t) => !t.terfoto) : -1; },
    get cur() { return this.p ? (this.p.titik[this.idxNext] || null) : null; },
    /** Semua barang inventaris sudah dicek (kurang/rusak wajib catatan). */
    get invSiap() { return (this.akhir.inv || []).every((b) => b.kondisi && (b.kondisi === 'LENGKAP' || (b.catatan || '').trim().length >= 3)); },
    get butuhPaket() { return !!this.b?.jadwal?.pos; }, // keranjang paket di Pos 1 & Pos 2
    get bisaKirimPatroli() { return !this.alasanPatroli; },
    get alasanPatroli() {
      if (!this.p) return 'Memuat…';
      if (!this.p.siap_selesai) return 'Masih ada ' + (this.p.total - this.p.terisi) + ' titik foto yang belum diambil.';
      if (this.pf.kondisi === 'ADA_TEMUAN') { if (this.pf.narasi.trim().length < 20) return 'Narasi temuan minimal 20 karakter.'; if (!this.p.foto_temuan.length) return 'Tambahkan minimal 1 foto temuan.'; }
      return '';
    },
    toggleAuto() { this.autoNext = !this.autoNext; localStorage.setItem('ug_auto', this.autoNext ? '1' : '0'); },
    gulirChip() { this.$nextTick?.(() => { const el = this.$refs.chips?.children[this.idxNext >= 0 ? this.idxNext : 0]; el?.scrollIntoView?.({ inline: 'center', block: 'nearest', behavior: 'smooth' }); }); },
    async titikKlik(t, i) {
      if (t.terfoto && !(await UG.konfirmasi({ judul: 'Ulangi foto titik ' + (i + 1) + '?', pesan: t.nama_titik, ya: 'Ulangi' }))) return;
      return this.fotoTitik(t, i, false);
    },
    async fotoTitik(t, i, lanjut = true) {
      if (!t) return;
      const ok = await this.jalan(async () => {
        const swa = /^Swafoto/i.test(t.nama_titik);
        const h = await UG.ambilFoto({ judul: (i + 1) + ' dari ' + this.p.total + ' · ' + t.nama_titik, petunjuk: t.unit_kode ? 'Foto tampak depan unit ' + t.unit_kode : (swa ? 'Swafoto berseragam' : 'Foto area'), depan: swa, baris: [UG.store.user?.nama + ' · ' + (this.b?.jadwal?.pos?.kode || ''), t.nama_titik + (t.unit_kode ? ' (' + t.unit_kode + ')' : '')] });
        if (!h) return false;
        const r = await UG.api('POST', 'satpam/patroli/' + this.p.id + '/foto', { form: UG.formFoto(h, 'foto', { titik_id: t.id, klien_uuid: UG.uuid() }), batasMs: 10000, antre: { label: 'Foto ' + t.nama_titik, kunci: 'patroli:' + this.p.id, meta: { titik_id: t.id } } });
        if (r.tertunda) { this.p = this.gabungAntre(this.p); UG.toast('Tanpa sinyal: foto disimpan di HP, dikirim otomatis nanti.', 'warn', 3500); } else this.p = this.gabungAntre(r);
        return true;
      });
      this.gulirChip();
      if (ok && lanjut && this.autoNext && this.idxNext >= 0 && this.view === 'patroli') setTimeout(() => this.fotoTitik(this.cur, this.idxNext), 350); // kamera terbuka lagi
    },
    fotoTemuan() {
      return this.jalan(async () => {
        const h = await UG.ambilFoto({ judul: 'Foto temuan', petunjuk: 'Foto yang menunjukkan temuan', baris: [UG.store.user?.nama + ' · TEMUAN'] });
        if (!h) return;
        const r = await UG.api('POST', 'satpam/patroli/' + this.p.id + '/foto', { form: UG.formFoto(h, 'foto', { jenis: 'TEMUAN', klien_uuid: UG.uuid() }), batasMs: 10000, antre: { label: 'Foto temuan', kunci: 'patroli:' + this.p.id, meta: { jenis: 'TEMUAN' } } });
        this.p = this.gabungAntre(r.tertunda ? this.p : r); if (r.tertunda) UG.toast('Tanpa sinyal: foto temuan disimpan di HP.', 'warn', 3500);
        this.pf.kondisi = 'ADA_TEMUAN';
      });
    },
    selesaiPatroli() {
      return this.jalan(async () => {
        const k = 'sel' + this.p.id;
        const r = await UG.api('POST', 'satpam/patroli/' + this.p.id + '/selesai', { json: { kondisi: this.pf.kondisi, narasi: this.pf.narasi, paket_belum_diambil: this.butuhPaket ? this.pf.paket : undefined, klien_uuid: this.uuidUntuk(k) }, batasMs: 10000, antre: { label: 'Laporan patroli', kunci: 'patroli:' + this.p.id, meta: { selesai: true } } });
        this.selesaiUuid(k); this.p = null; this.view = 'beranda';
        if (r.tertunda) { UG.toast('Tanpa sinyal: laporan patroli disimpan di HP dan terkirim otomatis saat ada sinyal (dengan jam saat ini).', 'warn', 7000); return; }
        this.ok('Patroli selesai, laporan terkirim' + (r.status_waktu === 'TERLAMBAT' ? ' (terlambat ' + r.menit_terlambat + ' mnt).' : '. Terima kasih!'));
      });
    },

    /* ---------- serah terima ---------- */
    fotoRak() {
      return this.jalan(async () => {
        const h = await UG.ambilFoto({ judul: 'Foto rak paket', petunjuk: 'Pastikan seluruh rak terlihat', baris: [UG.store.user?.nama + ' · RAK PAKET'] });
        if (h) { this.akhir.rak = h; this.akhir.rakUrl = h.url; }
      });
    },
    kirimAkhir() {
      return this.jalan(async () => {
        const a = this.akhir, extra = { jumlah_tamu: a.jumlah_tamu, kejadian: a.kejadian, pesan: a.pesan, klien_uuid: this.uuidUntuk('akhir') };
        if (a.inv.length) extra.inventaris = JSON.stringify(a.inv.map((b) => ({ id: b.id, kondisi: b.kondisi, catatan: b.catatan })));
        if (a.pos1) Object.assign(extra, { paket_masuk: a.paket_masuk, paket_diambil: a.paket_diambil, paket_sisa: a.paket_sisa, pintu_kamar_dibukakan: a.pintu_kamar_dibukakan });
        const f = a.pos1 ? UG.formFoto(a.rak, 'foto_rak', extra) : Object.entries(extra).reduce((x, [k, v]) => (v != null && x.append(k, v), x), new FormData());
        await UG.api('POST', 'satpam/serah-terima', { form: f }); this.selesaiUuid('akhir'); this.view = 'beranda';
        this.ok('Laporan akhir terkirim. Sekarang tekan ABSEN PULANG.');
      });
    },
    async bukaTerima() {
      const r = await UG.api('GET', 'satpam/serah-terima'); this.st = r.sebagai_baru; this.catat = false; this.catatan = ''; this.stFoto = null;
      if (!this.st) { this.bad('Tidak ada serah terima yang menunggu.'); return; }
      this.view = 'terima'; if (this.st.foto_rak_berkas_id) this.stFoto = await UG.blobUrl(this.st.foto_rak_berkas_id);
    },
    konfirmasi(status) {
      return this.jalan(async () => { await UG.api('POST', 'satpam/serah-terima/' + this.st.id + '/konfirmasi', { json: { status, catatan: this.catatan } }); this.view = 'beranda'; this.ok('Serah terima diterima. Selamat bertugas!'); });
    },

    /* ---------- nilai & temuan saya (PRD §13) ---------- */
    angka: (n) => (Math.round(+n * 100) / 100).toLocaleString('id-ID'),
    warnaKat: (k) => ({ A: 'ok', B: 'info', C: 'warn', D: 'bad' }[k] || ''),
    tglJam: (s) => (s ? new Date(s.replace(' ', 'T') + '+07:00').toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' }) : ''),
    async bukaNilai() { this.view = 'nilai'; await this.muatNilai(); },
    async muatNilai() {
      try { this.nl = await UG.api('GET', 'satpam/nilai' + (this.nlPeriode ? '?periode=' + this.nlPeriode : '')); this.nlPeriode = this.nl.nilai.periode; }
      catch (e) { if (e.pesan) this.bad(e.pesan); }
    },
    async ajukanKlarifikasi(t) {
      const n = await UG.isian({ judul: 'Klarifikasi: ' + t.kode, label: 'Jelaskan apa yang terjadi (minimal 10 huruf). General Manager akan memutuskan.', min: 10, ya: 'Kirim klarifikasi', multiline: true });
      if (n === null) return;
      return this.jalan(async () => { await UG.api('POST', 'satpam/temuan/' + t.id + '/klarifikasi', { json: { narasi: n } }); this.ok('Klarifikasi terkirim. Tunggu keputusan General Manager.'); await this.muatNilai(); });
    },

    /* ---------- kendala, jadwal, notifikasi ---------- */
    bukaKendala() { this.kd = { jenis: 'HP_MATI', narasi: '' }; this.view = 'kendala'; },
    kirimKendala() { return this.jalan(async () => { const r = await UG.api('POST', 'satpam/kendala', { json: { ...this.kd, klien_uuid: this.uuidUntuk('kendala') }, batasMs: 20000, antre: { label: 'Kendala', kunci: 'kendala' } }); this.selesaiUuid('kendala'); this.view = 'beranda'; if (r.tertunda) UG.toast('Tanpa sinyal: kendala disimpan di HP dan terkirim otomatis.', 'warn', 5000); else this.ok('Kendala terkirim ke Superadmin.'); }); },
    async bukaJadwal() { this.jadwal = await UG.api('GET', 'satpam/jadwal').catch(() => []); this.view = 'jadwal'; },
    waktuNotif(dt) {
      if (!dt) return ''; const d = UG.clock.parse(dt), n = UG.clock.now(); const menit = Math.round((n - d) / 60000);
      if (menit < 1) return 'baru saja'; if (menit < 60) return menit + ' mnt lalu';
      const hari = (t) => t.toLocaleDateString('id-ID', { timeZone: 'Asia/Jakarta' });
      const jam = dt.substring(11, 16).replace(':', '.');
      if (hari(d) === hari(n)) return jam;
      return d.toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'Asia/Jakarta' }) + ' ' + jam;
    },
    bersihkanNotif() {
      return this.jalan(async () => { const r = await UG.api('POST', 'satpam/notifikasi/bersihkan', { json: {} }); this.notif = []; this.notifBaru = 0; this.ok(r.dihapus ? 'Notifikasi dibersihkan.' : 'Tidak ada notifikasi.'); });
    },
    async bukaNotif() { const n = await UG.api('GET', 'satpam/notifikasi').catch(() => null); this.notif = n?.daftar || []; this.view = 'notif'; UG.api('POST', 'satpam/notifikasi/baca').then(() => (this.notifBaru = 0)).catch(() => {}); },

    /* ---------- panduan awal: izin kamera, lokasi, notifikasi, pasang ---------- */
    async cekIzin() {
      for (const n of ['camera', 'geolocation']) { try { const s = await navigator.permissions.query({ name: n }); this.perm[n] = s.state; s.onchange = () => (this.perm[n] = s.state); } catch { /* tidak didukung */ } }
      this.perm.notifications = 'Notification' in window ? Notification.permission : 'unsupported';
    },
    get onb() {
      return [
        { k: 'camera', t: 'Kamera', d: 'Untuk absen, patroli, dan cek kehadiran', ok: this.perm.camera === 'granted', a: async () => { try { const s = await navigator.mediaDevices.getUserMedia({ video: true }); s.getTracks().forEach((x) => x.stop()); } catch { this.bad('Izin kamera ditolak. Aktifkan lewat ikon gembok di Chrome.'); } this.cekIzin(); } },
        { k: 'geo', t: 'Lokasi (GPS)', d: 'Untuk memverifikasi Anda berada di area', ok: this.perm.geolocation === 'granted', a: async () => { const g = await UG.geo.get(); if (g.galat) this.bad(g.galat + '. Aktifkan lewat ikon gembok di Chrome.'); this.cekIzin(); } },
        { k: 'notif', t: 'Notifikasi', d: 'Agar cek kehadiran tidak terlewat', ok: this.perm.notifications === 'granted' || this.perm.notifications === 'unsupported', a: () => this.aktifkanPush() },
      ];
    },
    get onbSelesai() { return this.onb.every((o) => o.ok) || localStorage.getItem('ug_onb') === '1'; },
    /** Notifikasi HP ini belum aktif menurut server (dan tidak dikecualikan Superadmin). */
    get notifMati() { const n = this.b?.notif_hp; return !!n && n.tersedia && !n.aktif && !n.dikecualikan; },
    /** Diam-diam: tiap aplikasi dibuka, dan tiap menit selama server menganggap mati, langganan push diperiksa & diperbaiki. */
    async sinkronPush() {
      const n = this.b?.notif_hp; if (!n?.tersedia || Date.now() - this._sinkron < (n.aktif ? 6 * 3600e3 : 60e3)) return;
      this._sinkron = Date.now(); this.push = UG.push.status();
      try {
        if (this.push === 'granted') { if (!this.vapid) this.vapid = (await UG.api('GET', 'auth/me')).vapid_public; await UG.push.daftar(this.vapid, 'satpam/push/subscribe'); if (this.b?.notif_hp) this.b.notif_hp.aktif = true; }
        else if (n.aktif) { await UG.api('POST', 'satpam/push/lepas', { json: {} }); if (this.b?.notif_hp) this.b.notif_hp.aktif = false; } // izin dicabut di HP
      } catch { /* dicoba lagi pada penyegaran berikutnya */ }
    },
    /** Kirim push sungguhan lalu tunggu bukti tampil dari HP ini. */
    async tesNotif() {
      if (this.tes === 'tunggu') return; this.tes = 'tunggu';
      try {
        const r = await UG.api('POST', 'satpam/push/tes', { json: {} });
        for (let i = 0; i < 12; i++) {
          await new Promise((s) => setTimeout(s, 1500));
          const s = await UG.api('GET', 'satpam/push/status').catch(() => null);
          if (s?.terakhir_tampil_at && s.terakhir_tampil_at >= r.sejak) { this.tes = 'ok'; return; }
        }
        this.tes = 'gagal';
      } catch (e) { this.tes = ''; this.bad(e.pesan || 'Tes gagal. Coba lagi.'); }
    },
    async aktifkanPush() {
      try { if (!this.vapid) this.vapid = (await UG.api('GET', 'auth/me')).vapid_public; await UG.push.aktifkan(this.vapid, 'satpam/push/subscribe'); if (this.b?.notif_hp) this.b.notif_hp.aktif = true; this.ok('Notifikasi aktif.'); }
      catch (e) { this.bad(e.pesan || 'Gagal mengaktifkan notifikasi.'); } finally { this.push = UG.push.status(); this.cekIzin(); }
    },
    async pasang() { if (!this.installEvt) return; this.installEvt.prompt(); await this.installEvt.userChoice; this.installEvt = null; this.sheet = false; },
  }));
});
