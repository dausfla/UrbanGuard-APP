/* Urban Guard — panel Admin/Superadmin. Semua hak akses ditegakkan SERVER; menu hanya kemudahan. */
document.addEventListener('alpine:init', () => {
  const SEMUA = [
    { k: 'dashboard', t: 'Dashboard', s: 'Beranda', i: 'grid' }, { k: 'jadwal', t: 'Jadwal', s: 'Jadwal', i: 'calendar' },
    { k: 'penilaian', t: 'Penilaian Kinerja', s: 'Nilai', i: 'award' }, { k: 'sanksi', t: 'Sanksi & SP', s: 'SP', i: 'alert', su: true }, { k: 'tinjauan', t: 'Antrean Tinjauan', s: 'Tinjauan', i: 'shield' }, { k: 'foto', t: 'Foto per Unit', s: 'Foto', i: 'image' },
    { k: 'riwayat', t: 'Riwayat', s: 'Riwayat', i: 'file' }, { k: 'cek', t: 'Cek Kehadiran', s: 'Cek', i: 'pin' }, { k: 'arsip', t: 'Arsip', s: 'Arsip', i: 'box', su: true },
    { k: 'pengguna', t: 'Pengguna', s: 'Pengguna', i: 'users', su: true }, { k: 'rute', t: 'Rute & Unit', s: 'Rute', i: 'pin', su: true }, { k: 'inventaris', t: 'Inventaris Pos', s: 'Inventaris', i: 'box', su: true },
    { k: 'katalog', t: 'Katalog Temuan', s: 'Poin', i: 'file', su: true }, { k: 'pengaturan', t: 'Pengaturan', s: 'Atur', i: 'sliders', su: true },
  ];
  /** Menu dikelompokkan: 5 grup, sub-menu tampil sebagai tab di atas konten. */
  const GRUP_MENU = [
    { k: 'beranda', t: 'Beranda', i: 'grid', tabs: ['dashboard'] },
    { k: 'kinerja', t: 'Kinerja', i: 'award', tabs: ['penilaian', 'sanksi', 'tinjauan'] },
    { k: 'bukti', t: 'Bukti', i: 'image', tabs: ['riwayat', 'foto', 'cek', 'arsip'] },
    { k: 'tim', t: 'Tim', i: 'users', tabs: ['jadwal', 'pengguna'] },
    { k: 'atur', t: 'Atur', i: 'sliders', tabs: ['rute', 'inventaris', 'katalog', 'pengaturan'] },
  ];
  const FILTER_INBOX = [{ k: 'semua', t: 'Semua' }, { k: 'tinjau', t: 'Tinjauan' }, { k: 'klar', t: 'Klarifikasi' }, { k: 'sp', t: 'SP' }, { k: 'kendala', t: 'Kendala' }];
  const LS_TUTUP = 'ug_adm_inbox_tutup';
  const bacaTutup = () => { try { return JSON.parse(localStorage.getItem(LS_TUTUP) || '{}'); } catch { return {}; } };
  /** Catatan sekali ketuk (catatan Superadmin opsional, keputusan PO 29 Nov 2026). */
  const CATATAN = {
    reset: ['Ganti HP', 'HP rusak / hilang'],
    keputusan: ['Bukti cukup', 'Klarifikasi diterima', 'Pelanggaran pertama', 'Salah catat'],
  };
  const GRUP = { notifikasi: 'Notifikasi', absen: 'Absensi', patroli: 'Patroli', laporan: 'Laporan', serah_terima: 'Serah terima', cek_kehadiran: 'Cek kehadiran', sesi: 'Sesi & keamanan', login: 'Sesi & keamanan', keamanan: 'Sesi & keamanan', foto: 'Foto', arsip: 'Arsip', penilaian: 'Penilaian', offline: 'Mode sinyal lemah' };

  Alpine.data('admin', () => ({
    ar: { data: null, periode: '', hapus: null, _t: null }, UG, CATATAN, GRUP_MENU, FILTER_INBOX, ad: null, cari: '', ibF: 'semua', ib: { pergi: {}, tutup: bacaTutup() }, tema: UG.ui?.tema?.label?.() || '', view: 'boot', loading: false, err: '', f: { username: '', password: '', tampil: false }, user: null, tab: 'dashboard', jam: '', msg: { err: '' }, zoom: null, menu: false, memuat: false,
    d: null, nl: { periode: '', data: null, detail: null, form: { buka: false, err: '' }, kep: { buka: false, t: null, aksi: 'TETAP', poin: '', alasan: '', err: '' } }, jd: { bulan: new Date().toISOString().substring(0, 7), g: null, sel: null, berkas: null, tampilPeringatan: false }, units: [], fu: { unit: '', dari: '', sampai: '', hasil: null },
    rw: { jenis: 'absensi', rentang: 'hari', tanggal: '', cari: '', batal: false, info: null, data: [], pat: null, jejak: null }, ek: { buka: false, preset: 'periode', dari: '', sampai: '', pengguna_id: '', satpam: [], err: '' }, rf: { buka: false, mode: 'tambah', jenis: '', row: null, fields: [], v: {}, awal: {}, opsi: {}, err: '' }, tj: null, cekRiwayat: [], ck: { siap: [], preset: 'periode', dari: '', sampai: '', pengguna_id: '', stat: null }, sk: null, skf: { pengguna_id: '', batal: false }, spf: { buka: false, pengguna_id: '', tingkat: 'TEGURAN_LISAN', tanggal: '', nomor: '', potongan_gaji_persen: '', potongManual: false, alasan: '', temuan_id: null, periode_penilaian: null, temuan_ids: null, rek: null, surat: null, err: '' }, spd: null, pengguna: [], pf: { cari: '', peran: '', status: '' }, pg: { buka: false, id: null, nama: '', username: '', no_hp: '', peran: 'SATPAM', peranAsli: null, password: '', err: '' }, pd: null, ps: null, ca: [], rute: null, rt: { buka: false, id: null, pos_id: null, pos: '', tipe: 'UNIT', kode_unit: '', nama: '', unit: false, err: '' }, kat: null, kf: { buka: false, id: null, kode: '', nama: '', poin: 0, tingkat: 'RINGAN', aspek: '', aktif: 1, usulan: 1, konfirmasi: false, alasan: '', err: '' },

    get tabs() { return SEMUA.filter((t) => !t.su || this.user?.peran === 'SUPERADMIN'); },
    get grupAktif() { return GRUP_MENU.find((g) => g.tabs.includes(this.tab)) || GRUP_MENU[0]; },
    labelTab(k) { return { dashboard: 'Beranda', penilaian: 'Penilaian', sanksi: 'Sanksi & SP', tinjauan: 'Tinjauan', riwayat: 'Riwayat', foto: 'Foto per Unit', cek: 'Cek Kehadiran', arsip: 'Arsip', jadwal: 'Jadwal', pengguna: 'Pengguna', rute: 'Rute & Unit', inventaris: 'Inventaris Pos', katalog: 'Katalog Temuan', pengaturan: 'Pengaturan' }[k] || k; },
    jmlGrup(g) { return g.k === 'beranda' ? this.inboxAktif.length : (g.k === 'kinerja' ? this.jmlTinjauan : 0); },
    /* ---- pencarian cepat: menu + satpam ---- */
    get hasilCari() {
      const q = this.cari.trim().toLowerCase(); if (!q) return [];
      const menu = SEMUA.map((t) => ({ k: 'm:' + t.k, t: this.labelTab(t.k), s: (GRUP_MENU.find((g) => g.tabs.includes(t.k)) || {}).t || '', i: t.i, tab: t.k })).filter((x) => (x.t + ' ' + x.s).toLowerCase().includes(q));
      const orang = (this.d?.nilai?.satpam || []).filter((n) => n.nama.toLowerCase().includes(q)).map((n) => ({ k: 'u:' + n.pengguna_id, t: n.nama, s: 'Nilai ' + this.angka(n.total), i: 'user', uid: n.pengguna_id }));
      return orang.concat(menu).slice(0, 8);
    },
    pilihCari(h) { this.cari = ''; if (h.uid) { this.buka('penilaian'); this.bukaNilai(h.uid); } else this.buka(h.tab); },
    /* ---- beranda: kotak masuk "Perlu tindakan" ---- */
    get inboxAktif() { return (this.d?.inbox || []).filter((x) => !this.ib.tutup[x.kunci]); },
    get inboxTampil() { return this.inboxAktif.filter((x) => this.ibF === 'semua' || x.tipe === this.ibF); },
    jmlInbox(k) { return k === 'semua' ? this.inboxAktif.length : this.inboxAktif.filter((x) => x.tipe === k).length; },
    get jmlWajar() { return this.inboxAktif.filter((x) => this.wajar(x)).length; },
    wajar: (x) => x.tipe === 'tinjau' && (x.sub === 'absensi' || x.sub === 'cek') && x.jarak_m != null && x.jarak_m <= 300,
    get terbaik() { const a = [...(this.d?.nilai?.satpam || [])].sort((x, y) => y.total - x.total || x.jumlah_temuan - y.jumlah_temuan || y.laporan_tepat - x.laporan_tepat); return a[0] || null; },
    get slotBerikut() { const now = UG.clock.now(); return (this.d?.slot || []).find((s) => s.status === 'MENUNGGU' && UG.clock.parse(s.jam_lapor) > now) || null; },
    get namaDepan() { const n = (this.user?.nama || '').replace(/\s*\(.*\)$/, '').trim(); return n.split(/\s+/)[0] || 'Superadmin'; },
    get ringkasHari() {
      const t = this.tglPanjang(UG.clock.fmt().substring(0, 10)); if (!this.d) return t;
      const n = this.inboxAktif.length; return t + ' · ' + this.bertugas + ' petugas bertugas · ' + (n ? n + ' hal perlu dicek' : 'semua beres');
    },
    get rentangMinggu() { const h = this.d?.minggu?.hari || []; if (!h.length) return ''; const f = (t) => +t.substring(8, 10) + ' ' + ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][+t.substring(5, 7)]; return f(h[0].tanggal) + ' – ' + f(h[h.length - 1].tanggal); },
    tinggiBar(h, j) { const n = h.tepat + h.telat + h.mangkir; if (!n) return 2; const v = j === 'a' ? h.tepat : h.telat + h.mangkir; return v ? Math.max(6, Math.round(100 * v / n)) : 2; },
    persen: (a, b) => (b ? Math.round(100 * a / b) : 0),
    sisaKe(t) { const d = Math.max(0, Math.round((UG.clock.parse(t) - UG.clock.now()) / 60000)); return d < 60 ? d + ' mnt lagi' : Math.floor(d / 60) + ' j ' + (d % 60) + ' m lagi'; },
    get pengingat() {
      const n = this.d?.nilai; if (!n) return null;
      if (n.periode_lalu_terbuka) return { judul: 'Tutup buku', isi: 'Periode ' + n.periode_lalu_terbuka.label + ' sudah berakhir dan belum ditutup.', tombol: 'Tutup buku sekarang' };
      const sisa = Math.max(0, Math.ceil((UG.clock.parse(n.berakhir + ' 23:59:59') - UG.clock.now()) / 86400000));
      return { judul: 'Periode ' + n.label, isi: 'Berakhir dalam ' + sisa + ' hari. Pastikan klarifikasi sudah diputuskan sebelum tutup buku.', tombol: 'Lihat penilaian' };
    },
    /** Item hilang dengan animasi, lalu data dimuat ulang. */
    async ibSelesai(x, fn) { this.ib.pergi[x.kunci] = true; try { await fn(); } catch (e) { delete this.ib.pergi[x.kunci]; throw e; } setTimeout(() => this.muatDashboard(), 260); },
    /** Toast dengan tombol Urungkan (aksi langsung jalan, tanpa dialog). */
    urung(pesan, fn) { UG.toast(pesan, 'ok', 8000, { label: 'Urungkan', fn: () => this.c(async () => { await fn(); this.ok('Diurungkan.'); }) }); },
    urungTinjauan(sub, id, selesai) { return async () => { await UG.api('POST', 'admin/tinjauan/' + sub + '/' + id + '/urungkan', { json: {} }); await selesai(); }; },
    ibTerima(x) { return this.c(() => this.ibSelesai(x, async () => { await UG.api('POST', 'admin/tinjauan/' + x.sub + '/' + x.id, { json: { keputusan: 'TERIMA' } }); this.urung(x.nama + ': diterima.', this.urungTinjauan(x.sub, x.id, () => this.muatDashboard())); })); },
    ibTemuan(x) {
      return this.c(() => this.ibSelesai(x, async () => {
        await UG.api('POST', 'admin/tinjauan/' + x.sub + '/' + x.id, { json: { keputusan: 'TEMUAN', ...(x.kode ? { kode: x.kode } : {}) } });
        this.urung('Temuan tercatat untuk ' + x.nama + '.', this.urungTinjauan(x.sub, x.id, () => this.muatDashboard()));
      }));
    },
    ibPutus(x, aksi) { return this.c(() => this.ibSelesai(x, async () => { await UG.api('POST', 'admin/temuan/' + x.id + '/keputusan', { json: { aksi } }); this.ok(aksi === 'BATALKAN' ? 'Poin ' + x.kode + ' ' + x.nama + ' dibatalkan.' : x.kode + ' ' + x.nama + ' tetap berlaku.'); })); },
    ibTutup(x) {
      this.ib.pergi[x.kunci] = true;
      setTimeout(() => { this.ib.tutup = { ...this.ib.tutup, [x.kunci]: Date.now() }; try { const t = this.ib.tutup; Object.keys(t).forEach((k) => { if (Date.now() - t[k] > 30 * 86400000) delete t[k]; }); localStorage.setItem(LS_TUTUP, JSON.stringify(t)); } catch { /* penyimpanan opsional */ } }, 260);
    },
    terimaWajar() {
      const daftar = this.inboxAktif.filter((x) => this.wajar(x)); if (!daftar.length) return;
      return this.c(async () => {
        daftar.forEach((x) => (this.ib.pergi[x.kunci] = true));
        for (const x of daftar) await UG.api('POST', 'admin/tinjauan/' + x.sub + '/' + x.id, { json: { keputusan: 'TERIMA', catatan: 'Wajar (di luar area ≤ 300 m)' } });
        this.ok(daftar.length + ' tinjauan wajar diterima.'); setTimeout(() => this.muatDashboard(), 260);
      });
    },
    /* ---------- pop-up tinjauan: foto + keputusan di satu tempat, lanjut otomatis ke antrean berikutnya ---------- */
    tp: null,
    get tpX() { return this.tp ? this.tp.daftar[this.tp.i] || null : null; },
    get antreInbox() { return this.inboxAktif.filter((x) => x.tipe === 'tinjau'); },
    /** Antrean dari menu Tinjauan, disamakan bentuknya dengan item Beranda. */
    get antreTj() {
      const t = this.tj || {}, jm = (r) => (r.jarak_m != null ? ' (' + r.jarak_m + ' m)' : '');
      return [
        ...(t.absensi || []).map((r) => ({ sub: 'absensi', id: r.id, pengguna_id: r.pengguna_id, nama: r.nama, judul: 'absen ' + String(r.jenis).toLowerCase() + ' di luar area' + jm(r), detail: (r.jarak_m == null ? 'GPS tidak tersedia · ' : '') + String(r.waktu_server).substring(11, 16), berkas_id: r.berkas_id })),
        ...(t.patroli || []).map((r) => ({ sub: 'patroli', id: r.id, pengguna_id: r.pengguna_id, nama: r.nama, mulai_at: r.mulai_at, kode: +r.terlalu_singkat ? 'T-06' : 'T-05', judul: +r.terlalu_singkat ? 'patroli ' + Math.round(r.durasi_detik / 60) + ' menit' : 'laporan tanpa sinyal, lewat batas', detail: this.posLabel(r.pos) + ', ' + String(r.mulai_at).substring(11, 16) })),
        ...(t.cek || []).map((r) => r.status === 'TERLEWAT' ? { sub: 'cek', id: r.id, pengguna_id: r.pengguna_id, nama: r.nama, kode: 'T-20', judul: 'cek kehadiran tidak dijawab', detail: 'Dikirim ' + String(r.dikirim_at).substring(11, 16) + ', notifikasi tidak terbukti sampai di HP', berkas_id: null } : ({ sub: 'cek', id: r.id, pengguna_id: r.pengguna_id, nama: r.nama, judul: 'cek kehadiran di luar area' + jm(r), detail: 'Respons ' + String(r.respons_at || '').substring(11, 16), berkas_id: r.berkas_id })),
      ];
    },
    posLabel: (k) => String(k || '').replace(/^POS(\d)/i, 'Pos $1'),
    bukaTinjau(daftar, x, asal) {
      const i = Math.max(0, daftar.findIndex((y) => y.sub === x.sub && y.id === x.id));
      this.tp = { daftar: [...daftar], i, asal, pat: null, catatan: '', sibuk: false }; this.muatTp();
    },
    tutupTp() { this.tp = null; },
    async muatTp() {
      const x = this.tpX; if (!x) return; this.tp.pat = null; this.tp.catatan = '';
      if (x.sub === 'patroli') { try { const p = await UG.api('GET', 'admin/patroli/' + x.id); if (this.tpX === x) this.tp.pat = p; } catch (e) { this.bad(e); } }
    },
    tpGeser(d) { const n = this.tp.daftar.length, i = this.tp.i + d; if (i < 0 || i >= n) return; this.tp.i = i; this.muatTp(); },
    async tpPutus(k) {
      const x = this.tpX; if (!x || this.tp.sibuk) return; this.tp.sibuk = true;
      try {
        await UG.api('POST', 'admin/tinjauan/' + x.sub + '/' + x.id, { json: { keputusan: k, catatan: this.tp.catatan.trim(), ...(k === 'TEMUAN' && x.kode ? { kode: x.kode } : {}) } });
        const segarkan = () => (this.tp?.asal === 'tinjauan' || this.tab === 'tinjauan' ? this.muatTinjauan() : this.muatDashboard());
        this.urung(x.nama + (k === 'TEMUAN' ? ': temuan tercatat.' : ': diterima.'), this.urungTinjauan(x.sub, x.id, segarkan));
        this.tp.daftar.splice(this.tp.i, 1);
        if (!this.tp.daftar.length) { this.tp = null; UG.toast('Antrean tinjauan selesai.', 'ok', 8000, { label: 'Urungkan terakhir', fn: () => this.c(async () => { await this.urungTinjauan(x.sub, x.id, segarkan)(); this.ok('Diurungkan.'); }) }); }
        else { this.tp.i = Math.min(this.tp.i, this.tp.daftar.length - 1); this.tp.sibuk = false; this.muatTp(); }
        segarkan();
      } catch (e) { this.bad(e); if (this.tp) this.tp.sibuk = false; }
    },
    async lihatFotoInbox(x) { const u = await UG.blobUrl(x.berkas_id); if (u) this.besar(u, x.nama + ' · ' + x.judul); },

    get tabAktif() { return SEMUA.find((t) => t.k === this.tab) || SEMUA[0]; },
    get rwKolom() { return { absensi: ['waktu', 'nama', 'pos', 'jenis', 'status_waktu', 'jarak_m', 'tinjauan_status'], patroli: ['waktu', 'nama', 'pos', 'slot', 'status', 'kondisi', 'durasi'], laporan: ['waktu', 'nama', 'pos', 'jenis', 'kondisi', 'status_waktu', 'catatan'], 'serah-terima': ['waktu', 'nama', 'ke', 'pos', 'status', 'inventaris', 'paket_sisa', 'catatan_penerima'], kendala: ['waktu', 'nama', 'jenis', 'narasi'] }[this.rw.jenis]; },
    get bertugas() { return (this.d?.pos || []).reduce((n, p) => n + p.petugas.length, 0); },
    get sedangPatroli() { return (this.d?.pos || []).reduce((n, p) => n + p.petugas.filter((o) => o.status === 'PATROLI').length, 0); },
    get posKosong() { return (this.d?.pos || []).some((p) => !p.petugas.length); },
    get slotDue() { return (this.d?.slot || []).filter((s) => s.status !== 'MENUNGGU' || UG.clock.parse(s.batas_kirim_at) < UG.clock.now()).length; },
    get slotOk() { return (this.d?.slot || []).filter((s) => s.status === 'TEPAT_WAKTU' || s.status === 'TERLAMBAT').length; },
    get jmlTinjauan() { const a = this.d?.antrean; return a ? a.absen_di_luar_area + a.patroli_singkat + a.cek_di_luar_area : (this.tj ? this.tj.absensi.length + this.tj.patroli.length + this.tj.cek.length : 0); },
    get hariList() { const [y, m] = this.jd.bulan.split('-').map(Number); const n = new Date(y, m, 0).getDate(); const hi = UG.clock.fmt().substring(0, 10); return Array.from({ length: n }, (_, i) => { const d = new Date(Date.UTC(y, m - 1, i + 1)); const w = d.getUTCDay(); return { n: i + 1, wd: ['M', 'S', 'S', 'R', 'K', 'J', 'S'][w], we: w === 0 || w === 6, today: `${this.jd.bulan}-${String(i + 1).padStart(2, '0')}` === hi }; }); },
    get kelompokPengaturan() { const m = {}; (this.ps?.pengaturan || []).forEach((r) => { const g = GRUP[r.kunci.split('.')[0]] || 'Lainnya'; (m[g] = m[g] || []).push(r); }); return Object.entries(m).map(([judul, item]) => ({ nama: judul, judul, item })); },

    async init() {
      await UG.init();
      window.addEventListener('ug:logout', () => { UG.store.token = null; UG.store.user = null; location.replace('/'); });
      window.addEventListener('ug:unlock', () => { this.f.password = ''; this.err = ''; this.view = 'unlock'; });
      setInterval(() => (this.jam = UG.clock.fmt()), 1000);
      setInterval(() => { if (!document.hidden && this.view === 'app' && this.tab === 'dashboard') this.muatDashboard(); }, 8000);
      setInterval(() => { if (!document.hidden && this.view === 'app' && this.tab === 'cek') UG.api('GET', 'admin/cek-kehadiran/kesiapan').then((r) => (this.ck.siap = r)).catch(() => {}); }, 8000);
      this.rw.tanggal = UG.clock.fmt().substring(0, 10); this.fu.dari = this.fu.sampai = this.rw.tanggal;
      const u = UG.store.user;
      if (!UG.store.token || !u) { location.replace('/'); return; }          // belum login → pintu utama
      if (u.peran === 'SATPAM') { location.replace('/'); return; }           // satpam punya aplikasinya sendiri
      this.user = u; this.view = 'app'; this.buka('dashboard');
      UG.api('GET', 'auth/me').then((r) => { if (r?.pengguna) { this.user = { ...this.user, ...r.pengguna }; UG.store.user = this.user; } }).catch(() => {}); // segarkan nama/foto
      UG.ui.navigasi({ diAkar: () => this.view !== 'app' || this.tab === 'dashboard', keAkar: () => this.buka('dashboard') });
      UG.ui.tarikSegarkan({ aktif: () => this.view === 'app', segarkan: () => this.muatTab() });
    },
    bad(e) { this.msg.err = e?.pesan || String(e); window.scrollTo({ top: 0, behavior: 'smooth' }); },
    ok(m) { UG.toast(m, 'ok'); },
    async c(fn) { this.memuat = true; try { return await fn(); } catch (e) { if (e?.kode === 'PASSWORD_REQUIRED') return; this.bad(e); } finally { this.memuat = false; } },
    jamHM: (s) => (s ? s.substring(11, 16) : ''),
    tglPanjang: (t) => new Date(t + 'T00:00:00+07:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
    foto(id, el) { UG.blobUrl(id).then((u) => { if (u) el.src = u; }); },
    besar(src, cap) { if (!src) return; const f = UG.infoFoto(src); this.zoom = { src: f?.src || src, cap, id: f?.gambar ? f.id : null, sibuk: false }; },
    async putarZoom() { const z = this.zoom; if (!z?.id || z.sibuk) return; z.sibuk = true; try { z.src = await UG.putarFoto(z.id); } catch (e) { this.bad(e); } finally { z.sibuk = false; } },

    async unlock() { this.loading = true; try { await UG.api('POST', 'auth/unlock', { json: { password: this.f.password } }); this.f.password = ''; this.view = 'app'; this.buka(this.tab); } catch (e) { this.err = e.pesan; } finally { this.loading = false; } },
    keluar() { UG.api('POST', 'auth/logout').catch(() => {}).finally(() => { UG.store.token = null; UG.store.user = null; location.replace('/'); }); },

    buka(t) { this.tab = t; this.msg.err = ''; this.menu = false; this.muatTab(); window.scrollTo({ top: 0 }); },
    muatTab() { return ({ dashboard: () => this.muatDashboard(), penilaian: () => this.muatPenilaian(), jadwal: () => this.muatJadwal(), foto: () => this.muatUnit(), riwayat: () => this.muatRiwayat(), tinjauan: () => this.muatTinjauan(), cek: () => this.muatCek(), arsip: () => this.muatArsip(), pengguna: () => this.muatPengguna(), rute: () => this.muatRute(), inventaris: () => this.muatInv(), sanksi: () => this.muatSanksi(), katalog: () => this.muatKatalog(), pengaturan: () => this.muatPengaturan() }[this.tab] || (() => {}))(); },

    /* dashboard */
    muatDashboard() { return this.c(async () => { this.d = await UG.api('GET', 'admin/dashboard'); this.ib.pergi = {}; const f = this.d.foto || {}; if (JSON.stringify(f) !== JSON.stringify(this.fotoMap)) this.fotoMap = f; }); },
    /** Data kesiapan terbaru: Beranda (segar tiap 8 detik) atau menu Cek Kehadiran. */
    get cekSiap() { return (this.tab === 'cek' ? this.ck.siap : this.d?.cek_siap) || []; },
    /** Semua petugas bertugas sedang patroli / dicek → tombol picu dimatikan (server tetap memeriksa ulang). */
    get cekTerkunci() { if (!['cek', 'dashboard'].includes(this.tab)) return false; const o = this.cekSiap.filter((x) => x.bertugas); return o.length > 0 && !o.some((x) => x.bisa_dicek); },
    ketCek(x) { return !x.bertugas ? 'Tidak bertugas' : x.sibuk ? x.sibuk.alasan.charAt(0).toUpperCase() + x.sibuk.alasan.slice(1) + ' (s.d. ' + this.jamHM(x.sibuk.sampai_at) + ')' : 'Bisa dicek'; },
    /** Jejak notifikasi satu cek: dikirim → tampil → dibuka → layar cek. */
    jejakCek(c) {
      const j = (t) => this.jamHM(t).replace(':', '.');
      const x = [c.tampil_at && 'Tampil ' + j(c.tampil_at), c.dibuka_at && 'Dibuka ' + j(c.dibuka_at), c.layar_at && 'Layar cek ' + j(c.layar_at)].filter(Boolean);
      if (x.length) return x.join(' → ');
      return c.status === 'DIRESPONS' ? 'Dijawab' : (c.push_terkirim_at ? 'Terkirim ' + c.push_percobaan + '×, belum terbukti sampai' : 'Belum terbukti sampai');
    },
    kecualikan(x) { return this.c(async () => { await UG.api('PUT', 'admin/cek-kehadiran/kesiapan/' + x.pengguna_id, { json: { dikecualikan: !x.dikecualikan } }); this.ok(x.nama + (x.dikecualikan ? ': notifikasi wajib lagi.' : ': boleh absen tanpa notifikasi.')); await this.muatCek(); }); },
    cekManual() {
      return this.c(async () => {
        const r = await UG.api('POST', 'admin/cek-kehadiran', { json: {} });
        this.urung('Cek kehadiran dikirim ke ' + r.target + ' petugas (batas ' + UG.clock.jam(r.batas_at) + ').' + (r.dilewati?.length ? ' Dilewati: ' + r.dilewati.map((x) => x.nama + ' ' + x.alasan).join('; ') + '.' : ''), async () => { await UG.api('POST', 'admin/cek-kehadiran/' + r.id + '/batal', { json: {} }); await this.muatTab(); });
        this.muatTab();
      });
    },


    /* jadwal */
    muatJadwal() { return this.c(async () => { this.jd.g = await UG.api('GET', 'admin/jadwal?bulan=' + this.jd.bulan); }); },
    sel(uid, h) { const k = this.jd.bulan + '-' + String(h).padStart(2, '0'); return this.jd.g?.sel?.[uid]?.[k]; },
    pilihSel(s, h) { const k = this.jd.bulan + '-' + String(h).padStart(2, '0'); const c = this.sel(s.id, h); this.jd.sel = { pengguna_id: s.id, nama: s.nama, tanggal: k, kode: c?.kode || 'P', lama: c?.kode || null, alasan: '', jenis: c ? 'KOREKSI' : 'INPUT' }; },
    simpanSel() { const s = this.jd.sel; return this.c(async () => { await UG.api('PUT', 'admin/jadwal', { json: { pengguna_id: s.pengguna_id, tanggal: s.tanggal, kode: s.kode, jenis: s.lama ? s.jenis : 'INPUT', alasan: s.alasan, jenis_off: s.jenis === 'SAKIT' ? 'SAKIT' : (s.jenis === 'IZIN' ? 'IZIN' : undefined) } }); this.jd.sel = null; this.ok('Jadwal disimpan.'); this.muatJadwal(); }); },
    async unduhTemplate() { const r = await fetch(UG.BASE + '/api/v1/admin/jadwal/template?bulan=' + this.jd.bulan, { headers: { Authorization: 'Bearer ' + UG.store.token } }); const a = document.createElement('a'); a.href = URL.createObjectURL(await r.blob()); a.download = 'template-jadwal-' + this.jd.bulan + '.xlsx'; a.click(); },
    imporJadwal() { const f = this.jd.berkas; if (!f) return; return this.c(async () => { const fd = new FormData(); fd.append('berkas', f); fd.append('bulan', this.jd.bulan); try { const r = await UG.api('POST', 'admin/jadwal/impor', { form: fd }); this.ok('Impor berhasil: ' + r.sel_diubah + ' sel diubah' + (r.dilewati.length ? ', ' + r.dilewati.length + ' dilewati (tanggal lampau)' : '') + '.'); this.jd.berkas = null; this.muatJadwal(); } catch (e) { if (e.extra?.galat) e.pesan += ' — ' + e.extra.galat.slice(0, 5).join(' | '); throw e; } }); },

    /* foto unit */
    muatUnit() { if (!this.units.length) return this.c(async () => { this.units = await UG.api('GET', 'admin/unit'); }); },
    /* arsip patroli */
    ukuran(b) { b = +b || 0; const n = (x, d) => x.toLocaleString('id-ID', { maximumFractionDigits: d }); return b >= 1073741824 ? n(b / 1073741824, 1) + ' GB' : b >= 1048576 ? n(b / 1048576, b < 10485760 ? 1 : 0) + ' MB' : n(b / 1024, 0) + ' KB'; },
    tglBln: (t) => new Date(t.substring(0, 10) + 'T12:00:00+07:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', timeZone: 'Asia/Jakarta' }),
    muatArsip() { return this.c(async () => { await this.ambilArsip(); }); },
    async ambilArsip() {
      clearTimeout(this.ar._t);
      const d = await UG.api('GET', 'admin/arsip' + (this.ar.periode ? '?periode=' + this.ar.periode : '')); this.ar.data = d; this.ar.periode = d.periode;
      if (d.minggu.some((m) => ['ANTRE', 'DIBUAT'].includes(m.arsip?.status))) this.ar._t = setTimeout(() => { if (this.tab === 'arsip') this.ambilArsip().catch(() => {}); }, 5000);
    },
    buatArsip(m) { return this.c(async () => { await UG.api('POST', 'admin/arsip', { json: { dari: m.dari } }); this.ok('Arsip sedang dibuat. Halaman ini boleh ditutup.'); await this.ambilArsip(); }); },
    unduhArsip(m) { return this.c(async () => { const r = await UG.api('POST', 'admin/arsip/' + m.arsip.id + '/tautan', { json: {} }); const a = document.createElement('a'); a.href = UG.BASE + r.path; a.download = r.nama_file; document.body.appendChild(a); a.click(); a.remove(); this.ok('Unduhan dimulai: ' + r.nama_file); m.arsip.diunduh_at = m.arsip.diunduh_at || UG.clock.fmt(); }); },
    bukaHapusArsip(m) { this.ar.hapus = { m, cek: '', sha: '', dua: false, ketik: '', err: '', sibuk: false }; },
    /** Sidik ZIP dihitung di komputer ini (file tidak diunggah), lalu dicocokkan dengan sidik di server. */
    async cekZip(file) {
      const h = this.ar.hapus; if (!h || !file) return; h.err = ''; h.sha = ''; h.cek = 'hitung';
      try {
        if (file.size !== h.m.arsip.ukuran_byte) throw 0;
        const s = [...new Uint8Array(await crypto.subtle.digest('SHA-256', await file.arrayBuffer()))].map((b) => b.toString(16).padStart(2, '0')).join('');
        if (s !== h.m.arsip.sha256) throw 0; h.sha = s; h.cek = 'cocok';
      } catch (e) { h.cek = 'beda'; h.err = e === 0 ? 'File ini bukan arsip minggu tersebut, atau unduhannya tidak lengkap.' : 'File tidak bisa dibaca di perangkat ini. Coba dari laptop.'; }
    },
    async hapusFotoArsip() {
      const h = this.ar.hapus; if (!h || h.sibuk || h.cek !== 'cocok' || !h.dua || h.ketik.trim().toUpperCase() !== 'HAPUS') return; h.sibuk = true; h.err = '';
      try { const r = await UG.api('POST', 'admin/arsip/' + h.m.arsip.id + '/hapus-foto', { json: { sha256: h.sha, konfirmasi: 'HAPUS' } }); this.ar.hapus = null; this.ok(r.dihapus + ' foto dihapus dari server (' + this.ukuran(r.byte) + ').'); await this.ambilArsip(); } catch (e) { h.err = e.pesan || String(e); } finally { h.sibuk = false; }
    },
    cariFoto() { return this.c(async () => { this.fu.hasil = await UG.api('GET', 'admin/foto-unit?unit=' + encodeURIComponent(this.fu.unit) + '&dari=' + this.fu.dari + '&sampai=' + this.fu.sampai); }); },

    /* riwayat */
    muatRiwayat() {
      this.rw.pat = null; const r = this.rw;
      const q = new URLSearchParams({ rentang: r.rentang, cari: r.cari.trim() }); if (r.rentang === 'tanggal') q.set('tanggal', r.tanggal); if (r.batal) q.set('batal', '1');
      return this.c(async () => {
        const d = await UG.api('GET', 'admin/riwayat/' + r.jenis + '?' + q.toString());
        r.info = { label: d.label, dari: d.dari, sampai: d.sampai, jumlah: d.jumlah, boleh_tambah: d.boleh_tambah };
        r.data = d.data.map((x) => ({ ...x, _waktu: x.waktu, waktu: r.rentang === 'hari' || r.rentang === 'tanggal' ? (x.waktu || '').substring(11, 16) : this.tglJam(x.waktu), durasi: x.durasi_detik != null ? Math.round(x.durasi_detik / 6) / 10 + ' mnt' : '' }));
      });
    },
    /* ekspor Excel absensi (penggajian) */
    async bukaEkspor() {
      this.ek = { ...this.ek, buka: true, preset: 'periode', pengguna_id: '', err: '' }; this.setPresetEkspor();
      if (!this.ek.satpam.length) { try { this.ek.satpam = (await UG.api('GET', 'admin/riwayat-opsi')).satpam; } catch { /* daftar satpam opsional */ } }
    },
    /** Rentang tanggal dari preset: periode / periode_lalu (26–25), bulan / bulan_lalu, atau N hari terakhir. */
    rentangPreset(p) {
      const h = UG.clock.fmt().substring(0, 10); const [y, m, d] = h.split('-').map(Number);
      const tgl = (yy, mm, dd) => { const t = new Date(Date.UTC(yy, mm - 1, dd)); return t.toISOString().substring(0, 10); };
      const akhirBln = (yy, mm) => new Date(Date.UTC(yy, mm, 0)).getUTCDate();
      if (p === 'periode' || p === 'periode_lalu') { const geser = (d >= 26 ? 1 : 0) - (p === 'periode_lalu' ? 1 : 0); return [tgl(y, m - 1 + geser, 26), tgl(y, m + geser, 25)]; }
      if (p === 'bulan' || p === 'bulan_lalu') { const mm = m - (p === 'bulan_lalu' ? 1 : 0); return [tgl(y, mm, 1), tgl(y, mm, akhirBln(y, mm))]; }
      if (/^\d+$/.test(p)) return [tgl(y, m, d - (+p - 1)), h];
      return null;
    },
    setPresetEkspor() { const r = this.rentangPreset(this.ek.preset); if (r) [this.ek.dari, this.ek.sampai] = r; },
    /** Unduh berkas dari API (Excel). */
    async unduh(path, cadangan) {
      const r = await fetch(UG.BASE + '/api/v1/' + path, { headers: { Authorization: 'Bearer ' + UG.store.token, Accept: 'application/json' } });
      if (!r.ok || !(r.headers.get('Content-Type') || '').includes('spreadsheet')) { const j = await r.json().catch(() => null); throw { pesan: j?.pesan || 'Gagal membuat Excel.' }; }
      const nama = ((r.headers.get('Content-Disposition') || '').match(/filename="([^"]+)"/) || [])[1] || cadangan;
      const a = document.createElement('a'); a.href = URL.createObjectURL(await r.blob()); a.download = nama; document.body.appendChild(a); a.click(); a.remove();
      return nama;
    },
    unduhPenilaian() { return this.c(async () => { const n = await this.unduh('admin/ekspor/penilaian?periode=' + (this.nl.periode || ''), 'rekap-kinerja.xlsx'); this.ok('Excel diunduh: ' + n); }); },
    unduhEkspor() {
      const e = this.ek; e.err = '';
      const q = new URLSearchParams({ dari: e.dari, sampai: e.sampai }); if (e.pengguna_id) q.set('pengguna_id', e.pengguna_id);
      return this.c(async () => {
        let nama; try { nama = await this.unduh('admin/ekspor/absensi?' + q.toString(), 'absensi.xlsx'); } catch (x) { e.err = x.pesan; return; }
        e.buka = false; this.ok('Excel diunduh: ' + nama);
      });
    },
    /* CRUD riwayat (Superadmin) */
    keDt: (s) => (s ? s.substring(0, 16).replace(' ', 'T') : ''),
    async bukaTambahRiwayat() {
      const hari = UG.clock.fmt().substring(0, 10);
      this.rf = { buka: true, mode: 'tambah', jenis: this.rw.jenis, row: null, fields: [], v: { pengguna_id: '', tanggal: hari, jadwal_id: '', slot_id: '', jenis: this.rw.jenis === 'kendala' ? 'HP_MATI' : 'MASUK', kondisi: 'AMAN', narasi: '', waktu: UG.clock.fmt().substring(0, 16).replace(' ', 'T'), alasan: '' }, awal: {}, opsi: {}, err: '' };
      return this.muatOpsiRiwayat();
    },
    muatOpsiRiwayat() {
      const v = this.rf.v; const q = new URLSearchParams({ tanggal: v.tanggal || '' }); if (v.pengguna_id) q.set('pengguna_id', v.pengguna_id);
      return this.c(async () => { this.rf.opsi = await UG.api('GET', 'admin/riwayat-opsi?' + q.toString()); v.jadwal_id = ''; v.slot_id = ''; });
    },
    bukaUbahRiwayat(r) {
      const F = {
        absensi: [{ k: 'waktu_server', l: 'Waktu absen', t: 'dt', src: '_waktu' }],
        patroli: [{ k: 'kondisi', l: 'Kondisi', t: 'kondisi' }, { k: 'narasi', l: 'Narasi temuan', t: 'area' }],
        laporan: [{ k: 'kondisi', l: 'Kondisi', t: 'kondisi' }, { k: 'narasi', l: 'Narasi', t: 'area' }, { k: 'paket_belum_diambil', l: 'Paket belum diambil', t: 'num' }, { k: 'dikirim_at', l: 'Waktu dikirim (status tepat/terlambat dihitung ulang)', t: 'dt', src: '_waktu' }],
        'serah-terima': [['paket_masuk', 'Paket masuk'], ['paket_diambil', 'Paket diambil'], ['paket_sisa', 'Paket sisa'], ['pintu_kamar_dibukakan', 'Pintu kamar dibukakan'], ['jumlah_tamu', 'Jumlah tamu']].map(([k, l]) => ({ k, l, t: 'num' })).concat([{ k: 'kejadian_teks', l: 'Kejadian', t: 'area' }, { k: 'pesan_petugas_baru', l: 'Pesan untuk petugas baru', t: 'area' }]),
        kendala: [{ k: 'jenis', l: 'Jenis kendala', t: 'kendala' }, { k: 'narasi', l: 'Uraian', t: 'area' }],
      }[this.rw.jenis].filter((f) => !(this.rw.jenis === 'laporan' && r.jenis === 'AKHIR' && f.k === 'kondisi'));
      const v = { alasan: '' }; F.forEach((f) => { const x = r[f.src || f.k]; v[f.k] = f.t === 'dt' ? this.keDt(x) : (x ?? ''); });
      this.rf = { buka: true, mode: 'ubah', jenis: this.rw.jenis, row: r, fields: F, v, awal: { ...v }, opsi: {}, err: '' };
    },
    simpanRiwayat() {
      const f = this.rf; f.err = '';
      let body;
      if (f.mode === 'ubah') { body = { alasan: f.v.alasan }; f.fields.forEach((x) => { if (String(f.v[x.k] ?? '') !== String(f.awal[x.k] ?? '')) body[x.k] = f.v[x.k]; }); if (Object.keys(body).length === 1) { f.err = 'Belum ada yang diubah.'; return; } }
      else body = { ...f.v };
      return this.c(async () => {
        try { await UG.api(f.mode === 'ubah' ? 'PUT' : 'POST', 'admin/riwayat/' + f.jenis + (f.mode === 'ubah' ? '/' + f.row.id : ''), { json: body }); }
        catch (e) { f.err = e.pesan || 'Gagal menyimpan.'; return; }
        f.buka = false; this.ok(f.mode === 'ubah' ? 'Koreksi tersimpan. Nilai lama tetap ada di Jejak.' : 'Data baru tersimpan (manual).'); await this.muatRiwayat();
      });
    },
    batalRiwayat(r) {
      const jenis = this.rw.jenis;
      return this.c(async () => {
        await UG.api('POST', 'admin/riwayat/' + jenis + '/' + r.id + '/batal', { json: {} }); await this.muatRiwayat();
        this.urung('Data dihapus (bisa dipulihkan).', async () => { await UG.api('POST', 'admin/riwayat/' + jenis + '/' + r.id + '/pulih', { json: { alasan: 'Urungkan hapus' } }); await this.muatRiwayat(); });
      });
    },
    pulihRiwayat(r) {
      const jenis = this.rw.jenis;
      return this.c(async () => {
        await UG.api('POST', 'admin/riwayat/' + jenis + '/' + r.id + '/pulih', { json: {} }); await this.muatRiwayat();
        this.urung('Data dipulihkan.', async () => { await UG.api('POST', 'admin/riwayat/' + jenis + '/' + r.id + '/batal', { json: { alasan: 'Urungkan pulihkan' } }); await this.muatRiwayat(); });
      });
    },
    jejakRiwayat(r) { return this.c(async () => { this.rw.jejak = { judul: r.nama + ' · ' + r.waktu, data: await UG.api('GET', 'admin/riwayat/' + this.rw.jenis + '/' + r.id + '/jejak') }; }); },
    detailPatroli(id) { return this.c(async () => { this.rw.pat = await UG.api('GET', 'admin/patroli/' + id); }); },
    async lihatPatroli(r) { this.buka('riwayat'); this.rw.jenis = 'patroli'; this.rw.rentang = 'tanggal'; this.rw.tanggal = r.mulai_at.substring(0, 10); this.rw.cari = ''; await this.muatRiwayat(); this.detailPatroli(r.id); },

    /* penilaian kinerja (PRD §13) */
    angka: (n) => (Math.round(+n * 100) / 100).toLocaleString('id-ID'),
    tglJam: (s) => (s ? new Date(s.replace(' ', 'T') + '+07:00').toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' }) : ''),
    muatPenilaian() { return this.c(async () => { this.nl.data = await UG.api('GET', 'admin/penilaian' + (this.nl.periode ? '?periode=' + this.nl.periode : '')); this.nl.periode = this.nl.data.periode; }); },
    async bukaNilai(uid) {
      if (!this.nl.data) await this.muatPenilaian();
      return this.c(async () => { this.nl.detail = await UG.api('GET', 'admin/penilaian/' + uid + '?periode=' + (this.nl.periode || '')); });
    },
    async bukaCatat(uid) {
      if (!this.nl.data) await this.muatPenilaian();
      const now = UG.clock.fmt().substring(0, 16).replace(' ', 'T');
      this.nl.form = { buka: true, pengguna_id: uid ? String(uid) : '', kode: '', waktu: now, sumber_bukti: '', narasi: '', files: [], err: '' };
    },
    simpanTemuan() {
      const f = this.nl.form; f.err = '';
      const fd = new FormData(); for (const k of ['pengguna_id', 'kode', 'waktu', 'sumber_bukti', 'narasi']) fd.append(k, f[k] || '');
      (f.files || []).forEach((x) => fd.append('lampiran[]', x));
      return this.c(async () => {
        try { await UG.api('POST', 'admin/temuan', { form: fd }); } catch (e) { f.err = e.pesan || 'Gagal menyimpan.'; return; }
        f.buka = false; this.ok('Temuan tercatat. Satpam diberi tahu dan dapat klarifikasi 3 hari.');
        const uid = +f.pengguna_id; await this.muatPenilaian(); if (this.nl.detail && this.nl.detail.pengguna.id === uid) await this.bukaNilai(uid);
      });
    },
    /* kembalikan ke 100 (per satpam) */
    get jmlBerpoin() { return (this.nl.detail?.temuan || []).filter((t) => t.status !== 'DIBATALKAN' && t.poin > 0).length; },
    /** Kembalikan ke 100 — dari rincian nilai (tanpa argumen) atau dari tabel Beranda (uid, nama). */
    kembalikan100(uid, nama) {
      const dariRincian = !uid; const det = this.nl.detail;
      uid = uid || det.pengguna.id; nama = nama || det.pengguna.nama;
      const periode = dariRincian ? (this.nl.periode || '') : (this.d?.nilai?.periode || '');
      return this.c(async () => {
        const r = await UG.api('POST', 'admin/penilaian/' + uid + '/kembalikan?periode=' + periode, { json: {} });
        await this.segarkanNilai(uid);
        UG.toast('Nilai ' + nama + ' kembali 100 (' + r.jumlah_temuan + ' temuan dibatalkan).', 'ok', 9000, { label: 'Urungkan', fn: () => this.urungkan100(r.pemulihan_id) });
      });
    },
    urungkan100(id) {
      return this.c(async () => {
        const r = await UG.api('POST', 'admin/penilaian/kembalikan/' + id + '/urungkan', { json: {} });
        this.ok('Diurungkan: nilai kembali ' + this.angka(r.nilai) + '.');
        await this.segarkanNilai(r.pengguna_id);
      });
    },
    async segarkanNilai(uid) {
      if (this.nl.data) await this.muatPenilaian();
      if (this.nl.detail?.pengguna?.id === uid) await this.bukaNilai(uid);
      if (this.tab === 'dashboard') await this.muatDashboard();
    },
    bukaKeputusan(t) { this.nl.kep = { buka: true, t, aksi: 'TETAP', poin: '', alasan: '', err: '' }; },
    simpanKeputusan() {
      const k = this.nl.kep; k.err = '';
      return this.c(async () => {
        try { await UG.api('POST', 'admin/temuan/' + k.t.id + '/keputusan', { json: { aksi: k.aksi, poin: k.poin, alasan: k.alasan } }); } catch (e) { k.err = e.pesan || 'Gagal menyimpan.'; return; }
        k.buka = false; this.ok('Keputusan tersimpan dan satpam diberi tahu.');
        const uid = this.nl.detail?.pengguna?.id; if (this.tab === 'sanksi') return this.muatSanksi(); await this.muatPenilaian(); if (uid) await this.bukaNilai(uid);
      });
    },
    async tutupBuku() {
      if (!(await UG.konfirmasi({ judul: 'Tutup buku periode ' + this.nl.data.label + '?', pesan: 'Nilai akhir, kategori, dan peringkat disimpan permanen. Temuan periode ini tidak bisa diubah lagi.', ya: 'Tutup buku', bahaya: true }))) return;
      return this.c(async () => { await UG.api('POST', 'admin/penilaian/tutup', { json: { periode: this.nl.periode } }); this.ok('Periode ditutup.'); await this.muatPenilaian(); });
    },

    /* tinjauan */
    muatTinjauan() { return this.c(async () => { this.tj = await UG.api('GET', 'admin/tinjauan'); }); },
    putus(tipe, id, k, kode) {
      return this.c(async () => {
        await UG.api('POST', 'admin/tinjauan/' + tipe + '/' + id, { json: { keputusan: k, ...(kode ? { kode } : {}) } }); await this.muatTinjauan();
        this.urung(k === 'TEMUAN' ? 'Temuan tercatat; satpam diberi tahu.' : 'Diterima.', this.urungTinjauan(tipe, id, () => this.muatTinjauan()));
      });
    },

    /* cek kehadiran + statistik (FR-55) */
    setPresetCek() { const r = this.rentangPreset(this.ck.preset); if (r) { [this.ck.dari, this.ck.sampai] = r; this.muatCek(); } },
    muatCek() {
      if (!this.ck.dari) { [this.ck.dari, this.ck.sampai] = this.rentangPreset('periode'); }
      const q = new URLSearchParams({ dari: this.ck.dari, sampai: this.ck.sampai });
      const q2 = new URLSearchParams(q); if (this.ck.pengguna_id) q2.set('pengguna_id', this.ck.pengguna_id);
      return this.c(async () => { [this.ck.siap, this.ck.stat, this.cekRiwayat] = await Promise.all([UG.api('GET', 'admin/cek-kehadiran/kesiapan'), UG.api('GET', 'admin/cek-kehadiran/statistik?' + q), UG.api('GET', 'admin/cek-kehadiran?' + q2)]); });
    },
    durasi: (d) => (d == null ? '—' : d < 60 ? d + ' dtk' : Math.floor(d / 60) + ' mnt ' + String(d % 60).padStart(2, '0') + ' dtk'),

    /* sanksi & SP (FR-42) */
    tglPendek: (t) => { const d = t ? new Date(t + 'T00:00:00+07:00') : null; return d && !isNaN(d) ? d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—'; },
    berlakuSp(t) { if (!/^\d{4}-\d{2}-\d{2}$/.test(t || '')) return ''; const d = new Date(t + 'T00:00:00Z'); if (isNaN(d)) return ''; d.setUTCMonth(d.getUTCMonth() + 6); d.setUTCDate(d.getUTCDate() - 1); return d.toISOString().substring(0, 10); }, // sama dengan server (+6 bulan − 1 hari)
    muatSanksi() {
      const q = new URLSearchParams(); if (this.skf.pengguna_id) q.set('pengguna_id', this.skf.pengguna_id); if (this.skf.batal) q.set('batal', '1');
      return this.c(async () => { this.sk = await UG.api('GET', 'admin/sanksi' + (q.toString() ? '?' + q : '')); });
    },
    async bukaSp(r) {
      if (!this.sk) await this.muatSanksi();
      this.spf = { buka: true, pengguna_id: r ? String(r.pengguna_id) : '', tingkat: r?.tingkat || 'TEGURAN_LISAN', tanggal: this.sk?.hari_ini || UG.clock.fmt().substring(0, 10), nomor: '', potongan_gaji_persen: r?.potongan_gaji_persen ?? '', potongManual: false,
        alasan: r?.teks || '', temuan_id: r?.temuan_id || null, periode_penilaian: r?.periode_penilaian || null, temuan_ids: r ? r.temuan_ids.join(',') : null, rek: r || null, surat: null, err: '' };
    },
    /** Satpam di form diganti: rincian & teks milik satpam sebelumnya tidak boleh terbawa. */
    gantiSatpamSp() {
      const f = this.spf; if (!f.rek || String(f.rek.pengguna_id) === f.pengguna_id) return;
      if (f.alasan === f.rek.teks) f.alasan = '';
      Object.assign(f, { rek: null, temuan_id: null, periode_penilaian: null, temuan_ids: null });
    },
    simpanSp() {
      const f = this.spf; f.err = '';
      const fd = new FormData(); for (const k of ['pengguna_id', 'tingkat', 'tanggal', 'nomor', 'potongan_gaji_persen', 'alasan', 'temuan_id', 'periode_penilaian', 'temuan_ids']) if (f[k] != null) fd.append(k, f[k]);
      if (f.surat) fd.append('surat', f.surat);
      return this.c(async () => {
        try { await UG.api('POST', 'admin/sanksi', { form: fd }); } catch (e) { f.err = e.pesan || 'Gagal menyimpan.'; if (e.kode === 'RINCIAN_BERUBAH') await this.muatSanksi(); return; }
        f.buka = false; this.ok('Tercatat. Satpam diberi tahu lewat notifikasi.'); await this.muatSanksi();
      });
    },
    unggahSurat(r, ev) {
      const file = ev.target.files[0]; ev.target.value = ''; if (!file) return;
      const fd = new FormData(); fd.append('surat', file);
      return this.c(async () => { await UG.api('POST', 'admin/sanksi/' + r.id + '/surat', { form: fd }); this.ok('Surat tersimpan.'); await this.muatSanksi(); });
    },
    async lihatSurat(r) { const u = await UG.blobUrl(r.berkas_id); if (u) window.open(u, '_blank'); else this.bad({ pesan: 'Surat tidak dapat dibuka.' }); },
    batalSp(r) {
      return this.c(async () => {
        await UG.api('POST', 'admin/sanksi/' + r.id + '/batal', { json: {} }); await this.muatSanksi();
        this.urung(r.label + ' ' + r.nama + ' dibatalkan.', async () => { await UG.api('POST', 'admin/sanksi/' + r.id + '/pulih', { json: {} }); await this.muatSanksi(); });
      });
    },

    /* superadmin */
    muatPengguna() { const q = new URLSearchParams(Object.entries(this.pf).filter(([, v]) => v)).toString(); return this.c(async () => { this.pengguna = await UG.api('GET', 'superadmin/pengguna' + (q ? '?' + q : '')); this.pengguna.forEach((u) => { if ((this.fotoMap[u.id] || null) !== (u.foto || null)) this.fotoMap = { ...this.fotoMap, [u.id]: u.foto }; }); }); },
    async bukaDetail(id) { return this.c(async () => { this.pd = await UG.api('GET', 'superadmin/pengguna/' + id); }); },
    async segarkanPengguna(id) { await this.muatPengguna(); if (this.pd && (id ?? this.pd.id)) { try { this.pd = await UG.api('GET', 'superadmin/pengguna/' + (id ?? this.pd.id)); } catch { this.pd = null; } } },
    /** Foto profil (hanya Superadmin yang mengatur). */
    unggahFoto(pd, ev) {
      const f = ev.target.files?.[0]; ev.target.value = ''; if (!f) return;
      if (f.size > 8e6) { UG.toast('Ukuran foto maksimal 8 MB.', 'bad'); return; }
      const fd = new FormData(); fd.append('foto', f);
      return this.c(async () => { const r = await UG.api('POST', 'superadmin/pengguna/' + pd.id + '/foto', { form: fd }); pd.foto = r.foto; this.fotoKeDaftar(pd.id, r.foto); this.ok('Foto profil disimpan.'); });
    },
    async hapusFoto(pd) {
      if (!(await UG.konfirmasi({ judul: 'Hapus foto profil?', pesan: pd.nama + ' akan tampil dengan inisial nama.', ya: 'Hapus', bahaya: true }))) return;
      return this.c(async () => { await UG.api('DELETE', 'superadmin/pengguna/' + pd.id + '/foto'); pd.foto = null; this.fotoKeDaftar(pd.id, null); this.ok('Foto profil dihapus.'); });
    },
    fotoMap: {},
    /** Foto profil pengguna lain menurut id (dari data beranda/daftar pengguna). */
    fp(id) { return id ? this.fotoMap[id] || null : null; },
    fotoKeDaftar(id, foto) { this.fotoMap = { ...this.fotoMap, [id]: foto }; (this.pengguna || []).forEach((u) => { if (u.id == id) u.foto = foto; }); if (this.user?.id == id) { this.user.foto = foto; UG.store.user = { ...UG.store.user, foto }; } },
    bukaForm(u) { this.pg = u ? { buka: true, id: u.id, nama: u.nama, username: u.username, no_hp: u.no_hp || '', peran: u.peran, peranAsli: u.peran, password: '', err: '' } : { buka: true, id: null, nama: '', username: '', no_hp: '', peran: 'SATPAM', peranAsli: null, password: '', err: '' }; },
    async simpanForm() {
      const g = this.pg; g.err = ''; this.memuat = true;
      try {
        const isi = { nama: g.nama.trim(), username: g.username.trim().toLowerCase(), no_hp: g.no_hp.trim(), peran: g.peran };
        if (g.password) isi.password = g.password;
        if (g.id) { await UG.api('PUT', 'superadmin/pengguna/' + g.id, { json: isi }); this.ok('Data pengguna disimpan.'); }
        else { await UG.api('POST', 'superadmin/pengguna', { json: isi }); this.ok('Pengguna ditambahkan.'); }
        g.buka = false; await this.segarkanPengguna(g.id);
      } catch (e) { g.err = e.pesan; } finally { this.memuat = false; }
    },
    async hapusPengguna(u) {
      const a = await UG.isian({ judul: 'Hapus akun ' + u.nama + '?', pesan: 'Akun tidak bisa login lagi dan jadwal mendatangnya dibatalkan. Riwayat absensi, patroli, dan laporan TETAP tersimpan sebagai bukti kerja. Tindakan ini tidak dapat dibatalkan dari panel.', label: 'Alasan (opsional)', min: 0, ya: 'Hapus akun', bahaya: true });
      if (a === null) return;
      return this.c(async () => { await UG.api('DELETE', 'superadmin/pengguna/' + u.id, { json: { alasan: a } }); this.pd = null; this.ok('Akun dihapus.'); this.muatPengguna(); });
    },
    /* ---- detail absensi: foto masuk & pulang + lokasi ---- */
    bukaDetailAbsen(jadwalId) { if (!jadwalId) return; return this.c(async () => { this.ad = await UG.api('GET', 'admin/absensi/jadwal/' + jadwalId); }); },
    labelStatusAbsen: (m) => ({ TEPAT_WAKTU: 'Tepat waktu', TERLAMBAT_RINGAN: 'Terlambat ' + m.menit_terlambat + ' mnt', TERLAMBAT: 'Terlambat ' + m.menit_terlambat + ' mnt' }[m.status_waktu] || ''),
    /** Bersihkan notifikasi di aplikasi satpam: satu orang (u) atau semua satpam. */
    bersihkanNotif(u) {
      return this.c(async () => {
        const r = await UG.api('POST', u ? 'superadmin/pengguna/' + u.id + '/notifikasi/bersihkan' : 'superadmin/notifikasi/bersihkan', { json: {} });
        this.ok(r.dihapus + ' notifikasi dihapus' + (u ? ' dari HP ' + u.nama : ' dari semua satpam') + '.');
        if (u) await this.segarkanPengguna(u.id);
      });
    },
    async resetPerangkat(u) { const a = await UG.isian({ judul: 'Reset HP ' + u.nama, pesan: 'Satpam akan dapat login di HP baru. Sesi di HP lama langsung berakhir.', label: 'Catatan (opsional)', pilihan: CATATAN.reset, ya: 'Reset perangkat', bahaya: true }); if (a === null) return; return this.c(async () => { await UG.api('POST', 'superadmin/pengguna/' + u.id + '/reset-perangkat', { json: { alasan: a } }); this.ok('Perangkat direset. ' + u.nama + ' dapat login di HP baru.'); this.segarkanPengguna(u.id); }); },
    async ubahPassword(u) { const p = await UG.isian({ judul: 'Ubah password ' + u.nama, label: 'Password baru (min. ' + (u.peran === 'SATPAM' ? 6 : 8) + ' karakter)', min: u.peran === 'SATPAM' ? 6 : 8, ya: 'Simpan' }); if (p === null) return; return this.c(async () => { await UG.api('PUT', 'superadmin/pengguna/' + u.id, { json: { password: p } }); this.ok('Password diubah; sesi aktif dicabut.'); this.segarkanPengguna(u.id); }); },
    bukaKunci(u) { return this.c(async () => { await UG.api('PUT', 'superadmin/pengguna/' + u.id, { json: { buka_kunci: true } }); this.ok('Kunci login dibuka.'); this.segarkanPengguna(u.id); }); },
    toggleAktif(u) {
      const ubah = (aktif) => UG.api('PUT', 'superadmin/pengguna/' + u.id, { json: { aktif } });
      return this.c(async () => {
        const jadi = u.aktif == 1 ? 0 : 1; await ubah(jadi); await this.segarkanPengguna(u.id);
        this.urung(jadi ? u.nama + ' diaktifkan kembali.' : u.nama + ' dinonaktifkan; sesinya dicabut.', async () => { await ubah(jadi ? 0 : 1); await this.segarkanPengguna(u.id); });
      });
    },
    muatPengaturan() { return this.c(async () => { const r = await UG.api('GET', 'superadmin/pengaturan'); r.pengaturan = r.pengaturan.map((x) => { let v; try { v = JSON.parse(x.nilai); } catch { v = x.nilai; } return { ...x, nilai: v === null ? '' : (typeof v === 'object' ? JSON.stringify(v) : String(v)) }; }); this.ps = r; this.ca = await UG.api('GET', 'superadmin/cek-aturan'); }); },
    lokasiSaya() { navigator.geolocation.getCurrentPosition((p) => { this.ps.proyek.pusat_lat = p.coords.latitude.toFixed(7); this.ps.proyek.pusat_lng = p.coords.longitude.toFixed(7); }, () => this.bad({ pesan: 'Lokasi tidak tersedia. Izinkan lokasi di browser.' }), { enableHighAccuracy: true }); },
    simpanProyek() { const p = this.ps.proyek; return this.c(async () => { await UG.api('PUT', 'superadmin/pengaturan', { json: { proyek: { pusat_lat: p.pusat_lat, pusat_lng: p.pusat_lng, radius_m: p.radius_m } } }); this.ok('Area absen disimpan.'); }); },
    simpanKunci(r) {
      const adaptasi = r.kunci === 'penilaian.masa_adaptasi_sampai'; let v = String(r.nilai).trim();
      if (v === '' && !adaptasi) return this.bad({ pesan: 'Nilai ' + r.kunci + ' tidak boleh kosong.' });
      if (v === '') v = null; else { try { v = JSON.parse(v); } catch { /* teks (mis. tanggal) */ } }
      return this.c(async () => { await UG.api('PUT', 'superadmin/pengaturan', { json: { pengaturan: { [r.kunci]: v } } }); this.ok(r.kunci + ' disimpan.'); });
    },
    simpanCek(a) { return this.c(async () => { await UG.api('PUT', 'superadmin/cek-aturan/' + a.kode_shift, { json: { maks_per_shift: a.maks_per_shift, mulai_offset_menit: a.mulai_offset_menit, selesai_offset_menit: a.selesai_offset_menit, jarak_minimal_menit: a.jarak_minimal_menit, aktif: a.aktif ? 1 : 0 } }); this.ok('Aturan cek acak shift ' + a.kode_shift + ' disimpan. Berlaku untuk shift yang belum dimulai.'); this.ca = await UG.api('GET', 'superadmin/cek-aturan'); }); },

    /* ---- inventaris pos (dicek tiap pergantian satpam) ---- */
    inv: null, ivf: { buka: false, id: null, pos_id: null, pos: '', nama: '', jumlah: 1, err: '' },
    muatInv() { return this.c(async () => { this.inv = await UG.api('GET', 'superadmin/inventaris'); }); },
    bukaInv(p, b) { this.ivf = b ? { buka: true, id: b.id, pos_id: p.id, pos: p.nama, nama: b.nama, jumlah: b.jumlah, err: '' } : { buka: true, id: null, pos_id: p.id, pos: p.nama, nama: '', jumlah: 1, err: '' }; },
    async simpanInv() {
      const g = this.ivf; g.err = ''; this.memuat = true;
      try {
        if (g.id) await UG.api('PUT', 'superadmin/inventaris/' + g.id, { json: { nama: g.nama, jumlah: g.jumlah } });
        else await UG.api('POST', 'superadmin/inventaris', { json: { pos_id: g.pos_id, nama: g.nama, jumlah: g.jumlah } });
        g.buka = false; this.ok(g.id ? 'Barang diperbarui.' : 'Barang ditambahkan.'); this.inv = await UG.api('GET', 'superadmin/inventaris');
      } catch (e) { g.err = e.pesan; } finally { this.memuat = false; }
    },
    toggleInv(b) { return this.c(async () => { await UG.api('PUT', 'superadmin/inventaris/' + b.id, { json: { aktif: b.aktif ? 0 : 1 } }); this.inv = await UG.api('GET', 'superadmin/inventaris'); }); },
    async hapusInv(b) {
      if (!(await UG.konfirmasi({ judul: 'Hapus "' + b.nama + '"?', pesan: 'Barang hilang dari daftar cek. Hasil cek lama di riwayat serah terima tetap tersimpan.', ya: 'Hapus', bahaya: true }))) return;
      return this.c(async () => { await UG.api('DELETE', 'superadmin/inventaris/' + b.id); this.ok('Barang dihapus.'); this.inv = await UG.api('GET', 'superadmin/inventaris'); });
    },
    geserInv(p, i, arah) {
      const ids = p.barang.map((b) => b.id); const j = i + arah; if (j < 0 || j >= ids.length) return;
      [ids[i], ids[j]] = [ids[j], ids[i]];
      return this.c(async () => { await UG.api('PUT', 'superadmin/inventaris/pos/' + p.id + '/urutan', { json: { ids } }); this.inv = await UG.api('GET', 'superadmin/inventaris'); });
    },

    /* ---- rute patroli & unit ---- */
    muatRute() { return this.c(async () => { this.rute = await UG.api('GET', 'superadmin/rute'); }); },
    labelTipe: (t) => ({ SWAFOTO_POS: 'Swafoto di pos', PERIMETER_LUAR: 'Perimeter luar', AREA: 'Area', UNIT: 'Tampak depan unit' }[t] || t),
    geser(p, i, arah) {
      const ids = p.titik.map((t) => t.id); const j = i + arah; if (j < 0 || j >= ids.length) return;
      [ids[i], ids[j]] = [ids[j], ids[i]];
      return this.c(async () => { await UG.api('PUT', 'superadmin/rute/pos/' + p.id + '/urutan', { json: { ids } }); this.rute = await UG.api('GET', 'superadmin/rute'); });
    },
    bukaTitik(p, t) { this.rt = t ? { buka: true, id: t.id, pos_id: p.id, pos: p.nama, tipe: t.tipe, kode_unit: t.unit_kode || '', nama: t.nama, unit: t.tipe === 'UNIT', err: '' } : { buka: true, id: null, pos_id: p.id, pos: p.nama, tipe: 'UNIT', kode_unit: '', nama: '', unit: true, err: '' }; },
    async simpanTitik() {
      const g = this.rt; g.err = ''; this.memuat = true;
      try {
        if (g.id) await UG.api('PUT', 'superadmin/rute/titik/' + g.id, { json: g.tipe === 'UNIT' ? { kode_unit: g.kode_unit, nama: g.nama } : { nama: g.nama } });
        else await UG.api('POST', 'superadmin/rute/titik', { json: { pos_id: g.pos_id, tipe: g.tipe, kode_unit: g.kode_unit, nama: g.tipe === 'UNIT' ? '' : g.nama } });
        g.buka = false; this.ok(g.id ? 'Titik diperbarui.' : 'Titik ditambahkan di akhir rute. Geser untuk memindahkan.'); this.rute = await UG.api('GET', 'superadmin/rute');
      } catch (e) { g.err = e.pesan; } finally { this.memuat = false; }
    },
    toggleTitik(t) { return this.c(async () => { await UG.api('PUT', 'superadmin/rute/titik/' + t.id, { json: { aktif: t.aktif ? 0 : 1 } }); this.rute = await UG.api('GET', 'superadmin/rute'); }); },
    async hapusTitik(t) {
      if (!(await UG.konfirmasi({ judul: 'Hapus titik "' + t.nama + '"?', pesan: t.dipakai ? 'Titik ini sudah ada di riwayat patroli, sehingga tidak dapat dihapus. Gunakan Nonaktifkan.' : 'Titik dihapus dari rute. Unit yang belum punya riwayat ikut terhapus.', ya: 'Hapus', bahaya: true }))) return;
      return this.c(async () => { await UG.api('DELETE', 'superadmin/rute/titik/' + t.id); this.ok('Titik dihapus.'); this.rute = await UG.api('GET', 'superadmin/rute'); });
    },

    /* ---- katalog temuan & poin ---- */
    muatKatalog() { return this.c(async () => { this.kat = await UG.api('GET', 'superadmin/katalog'); }); },
    bukaKatalog(k) { this.kf = { buka: true, id: k.id, kode: k.kode, nama: k.nama, poin: Number(k.poin), tingkat: k.tingkat, aspek: k.aspek || '', aktif: Number(k.aktif), usulan: Number(k.usulan), konfirmasi: Number(k.usulan) === 0, alasan: '', err: '' }; },
    async simpanKatalog() {
      const g = this.kf; g.err = ''; this.memuat = true;
      try { await UG.api('PUT', 'superadmin/katalog/' + g.id, { json: { nama: g.nama, poin: g.poin, tingkat: g.tingkat, aspek: g.aspek, aktif: g.aktif ? 1 : 0, konfirmasi: g.konfirmasi ? 1 : 0, alasan: g.alasan } }); g.buka = false; this.ok(g.kode + ' disimpan.'); this.kat = await UG.api('GET', 'superadmin/katalog'); }
      catch (e) { g.err = e.pesan; } finally { this.memuat = false; }
    },


  }));
});
