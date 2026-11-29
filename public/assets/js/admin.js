/* Urban Guard — panel Admin/Superadmin. Semua hak akses ditegakkan SERVER; menu hanya kemudahan. */
document.addEventListener('alpine:init', () => {
  const SEMUA = [
    { k: 'dashboard', t: 'Dashboard', s: 'Beranda', i: 'grid' }, { k: 'jadwal', t: 'Jadwal', s: 'Jadwal', i: 'calendar' },
    { k: 'penilaian', t: 'Penilaian Kinerja', s: 'Nilai', i: 'award' }, { k: 'sanksi', t: 'Sanksi & SP', s: 'SP', i: 'alert', su: true }, { k: 'tinjauan', t: 'Antrean Tinjauan', s: 'Tinjauan', i: 'shield' }, { k: 'foto', t: 'Foto per Unit', s: 'Foto', i: 'image' },
    { k: 'riwayat', t: 'Riwayat', s: 'Riwayat', i: 'file' }, { k: 'cek', t: 'Cek Kehadiran', s: 'Cek', i: 'pin' },
    { k: 'pengguna', t: 'Pengguna', s: 'Pengguna', i: 'users', su: true }, { k: 'rute', t: 'Rute & Unit', s: 'Rute', i: 'pin', su: true },
    { k: 'katalog', t: 'Katalog Temuan', s: 'Poin', i: 'file', su: true }, { k: 'pengaturan', t: 'Pengaturan', s: 'Atur', i: 'sliders', su: true },
  ];
  /** Menu dikelompokkan: 5 grup, sub-menu tampil sebagai tab di atas konten. */
  const GRUP_MENU = [
    { k: 'beranda', t: 'Beranda', i: 'grid', tabs: ['dashboard'] },
    { k: 'kinerja', t: 'Kinerja', i: 'award', tabs: ['penilaian', 'sanksi', 'tinjauan'] },
    { k: 'bukti', t: 'Bukti', i: 'image', tabs: ['riwayat', 'foto', 'cek'] },
    { k: 'tim', t: 'Tim', i: 'users', tabs: ['jadwal', 'pengguna'] },
    { k: 'atur', t: 'Atur', i: 'sliders', tabs: ['rute', 'katalog', 'pengaturan'] },
  ];
  const FILTER_INBOX = [{ k: 'semua', t: 'Semua' }, { k: 'tinjau', t: 'Tinjauan' }, { k: 'klar', t: 'Klarifikasi' }, { k: 'sp', t: 'SP' }, { k: 'kendala', t: 'Kendala' }, { k: 'hadir', t: 'Kehadiran' }];
  const LS_TUTUP = 'ug_adm_inbox_tutup';
  const bacaTutup = () => { try { return JSON.parse(localStorage.getItem(LS_TUTUP) || '{}'); } catch { return {}; } };
  /** Catatan sekali ketuk (catatan Superadmin opsional, keputusan PO 29 Nov 2026). */
  const CATATAN = {
    override: ['Pengganti tidak hadir', 'HP satpam bermasalah', 'Dikonfirmasi lisan'],
    hapus: ['Data ganda', 'Salah input', 'Uji coba'], pulih: ['Salah hapus', 'Data ternyata benar'],
    terima: ['GPS HP meleset', 'Dikonfirmasi lisan', 'Wajar'], temuan: ['Tidak ada di lokasi', 'Bukti CCTV', 'Tidak wajar'],
    batalSp: ['Salah catat', 'Salah orang', 'Dibatalkan manajemen'], reset: ['Ganti HP', 'HP rusak / hilang'],
    keputusan: ['Bukti cukup', 'Klarifikasi diterima', 'Pelanggaran pertama', 'Salah catat'], kembali: ['Pembinaan selesai', 'Awal yang baru', 'Kebijakan manajemen'],
  };
  const GRUP = { absen: 'Absensi', patroli: 'Patroli', laporan: 'Laporan', serah_terima: 'Serah terima', cek_kehadiran: 'Cek kehadiran', sesi: 'Sesi & keamanan', login: 'Sesi & keamanan', keamanan: 'Sesi & keamanan', foto: 'Foto', penilaian: 'Penilaian', offline: 'Mode sinyal lemah' };

  Alpine.data('admin', () => ({
    UG, CATATAN, GRUP_MENU, FILTER_INBOX, cari: '', ibF: 'semua', ib: { pergi: {}, tutup: bacaTutup() }, tema: UG.ui?.tema?.label?.() || '', view: 'boot', loading: false, err: '', f: { username: '', password: '', tampil: false }, user: null, tab: 'dashboard', jam: '', msg: { err: '' }, zoom: null, menu: false, memuat: false,
    d: null, nl: { periode: '', data: null, detail: null, form: { buka: false, err: '' }, kep: { buka: false, t: null, aksi: 'TETAP', poin: '', alasan: '', err: '' } }, jd: { bulan: new Date().toISOString().substring(0, 7), g: null, sel: null, berkas: null, tampilPeringatan: false }, units: [], fu: { unit: '', dari: '', sampai: '', hasil: null },
    rw: { jenis: 'absensi', rentang: 'hari', tanggal: '', cari: '', batal: false, info: null, data: [], pat: null, jejak: null }, ek: { buka: false, preset: 'periode', dari: '', sampai: '', pengguna_id: '', satpam: [], err: '' }, rf: { buka: false, mode: 'tambah', jenis: '', row: null, fields: [], v: {}, awal: {}, opsi: {}, err: '' }, tj: null, cekRiwayat: [], ck: { preset: 'periode', dari: '', sampai: '', pengguna_id: '', stat: null }, sk: null, skf: { pengguna_id: '', batal: false }, spf: { buka: false, pengguna_id: '', tingkat: 'TEGURAN_LISAN', tanggal: '', nomor: '', potongan_gaji_persen: '', potongManual: false, alasan: '', temuan_id: null, periode_penilaian: null, alasanRek: [], surat: null, err: '' }, pengguna: [], pf: { cari: '', peran: '', status: '' }, pg: { buka: false, id: null, nama: '', username: '', no_hp: '', peran: 'SATPAM', peranAsli: null, password: '', err: '' }, pd: null, ps: null, ca: [], rute: null, rt: { buka: false, id: null, pos_id: null, pos: '', tipe: 'UNIT', kode_unit: '', nama: '', unit: false, err: '' }, kat: null, kf: { buka: false, id: null, kode: '', nama: '', poin: 0, tingkat: 'RINGAN', aspek: '', aktif: 1, usulan: 1, konfirmasi: false, alasan: '', err: '' },

    get tabs() { return SEMUA.filter((t) => !t.su || this.user?.peran === 'SUPERADMIN'); },
    get grupAktif() { return GRUP_MENU.find((g) => g.tabs.includes(this.tab)) || GRUP_MENU[0]; },
    labelTab(k) { return { dashboard: 'Beranda', penilaian: 'Penilaian', sanksi: 'Sanksi & SP', tinjauan: 'Tinjauan', riwayat: 'Riwayat', foto: 'Foto per Unit', cek: 'Cek Kehadiran', jadwal: 'Jadwal', pengguna: 'Pengguna', rute: 'Rute & Unit', katalog: 'Katalog Temuan', pengaturan: 'Pengaturan' }[k] || k; },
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
    ibTerima(x) { return this.c(() => this.ibSelesai(x, async () => { await UG.api('POST', 'admin/tinjauan/' + x.sub + '/' + x.id, { json: { keputusan: 'TERIMA' } }); this.ok(x.nama + ': diterima.'); })); },
    async ibTemuan(x) {
      const c = await UG.isian({ judul: 'Jadikan temuan: ' + x.nama, pesan: x.judul + (x.kode === 'T-05' ? ' → T-05 laporan terlambat (−2).' : (x.sub === 'patroli' ? ' → T-06 (−5).' : ' → T-09 (−5).')), label: 'Catatan (opsional)', pilihan: CATATAN.temuan, ya: 'Jadikan temuan', multiline: true, bahaya: true });
      if (c === null) return;
      return this.c(() => this.ibSelesai(x, async () => { await UG.api('POST', 'admin/tinjauan/' + x.sub + '/' + x.id, { json: { keputusan: 'TEMUAN', catatan: c, ...(x.kode ? { kode: x.kode } : {}) } }); this.ok('Temuan tercatat; ' + x.nama + ' diberi tahu.'); }));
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
    async lihatFotoInbox(x) { const u = await UG.blobUrl(x.berkas_id); if (u) this.besar(u, x.nama + ' · ' + x.judul); },

    get tabAktif() { return SEMUA.find((t) => t.k === this.tab) || SEMUA[0]; },
    get rwKolom() { return { absensi: ['waktu', 'nama', 'pos', 'jenis', 'status_waktu', 'jarak_m', 'tinjauan_status'], patroli: ['waktu', 'nama', 'pos', 'slot', 'status', 'kondisi', 'durasi'], laporan: ['waktu', 'nama', 'pos', 'jenis', 'kondisi', 'status_waktu', 'catatan'], 'serah-terima': ['waktu', 'nama', 'ke', 'pos', 'status', 'paket_sisa', 'catatan_penerima'], kendala: ['waktu', 'nama', 'jenis', 'narasi'] }[this.rw.jenis]; },
    get bertugas() { return (this.d?.pos || []).reduce((n, p) => n + p.petugas.length, 0); },
    get sedangPatroli() { return (this.d?.pos || []).reduce((n, p) => n + p.petugas.filter((o) => o.status === 'PATROLI').length, 0); },
    get posKosong() { return (this.d?.pos || []).some((p) => !p.petugas.length); },
    get slotDue() { return (this.d?.slot || []).filter((s) => s.status !== 'MENUNGGU' || UG.clock.parse(s.batas_kirim_at) < UG.clock.now()).length; },
    get slotOk() { return (this.d?.slot || []).filter((s) => s.status === 'TEPAT_WAKTU' || s.status === 'TERLAMBAT').length; },
    get jmlTinjauan() { const a = this.d?.antrean; return a ? a.absen_di_luar_area + a.patroli_singkat + a.cek_di_luar_area : (this.tj ? this.tj.absensi.length + this.tj.patroli.length + this.tj.cek.length : 0); },
    get hariList() { const [y, m] = this.jd.bulan.split('-').map(Number); const n = new Date(y, m, 0).getDate(); const hi = UG.clock.fmt().substring(0, 10); return Array.from({ length: n }, (_, i) => { const d = new Date(Date.UTC(y, m - 1, i + 1)); const w = d.getUTCDay(); return { n: i + 1, wd: ['M', 'S', 'S', 'R', 'K', 'J', 'S'][w], we: w === 0 || w === 6, today: `${this.jd.bulan}-${String(i + 1).padStart(2, '0')}` === hi }; }); },
    get kelompokPengaturan() { const m = {}; (this.ps?.pengaturan || []).forEach((r) => { const g = GRUP[r.kunci.split('.')[0]] || 'Lainnya'; (m[g] ||= []).push(r); }); return Object.entries(m).map(([judul, item]) => ({ nama: judul, judul, item })); },

    async init() {
      await UG.init();
      window.addEventListener('ug:logout', () => { UG.store.token = null; UG.store.user = null; location.replace('/'); });
      window.addEventListener('ug:unlock', () => { this.f.password = ''; this.err = ''; this.view = 'unlock'; });
      setInterval(() => (this.jam = UG.clock.fmt()), 1000);
      setInterval(() => { if (!document.hidden && this.view === 'app' && this.tab === 'dashboard') this.muatDashboard(); }, 8000);
      this.rw.tanggal = UG.clock.fmt().substring(0, 10); this.fu.dari = this.fu.sampai = this.rw.tanggal;
      const u = UG.store.user;
      if (!UG.store.token || !u) { location.replace('/'); return; }          // belum login → pintu utama
      if (u.peran === 'SATPAM') { location.replace('/'); return; }           // satpam punya aplikasinya sendiri
      this.user = u; this.view = 'app'; this.buka('dashboard');
      UG.ui.navigasi({ diAkar: () => this.view !== 'app' || this.tab === 'dashboard', keAkar: () => this.buka('dashboard') });
      UG.ui.tarikSegarkan({ aktif: () => this.view === 'app', segarkan: () => this.muatTab() });
    },
    bad(e) { this.msg.err = e?.pesan || String(e); window.scrollTo({ top: 0, behavior: 'smooth' }); },
    ok(m) { UG.toast(m, 'ok'); },
    async c(fn) { this.memuat = true; try { return await fn(); } catch (e) { if (e?.kode === 'PASSWORD_REQUIRED') return; this.bad(e); } finally { this.memuat = false; } },
    jamHM: (s) => (s ? s.substring(11, 16) : ''),
    tglPanjang: (t) => new Date(t + 'T00:00:00+07:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
    foto(id, el) { UG.blobUrl(id).then((u) => { if (u) el.src = u; }); },
    besar(src, cap) { if (src) this.zoom = { src, cap }; },

    async unlock() { this.loading = true; try { await UG.api('POST', 'auth/unlock', { json: { password: this.f.password } }); this.f.password = ''; this.view = 'app'; this.buka(this.tab); } catch (e) { this.err = e.pesan; } finally { this.loading = false; } },
    keluar() { UG.api('POST', 'auth/logout').catch(() => {}).finally(() => { UG.store.token = null; UG.store.user = null; location.replace('/'); }); },

    buka(t) { this.tab = t; this.msg.err = ''; this.menu = false; this.muatTab(); window.scrollTo({ top: 0 }); },
    muatTab() { return ({ dashboard: () => this.muatDashboard(), penilaian: () => this.muatPenilaian(), jadwal: () => this.muatJadwal(), foto: () => this.muatUnit(), riwayat: () => this.muatRiwayat(), tinjauan: () => this.muatTinjauan(), cek: () => this.muatCek(), pengguna: () => this.muatPengguna(), rute: () => this.muatRute(), sanksi: () => this.muatSanksi(), katalog: () => this.muatKatalog(), pengaturan: () => this.muatPengaturan() }[this.tab] || (() => {}))(); },

    /* dashboard */
    muatDashboard() { return this.c(async () => { this.d = await UG.api('GET', 'admin/dashboard'); this.ib.pergi = {}; }); },
    async cekManual() { if (!(await UG.konfirmasi({ judul: 'Picu cek kehadiran?', pesan: 'Semua petugas yang sedang bertugas akan diminta swafoto dalam 10 menit.', ya: 'Picu sekarang', bahaya: true }))) return; return this.c(async () => { const r = await UG.api('POST', 'admin/cek-kehadiran', { json: {} }); this.ok('Cek kehadiran dikirim ke ' + r.target + ' petugas (batas ' + UG.clock.jam(r.batas_at) + ').'); this.muatTab(); }); },

    async bukaPulang(o) {
      const a = await UG.isian({ judul: 'Buka Absen Pulang ' + o.nama + '?', pesan: 'Pakai hanya bila petugas pengganti tidak hadir sehingga serah terima tidak mungkin dilakukan. Tindakan ini tercatat di audit.', label: 'Catatan (opsional)', pilihan: CATATAN.override, ya: 'Buka kunci', bahaya: true, multiline: true });
      if (a === null) return;
      return this.c(async () => { await UG.api('POST', 'admin/jadwal/' + o.jadwal_id + '/pulang-override', { json: { alasan: a } }); this.ok(o.nama + ' kini dapat Absen Pulang.'); this.muatDashboard(); });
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
    async batalRiwayat(r) {
      const a = await UG.isian({ judul: 'Hapus data ini?', label: 'Data disembunyikan dari riwayat & temuan berpoinnya dibatalkan. Bisa dipulihkan. Catatan (opsional):', pilihan: CATATAN.hapus, multiline: true, ya: 'Hapus', bahaya: true });
      if (a === null) return;
      return this.c(async () => { await UG.api('POST', 'admin/riwayat/' + this.rw.jenis + '/' + r.id + '/batal', { json: { alasan: a } }); this.ok('Data dihapus (dibatalkan). Centang "Tampilkan yang dibatalkan" untuk memulihkan.'); await this.muatRiwayat(); });
    },
    async pulihRiwayat(r) {
      const a = await UG.isian({ judul: 'Pulihkan data ini?', label: 'Data tampil lagi & temuan berpoin terkait dibuat ulang. Catatan (opsional):', pilihan: CATATAN.pulih, multiline: true, ya: 'Pulihkan' });
      if (a === null) return;
      return this.c(async () => { await UG.api('POST', 'admin/riwayat/' + this.rw.jenis + '/' + r.id + '/pulih', { json: { alasan: a } }); this.ok('Data dipulihkan.'); await this.muatRiwayat(); });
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
    async kembalikan100(uid, nama) {
      const dariRincian = !uid; const det = this.nl.detail;
      uid = uid || det.pengguna.id; nama = nama || det.pengguna.nama;
      const periode = dariRincian ? (this.nl.periode || '') : (this.d?.nilai?.periode || '');
      const pesan = dariRincian ? this.jmlBerpoin + ' temuan berpoin periode ' + det.nilai.label + ' dibatalkan sekaligus.' : 'Semua temuan berpoin periode berjalan dibatalkan sekaligus.';
      const a = await UG.isian({ judul: 'Kembalikan nilai ' + nama + ' ke 100?', pesan: pesan + ' Semuanya tetap tercatat dan bisa diurungkan.', label: 'Catatan (opsional)', pilihan: CATATAN.kembali, ya: 'Kembalikan ke 100' });
      if (a === null) return;
      return this.c(async () => {
        const r = await UG.api('POST', 'admin/penilaian/' + uid + '/kembalikan?periode=' + periode, { json: { alasan: a } });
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
        const uid = this.nl.detail?.pengguna?.id; await this.muatPenilaian(); if (uid) await this.bukaNilai(uid);
      });
    },
    async tutupBuku() {
      if (!(await UG.konfirmasi({ judul: 'Tutup buku periode ' + this.nl.data.label + '?', pesan: 'Nilai akhir, kategori, dan peringkat disimpan permanen. Temuan periode ini tidak bisa diubah lagi.', ya: 'Tutup buku', bahaya: true }))) return;
      return this.c(async () => { await UG.api('POST', 'admin/penilaian/tutup', { json: { periode: this.nl.periode } }); this.ok('Periode ditutup.'); await this.muatPenilaian(); });
    },

    /* tinjauan */
    muatTinjauan() { return this.c(async () => { this.tj = await UG.api('GET', 'admin/tinjauan'); }); },
    async putus(tipe, id, k, kode) {
      const jenis = kode === 'T-05' ? 'T-05 · Laporan terlambat (−2)' : { absensi: 'T-09 · Absen di luar area tidak dapat diterima (−5)', cek: 'T-09 · Di luar area, tidak dapat diterima (−5)', patroli: 'T-06 · Patroli tidak dilakukan semestinya (−5)' }[tipe];
      const c = await UG.isian({ judul: k === 'TEMUAN' ? 'Jadikan temuan: ' + jenis : 'Terima tinjauan', label: 'Catatan (opsional)', pilihan: k === 'TEMUAN' ? CATATAN.temuan : CATATAN.terima, ya: 'Simpan', multiline: true, bahaya: k === 'TEMUAN' });
      if (c === null) return;
      return this.c(async () => { await UG.api('POST', 'admin/tinjauan/' + tipe + '/' + id, { json: { keputusan: k, catatan: c, ...(kode ? { kode } : {}) } }); this.ok(k === 'TEMUAN' ? 'Temuan tercatat; satpam diberi tahu.' : 'Keputusan tersimpan.'); this.muatTinjauan(); });
    },

    /* cek kehadiran + statistik (FR-55) */
    setPresetCek() { const r = this.rentangPreset(this.ck.preset); if (r) { [this.ck.dari, this.ck.sampai] = r; this.muatCek(); } },
    muatCek() {
      if (!this.ck.dari) { [this.ck.dari, this.ck.sampai] = this.rentangPreset('periode'); }
      const q = new URLSearchParams({ dari: this.ck.dari, sampai: this.ck.sampai });
      const q2 = new URLSearchParams(q); if (this.ck.pengguna_id) q2.set('pengguna_id', this.ck.pengguna_id);
      return this.c(async () => { [this.ck.stat, this.cekRiwayat] = await Promise.all([UG.api('GET', 'admin/cek-kehadiran/statistik?' + q), UG.api('GET', 'admin/cek-kehadiran?' + q2)]); });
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
        alasan: r ? r.alasan.join('; ') : '', temuan_id: r?.temuan_id || null, periode_penilaian: r?.periode_penilaian || null, alasanRek: r?.alasan || [], surat: null, err: '' };
    },
    simpanSp() {
      const f = this.spf; f.err = '';
      const fd = new FormData(); for (const k of ['pengguna_id', 'tingkat', 'tanggal', 'nomor', 'potongan_gaji_persen', 'alasan', 'temuan_id', 'periode_penilaian']) if (f[k] != null) fd.append(k, f[k]);
      if (f.surat) fd.append('surat', f.surat);
      return this.c(async () => {
        try { await UG.api('POST', 'admin/sanksi', { form: fd }); } catch (e) { f.err = e.pesan || 'Gagal menyimpan.'; return; }
        f.buka = false; this.ok('Tercatat. Satpam diberi tahu lewat notifikasi.'); await this.muatSanksi();
      });
    },
    unggahSurat(r, ev) {
      const file = ev.target.files[0]; ev.target.value = ''; if (!file) return;
      const fd = new FormData(); fd.append('surat', file);
      return this.c(async () => { await UG.api('POST', 'admin/sanksi/' + r.id + '/surat', { form: fd }); this.ok('Surat tersimpan.'); await this.muatSanksi(); });
    },
    async lihatSurat(r) { const u = await UG.blobUrl(r.berkas_id); if (u) window.open(u, '_blank'); else this.bad({ pesan: 'Surat tidak dapat dibuka.' }); },
    async batalSp(r) {
      const a = await UG.isian({ judul: 'Batalkan ' + r.label + ' ' + r.nama + '?', label: 'Hanya untuk salah catat. Catatan tetap tersimpan sebagai jejak. Catatan (opsional):', pilihan: CATATAN.batalSp, multiline: true, ya: 'Batalkan', bahaya: true });
      if (a === null) return;
      return this.c(async () => { await UG.api('POST', 'admin/sanksi/' + r.id + '/batal', { json: { alasan: a } }); this.ok('Catatan dibatalkan.'); await this.muatSanksi(); });
    },

    /* superadmin */
    muatPengguna() { const q = new URLSearchParams(Object.entries(this.pf).filter(([, v]) => v)).toString(); return this.c(async () => { this.pengguna = await UG.api('GET', 'superadmin/pengguna' + (q ? '?' + q : '')); }); },
    async bukaDetail(id) { return this.c(async () => { this.pd = await UG.api('GET', 'superadmin/pengguna/' + id); }); },
    async segarkanPengguna(id) { await this.muatPengguna(); if (this.pd && (id ?? this.pd.id)) { try { this.pd = await UG.api('GET', 'superadmin/pengguna/' + (id ?? this.pd.id)); } catch { this.pd = null; } } },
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
    async resetPerangkat(u) { const a = await UG.isian({ judul: 'Reset HP ' + u.nama, pesan: 'Satpam akan dapat login di HP baru. Sesi di HP lama langsung berakhir.', label: 'Catatan (opsional)', pilihan: CATATAN.reset, ya: 'Reset perangkat', bahaya: true }); if (a === null) return; return this.c(async () => { await UG.api('POST', 'superadmin/pengguna/' + u.id + '/reset-perangkat', { json: { alasan: a } }); this.ok('Perangkat direset. ' + u.nama + ' dapat login di HP baru.'); this.segarkanPengguna(u.id); }); },
    async ubahPassword(u) { const p = await UG.isian({ judul: 'Ubah password ' + u.nama, label: 'Password baru (min. ' + (u.peran === 'SATPAM' ? 6 : 8) + ' karakter)', min: u.peran === 'SATPAM' ? 6 : 8, ya: 'Simpan' }); if (p === null) return; return this.c(async () => { await UG.api('PUT', 'superadmin/pengguna/' + u.id, { json: { password: p } }); this.ok('Password diubah; sesi aktif dicabut.'); this.segarkanPengguna(u.id); }); },
    bukaKunci(u) { return this.c(async () => { await UG.api('PUT', 'superadmin/pengguna/' + u.id, { json: { buka_kunci: true } }); this.ok('Kunci login dibuka.'); this.segarkanPengguna(u.id); }); },
    async toggleAktif(u) { if (u.aktif == 1 && !(await UG.konfirmasi({ judul: 'Nonaktifkan ' + u.nama + '?', pesan: 'Akun tidak bisa login dan sesi aktifnya dicabut.', ya: 'Nonaktifkan', bahaya: true }))) return; return this.c(async () => { await UG.api('PUT', 'superadmin/pengguna/' + u.id, { json: { aktif: u.aktif == 1 ? 0 : 1 } }); this.ok(u.aktif == 1 ? 'Akun dinonaktifkan.' : 'Akun diaktifkan kembali.'); this.segarkanPengguna(u.id); }); },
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
