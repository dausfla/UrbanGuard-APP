<!doctype html>
<html lang="id">
<head>
<?= view('partials_head') ?>
<title>Urban Guard — Superadmin</title>
<link rel="stylesheet" href="<?= aset('/assets/css/admin.css') ?>">
</head>
<body class="adm2" x-data="admin()" x-cloak x-effect="$store.toast.nonav=false">
<?= view('partials_icons') ?>

<!-- Tidak ada form login di sini: satu pintu di halaman utama (/) -->
<template x-if="view==='boot'"><main class="login"><div class="card center stack"><img class="logo" src="/icons/ug-192-any.png" alt=""><div class="muted">Memuat…</div></div></main></template>

<template x-if="view==='unlock'">
  <main class="login">
    <form class="card stack" @submit.prevent="unlock()">
      <img class="logo" src="/icons/ug-192-any.png" alt="">
      <div class="center"><h1>Sesi terkunci</h1><div class="muted">Masukkan password untuk melanjutkan</div></div>
      <div class="field"><label for="p2">Password</label><div class="input-wrap"><svg class="i"><use href="#i-lock"/></svg><input id="p2" type="password" autocomplete="current-password" x-model="f.password"></div></div>
      <p class="err" x-show="err" x-text="err" role="alert"></p>
      <button class="btn btn-primary btn-block" style="min-height:54px" :disabled="loading||!f.password">Buka</button>
      <button type="button" class="btn btn-ghost" @click="keluar()">Ganti akun</button>
    </form>
  </main>
</template>

<!-- ================= APLIKASI ================= -->
<template x-if="view==='app'">
<div class="a2">
  <!-- sidebar (desktop) -->
  <aside class="a2-side" aria-label="Navigasi">
    <div class="a2-me"><span class="a2-av" x-data="ava" x-effect="set(user.id, user.foto, user.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span><div class="grow" style="min-width:0"><b class="ell" x-text="user.nama"></b><small>Casa Nawasena</small></div></div>
    <div class="a2-lbl">Menu</div>
    <nav class="a2-nav">
      <template x-for="g in GRUP_MENU.slice(0,4)" :key="g.k"><button :class="grupAktif.k===g.k?'on':''" @click="buka(g.tabs[0])"><svg class="i"><use :href="'#i-'+g.i"/></svg><span x-text="g.t"></span><span class="n" x-show="jmlGrup(g)>0" x-text="jmlGrup(g)||''"></span></button></template>
    </nav>
    <div class="a2-lbl">Lainnya</div>
    <nav class="a2-nav">
      <button :class="grupAktif.k==='atur'?'on':''" @click="buka('rute')"><svg class="i"><use href="#i-sliders"/></svg><span>Atur</span></button>
      <a href="/panduan"><svg class="i"><use href="#i-file"/></svg><span>Panduan</span></a>
      <button @click="keluar()"><svg class="i"><use href="#i-logout"/></svg><span>Keluar</span></button>
    </nav>
    <div class="grow"></div>
    <div class="a2-remind" x-show="pengingat" x-transition.opacity><b x-text="pengingat?.judul"></b><small x-text="pengingat?.isi"></small><button class="btn btn-sm" @click="buka('penilaian')" x-text="pengingat?.tombol"></button></div>
  </aside>

  <div class="a2-main">
    <header class="a2-top">
      <img src="/icons/ug-192-any.png" width="30" height="30" class="a2-logo" alt="">
      <div class="a2-crumb"><span x-text="grupAktif.t"></span><template x-if="grupAktif.tabs.length>1"><span> / <b x-text="tabAktif.t"></b></span></template></div>
      <div class="a2-tools">
        <div class="a2-cari" @click.outside="cari=''" @keydown.escape="cari=''">
          <label class="a2-search"><svg class="i"><use href="#i-search"/></svg><input type="search" x-model="cari" placeholder="Cari satpam atau menu" aria-label="Cari satpam atau menu"></label>
          <div class="a2-hasil" x-show="cari.trim().length>0" x-transition.opacity.duration.150ms>
            <template x-for="h in hasilCari" :key="h.k"><button @click="pilihCari(h)"><svg class="i"><use :href="'#i-'+h.i"/></svg><span class="grow" x-text="h.t"></span><small x-text="h.s"></small></button></template>
            <div class="xs muted" style="padding:10px 12px" x-show="!hasilCari.length">Tidak ditemukan.</div>
          </div>
        </div>
        <button class="a2-ic" @click="buka('dashboard')" aria-label="Perlu tindakan" title="Perlu tindakan"><svg class="i"><use href="#i-bell"/></svg><span class="dot" x-show="inboxAktif.length>0"></span></button>
        <button class="a2-ic" @click="muatTab()" aria-label="Muat ulang" title="Muat ulang" :class="memuat?'putar':''"><svg class="i"><use href="#i-refresh"/></svg></button>
        <button class="a2-ic" @click="UG.ui.tema.putar(); tema = UG.ui.tema.label()" :aria-label="'Tampilan: '+tema" :title="'Tampilan: '+tema"><svg class="i"><use :href="tema && (UG.ui.tema.mode==='auto' ? '#i-clock' : (document.documentElement.dataset.theme==='dark'?'#i-moon':'#i-sun'))"/></svg></button>
        <button class="btn btn-primary a2-cta" :disabled="cekTerkunci" @click="cekManual()" :title="cekTerkunci ? 'Semua petugas sedang patroli atau dicek' : 'Picu cek kehadiran'"><svg class="i"><use href="#i-pin"/></svg><span>Picu cek kehadiran</span></button>
        <button class="a2-ic a2-akun" @click="menu=true" aria-label="Akun & menu"><span class="a2-akun-av" x-data="ava" x-effect="set(user.id, user.foto, user.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span></button>
      </div>
    </header>
    <div class="a2-subnav" x-show="grupAktif.tabs.length>1"><div class="a2-seg" role="tablist">
      <template x-for="k in grupAktif.tabs" :key="k"><button role="tab" :aria-selected="tab===k" :class="tab===k?'on':''" @click="buka(k)"><span x-text="labelTab(k)"></span><span class="n" x-show="k==='tinjauan' && jmlTinjauan>0" x-text="k==='tinjauan' && jmlTinjauan ? jmlTinjauan : ''"></span></button></template>
    </div></div>

    <div class="content stack-l">
      <div class="banner bad" x-show="msg.err" @click="msg.err=''" role="alert"><svg class="i"><use href="#i-alert"/></svg><div x-text="msg.err"></div></div>

      <!-- ===== BERANDA ===== -->
      <section x-show="tab==='dashboard'" class="stack-l">
        <div class="a2-hello"><h1 x-text="UG.salam()+', '+namaDepan"></h1><p x-text="ringkasHari"></p></div>
        <template x-if="!d"><div class="a2-grid"><div class="skel span-2" style="height:300px"></div><div class="skel" style="height:300px"></div><div class="skel" style="height:240px"></div><div class="skel" style="height:240px"></div><div class="skel" style="height:240px"></div></div></template>
        <template x-if="d"><div class="a2-grid">
          <!-- Perlu tindakan -->
          <section class="card a2-card span-2" aria-label="Perlu tindakan">
            <div class="a2-h"><h2>Perlu tindakan</h2><span class="sub" x-text="inboxAktif.length+' item'"></span>
              <div class="r"><button class="btn btn-sm" x-show="jmlWajar>0" @click="terimaWajar()" :disabled="memuat" title="Absen / cek kehadiran di luar area ≤ 300 m"><svg class="i"><use href="#i-check"/></svg><span x-text="'Terima yang wajar ('+jmlWajar+')'"></span></button></div></div>
            <div class="a2-seg kecil" role="tablist" style="margin-bottom:12px">
              <template x-for="f in FILTER_INBOX" :key="f.k"><button :class="ibF===f.k?'on':''" @click="ibF=f.k"><span x-text="f.t"></span><span class="c" x-show="jmlInbox(f.k)>0" x-text="jmlInbox(f.k)||''"></span></button></template>
            </div>
            <div class="a2-inbox">
              <template x-for="x in inboxTampil" :key="x.kunci"><div class="a2-row" :class="ib.pergi[x.kunci]?'pergi':''">
                <span class="a2-type" :class="x.tipe" x-text="{tinjau:'Tinjauan',klar:'Klarifikasi',sp:'Rekomendasi',kendala:'Kendala'}[x.tipe]"></span>
                <div class="t"><b x-text="x.nama+' · '+x.judul"></b><span x-text="x.detail"></span></div>
                <div class="a2-act">
                  <template x-if="x.tipe==='tinjau'"><span class="a2-act">
                    <button class="btn btn-sm" x-show="x.sub==='patroli' || x.berkas_id" @click="bukaTinjau(antreInbox, x, 'dashboard')">Lihat foto</button>
                    <button class="btn btn-sm" @click="ibTerima(x)">Terima</button>
                    <button class="btn btn-sm" @click="ibTemuan(x)" x-text="x.kode==='T-05'?'Jadikan T-05':'Jadikan temuan'"></button></span></template>
                  <template x-if="x.tipe==='klar'"><span class="a2-act">
                    <button class="btn btn-sm" @click="ibPutus(x,'BATALKAN')">Batalkan poin</button>
                    <button class="btn btn-sm" @click="ibPutus(x,'TETAP')">Tetap</button></span></template>
                  <template x-if="x.tipe==='sp'"><span class="a2-act">
                    <button class="btn btn-sm btn-primary" @click="buka('sanksi'); bukaSp(x.rek)">Catat SP</button>
                    <button class="btn btn-sm" @click="spd={judul:x.judul,nama:x.nama,rincian:x.rek.rincian}">Lihat detail</button>
                    <button class="btn btn-sm" @click="ibTutup(x)">Nanti</button></span></template>
                  <template x-if="x.tipe==='kendala'"><span class="a2-act">
                    <button class="btn btn-sm" @click="ibTutup(x)">Tandai dibaca</button></span></template>
                </div></div></template>
              <div class="a2-empty" x-show="!inboxTampil.length"><svg class="i"><use href="#i-check"/></svg><b>Semua beres</b><span x-text="ibF==='semua'?'Tidak ada yang perlu dicek sekarang.':'Tidak ada item di kategori ini.'"></span></div>
            </div>
          </section>

          <!-- Bertugas sekarang -->
          <section class="card a2-card a2-duty" aria-label="Bertugas sekarang">
            <div class="a2-h"><h2>Bertugas sekarang</h2><div class="r"><span class="sub" x-text="bertugas+' petugas'"></span></div></div>
            <div class="stack-s">
              <template x-for="k in (d.cek_berjalan||[])" :key="k.id"><div class="banner" :class="+k.sampai?'info':'bad'"><svg class="i"><use href="#i-pin"/></svg><div class="grow"><b x-text="'Cek '+k.nama+' s.d. '+jamHM(k.batas_at)"></b><div class="xs" x-text="+k.sampai ? 'Notifikasi sampai di HP, menunggu swafoto.' : 'Notifikasi belum terbukti sampai. Telepon bila perlu.'"></div></div><a class="btn btn-sm" x-show="!+k.sampai && k.no_hp" :href="'tel:'+k.no_hp">Telepon</a></div></template>
              <template x-for="p in d.pos" :key="p.kode"><div class="stack-s">
                <template x-for="o in p.petugas" :key="o.jadwal_id"><div class="a2-person klik" role="button" tabindex="0" @click="bukaDetailAbsen(o.jadwal_id)" @keydown.enter="bukaDetailAbsen(o.jadwal_id)" :title="'Detail absensi '+o.nama">
                  <span class="a2-av" x-data="ava" x-effect="set(o.pengguna_id, fp(o.pengguna_id), o.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span>
                  <div class="t"><b x-text="o.nama"></b><small x-text="p.nama+' · masuk '+jamHM(o.masuk_at)+(o.di_luar_area?' · di luar area':'')"></small></div>
                  <span class="a2-st" :class="{STANDBY:'jaga',PATROLI:'patroli',DI_LUAR_POS:'luar'}[o.status]" x-text="{STANDBY:'Jaga pos',PATROLI:'Patroli',DI_LUAR_POS:'Di luar pos'}[o.status]||o.status"></span></div></template>
                <template x-for="m in (p.menunggu_masuk||[])" :key="m.jadwal_id"><div class="a2-person tunggu">
                  <span class="a2-av" x-data="ava" x-effect="set(m.pengguna_id, fp(m.pengguna_id), m.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span><div class="t"><b x-text="m.nama"></b><small x-text="p.nama+' · shift '+m.shift+' '+jamHM(m.mulai_at)"></small></div>
                  <span class="a2-st" :class="m.terlambat?'telat':''" x-text="m.terlambat?'Belum masuk':'Segera masuk'"></span></div></template>
                <div class="a2-person kosong" x-show="!p.petugas.length && !(p.menunggu_masuk||[]).length"><span class="a2-av">—</span><div class="t"><b x-text="p.nama"></b><small>Tidak ada petugas</small></div><span class="a2-st telat">Kosong</span></div>
              </div></template>
              <div class="a2-next" x-show="slotBerikut"><span>Laporan berikutnya</span><b x-text="slotBerikut ? jamHM(slotBerikut.jam_lapor)+' · '+slotBerikut.pos.replace('POS','Pos ')+' · '+sisaKe(slotBerikut.jam_lapor) : ''"></b></div>
            </div>
          </section>

          <!-- Kehadiran 7 hari -->
          <section class="card a2-card" aria-label="Kehadiran 7 hari">
            <div class="a2-h"><h2>Kehadiran 7 hari</h2><div class="r"><span class="sub" x-text="rentangMinggu"></span></div></div>
            <div class="a2-legend"><span><i class="a"></i>Tepat waktu</span><span><i class="b"></i>Terlambat / mangkir</span></div>
            <div class="a2-bars"><template x-for="(h,i) in (d.minggu?.hari||[])" :key="h.tanggal"><div class="a2-day" :title="h.tanggal+': '+h.tepat+' tepat, '+h.telat+' terlambat, '+h.mangkir+' mangkir'">
              <i class="a" :style="'height:'+tinggiBar(h,'a')+'%;animation-delay:'+(i*60)+'ms'"></i><i class="b" :style="'height:'+tinggiBar(h,'b')+'%;animation-delay:'+(i*60+30)+'ms'"></i></div></template></div>
            <div class="a2-days"><template x-for="h in (d.minggu?.hari||[])" :key="h.tanggal"><span x-text="h.hari"></span></template></div>
            <div class="a2-big"><b x-text="d.minggu?.persen!=null ? d.minggu.persen+'%' : '—'"></b><small>tepat waktu</small><span class="a2-delta" x-show="d.minggu?.delta!=null" x-text="(d.minggu?.delta>=0?'↑ ':'↓ ')+Math.abs(d.minggu?.delta||0)+'% vs 7 hari lalu'"></span></div>
          </section>

          <!-- Hari ini -->
          <section class="card a2-card" aria-label="Hari ini">
            <div class="a2-h"><h2>Hari ini</h2></div>
            <div class="stack-s">
              <div class="a2-kpi"><div class="a2-ring" :style="'--p:'+persen(d.hari_ini.laporan_masuk,d.hari_ini.laporan_jatuh_tempo)"></div><div class="t"><small>Laporan masuk</small><b x-text="d.hari_ini.laporan_masuk+' / '+d.hari_ini.laporan_jatuh_tempo"></b></div></div>
              <div class="a2-kpi"><div class="a2-ring" :style="'--p:'+persen(d.hari_ini.cek_ok,d.hari_ini.cek_n)"></div><div class="t"><small>Cek kehadiran direspons</small><b x-text="d.hari_ini.cek_n ? persen(d.hari_ini.cek_ok,d.hari_ini.cek_n)+'%' : '—'"></b></div></div>
              <div class="a2-kpi"><div class="a2-ring" :style="'--p:'+(d.hari_ini.tertunda?100:0)"></div><div class="t"><small>Data tertunda (sinyal)</small><b x-text="d.hari_ini.tertunda"></b></div></div>
            </div>
          </section>

          <!-- Terbaik periode ini -->
          <section class="card a2-card a2-best" aria-label="Terbaik periode ini" x-show="terbaik">
            <div class="top"><span class="av" x-data="ava" x-effect="set(terbaik?.pengguna_id, fp(terbaik?.pengguna_id), terbaik?.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span><span class="a2-delta">Peringkat 1</span></div>
            <div><h3 x-text="terbaik?.nama"></h3><div class="sub">Terbaik periode ini</div></div>
            <div class="kv"><span>Nilai</span><b x-text="angka(terbaik?.total||0)"></b></div>
            <div class="kv"><span>Laporan tepat waktu</span><b x-text="(terbaik?.laporan_tepat||0)+' / '+(terbaik?.laporan_total||0)"></b></div>
            <div class="btns"><button class="btn" @click="buka('penilaian'); bukaNilai(terbaik.pengguna_id)">Rincian</button><button class="btn btn-primary" @click="unduhPenilaian()"><svg class="i"><use href="#i-download"/></svg>Excel</button></div>
          </section>

          <!-- Nilai satpam -->
          <section class="card a2-card span-3" aria-label="Nilai satpam">
            <div class="a2-h"><h2>Nilai satpam</h2><span class="sub hide-m" x-text="d.nilai?.label"></span><div class="r"><button class="btn btn-sm" @click="buka('penilaian')">Penilaian lengkap</button></div></div>
            <div class="tbl-wrap"><table class="a2-tbl">
              <thead><tr><th>Satpam</th><th>Nilai</th><th class="hide-m">Kategori</th><th class="hide-m">Aspek A–E</th><th class="hide-m">Temuan</th><th class="hide-m">Laporan tepat</th><th></th></tr></thead>
              <tbody><template x-for="n in (d.nilai?.satpam||[])" :key="n.pengguna_id"><tr>
                <td><div class="a2-who"><span class="a2-av" x-data="ava" x-effect="set(n.pengguna_id, fp(n.pengguna_id), n.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span><b x-text="n.nama"></b></div></td>
                <td class="nowrap"><span class="a2-score" :class="n.total>=100?'full':''" x-text="angka(n.total)"></span> <span class="kat show-m" :class="n.kategori" x-text="n.kategori"></span></td>
                <td class="hide-m"><span class="kat" :class="n.kategori" x-text="n.kategori"></span></td>
                <td class="hide-m"><div class="a2-asp"><template x-for="a in n.aspek" :key="a.kode"><i :title="a.kode+': '+angka(a.skor)+' / '+angka(a.bobot)" :style="'--v:'+(a.bobot?Math.round(100*a.skor/a.bobot):0)"></i></template></div></td>
                <td class="hide-m" x-text="(n.jumlah_temuan?n.jumlah_temuan+' temuan':'—')+(n.klarifikasi_menunggu?' · '+n.klarifikasi_menunggu+' klarifikasi':'')"></td>
                <td class="hide-m mono" x-text="n.laporan_total ? n.laporan_tepat+' / '+n.laporan_total : '—'"></td>
                <td class="act"><button class="a2-link hide-m" x-show="n.total<100" @click="kembalikan100(n.pengguna_id, n.nama)">Kembalikan ke 100</button><button class="a2-link" @click="buka('penilaian'); bukaNilai(n.pengguna_id)">Rincian</button></td></tr></template>
                <tr x-show="!(d.nilai?.satpam||[]).length"><td colspan="7" class="muted">Belum ada satpam.</td></tr></tbody></table></div>
          </section>

          <!-- Laporan hari ini -->
          <section class="card a2-card span-3" aria-label="Jadwal laporan">
            <div class="a2-h"><h2>Jadwal laporan</h2><span class="sub hide-m">18 jam terakhir & 8 jam ke depan</span></div>
            <div class="tbl-wrap"><table class="a2-tbl">
              <thead><tr><th>Jam lapor</th><th>Pos</th><th>Petugas</th><th class="hide-m">Jenis</th><th>Status</th><th class="hide-m">Kondisi</th></tr></thead>
              <tbody><template x-for="s in d.slot" :key="s.id"><tr>
                <td class="mono nowrap"><span class="hide-m" x-text="s.jam_lapor.substring(5,10)+' '"></span><span x-text="s.jam_lapor.substring(11,16)"></span></td><td class="nowrap" x-text="s.pos.replace('POS','Pos ')"></td><td x-text="s.nama"></td><td class="hide-m" x-text="s.jenis"></td>
                <td><span class="pill" :class="{TEPAT_WAKTU:'ok',TERLAMBAT:'warn',TIDAK_DIKIRIM:'bad',MENUNGGU:''}[s.status]" x-text="{TEPAT_WAKTU:'Tepat waktu',TERLAMBAT:'Terlambat',TIDAK_DIKIRIM:'Belum masuk',MENUNGGU:'Menunggu'}[s.status]"></span></td>
                <td class="hide-m"><span class="pill" :class="s.kondisi==='ADA_TEMUAN'?'bad':(s.kondisi?'ok':'')" x-text="s.kondisi?s.kondisi.replace('_',' '):'—'"></span></td></tr></template>
                <tr x-show="!d.slot.length"><td colspan="6" class="muted">Belum ada jadwal laporan.</td></tr></tbody></table></div>
          </section>
        </div></template>
      </section>

      <!-- ===== PENILAIAN KINERJA (PRD §13) ===== -->
      <section x-show="tab==='penilaian'" class="stack-l">
        <div class="row wrap">
          <select style="width:auto" x-model="nl.periode" @change="muatPenilaian()" aria-label="Periode"><template x-for="p in (nl.data?.daftar_periode||[])"><option :value="p.periode" x-text="p.label+(p.berjalan?' (berjalan)':'')"></option></template></select>
          <span class="pill" :class="nl.data?.ditutup?'':'info'" x-text="nl.data?.ditutup?'Sudah ditutup':'Periode terbuka'"></span>
          <span class="grow"></span>
          <button class="btn" x-show="nl.data && nl.data.bisa_tutup && !nl.data.ditutup" @click="tutupBuku()"><svg class="i"><use href="#i-lock"/></svg>Tutup buku</button>
          <button class="btn" @click="unduhPenilaian()" :disabled="memuat"><svg class="i"><use href="#i-download"/></svg>Ekspor Excel</button>
          <button class="btn btn-primary" @click="bukaCatat()"><svg class="i"><use href="#i-plus"/></svg>Catat temuan</button>
        </div>
        <div class="banner info"><svg class="i"><use href="#i-info"/></svg><div>Setiap periode (tgl 26 – 25) satpam mulai <b>100 poin</b>: A 20 · B 30 · C 20 · D 15 · E 15. Poin berkurang tiap temuan; skor aspek tidak bisa di bawah 0. Kategori: <b>A</b> 90–100 · <b>B</b> 75–89 · <b>C</b> 60–74 · <b>D</b> &lt; 60.</div></div>

        <div class="card stack-s" x-show="nl.data?.klarifikasi?.length">
          <div class="card-title"><svg class="i"><use href="#i-alert"/></svg>Klarifikasi menunggu keputusan <span class="pill warn" x-text="nl.data?.klarifikasi?.length"></span></div>
          <template x-for="k in (nl.data?.klarifikasi||[])" :key="k.id"><div class="row top" style="padding:10px 0;border-top:1px solid var(--line)">
            <div class="grow"><div class="b" x-text="k.satpam+' · '+k.kode+' (−'+angka(k.poin_efektif)+')'"></div><div class="xs muted" x-text="k.nama"></div><div class="sm" style="margin-top:4px" x-text="'“'+k.narasi+'”'"></div></div>
            <button class="btn btn-sm btn-primary" @click="bukaKeputusan({id:k.temuan_id, kode:k.kode, nama:k.nama, poin:+k.poin_efektif, satpam:k.satpam, klarifikasi:{narasi:k.narasi}})">Putuskan</button></div></template>
        </div>

        <template x-if="!nl.data"><div class="skel" style="height:220px"></div></template>
        <template x-if="nl.data"><div class="stack rekap-hp">
          <template x-for="r in nl.data.rekap" :key="r.pengguna_id"><button class="card nilai-hp" @click="bukaNilai(r.pengguna_id)">
            <div class="row"><span class="avatar" x-data="ava" x-effect="set(r.pengguna_id, fp(r.pengguna_id), r.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span>
              <div class="grow" style="text-align:left;min-width:0"><div class="b" x-text="r.nama"></div><div class="xs muted" x-text="(r.jumlah_temuan?r.jumlah_temuan+' temuan':'Tanpa temuan')+(r.klarifikasi_menunggu?' · '+r.klarifikasi_menunggu+' klarifikasi':'')"></div></div>
              <b class="mono" style="font-size:1.5rem" x-text="angka(r.total)"></b><span class="kat" :class="r.kategori" x-text="r.kategori"></span></div>
            <div class="aspek-chip"><template x-for="a in r.aspek" :key="a.kode"><span :class="a.skor<a.bobot?'kurang':''"><b x-text="a.kode"></b> <span x-text="angka(a.skor)"></span></span></template></div>
            <div class="xs" style="text-align:left" :class="r.kategori==='A'||r.kategori==='B'?'muted':'t-warn b'" x-text="'Tindak lanjut: '+r.tindak_lanjut"></div>
          </button></template>
        </div></template>
        <template x-if="nl.data"><div class="card pad0 rekap-tbl"><div class="tbl-wrap"><table class="tbl rsp">
          <thead><tr><th>Satpam</th><th>Nilai</th><th>Kategori</th><template x-for="a in ['A','B','C','D','E']"><th x-text="a"></th></template><th>Temuan</th><th>Tindak lanjut</th><th></th></tr></thead>
          <tbody><template x-for="r in nl.data.rekap" :key="r.pengguna_id"><tr class="klik" @click="bukaNilai(r.pengguna_id)">
            <td data-l="Satpam"><b x-text="r.nama"></b></td>
            <td data-l="Nilai"><b class="mono" style="font-size:1.1rem" x-text="angka(r.total)"></b></td>
            <td data-l="Kategori"><span class="kat" :class="r.kategori" x-text="r.kategori"></span> <span class="xs muted" x-text="r.kategori_nama"></span></td>
            <template x-for="a in r.aspek" :key="a.kode"><td :data-l="a.kode+' ('+angka(a.bobot)+')'" class="mono skor-sel" :class="a.skor<a.bobot?'kurang':''" x-text="angka(a.skor)"></td></template>
            <td data-l="Temuan"><span x-text="r.jumlah_temuan"></span> <span class="pill warn xs" x-show="r.klarifikasi_menunggu" x-text="r.klarifikasi_menunggu+' klarifikasi'"></span></td>
            <td data-l="Tindak lanjut" class="sm" x-text="r.tindak_lanjut"></td>
            <td><button class="btn btn-sm" @click.stop="bukaNilai(r.pengguna_id)">Rincian</button></td></tr></template>
            <tr x-show="!nl.data.rekap.length"><td colspan="11" class="muted">Belum ada satpam.</td></tr></tbody></table></div></div></template>
        <div class="xs muted">Temuan otomatis: terlambat (T-01/02), mangkir (T-03), serah terima tak dikonfirmasi 15 mnt (T-04), laporan terlambat (T-05) / tidak dikirim (T-06), patroli &gt; 30 mnt (T-07), cek kehadiran tak direspons (T-20). Lainnya dicatat manual dengan sumber bukti.</div>
      </section>

      <!-- ===== SANKSI & SP (FR-42, BR-19/20) ===== -->
      <section x-show="tab==='sanksi'" class="stack-l">
        <div class="row wrap"><div class="grow sm muted">Sistem hanya <b>merekomendasikan</b> sesuai tangga sanksi. Keputusan, nomor, dan tanda tangan surat tetap oleh manajemen; potong gaji dilakukan di luar aplikasi.</div>
          <button class="btn btn-primary" @click="bukaSp()"><svg class="i"><use href="#i-plus"/></svg>Catat SP / teguran</button></div>
        <div class="card stack-s">
          <div class="card-title"><svg class="i"><use href="#i-alert"/></svg>Rekomendasi sanksi <span class="pill warn" x-show="sk?.rekomendasi?.length" x-text="sk?.rekomendasi?.length"></span></div>
          <template x-if="!sk"><div class="skel" style="height:80px"></div></template>
          <div class="muted sm" x-show="sk && !sk.rekomendasi.length">Tidak ada rekomendasi. Semua temuan periode berjalan sudah ditindaklanjuti atau belum mencapai tangga sanksi.</div>
          <template x-for="r in (sk?.rekomendasi||[])" :key="r.pengguna_id"><div class="row top wrap" style="padding:10px 0;border-top:1px solid var(--line)">
            <div class="grow" style="min-width:220px"><div class="row wrap"><b x-text="r.nama"></b><span class="pill" :class="r.tingkat.startsWith('SP')?'bad':'warn'" x-text="r.label+(r.potongan_gaji_persen?' + potong gaji '+r.potongan_gaji_persen+'%':'')"></span><span class="pill xs" x-show="r.sp_berlaku" x-text="r.sp_berlaku?.label+' berlaku s.d. '+tglPendek(r.sp_berlaku?.berlaku_sampai)"></span></div>
              <div class="b" style="margin:6px 0" x-text="r.rincian.ringkas"></div>
              <?= view('partials_rincian', ['v' => 'r.rincian', 'admin' => 'putus', 'nama' => 'r.nama']) ?>
              <div class="xs muted" style="margin-top:6px" x-show="r.tingkat.startsWith('SP')" x-text="'Jika dicatat hari ini, berlaku sampai '+tglPendek(berlakuSp(sk?.hari_ini))+'.'"></div>
              <div class="sm t-warn b" style="margin-top:6px" x-show="r.rincian.menunggu" x-text="r.rincian.menunggu+' klarifikasi belum diputuskan. Sebaiknya putuskan dulu sebelum mencatat.'"></div>
              <button class="btn btn-primary" style="margin-top:10px" @click="bukaSp(r)" x-text="'Catat '+r.label"></button></div></div></template>
        </div>
        <div class="row wrap"><select style="width:auto" x-model="skf.pengguna_id" @change="muatSanksi()" aria-label="Filter satpam"><option value="">Semua satpam</option><template x-for="s in (sk?.satpam||[])"><option :value="s.id" x-text="s.nama"></option></template></select>
          <label class="row sm rw-batal" style="gap:8px;cursor:pointer"><input type="checkbox" x-model="skf.batal" @change="muatSanksi()" style="width:20px;height:20px">Tampilkan yang dibatalkan</label></div>
        <div class="card pad0"><div class="tbl-wrap"><table class="tbl rsp"><thead><tr><th>Tanggal</th><th>Satpam</th><th>Tingkat</th><th>Nomor</th><th>Berlaku s.d.</th><th>Potong gaji</th><th>Status</th><th>Surat</th><th></th></tr></thead><tbody>
          <template x-for="r in (sk?.daftar||[])" :key="r.id"><tr :style="r.status==='DIBATALKAN'?'opacity:.6':''">
            <td data-l="Tanggal" class="mono" x-text="r.tanggal"></td><td data-l="Satpam"><b x-text="r.nama"></b><div class="xs muted multibaris" x-text="r.rincian?.ringkas||r.alasan"></div><button class="btn btn-sm" style="margin-top:4px" @click="spd={judul:r.label+(r.nomor?' · '+r.nomor:''),nama:r.nama,alasan:r.alasan,rincian:r.rincian}">Detail</button></td>
            <td data-l="Tingkat"><span class="pill" :class="r.tingkat.startsWith('SP')?'bad':'warn'" x-text="r.label"></span></td><td data-l="Nomor" x-text="r.nomor||'—'"></td>
            <td data-l="Berlaku s.d." class="mono" x-text="r.berlaku_sampai||'—'"></td><td data-l="Potong gaji" x-text="r.potongan_gaji_persen?r.potongan_gaji_persen+'%':'—'"></td>
            <td data-l="Status"><span class="pill" :class="{BERLAKU:'bad',BERAKHIR:'',TERCATAT:'info',DIBATALKAN:''}[r.status]" x-text="{BERLAKU:'Berlaku',BERAKHIR:'Berakhir',TERCATAT:'Tercatat',DIBATALKAN:'Dibatalkan'}[r.status]" :title="r.alasan_batal||''"></span></td>
            <td data-l="Surat"><div class="row wrap" style="gap:6px"><button class="btn btn-sm" x-show="r.berkas_id" @click="lihatSurat(r)"><svg class="i"><use href="#i-eye"/></svg>Lihat</button>
              <label class="btn btn-sm" x-show="r.status!=='DIBATALKAN'"><svg class="i"><use href="#i-upload"/></svg><span x-text="r.berkas_id?'Ganti':'Unggah'"></span><input type="file" accept="application/pdf,image/jpeg,image/png" hidden @change="unggahSurat(r,$event)"></label></div></td>
            <td class="act"><button class="btn btn-sm btn-ghost" x-show="r.status!=='DIBATALKAN'" @click="batalSp(r)">Batalkan</button></td></tr></template>
          <tr x-show="sk && !sk.daftar.length"><td colspan="9" class="muted">Belum ada SP / teguran tercatat.</td></tr></tbody></table></div></div>
        <div class="xs muted">Tangga sanksi (BR-19): ringan ke-1 → teguran lisan, ke-2 → teguran tertulis, ke-3 dalam satu periode dihitung sedang · sedang → SP 1 · berat → SP 2 + potong gaji 10% · sangat berat → SP 3 (PHK) · sedang/berat saat SP berlaku → SP naik satu tingkat · nilai kategori D → SP naik satu tingkat, C → teguran tertulis. SP berlaku 6 bulan; potongan gaji maksimal 50% per bulan (BR-20).</div>
      </section>

      <!-- ===== JADWAL ===== -->
      <section x-show="tab==='jadwal'" class="stack">
        <div class="row wrap">
          <input type="month" style="width:auto" x-model="jd.bulan" @change="muatJadwal()" aria-label="Bulan">
          <button class="btn" @click="unduhTemplate()"><svg class="i"><use href="#i-download"/></svg>Template Excel</button>
          <label class="btn btn-soft" style="cursor:pointer"><svg class="i"><use href="#i-file"/></svg><span x-text="jd.berkas?jd.berkas.name:'Pilih berkas .xlsx'"></span><input type="file" accept=".xlsx" class="sr" @change="jd.berkas=$event.target.files[0]"></label>
          <button class="btn btn-primary" :disabled="!jd.berkas" @click="imporJadwal()"><svg class="i"><use href="#i-upload"/></svg>Impor</button>
        </div>
        <div class="row wrap xs"><span class="pill j-L">L Long · Pos 2 · 08–08</span><span class="pill j-P">P Pagi · Pos 1 · 08–20</span><span class="pill j-M">M Malam · Pos 1 · 20–08</span><span class="pill j-OFF">OFF Libur</span></div>
        <template x-if="jd.g && jd.g.peringatan.length"><div class="banner"><svg class="i"><use href="#i-alert"/></svg><div><b x-text="jd.g.peringatan.length+' kombinasi tanggal/shift tidak berisi tepat 1 orang.'"></b> <button type="button" class="btn btn-sm" @click="jd.tampilPeringatan=!jd.tampilPeringatan" x-text="jd.tampilPeringatan?'Sembunyikan':'Lihat detail'"></button>
          <div class="xs" style="margin-top:4px" x-show="jd.tampilPeringatan"><template x-for="w in jd.g.peringatan.slice(0,80)"><span style="margin-right:8px" x-text="w.tanggal.substring(8)+'/'+w.shift+'('+w.jumlah+')'"></span></template></div></div></div></template>
        <template x-if="jd.g"><div class="card pad0"><div class="tbl-wrap" style="max-height:70vh"><table class="jgrid">
          <thead><tr><th class="nm">Satpam</th><template x-for="h in hariList"><th :class="[h.we?'we':'', h.today?'today':'']"><div x-text="h.n"></div><div style="font-weight:500" x-text="h.wd"></div></th></template></tr></thead>
          <tbody><template x-for="s in jd.g.satpam" :key="s.id"><tr><td class="nm" x-text="s.nama"></td>
            <template x-for="h in hariList"><td class="c" :class="['j-'+(sel(s.id,h.n)?.kode||''), h.today?'today':'']" @click="pilihSel(s,h.n)" x-text="sel(s.id,h.n)?.kode||'·'"></td></template></tr></template></tbody></table></div></div></template>
        <div class="xs muted">Klik sel untuk mengubah. Jadwal tanggal yang sudah lewat atau shift yang sudah berjalan tidak dapat diubah.</div>
      </section>

      <!-- ===== FOTO UNIT ===== -->
      <section x-show="tab==='foto'" class="stack">
        <div class="card"><div class="grid g4" style="align-items:end">
          <div class="field"><label>Kode unit</label><select x-model="fu.unit"><option value="">— pilih unit —</option><template x-for="u in units"><option :value="u.kode" x-text="u.kode+' · '+u.pos"></option></template></select></div>
          <div class="field"><label>Dari</label><input type="date" x-model="fu.dari"></div>
          <div class="field"><label>Sampai</label><input type="date" x-model="fu.sampai"></div>
          <button class="btn btn-primary" style="min-height:48px" :disabled="!fu.unit" @click="cariFoto()"><svg class="i"><use href="#i-search"/></svg>Cari foto</button></div></div>
        <div class="banner info" x-show="fu.hasil"><svg class="i"><use href="#i-info"/></svg><div x-text="fu.hasil ? (fu.hasil.jumlah+' foto tampak depan unit '+fu.hasil.unit+', urut jam pengambilan. Gunakan sebagai acuan pencarian rekaman CCTV.') : ''"></div></div>
        <div class="galeri"><template x-for="f in (fu.hasil?.foto||[])" :key="f.foto_id"><figure>
          <img :alt="'Unit '+f.unit" x-init="foto(f.berkas_id,$el)" @click="besar($el.src,f.unit+' · '+f.diambil_at.substring(0,16)+' · '+f.petugas)"><figcaption><b x-text="f.diambil_at.substring(5,16)"></b><br><span class="muted" x-text="f.petugas+' · '+f.pos"></span></figcaption></figure></template></div>
        <div class="empty card" x-show="fu.hasil && !fu.hasil.jumlah"><svg class="i"><use href="#i-image"/></svg><div>Tidak ada foto untuk unit & tanggal ini.</div></div>
      </section>

      <!-- ===== ARSIP PATROLI ===== -->
      <section x-show="tab==='arsip'" class="stack">
        <template x-if="ar.data"><div class="stack">
          <div class="card stack-s">
            <div class="row between wrap"><div><b>Foto di server</b><div class="sm muted" x-text="ar.data.penyimpanan.foto_jumlah.toLocaleString('id-ID')+' foto · '+ukuran(ar.data.penyimpanan.foto_byte)"></div></div>
              <div style="text-align:right"><b x-text="'Sisa '+ukuran(ar.data.penyimpanan.sisa_byte)"></b><div class="sm muted" x-text="'dari '+ukuran(ar.data.penyimpanan.total_byte)+' penyimpanan VPS'"></div></div></div>
            <div class="field" style="max-width:340px"><label for="ar-p">Periode</label><select id="ar-p" x-model="ar.periode" @change="muatArsip()"><template x-for="p in ar.data.periode_opsi" :key="p.periode"><option :value="p.periode" :selected="p.periode===ar.periode" x-text="p.label+(p.berjalan?' (berjalan)':'')"></option></template></select></div>
          </div>
          <template x-for="m in ar.data.minggu" :key="m.dari"><div class="card stack-s ar-minggu">
            <div class="row between wrap"><div><b x-text="tglBln(m.dari)+' – '+tglBln(m.sampai)"></b><div class="sm muted" x-text="m.patroli ? m.patroli+' patroli · '+m.foto_server+' foto di server ('+ukuran(m.byte_server)+')' : 'Tidak ada patroli'"></div></div>
              <span class="pill" x-show="m.patroli" :class="!m.arsip ? '' : (m.arsip.status==='GAGAL' ? 'bad' : (m.arsip.status==='SIAP' ? 'ok' : 'warn'))" x-text="!m.selesai ? 'Belum selesai' : (!m.arsip ? 'Belum diarsipkan' : ({ANTRE:'Menunggu dibuat',DIBUAT:'Sedang dibuat…',GAGAL:'Gagal dibuat',SIAP: m.arsip.foto_dihapus_at ? 'Foto sudah dikosongkan' : 'Arsip siap'}[m.arsip.status]))"></span></div>
            <div class="sm err" x-show="m.arsip?.status==='GAGAL'" x-text="m.arsip?.galat"></div>
            <div class="sm muted" x-show="m.arsip?.status==='SIAP'" x-text="m.arsip ? m.arsip.nama_file+' · '+ukuran(m.arsip.ukuran_byte)+' · '+m.arsip.jumlah_foto+' foto'+(m.arsip.foto_dihapus_at ? ' · '+m.arsip.foto_dihapus_jumlah+' foto dihapus dari server ('+ukuran(m.arsip.foto_dihapus_byte)+')' : '') : ''"></div>
            <div class="sm muted" x-show="m.arsip?.status==='SIAP' && m.arsip?.dilindungi" x-text="(m.arsip?.dilindungi||0)+' foto tetap di server karena terkait temuan atau belum ditinjau.'"></div>
            <div class="row wrap" x-show="m.selesai && m.patroli">
              <button class="btn btn-primary" x-show="!m.arsip || m.arsip.status==='GAGAL'" :disabled="memuat" @click="buatArsip(m)"><svg class="i"><use href="#i-box"/></svg><span x-text="m.arsip ? 'Coba lagi' : 'Buat arsip'"></span></button>
              <button class="btn btn-primary" x-show="m.arsip?.zip_ada" :disabled="memuat" @click="unduhArsip(m)"><svg class="i"><use href="#i-download"/></svg>Unduh ZIP</button>
              <button class="btn" x-show="m.arsip?.status==='SIAP' && !m.arsip?.zip_ada && !m.arsip?.foto_dihapus_at" :disabled="memuat" @click="buatArsip(m)"><svg class="i"><use href="#i-refresh"/></svg>Buat ulang ZIP</button>
              <button class="btn btn-bad" x-show="m.arsip?.bisa_dihapus" @click="bukaHapusArsip(m)"><svg class="i"><use href="#i-x"/></svg>Hapus foto dari server</button></div>
          </div></template>
          <div class="xs muted">Arsip berisi rekap Excel, foto tegak, dan galeri yang bisa dibuka tanpa internet. File ZIP dibersihkan dari server setelah beberapa hari; foto aslinya hanya terhapus bila Anda yang menghapus.</div>
        </div></template>
      </section>

      <!-- ===== RIWAYAT: baca + CRUD dengan jejak (khusus Superadmin) ===== -->
      <section x-show="tab==='riwayat'" class="stack">
        <div class="chips" style="padding:0"><template x-for="j in [['absensi','Absensi'],['patroli','Patroli'],['laporan','Laporan'],['serah-terima','Serah terima'],['kendala','Kendala']]"><button class="chip" style="min-width:auto" :class="rw.jenis===j[0]?'cur':''" @click="rw.jenis=j[0];muatRiwayat()" x-text="j[1]"></button></template></div>
        <div class="rw-alat">
          <div class="seg rw-rentang" role="group" aria-label="Rentang waktu"><template x-for="o in [['hari','Hari ini'],['minggu','Minggu ini'],['bulan','Bulan ini'],['tanggal','Tanggal']]"><button type="button" :class="rw.rentang===o[0]?'on':''" @click="rw.rentang=o[0];muatRiwayat()" x-text="o[1]"></button></template></div>
          <input type="date" x-show="rw.rentang==='tanggal'" x-model="rw.tanggal" @change="muatRiwayat()" aria-label="Tanggal">
          <div class="input-wrap rw-cari"><svg class="i"><use href="#i-search"/></svg><input type="search" placeholder="Cari nama satpam" aria-label="Cari nama satpam" x-model="rw.cari" @input.debounce.400ms="muatRiwayat()"></div>
          <label class="row sm rw-batal" style="gap:8px;cursor:pointer"><input type="checkbox" x-model="rw.batal" @change="muatRiwayat()" style="width:20px;height:20px">Tampilkan yang dibatalkan</label>
          <button class="btn btn-primary" x-show="rw.info?.boleh_tambah" @click="bukaTambahRiwayat()"><svg class="i"><use href="#i-plus"/></svg>Tambah</button>
          <button class="btn" x-show="rw.jenis==='absensi'" @click="bukaEkspor()"><svg class="i"><use href="#i-download"/></svg>Ekspor Excel</button>
        </div>
        <div class="xs muted" x-show="rw.info" x-text="rw.info ? rw.info.label+' ('+(rw.info.dari===rw.info.sampai?rw.info.dari:rw.info.dari+' s.d. '+rw.info.sampai)+') · '+rw.info.jumlah+' data'+(rw.cari?' · nama mengandung “'+rw.cari+'”':'') : ''"></div>
        <div class="card pad0"><div class="tbl-wrap"><table class="tbl rsp"><thead><tr><template x-for="k in rwKolom"><th x-text="k.replace(/_/g,' ')"></th></template><th>Aksi</th></tr></thead><tbody>
          <template x-for="r in rw.data" :key="r.id"><tr :class="[rw.jenis==='patroli'||rw.jenis==='absensi'?'klik':'', r.dibatalkan_at?'rw-batal-baris':'']" @click="rw.jenis==='patroli' ? detailPatroli(r.id) : (rw.jenis==='absensi' && bukaDetailAbsen(r.jadwal_id))">
            <template x-for="k in rwKolom"><td :data-l="k.replace(/_/g,' ')"><span x-text="r[k] ?? '—'"></span>
              <template x-if="k==='nama'"><span class="rw-tanda"><span class="pill xs" x-show="+r.manual">manual</span><span class="pill info xs" x-show="r.dikoreksi_at">dikoreksi</span><span class="pill bad xs" x-show="r.dibatalkan_at">dibatalkan</span><span class="pill warn xs" x-show="+r.tertunda || +r.foto_tertunda" :title="'Dibuat tanpa sinyal, dikirim dari HP kemudian'" x-text="'tertunda'+(r.tertunda_detik>0?' '+Math.round(r.tertunda_detik/60)+' mnt':(+r.foto_tertunda?' ('+r.foto_tertunda+' foto)':''))"></span></span></template></td></template>
            <td data-l="Aksi" @click.stop><div class="row rw-aksi">
              <button class="btn btn-sm btn-primary" x-show="rw.jenis==='absensi'" @click="bukaDetailAbsen(r.jadwal_id)" :aria-label="'Detail absensi '+r.nama"><svg class="i"><use href="#i-eye"/></svg>Detail</button>
              <button class="btn btn-sm" x-show="!r.dibatalkan_at" @click="bukaUbahRiwayat(r)" :aria-label="'Ubah '+r.nama"><svg class="i"><use href="#i-sliders"/></svg>Ubah</button>
              <button class="btn btn-sm" x-show="!r.dibatalkan_at" style="color:var(--bad)" @click="batalRiwayat(r)" :aria-label="'Hapus '+r.nama"><svg class="i"><use href="#i-x"/></svg>Hapus</button>
              <button class="btn btn-sm" x-show="r.dibatalkan_at" @click="pulihRiwayat(r)"><svg class="i"><use href="#i-refresh"/></svg>Pulihkan</button>
              <button class="btn btn-sm btn-ghost" @click="jejakRiwayat(r)" aria-label="Jejak perubahan"><svg class="i"><use href="#i-file"/></svg>Jejak</button></div></td></tr></template>
          <tr x-show="!rw.data.length"><td :colspan="rwKolom.length+1" class="muted">Tidak ada data pada rentang ini.</td></tr></tbody></table></div></div>
        <div class="xs muted">Ubah = koreksi (nilai lama tetap tersimpan di <b>Jejak</b>). Hapus = dibatalkan: disembunyikan dari riwayat &amp; temuan berpoinnya ikut dibatalkan; bisa dipulihkan. Catatan opsional; semua perubahan tetap tercatat di Jejak.<span x-show="rw.jenis==='patroli'"> Klik baris patroli untuk melihat 13 foto.</span><span x-show="rw.jenis==='patroli'||rw.jenis==='serah-terima'"> Patroli &amp; serah terima tidak bisa ditambah manual (wajib foto di lokasi).</span></div>
      </section>

      <!-- ===== TINJAUAN ===== -->
      <section x-show="tab==='tinjauan'" class="stack-l">
        <div class="empty card" x-show="tj && !jmlTinjauan"><svg class="i"><use href="#i-check"/></svg><div class="b">Antrean kosong</div><div class="sm">Tidak ada yang perlu ditinjau.</div></div>
        <div class="stack" x-show="tj && tj.absensi.length"><h2>Absen di luar area <span class="pill warn" x-text="tj?.absensi.length"></span></h2>
          <template x-for="r in (tj?.absensi||[])" :key="r.id"><div class="card row top"><img class="thumb-s" width="72" height="72" style="border-radius:12px;object-fit:cover;cursor:zoom-in" alt="Lihat foto" x-init="foto(r.berkas_id,$el)" @click="bukaTinjau(antreTj, {sub:'absensi', id:r.id}, 'tinjauan')">
            <div class="grow"><div class="b" x-text="r.nama"></div><div class="xs muted" x-text="r.jenis+' · '+r.waktu_server"></div><div class="sm" x-text="r.jarak_m!=null?(r.jarak_m+' m dari titik pusat'):'GPS tidak tersedia'"></div>
              <div class="row wrap" style="margin-top:8px"><button class="btn btn-sm" @click="bukaTinjau(antreTj, {sub:'absensi', id:r.id}, 'tinjauan')">Lihat foto</button><button class="btn btn-sm btn-ok" @click="putus('absensi',r.id,'TERIMA')">Terima</button><button class="btn btn-sm" @click="putus('absensi',r.id,'TEMUAN')">Jadikan temuan</button></div></div></div></template></div>
        <div class="stack" x-show="tj && tj.patroli.length"><h2>Patroli perlu ditinjau <span class="pill warn" x-text="tj?.patroli.length"></span></h2>
          <template x-for="r in (tj?.patroli||[])" :key="r.id"><div class="card row top"><span class="avatar" x-data="ava" x-effect="set(r.pengguna_id, fp(r.pengguna_id), r.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span>
            <div class="grow"><div class="b" x-text="r.nama+' · '+r.pos"></div><div class="xs muted" x-text="r.mulai_at"></div><div class="sm" x-show="+r.terlalu_singkat" x-text="'Di bawah 10 menit: durasi '+(Math.round(r.durasi_detik/6)/10)+' menit'"></div>
              <div class="sm" x-show="+r.tertunda && !+r.terlalu_singkat" x-text="'Laporan tanpa sinyal: dibuat '+jamHM(r.dikirim_at)+' di HP, diterima server '+jamHM(r.diterima_server_at)+' (batas kirim '+jamHM(r.batas_kirim_at)+'). Pastikan memang tidak ada sinyal.'"></div>
              <div class="row wrap" style="margin-top:8px"><button class="btn btn-sm" @click="bukaTinjau(antreTj, {sub:'patroli', id:r.id}, 'tinjauan')">Lihat foto</button><button class="btn btn-sm btn-ok" @click="putus('patroli',r.id,'TERIMA')">Terima</button><button class="btn btn-sm" @click="putus('patroli',r.id,'TEMUAN',+r.terlalu_singkat?null:'T-05')">Jadikan temuan</button></div></div></div></template></div>
        <div class="stack" x-show="tj && tj.cek.length"><h2>Cek kehadiran di luar area <span class="pill warn" x-text="tj?.cek.length"></span></h2>
          <template x-for="r in (tj?.cek||[])" :key="r.id"><div class="card row top"><img x-show="r.berkas_id" width="72" height="72" style="border-radius:12px;object-fit:cover;cursor:zoom-in" alt="Lihat foto" x-init="r.berkas_id && foto(r.berkas_id,$el)" @click="bukaTinjau(antreTj, {sub:'cek', id:r.id}, 'tinjauan')">
            <div class="grow"><div class="b" x-text="r.nama"></div><div class="xs muted" x-text="r.respons_at||r.batas_at"></div><div class="sm" x-text="r.status==='TERLEWAT' ? 'Tidak dijawab. Notifikasi dikirim '+r.push_percobaan+'×, tidak terbukti sampai di HP' : (r.jarak_m!=null?(r.jarak_m+' m'):'GPS tidak tersedia')"></div>
              <div class="row wrap" style="margin-top:8px"><button class="btn btn-sm" x-show="r.berkas_id" @click="bukaTinjau(antreTj, {sub:'cek', id:r.id}, 'tinjauan')">Lihat foto</button><button class="btn btn-sm btn-ok" @click="putus('cek',r.id,'TERIMA')">Terima</button><button class="btn btn-sm" @click="putus('cek',r.id,'TEMUAN')">Jadikan temuan</button></div></div></div></template></div>
        <div class="xs muted">"Jadikan temuan" langsung mencatat temuan berpoin (absen/cek di luar area: T-09 −5; patroli terlalu singkat: T-06 −5; laporan tertunda yang ternyata terlambat: T-05 −2) dan satpam diberi tahu. Satpam boleh klarifikasi 3 hari; keputusan akhir di menu <a href="#" @click.prevent="buka('penilaian')">Penilaian Kinerja</a>.</div>
      </section>

      <!-- ===== CEK KEHADIRAN ===== -->
      <section x-show="tab==='cek'" class="stack">
        <div class="stack-s"><div><button class="btn btn-bad" :disabled="cekTerkunci" @click="cekManual()"><svg class="i"><use href="#i-pin"/></svg>Picu cek kehadiran untuk petugas yang bisa dicek</button></div>
          <div class="xs muted">Petugas yang sedang patroli atau masih dicek dilewati otomatis. Cek acak untuk mereka ditunda sampai selesai.</div></div>
        <!-- kesiapan petugas & notifikasi HP -->
        <div class="card stack" data-uji="kesiapan"><div class="card-title" style="margin:0"><svg class="i"><use href="#i-bell"/></svg>Kesiapan petugas</div>
          <div class="tbl-wrap"><table class="tbl rsp"><thead><tr><th>Satpam</th><th>Cek kehadiran</th><th>Notifikasi HP</th><th>Terakhir tampil di HP</th><th></th></tr></thead><tbody>
            <template x-for="x in ck.siap" :key="x.pengguna_id"><tr>
              <td data-l="Satpam"><b x-text="x.nama"></b></td>
              <td data-l="Cek kehadiran"><span class="pill" :class="x.bisa_dicek?'ok':(x.sibuk?'info':'')" x-text="ketCek(x)"></span></td>
              <td data-l="Notifikasi HP"><span class="pill" :class="x.notif_aktif?'ok':(x.dikecualikan?'warn':'bad')" x-text="x.notif_aktif?'Aktif':(x.dikecualikan?'Mati (dikecualikan)':'Mati')"></span></td>
              <td data-l="Terakhir tampil" class="mono" x-text="x.terakhir_tampil_at ? x.terakhir_tampil_at.substring(0,16) : '—'"></td>
              <td class="act"><button class="btn btn-sm" @click="kecualikan(x)" x-text="x.dikecualikan?'Wajibkan lagi':'Kecualikan'"></button></td></tr></template></tbody></table></div>
          <div class="xs muted">Notifikasi HP wajib aktif sebelum absen masuk. <b>Kecualikan</b> hanya untuk HP yang bermasalah.</div>
        </div>
        <!-- FR-55 statistik per satpam -->
        <div class="card stack">
          <div class="row wrap between"><div class="card-title" style="margin:0"><svg class="i"><use href="#i-award"/></svg>Statistik per satpam</div>
            <div class="row wrap"><select style="width:auto" x-model="ck.preset" @change="setPresetCek()" aria-label="Rentang statistik"><option value="periode">Periode berjalan (26 – 25)</option><option value="periode_lalu">Periode lalu</option><option value="7">7 hari terakhir</option><option value="30">30 hari terakhir</option><option value="kustom">Pilih tanggal</option></select>
              <input type="date" style="width:auto" x-model="ck.dari" @change="ck.preset='kustom';muatCek()" aria-label="Dari"><input type="date" style="width:auto" x-model="ck.sampai" @change="ck.preset='kustom';muatCek()" aria-label="Sampai"></div></div>
          <template x-if="ck.stat"><div class="grid g4 kpis">
            <div class="kotak"><span class="xs muted">Cek terkirim</span><b class="mono" style="font-size:1.4rem" x-text="ck.stat.total.jumlah"></b></div>
            <div class="kotak"><span class="xs muted">Direspons</span><b class="mono t-ok" style="font-size:1.4rem" x-text="ck.stat.total.persen_respons!=null ? angka(ck.stat.total.persen_respons)+'%' : '—'"></b><span class="xs muted" x-text="ck.stat.total.direspons+' kali'"></span></div>
            <div class="kotak"><span class="xs muted">Terlewat</span><b class="mono" :class="ck.stat.total.terlewat?'t-bad':''" style="font-size:1.4rem" x-text="ck.stat.total.terlewat"></b></div>
            <div class="kotak"><span class="xs muted">Rata-rata respons</span><b class="mono" style="font-size:1.4rem" x-text="durasi(ck.stat.total.rata_detik)"></b></div>
          </div></template>
          <div class="tbl-wrap"><table class="tbl rsp"><thead><tr><th>Satpam</th><th>Jumlah</th><th>Direspons</th><th>Terlewat</th><th>% respons</th><th>Rata-rata</th><th>Tercepat</th><th>Terlama</th><th>Di luar area</th><th></th></tr></thead><tbody>
            <template x-for="r in (ck.stat?.satpam||[])" :key="r.pengguna_id"><tr :class="+ck.pengguna_id===r.pengguna_id?'on':''">
              <td data-l="Satpam"><b x-text="r.nama"></b></td><td data-l="Jumlah" class="mono" x-text="r.jumlah"></td><td data-l="Direspons" class="mono" x-text="r.direspons"></td>
              <td data-l="Terlewat"><span class="mono" :class="r.terlewat?'t-bad b':''" x-text="r.terlewat"></span></td>
              <td data-l="% respons" class="mono" x-text="r.persen_respons!=null?angka(r.persen_respons)+'%':'—'"></td><td data-l="Rata-rata" class="mono" x-text="durasi(r.rata_detik)"></td>
              <td data-l="Tercepat" class="mono" x-text="durasi(r.tercepat_detik)"></td><td data-l="Terlama" class="mono" x-text="durasi(r.terlama_detik)"></td>
              <td data-l="Di luar area" class="mono" x-text="r.di_luar_area"></td>
              <td class="act"><button class="btn btn-sm" @click="ck.pengguna_id = +ck.pengguna_id===r.pengguna_id ? '' : String(r.pengguna_id); muatCek()" x-text="+ck.pengguna_id===r.pengguna_id?'Semua':'Riwayat'"></button></td></tr></template>
            <tr x-show="ck.stat && !ck.stat.satpam.length"><td colspan="10" class="muted">Belum ada cek kehadiran pada rentang ini.</td></tr></tbody></table></div>
          <div class="xs muted">% respons dihitung dari cek yang sudah selesai (direspons + terlewat). Cek yang masih berjalan tidak dihitung.</div>
        </div>
        <div class="row between"><b x-text="'Riwayat cek'+(ck.pengguna_id ? ' · '+((ck.stat?.satpam||[]).find(x=>x.pengguna_id===+ck.pengguna_id)?.nama||'') : '')"></b><span class="xs muted" x-text="cekRiwayat.length+' baris'"></span></div>
        <div class="card pad0"><div class="tbl-wrap"><table class="tbl rsp"><thead><tr><th>Petugas</th><th>Pemicu</th><th>Dikirim</th><th>Status</th><th>Notifikasi</th><th>Respons</th><th>Jarak</th><th>Saat respons</th><th>Foto</th></tr></thead><tbody>
          <template x-for="c in cekRiwayat" :key="c.id"><tr><td data-l="Petugas" x-text="c.nama"></td><td data-l="Pemicu" x-text="c.pemicu"></td><td data-l="Dikirim" class="mono" x-text="c.dikirim_at"></td>
            <td data-l="Status"><span class="pill" :class="{DIRESPONS:'ok',TERLEWAT:'bad',MENUNGGU:'warn'}[c.status]" x-text="c.status"></span></td>
            <td data-l="Notifikasi" class="sm" x-text="jejakCek(c)"></td>
            <td data-l="Respons" x-text="c.lama_respons_detik!=null?c.lama_respons_detik+' dtk':'—'"></td><td data-l="Jarak" x-text="c.jarak_m!=null?c.jarak_m+' m':'—'"></td><td data-l="Saat respons" x-text="c.status_saat_respons||'—'"></td>
            <td data-l="Foto"><img x-show="c.berkas_id" width="44" height="44" style="object-fit:cover;border-radius:8px;cursor:zoom-in" alt="" x-init="c.berkas_id && foto(c.berkas_id,$el)" @click="besar($el.src,c.nama)"></td></tr></template>
          <tr x-show="!cekRiwayat.length"><td colspan="9" class="muted">Belum ada cek kehadiran.</td></tr></tbody></table></div></div>
        <div class="xs muted">Jam cek acak dibangkitkan sistem saat petugas absen masuk (maks. 2×/shift) dan tidak terlihat oleh satpam.</div>
      </section>

      <!-- ===== PENGGUNA (CRUD) ===== -->
      <section x-show="tab==='pengguna'" class="stack">
        <div class="row wrap">
          <div class="input-wrap grow" style="min-width:220px"><svg class="i"><use href="#i-search"/></svg><input type="search" placeholder="Cari nama, username, atau nomor HP" x-model="pf.cari" @input.debounce.300ms="muatPengguna()" aria-label="Cari pengguna"></div>
          <select style="width:auto" x-model="pf.status" @change="muatPengguna()" aria-label="Status"><option value="">Semua status</option><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option><option value="terkunci">Terkunci</option></select>
          <button class="btn" @click="bersihkanNotif()" title="Hapus semua notifikasi di aplikasi satpam"><svg class="i"><use href="#i-bell"/></svg>Bersihkan notifikasi satpam</button>
          <button class="btn btn-primary" @click="bukaForm()"><svg class="i"><use href="#i-plus"/></svg>Tambah pengguna</button>
        </div>
        <div class="chips" style="padding:0"><template x-for="j in [['','Semua'],['SUPERADMIN','Superadmin'],['SATPAM','Satpam']]"><button class="chip" style="min-width:auto" :class="pf.peran===j[0]?'cur':''" @click="pf.peran=j[0];muatPengguna()" x-text="j[1]"></button></template></div>
        <div class="card pad0"><div class="tbl-wrap"><table class="tbl rsp"><thead><tr><th>Pengguna</th><th>Peran</th><th>Status</th><th>HP terdaftar</th><th>Login terakhir</th><th></th></tr></thead><tbody>
          <template x-for="u in pengguna" :key="u.id"><tr style="cursor:pointer" @click="bukaDetail(u.id)">
            <td data-l="Pengguna"><div class="row"><span class="avatar" x-data="ava" x-effect="set(u.id, u.foto, u.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span><div style="text-align:left"><div class="b" x-text="u.nama"></div><div class="xs muted" x-text="'@'+u.username+(u.no_hp?' · '+u.no_hp:'')"></div></div></div></td>
            <td data-l="Peran"><span class="pill info" x-text="u.peran"></span></td>
            <td data-l="Status"><span class="pill" :class="u.aktif==1?'ok':'bad'" x-text="u.aktif==1?'aktif':'nonaktif'"></span> <span class="pill bad" x-show="u.terkunci_sampai && u.terkunci_sampai>jam">terkunci</span></td>
            <td data-l="HP terdaftar" class="sm" x-text="u.peran==='SATPAM' ? (u.perangkat ? ((u.perangkat||'').substring(0,34)+' · sejak '+(u.perangkat_sejak||'').substring(0,10)) : 'belum terdaftar') : '—'"></td>
            <td data-l="Login terakhir" class="sm mono" x-text="u.terakhir_login_at||'—'"></td>
            <td class="act"><button class="btn btn-sm" @click.stop="bukaDetail(u.id)">Kelola<svg class="i"><use href="#i-chev-r"/></svg></button></td></tr></template>
          <tr x-show="!pengguna.length"><td colspan="6" class="muted">Tidak ada pengguna yang cocok.</td></tr></tbody></table></div></div>
        <div class="xs muted" x-text="pengguna.length+' pengguna ditampilkan'"></div>
      </section>

      <!-- ===== RUTE PATROLI & UNIT ===== -->
      <section x-show="tab==='inventaris'" class="stack">
        <div class="banner info"><svg class="i"><use href="#i-info"/></svg><div>Barang di tiap pos. Satpam yang pulang <b>mengecek daftar ini di Laporan Akhir</b> setiap pergantian satpam; barang kurang/rusak dikirim sebagai notifikasi ke Superadmin. Perubahan berlaku untuk laporan berikutnya; hasil cek lama tetap tersimpan.</div></div>
        <template x-if="!inv"><div class="skel" style="height:140px"></div></template>
        <template x-for="p in (inv||[])" :key="p.id">
          <div class="card pad0">
            <div class="row between wrap" style="padding:14px 16px;border-bottom:1px solid var(--line)">
              <div><h2 x-text="p.nama"></h2><div class="xs muted" x-text="p.barang.filter(b=>b.aktif).length+' barang aktif'"></div></div>
              <button class="btn btn-primary btn-sm" @click="bukaInv(p)"><svg class="i"><use href="#i-plus"/></svg>Tambah barang</button></div>
            <template x-for="(b,i) in p.barang" :key="b.id">
              <div class="row rute-row" style="padding:10px 16px;border-bottom:1px solid var(--line);flex-wrap:wrap;gap:8px" :class="b.aktif?'':'redup'">
                <span class="avatar" x-text="b.jumlah"></span>
                <div class="grow" style="min-width:160px"><div class="b sm" x-text="b.nama"></div>
                  <div class="row wrap" style="gap:6px;margin-top:2px"><span class="xs muted" x-text="'jumlah standar '+b.jumlah"></span><span class="pill" x-show="!b.aktif">nonaktif</span></div></div>
                <div class="acts">
                  <button class="icon-btn plain" :disabled="i===0" @click="geserInv(p,i,-1)" :aria-label="'Naikkan '+b.nama"><svg class="i" style="transform:rotate(-90deg)"><use href="#i-chev-r"/></svg></button>
                  <button class="icon-btn plain" :disabled="i===p.barang.length-1" @click="geserInv(p,i,1)" :aria-label="'Turunkan '+b.nama"><svg class="i" style="transform:rotate(90deg)"><use href="#i-chev-r"/></svg></button>
                  <button class="btn btn-sm" @click="bukaInv(p,b)">Ubah</button>
                  <button class="btn btn-sm" @click="toggleInv(b)" x-text="b.aktif?'Nonaktifkan':'Aktifkan'"></button>
                  <button class="btn btn-sm btn-bad" @click="hapusInv(b)">Hapus</button></div>
              </div>
            </template>
            <div class="empty" x-show="!p.barang.length">Belum ada barang. Laporan akhir pos ini tidak meminta cek inventaris.</div>
          </div>
        </template>
      </section>

      <section x-show="tab==='rute'" class="stack">
        <div class="banner info"><svg class="i"><use href="#i-info"/></svg><div>Daftar titik foto per pos, <b>sesuai urutan rute jalan kaki</b>. Perubahan berlaku mulai <b>patroli berikutnya</b>; patroli yang sedang berjalan tidak terpengaruh. Titik yang sudah punya riwayat tidak dapat dihapus, hanya dinonaktifkan.</div></div>
        <template x-if="!rute"><div class="skel" style="height:140px"></div></template>
        <template x-for="p in (rute||[])" :key="p.id">
          <div class="card pad0">
            <div class="row between wrap" style="padding:14px 16px;border-bottom:1px solid var(--line)">
              <div><h2 x-text="p.nama"></h2><div class="xs muted" x-text="p.ringkas.aktif+' titik aktif · '+p.ringkas.unit+' unit · '+p.ringkas.total+' titik total'"></div></div>
              <button class="btn btn-primary btn-sm" @click="bukaTitik(p)"><svg class="i"><use href="#i-plus"/></svg>Tambah titik</button></div>
            <template x-for="(t,i) in p.titik" :key="t.id">
              <div class="row rute-row" style="padding:10px 16px;border-bottom:1px solid var(--line);flex-wrap:wrap;gap:8px" :class="t.aktif?'':'redup'">
                <span class="avatar" x-text="i+1"></span>
                <div class="grow" style="min-width:180px"><div class="b sm" x-text="t.nama"></div>
                  <div class="row wrap" style="gap:6px;margin-top:2px"><span class="pill info" x-text="labelTipe(t.tipe)"></span><span class="pill" x-show="t.unit_kode" x-text="'unit '+t.unit_kode"></span><span class="pill" x-show="!t.aktif">nonaktif</span><span class="xs muted" x-show="t.jumlah_foto" x-text="t.jumlah_foto+' foto di riwayat'"></span></div></div>
                <div class="acts">
                  <button class="icon-btn plain" :disabled="i===0" @click="geser(p,i,-1)" :aria-label="'Naikkan '+t.nama"><svg class="i" style="transform:rotate(-90deg)"><use href="#i-chev-r"/></svg></button>
                  <button class="icon-btn plain" :disabled="i===p.titik.length-1" @click="geser(p,i,1)" :aria-label="'Turunkan '+t.nama"><svg class="i" style="transform:rotate(90deg)"><use href="#i-chev-r"/></svg></button>
                  <button class="btn btn-sm" @click="bukaTitik(p,t)">Ubah</button>
                  <button class="btn btn-sm" @click="toggleTitik(t)" x-text="t.aktif?'Nonaktifkan':'Aktifkan'"></button>
                  <button class="btn btn-sm" :class="t.dipakai?'':'btn-bad'" @click="hapusTitik(t)">Hapus</button></div>
              </div>
            </template>
            <div class="empty" x-show="!p.titik.length">Belum ada titik. Patroli tidak dapat dimulai tanpa titik aktif.</div>
          </div>
        </template>
      </section>

      <!-- ===== KATALOG TEMUAN & POIN ===== -->
      <section x-show="tab==='katalog'" class="stack">
        <div class="banner info"><svg class="i"><use href="#i-info"/></svg><div>Poin pengurang tiap jenis temuan. Nilai bertanda <span class="pill warn">USULAN</span> belum dikonfirmasi Product Owner (PRD §15.1). Poin baru benar-benar mengurangi nilai satpam saat mesin temuan Tahap 2 aktif; <b>mengubahnya sekarang aman</b> dan tercatat di audit.</div></div>
        <div class="card pad0"><div class="tbl-wrap"><table class="tbl rsp"><thead><tr><th>Kode</th><th>Jenis temuan</th><th>Aspek</th><th>Poin</th><th>Tingkat</th><th>Status</th><th></th></tr></thead><tbody>
          <template x-for="k in (kat||[])" :key="k.id"><tr :class="Number(k.aktif)?'':'redup'">
            <td data-l="Kode" class="b nowrap" x-text="k.kode"></td><td data-l="Jenis" style="text-align:left" x-text="k.nama"></td><td data-l="Aspek" x-text="k.aspek||'—'"></td>
            <td data-l="Poin" class="b mono" x-text="'−'+Number(k.poin)"></td>
            <td data-l="Tingkat"><span class="pill" :class="{RINGAN:'info',SEDANG:'warn',BERAT:'bad',SANGAT_BERAT:'bad'}[k.tingkat]" x-text="k.tingkat.replace('_',' ')"></span></td>
            <td data-l="Status"><span class="pill warn" x-show="Number(k.usulan)">USULAN</span><span class="pill ok" x-show="!Number(k.usulan)">dikonfirmasi</span> <span class="pill" x-show="!Number(k.aktif)">nonaktif</span></td>
            <td class="act"><button class="btn btn-sm" @click="bukaKatalog(k)">Ubah</button></td></tr></template></tbody></table></div></div>
      </section>

      <!-- ===== PENGATURAN ===== -->
      <section x-show="tab==='pengaturan'" class="stack">
        <template x-if="ps">
          <div class="stack-l">
            <div class="card stack"><div class="card-title"><svg class="i"><use href="#i-pin"/></svg>Area absen (geofence)</div>
              <div class="grid g3"><div class="field"><label>Latitude pusat (Pos 1)</label><input type="text" inputmode="decimal" x-model="ps.proyek.pusat_lat"></div><div class="field"><label>Longitude pusat</label><input type="text" inputmode="decimal" x-model="ps.proyek.pusat_lng"></div><div class="field"><label>Radius (meter)</label><input type="number" x-model="ps.proyek.radius_m"></div></div>
              <div class="row wrap"><button class="btn" @click="lokasiSaya()"><svg class="i"><use href="#i-pin"/></svg>Pakai lokasi saya</button><button class="btn btn-primary" @click="simpanProyek()">Simpan area</button></div>
              <div class="banner" x-show="!ps.proyek.pusat_lat"><svg class="i"><use href="#i-alert"/></svg><div>Koordinat masih kosong — semua absen akan ditandai "di luar area".</div></div></div>
            <template x-for="g in kelompokPengaturan" :key="g.nama"><div class="card"><div class="card-title" x-text="g.judul"></div>
              <template x-for="r in g.item" :key="r.kunci"><div class="row" style="padding:10px 0;border-bottom:1px solid var(--line);flex-wrap:wrap"><div class="grow" style="min-width:200px"><div class="b sm"><code x-text="r.kunci"></code></div><div class="xs muted" x-text="r.deskripsi"></div></div>
                <input x-show="r.kunci==='penilaian.masa_adaptasi_sampai'" type="date" style="width:170px;min-height:42px" x-model="r.nilai" @change="simpanKunci(r)" :aria-label="r.kunci">
                <button x-show="r.nilai==='true' || r.nilai==='false'" type="button" class="row" style="background:none;border:0;min-height:44px" @click="r.nilai = r.nilai==='true' ? 'false' : 'true'; simpanKunci(r)" role="switch" :aria-checked="r.nilai==='true'" :aria-label="r.kunci"><span class="sw" :class="r.nilai==='true'?'on':''"></span><span class="sm b" x-text="r.nilai==='true'?'Aktif':'Mati'"></span></button>
                <input x-show="r.kunci!=='penilaian.masa_adaptasi_sampai' && r.nilai!=='true' && r.nilai!=='false'" type="text" style="width:130px;min-height:42px" x-model="r.nilai" @change="simpanKunci(r)" :aria-label="r.kunci"></div></template></div></template>
            <div class="card stack"><div class="card-title"><svg class="i"><use href="#i-pin"/></svg>Cek kehadiran acak (per shift)</div>
              <div class="xs muted">Jam acak dibuat saat petugas <b>absen masuk</b>, jadi perubahan berlaku untuk <b>shift yang belum dimulai</b>. <b>Mulai/Selesai</b> = rentang menit sejak awal shift. Batas respons diatur di <code>cek_kehadiran.batas_respons_menit</code>.</div>
              <div class="tbl-wrap"><table class="tbl rsp"><thead><tr><th>Shift</th><th>Aktif</th><th>Maks / shift</th><th title="Menit sejak awal shift">Mulai (mnt)</th><th title="Menit sejak awal shift">Selesai (mnt)</th><th>Jarak min. (mnt)</th><th></th></tr></thead><tbody>
                <template x-for="a in ca" :key="a.kode_shift"><tr>
                  <td data-l="Shift" class="b" x-text="{P:'Pagi (P)',M:'Malam (M)',L:'Long (L)'}[a.kode_shift]"></td>
                  <td data-l="Aktif"><button class="row" style="background:none;border:0;min-height:44px;min-width:60px;justify-content:center" @click="a.aktif=Number(a.aktif)?0:1" role="switch" :aria-checked="!!Number(a.aktif)" aria-label="Aktif"><span class="sw" :class="Number(a.aktif)?'on':''"></span></button></td>
                  <td data-l="Maks"><input type="number" min="0" max="6" style="width:76px;min-height:42px" x-model.number="a.maks_per_shift"></td>
                  <td data-l="Mulai"><input type="number" min="0" max="1440" style="width:84px;min-height:42px" x-model.number="a.mulai_offset_menit"></td>
                  <td data-l="Selesai"><input type="number" min="1" max="1440" style="width:84px;min-height:42px" x-model.number="a.selesai_offset_menit"></td>
                  <td data-l="Jarak"><input type="number" min="0" max="720" style="width:84px;min-height:42px" x-model.number="a.jarak_minimal_menit"></td>
                  <td class="act"><button class="btn btn-sm btn-primary" @click="simpanCek(a)">Simpan</button></td></tr></template></tbody></table></div></div>
          </div>
        </template>
      </section>
    </div>
  </div>

  <!-- navigasi bawah (HP/tablet) -->
  <nav class="a2-tab" aria-label="Menu">
    <template x-for="g in GRUP_MENU" :key="g.k"><button :class="grupAktif.k===g.k?'on':''" @click="buka(g.tabs[0])" :aria-label="g.t"><svg class="i"><use :href="'#i-'+g.i"/></svg><span x-text="g.t"></span><span class="n" x-show="jmlGrup(g)>0" x-text="jmlGrup(g)||''"></span></button></template>
  </nav>

  <!-- akun & menu (HP) -->
  <div class="scrim" x-show="menu" x-cloak @click.self="menu=false" @keydown.escape.window="menu=false"><div class="sheet stack" role="dialog" aria-label="Akun">
    <div class="row between"><h2>Akun</h2><button class="icon-btn plain" @click="menu=false" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
    <div class="row"><span class="a2-av" x-data="ava" x-effect="set(user.id, user.foto, user.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span><div><div class="b" x-text="user.nama"></div><div class="xs muted">Superadmin · Casa Nawasena</div></div></div>
    <div><button class="set-row" @click="menu=false;cekManual()"><svg class="i"><use href="#i-pin"/></svg><span class="grow b">Picu cek kehadiran</span><svg class="i faint"><use href="#i-chev-r"/></svg></button>
      <a class="set-row" href="/panduan" style="text-decoration:none;color:inherit"><svg class="i"><use href="#i-file"/></svg><span class="grow b">Panduan penggunaan</span><svg class="i faint"><use href="#i-chev-r"/></svg></a>
      <button class="set-row" style="color:var(--bad)" @click="menu=false;keluar()"><svg class="i"><use href="#i-logout"/></svg><span class="grow b">Keluar</span></button></div>
  </div></div>

  <!-- detail pengguna -->
  <div class="scrim" x-show="pd" x-cloak @click.self="pd=null" @keydown.escape.window="pd=null"><div class="sheet stack" style="max-width:620px" role="dialog" aria-label="Detail pengguna">
    <template x-if="pd"><div class="stack">
      <div class="row top"><div class="stack-s" style="align-items:center;gap:6px"><span class="avatar" style="width:72px;height:72px;font-size:1.4rem" x-data="ava" x-effect="set(pd.id, pd.foto, pd.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span><label class="btn btn-sm" style="cursor:pointer"><svg class="i"><use href="#i-camera"/></svg><span x-text="pd.foto?'Ganti foto':'Pasang foto'"></span><input type="file" accept="image/jpeg,image/png,image/webp" hidden @change="unggahFoto(pd,$event)" aria-label="Pilih foto profil"></label><button class="btn btn-sm btn-ghost" style="color:var(--bad)" x-show="pd.foto" @click="hapusFoto(pd)">Hapus foto</button></div>
        <div class="grow"><h2 x-text="pd.nama"></h2><div class="sm muted" x-text="'@'+pd.username+(pd.no_hp?' · '+pd.no_hp:'')"></div>
          <div class="row wrap" style="margin-top:6px"><span class="pill info" x-text="pd.peran"></span><span class="pill" :class="pd.aktif?'ok':'bad'" x-text="pd.aktif?'aktif':'nonaktif'"></span><span class="pill bad" x-show="pd.terkunci_sampai && pd.terkunci_sampai>jam">terkunci</span></div></div>
        <button class="icon-btn plain" @click="pd=null" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
      <div class="grid g2 sm">
        <div><div class="xs muted b">DIBUAT</div><div x-text="(pd.dibuat_at||'—').substring(0,10)"></div></div>
        <div><div class="xs muted b">LOGIN TERAKHIR</div><div x-text="pd.terakhir_login_at||'—'"></div></div>
        <div><div class="xs muted b">SESI AKTIF</div><div x-text="pd.sesi_aktif"></div></div>
        <div><div class="xs muted b">PASSWORD DIUBAH</div><div x-text="(pd.password_diubah_at||'—').substring(0,10)"></div></div>
        <div x-show="pd.peran==='SATPAM'"><div class="xs muted b">HP TERDAFTAR</div><div x-text="pd.perangkat ? ((pd.perangkat.info_perangkat||'').substring(0,40)+' · sejak '+(pd.perangkat.didaftarkan_at||'').substring(0,10)) : 'belum terdaftar'"></div></div>
        <div x-show="pd.peran==='SATPAM'"><div class="xs muted b">JADWAL / ABSENSI</div><div x-text="pd.jadwal_total+' shift · '+pd.absensi_total+' absen'"></div></div>
      </div>
      <div x-show="pd.login_terakhir.length"><div class="xs muted b" style="margin-bottom:4px">RIWAYAT LOGIN TERAKHIR</div>
        <template x-for="l in pd.login_terakhir"><div class="row xs" style="padding:4px 0;border-bottom:1px solid var(--line)"><span class="dot" :class="l.berhasil==1?'ok':'bad'"></span><span class="mono" x-text="l.dibuat_at"></span><span class="grow muted" x-text="l.berhasil==1?'berhasil':(l.alasan||'gagal')"></span><span class="faint" x-text="l.ip||''"></span></div></template></div>
      <div class="grid g2">
        <button class="btn" @click="bukaForm(pd)"><svg class="i"><use href="#i-file"/></svg>Ubah data</button>
        <button class="btn" @click="ubahPassword({id:pd.id,nama:pd.nama,peran:pd.peran})"><svg class="i"><use href="#i-lock"/></svg>Ubah password</button>
        <button class="btn" x-show="pd.peran==='SATPAM' && pd.perangkat" @click="resetPerangkat({id:pd.id,nama:pd.nama})"><svg class="i"><use href="#i-refresh"/></svg>Reset HP</button>
        <button class="btn" x-show="pd.peran==='SATPAM'" :disabled="!pd.jumlah_notifikasi" @click="bersihkanNotif(pd)"><svg class="i"><use href="#i-bell"/></svg><span x-text="'Bersihkan notifikasi ('+(pd.jumlah_notifikasi||0)+')'"></span></button>
        <button class="btn" x-show="pd.terkunci_sampai && pd.terkunci_sampai>jam" @click="bukaKunci({id:pd.id})"><svg class="i"><use href="#i-lock"/></svg>Buka kunci login</button>
        <button class="btn" :class="pd.aktif?'':'btn-ok'" :disabled="pd.id===user.id" @click="toggleAktif({id:pd.id,nama:pd.nama,aktif:pd.aktif})" x-text="pd.aktif?'Nonaktifkan':'Aktifkan kembali'"></button>
        <button class="btn btn-bad" :disabled="pd.id===user.id" @click="hapusPengguna(pd)"><svg class="i"><use href="#i-x"/></svg>Hapus akun</button>
      </div>
      <div class="xs muted" x-show="pd.id===user.id">Akun yang sedang Anda pakai tidak dapat dinonaktifkan atau dihapus.</div>
    </div></template></div></div>

  <!-- form tambah/ubah pengguna -->
  <div class="scrim" x-show="pg.buka" x-cloak @click.self="pg.buka=false" @keydown.escape.window="pg.buka=false"><form class="sheet stack" @submit.prevent="simpanForm()" role="dialog" aria-label="Form pengguna">
    <div class="row between"><h2 x-text="pg.id?'Ubah pengguna':'Tambah pengguna'"></h2><button type="button" class="icon-btn plain" @click="pg.buka=false" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
    <div class="field"><label for="pf-n">Nama lengkap</label><input id="pf-n" type="text" x-model="pg.nama" autocomplete="off"></div>
    <div class="grid g2"><div class="field"><label for="pf-u">Username</label><input id="pf-u" type="text" autocapitalize="none" spellcheck="false" x-model="pg.username" autocomplete="off"></div>
      <div class="field"><label for="pf-h">No. HP (opsional)</label><input id="pf-h" type="text" inputmode="tel" x-model="pg.no_hp" autocomplete="off"></div></div>
    <div class="field"><label for="pf-r">Peran</label><select id="pf-r" x-model="pg.peran" :disabled="pg.id && pg.id===user.id"><option value="SATPAM">Satpam</option><option value="SUPERADMIN">Superadmin</option></select>
      <span class="xs muted" x-show="pg.id && pg.id===user.id">Peran akun sendiri tidak dapat diubah.</span>
      <span class="xs t-warn" x-show="pg.id && pg.peranAsli && pg.peran!==pg.peranAsli">Mengubah peran mencabut sesi pengguna ini.</span></div>
    <div class="field"><label for="pf-p" x-text="pg.id ? 'Password baru (kosongkan bila tidak diubah)' : 'Password (min. '+(pg.peran==='SATPAM'?6:8)+' karakter)'"></label><input id="pf-p" type="text" x-model="pg.password" autocomplete="new-password" spellcheck="false"></div>
    <p class="err" x-show="pg.err" x-text="pg.err" role="alert"></p>
    <div class="grid g2"><button type="button" class="btn btn-block" @click="pg.buka=false">Batal</button><button class="btn btn-primary btn-block" :disabled="memuat || pg.nama.trim().length<3 || pg.username.trim().length<3 || (!pg.id && !pg.password)">Simpan</button></div>
  </form></div>

  <!-- form inventaris pos -->
  <div class="scrim" x-show="ivf.buka" x-cloak @click.self="ivf.buka=false" @keydown.escape.window="ivf.buka=false"><form class="sheet stack" @submit.prevent="simpanInv()" role="dialog" aria-label="Barang inventaris">
    <div class="row between"><div><h2 x-text="ivf.id?'Ubah barang':'Tambah barang'"></h2><div class="xs muted" x-text="ivf.pos"></div></div><button type="button" class="icon-btn plain" @click="ivf.buka=false" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
    <div class="field"><label for="iv-n">Nama barang</label><input id="iv-n" type="text" x-model="ivf.nama" autocomplete="off" placeholder="mis. Senter besar"></div>
    <div class="field"><label for="iv-j">Jumlah standar</label><input id="iv-j" type="number" min="1" max="999" inputmode="numeric" x-model.number="ivf.jumlah"></div>
    <p class="err" x-show="ivf.err" x-text="ivf.err" role="alert"></p>
    <div class="grid g2"><button type="button" class="btn btn-block" @click="ivf.buka=false">Batal</button><button class="btn btn-primary btn-block" :disabled="memuat || ivf.nama.trim().length<2 || !(ivf.jumlah>=1)">Simpan</button></div>
  </form></div>

  <!-- form titik rute -->
  <div class="scrim" x-show="rt.buka" x-cloak @click.self="rt.buka=false" @keydown.escape.window="rt.buka=false"><form class="sheet stack" @submit.prevent="simpanTitik()" role="dialog" aria-label="Titik rute">
    <div class="row between"><div><h2 x-text="rt.id?'Ubah titik':'Tambah titik'"></h2><div class="xs muted" x-text="rt.pos"></div></div><button type="button" class="icon-btn plain" @click="rt.buka=false" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
    <div class="field" x-show="!rt.id"><label for="rt-t">Jenis titik</label><select id="rt-t" x-model="rt.tipe"><option value="UNIT">Tampak depan unit</option><option value="AREA">Area (foto umum)</option><option value="PERIMETER_LUAR">Perimeter luar</option><option value="SWAFOTO_POS">Swafoto di pos</option></select></div>
    <div class="field" x-show="rt.tipe==='UNIT'"><label for="rt-k">Kode unit</label><input id="rt-k" type="text" autocapitalize="characters" spellcheck="false" x-model="rt.kode_unit" placeholder="mis. A1, B12A"><span class="xs muted">Huruf besar/angka, maks. 10 karakter. Mengganti kode mengubah unit di seluruh riwayat.</span></div>
    <div class="field" x-show="rt.tipe!=='UNIT' || rt.id"><label for="rt-n" x-text="rt.tipe==='UNIT'?'Nama tampilan (opsional)':'Nama titik'"></label><input id="rt-n" type="text" x-model="rt.nama" autocomplete="off"></div>
    <p class="err" x-show="rt.err" x-text="rt.err" role="alert"></p>
    <div class="grid g2"><button type="button" class="btn btn-block" @click="rt.buka=false">Batal</button><button class="btn btn-primary btn-block" :disabled="memuat || (rt.tipe==='UNIT' ? rt.kode_unit.trim().length<1 : rt.nama.trim().length<3)">Simpan</button></div>
  </form></div>

  <!-- form katalog temuan -->
  <div class="scrim" x-show="kf.buka" x-cloak @click.self="kf.buka=false" @keydown.escape.window="kf.buka=false"><form class="sheet stack" @submit.prevent="simpanKatalog()" role="dialog" aria-label="Jenis temuan">
    <div class="row between"><div><h2 x-text="kf.kode"></h2><div class="xs muted">Jenis temuan &amp; poin pengurang</div></div><button type="button" class="icon-btn plain" @click="kf.buka=false" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
    <div class="field"><label for="kf-n">Nama temuan</label><input id="kf-n" type="text" x-model="kf.nama"></div>
    <div class="grid g2"><div class="field"><label for="kf-p">Poin pengurang (0–100)</label><input id="kf-p" type="number" step="0.5" min="0" max="100" x-model.number="kf.poin"></div>
      <div class="field"><label for="kf-t">Tingkat</label><select id="kf-t" x-model="kf.tingkat"><option value="RINGAN">Ringan</option><option value="SEDANG">Sedang</option><option value="BERAT">Berat</option><option value="SANGAT_BERAT">Sangat berat</option></select></div></div>
    <div class="grid g2"><div class="field"><label for="kf-a">Aspek penilaian</label><select id="kf-a" x-model="kf.aspek"><option value="">— tidak ada —</option><option value="A">A · Kehadiran &amp; serah terima</option><option value="B">B · Laporan</option><option value="C">C · Jaga pos &amp; patroli</option><option value="D">D · Paket &amp; buku tamu</option><option value="E">E · Respons, sikap &amp; penampilan</option></select></div>
      <div class="field"><label>Aktif</label><button type="button" class="row" style="background:none;border:0;min-height:48px" @click="kf.aktif=kf.aktif?0:1" role="switch" :aria-checked="!!kf.aktif"><span class="sw" :class="kf.aktif?'on':''"></span><span x-text="kf.aktif?'dipakai':'nonaktif'"></span></button></div></div>
    <button type="button" class="row" style="background:none;border:0;text-align:left" @click="kf.konfirmasi=!kf.konfirmasi" role="checkbox" :aria-checked="kf.konfirmasi"><span class="sw" :class="kf.konfirmasi?'on':''"></span><span><b>Sudah dikonfirmasi Product Owner</b><div class="xs muted">Menghapus tanda USULAN pada nilai ini</div></span></button>
    <div class="field"><label for="kf-r">Alasan perubahan (opsional, tercatat di audit)</label><input id="kf-r" type="text" x-model="kf.alasan"></div>
    <p class="err" x-show="kf.err" x-text="kf.err" role="alert"></p>
    <div class="grid g2"><button type="button" class="btn btn-block" @click="kf.buka=false">Batal</button><button class="btn btn-primary btn-block" :disabled="memuat">Simpan</button></div>
  </form></div>

  <!-- editor sel jadwal -->
  <div class="scrim" x-show="jd.sel" x-cloak @click.self="jd.sel=null" @keydown.escape.window="jd.sel=null"><div class="sheet stack" role="dialog" aria-label="Ubah jadwal">
    <template x-if="jd.sel"><div class="stack">
      <div><h2 x-text="jd.sel.nama"></h2><div class="muted" x-text="tglPanjang(jd.sel.tanggal)"></div></div>
      <div class="grid g4"><template x-for="k in ['L','P','M','OFF']"><button class="btn" style="min-height:56px;font-weight:800" :class="jd.sel.kode===k?'btn-primary':'j-'+k" @click="jd.sel.kode=k" x-text="k"></button></template></div>
      <template x-if="jd.sel.lama">
        <div class="stack"><div class="field"><label>Jenis perubahan</label><select x-model="jd.sel.jenis"><option value="KOREKSI">Koreksi</option><option value="TUKAR">Tukar shift</option><option value="IZIN">Izin</option><option value="SAKIT">Sakit</option></select></div>
          <div class="field"><label>Catatan (opsional)</label><input type="text" x-model="jd.sel.alasan" placeholder="mis. tukar dengan Satpam Dua"></div></div></template>
      <div class="grid g2"><button class="btn btn-block" @click="jd.sel=null">Batal</button><button class="btn btn-primary btn-block" :disabled="jd.sel.lama && jd.sel.alasan.trim().length<3" @click="simpanSel()">Simpan</button></div>
    </div></template></div></div>

  <!-- detail patroli -->
  <div class="scrim" x-show="rw.pat" x-cloak @click.self="rw.pat=null" @keydown.escape.window="rw.pat=null"><div class="sheet stack" style="max-width:860px" role="dialog" aria-label="Detail patroli">
    <template x-if="rw.pat"><div class="stack">
      <div class="row between"><div><h2 x-text="'Patroli #'+rw.pat.id"></h2><div class="sm muted" x-text="(rw.pat.mulai_at||'')+' · '+(rw.pat.kondisi||'berjalan')+' · '+rw.pat.terisi+'/'+rw.pat.total+' foto'"></div></div><button class="icon-btn plain" @click="rw.pat=null" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
      <div class="banner bad" x-show="rw.pat.narasi"><svg class="i"><use href="#i-alert"/></svg><div x-text="rw.pat.narasi"></div></div>
      <div class="galeri"><template x-for="t in [...rw.pat.titik,...rw.pat.foto_temuan]" :key="t.id"><figure><img x-show="t.berkas_id" alt="" x-init="t.berkas_id && foto(t.berkas_id,$el)" @click="besar($el.src,t.nama_titik)"><div class="g-arsip" x-show="t.diarsipkan">Sudah diarsipkan</div><figcaption><b x-text="t.nama_titik"></b><br><span class="muted" x-text="(t.diambil_at||'').substring(11,16)"></span></figcaption></figure></template></div>
    </div></template></div></div>
</div>
</template>

<!-- lightbox -->
<!-- form tambah / ubah riwayat -->
<div class="scrim" x-show="rf.buka" x-cloak @click.self="rf.buka=false" @keydown.escape.window="rf.buka=false"><form class="sheet stack" @submit.prevent="simpanRiwayat()" role="dialog" aria-label="Form riwayat">
  <div class="row between"><h2 x-text="(rf.mode==='tambah'?'Tambah ':'Ubah ')+({absensi:'absensi','patroli':'patroli',laporan:'laporan','serah-terima':'serah terima',kendala:'kendala'}[rf.jenis]||'')"></h2><button type="button" class="icon-btn plain" @click="rf.buka=false" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
  <div class="sm muted" x-show="rf.mode==='ubah'" x-text="rf.row ? rf.row.nama+' · '+rf.row.waktu : ''"></div>
  <template x-if="rf.mode==='tambah'"><div class="stack">
    <div class="grid g2"><div class="field"><label for="rf-s">Satpam</label><select id="rf-s" x-model="rf.v.pengguna_id" @change="muatOpsiRiwayat()"><option value="">— pilih —</option><template x-for="s in (rf.opsi.satpam||[])"><option :value="s.id" x-text="s.nama"></option></template></select></div>
      <div class="field" x-show="rf.jenis!=='kendala'"><label for="rf-t">Tanggal shift</label><input id="rf-t" type="date" x-model="rf.v.tanggal" @change="muatOpsiRiwayat()"></div></div>
    <template x-if="rf.jenis==='absensi'"><div class="grid g2">
      <div class="field"><label for="rf-j">Shift</label><select id="rf-j" x-model="rf.v.jadwal_id"><option value="">— pilih —</option><template x-for="j in (rf.opsi.jadwal||[])"><option :value="j.id" x-text="j.kode_shift+' · '+(j.pos||'')+' · '+j.mulai_at.substring(5,16)+' ('+j.status.toLowerCase()+(+j.ada_masuk?', sudah masuk':'')+(+j.ada_pulang?', sudah pulang':'')+')'"></option></template></select></div>
      <div class="field"><label for="rf-a">Jenis absen</label><select id="rf-a" x-model="rf.v.jenis"><option value="MASUK">Masuk</option><option value="PULANG">Pulang</option></select></div></div></template>
    <template x-if="rf.jenis==='laporan'"><div class="field"><label for="rf-sl">Slot laporan (belum ada laporan)</label><select id="rf-sl" x-model="rf.v.slot_id"><option value="">— pilih —</option><template x-for="s in (rf.opsi.slot||[])"><option :value="s.id" x-text="s.jenis+' · '+s.jam_lapor.substring(5,16)+' · shift '+s.kode_shift+' · '+s.status.replace('_',' ').toLowerCase()"></option></template></select></div></template>
    <template x-if="rf.jenis==='kendala'"><div class="field"><label for="rf-k">Jenis kendala</label><select id="rf-k" x-model="rf.v.jenis"><option value="HP_MATI">HP mati / baterai habis</option><option value="SINYAL">Sinyal / kuota</option><option value="MENANGANI_KEJADIAN">Menangani kejadian</option><option value="SAKIT">Sakit</option><option value="LAINNYA">Lainnya</option></select></div></template>
    <template x-if="rf.jenis==='laporan'"><div class="field"><label for="rf-ko">Kondisi</label><select id="rf-ko" x-model="rf.v.kondisi"><option value="AMAN">AMAN</option><option value="ADA_TEMUAN">ADA TEMUAN</option></select></div></template>
    <template x-if="rf.jenis!=='absensi'"><div class="field"><label for="rf-n" x-text="rf.jenis==='kendala'?'Uraian kendala':'Narasi (opsional)'"></label><textarea id="rf-n" x-model="rf.v.narasi"></textarea></div></template>
    <div class="field"><label for="rf-w" x-text="{absensi:'Waktu absen',laporan:'Waktu laporan dikirim',kendala:'Waktu kejadian'}[rf.jenis]"></label><input id="rf-w" type="datetime-local" x-model="rf.v.waktu"></div>
  </div></template>
  <template x-if="rf.mode==='ubah'"><div class="stack"><template x-for="f in rf.fields" :key="f.k"><div class="field"><label :for="'rf-'+f.k" x-text="f.l"></label>
    <template x-if="f.t==='dt'"><input :id="'rf-'+f.k" type="datetime-local" x-model="rf.v[f.k]"></template>
    <template x-if="f.t==='num'"><input :id="'rf-'+f.k" type="number" min="0" x-model="rf.v[f.k]"></template>
    <template x-if="f.t==='area'"><textarea :id="'rf-'+f.k" x-model="rf.v[f.k]"></textarea></template>
    <template x-if="f.t==='kondisi'"><select :id="'rf-'+f.k" x-model="rf.v[f.k]"><option value="AMAN">AMAN</option><option value="ADA_TEMUAN">ADA TEMUAN</option></select></template>
    <template x-if="f.t==='kendala'"><select :id="'rf-'+f.k" x-model="rf.v[f.k]"><option value="HP_MATI">HP mati / baterai habis</option><option value="SINYAL">Sinyal / kuota</option><option value="MENANGANI_KEJADIAN">Menangani kejadian</option><option value="SAKIT">Sakit</option><option value="LAINNYA">Lainnya</option></select></template>
  </div></template></div></template>
  <div class="field"><label for="rf-al">Catatan (opsional, tercatat di jejak)</label><textarea id="rf-al" x-model="rf.v.alasan" placeholder="mis. &quot;HP satpam mati, absen dikonfirmasi via telepon&quot;"></textarea></div>
  <p class="err" x-show="rf.err" x-text="rf.err"></p>
  <button class="btn btn-primary btn-block" style="min-height:50px" :disabled="memuat" x-text="rf.mode==='tambah'?'Simpan data baru':'Simpan koreksi'"></button>
</form></div>

<!-- detail absensi: foto masuk & pulang + lokasi -->
<div class="scrim" x-show="ad" x-cloak @click.self="ad=null" @keydown.escape.window="ad=null"><div class="sheet stack" style="max-width:780px" role="dialog" aria-label="Detail absensi">
  <template x-if="ad"><div class="stack">
    <div class="row between top"><div><h2 x-text="ad.jadwal.nama"></h2><div class="sm muted" x-text="'Shift '+({P:'Pagi',M:'Malam',L:'Long'}[ad.jadwal.kode_shift]||ad.jadwal.kode_shift)+' · '+(ad.jadwal.pos_nama||'')+' · '+tglPanjang(ad.jadwal.tanggal)"></div></div>
      <button class="icon-btn plain" @click="ad=null" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
    <div class="ad-grid">
      <template x-for="[k,m] in [['Absen masuk',ad.masuk],['Absen pulang',ad.pulang]]" :key="k"><div class="ad-kartu">
        <div class="row between"><b x-text="k"></b><span class="pill" :class="m ? (m.status_waktu && m.status_waktu!=='TEPAT_WAKTU' ? 'warn' : 'ok') : ''" x-text="m ? (m.status_waktu ? labelStatusAbsen(m) : jamHM(m.waktu)) : (k==='Absen pulang' && ad.jadwal.status==='SELESAI' ? 'Tidak absen pulang' : 'Belum')"></span></div>
        <div class="ad-foto" x-data="{src:null, gagal:false}" x-init="m && m.berkas_id ? UG.blobUrl(m.berkas_id).then((u) => (u ? (src = u) : (gagal = true))) : null">
          <img x-show="src" :src="src" alt="" @click="besar(src, ad.jadwal.nama+' · '+k)">
          <span x-show="!src && m && m.berkas_id && !gagal" class="skel"></span>
          <span x-show="gagal" class="kosong">Berkas foto tidak ditemukan di server</span>
          <span x-show="m && !m.berkas_id" class="kosong" x-text="m && m.manual ? 'Dicatat manual oleh Superadmin (tanpa foto)' : 'Tanpa foto'"></span>
          <span x-show="!m" class="kosong" x-text="k==='Absen pulang' ? 'Belum ada absen pulang' : 'Belum absen masuk'"></span>
        </div>
        <template x-if="m"><dl class="ad-info">
          <dt>Waktu</dt><dd x-text="tglJam(m.waktu)+(m.dikoreksi_at?' (dikoreksi)':'')+(m.manual?' · manual':'')"></dd>
          <dt>Lokasi</dt><dd x-text="m.jarak_m!=null ? m.jarak_m+' m dari Pos 1'+(m.akurasi_m!=null?' · akurasi GPS ±'+m.akurasi_m+' m':'') : 'GPS tidak terbaca'"></dd>
          <dt x-show="m.lat!=null">Koordinat</dt><dd x-show="m.lat!=null" class="mono" x-text="m.lat+', '+m.lng"></dd>
        </dl></template>
        <a class="btn btn-sm" x-show="m && m.lat!=null" :href="m ? 'https://www.google.com/maps/search/?api=1&query='+m.lat+','+m.lng : '#'" target="_blank" rel="noopener"><svg class="i"><use href="#i-pin"/></svg>Buka di Google Maps</a>
      </div></template>
    </div>
    <template x-if="ad.cek.length"><div class="stack-s"><b>Cek kehadiran shift ini</b>
      <template x-for="c in ad.cek" :key="c.id"><div class="ad-cek">
        <div class="ad-mini" x-data="{src:null}" x-init="c.berkas_id && UG.blobUrl(c.berkas_id).then((u) => (src = u))"><img x-show="src" :src="src" alt="" @click="besar(src, ad.jadwal.nama+' · cek '+jamHM(c.dikirim_at))"></div>
        <div class="grow"><div class="b sm" x-text="'Dikirim '+jamHM(c.dikirim_at)+' · '+(c.pemicu==='MANUAL'?'manual':'acak')"></div>
          <div class="xs muted" x-text="c.status==='DIRESPONS' ? 'Dijawab '+jamHM(c.respons_at)+' ('+durasi(+c.lama_respons_detik)+')'+(c.jarak_m!=null?' · '+c.jarak_m+' m dari Pos 1':'') : (c.status==='TERLEWAT'?'Tidak dijawab':'Menunggu jawaban')"></div></div>
        <a class="btn btn-sm" x-show="c.lat" :href="'https://www.google.com/maps/search/?api=1&query='+c.lat+','+c.lng" target="_blank" rel="noopener" aria-label="Lokasi di Google Maps"><svg class="i"><use href="#i-pin"/></svg></a>
      </div></template></div></template>
    <div class="xs muted">Lokasi hanya dicatat sebagai informasi; absen tidak harus berada di dalam radius pos.</div>
  </div></template>
</div></div>

<!-- catat SP / teguran (FR-42) -->
<div class="scrim" x-show="spf.buka" x-cloak @click.self="spf.buka=false" @keydown.escape.window="spf.buka=false"><form class="sheet stack" @submit.prevent="simpanSp()" role="dialog" aria-label="Catat SP">
  <div class="row between"><h2>Catat SP / teguran</h2><button type="button" class="icon-btn plain" @click="spf.buka=false" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
  <template x-if="spf.rek"><details open><summary class="b" style="cursor:pointer;padding:6px 0" x-text="spf.rek.rincian.ringkas||'Dasar usulan'"></summary><?= view('partials_rincian', ['v' => 'spf.rek.rincian', 'admin' => true]) ?></details></template>
  <div class="sm t-warn b" x-show="spf.rek?.rincian.menunggu" x-text="(spf.rek?.rincian.menunggu||0)+' klarifikasi belum diputuskan. SP tetap bisa dicatat, tetapi sebaiknya putuskan dulu.'"></div>
  <div class="field"><label for="sp-s">Satpam</label><select id="sp-s" x-model="spf.pengguna_id" @change="gantiSatpamSp()"><option value="">— pilih —</option><template x-for="s in (sk?.satpam||[])"><option :value="s.id" x-text="s.nama"></option></template></select></div>
  <div class="grid g2"><div class="field"><label for="sp-t">Tingkat</label><select id="sp-t" x-model="spf.tingkat" @change="if(spf.tingkat!=='SP2' && !spf.potongManual) spf.potongan_gaji_persen=''; if(spf.tingkat==='SP2' && spf.potongan_gaji_persen==='') spf.potongan_gaji_persen=10"><template x-for="[k,v] in Object.entries(sk?.tingkat||{})"><option :value="k" x-text="v"></option></template></select></div>
    <div class="field"><label for="sp-d">Tanggal surat</label><input id="sp-d" type="date" x-model="spf.tanggal" :max="sk?.hari_ini"></div></div>
  <div class="grid g2"><div class="field"><label for="sp-n" x-text="spf.tingkat.startsWith('SP')?'Nomor surat (wajib)':'Nomor surat (opsional)'"></label><input id="sp-n" type="text" x-model="spf.nomor" placeholder="mis. 012/SP/RBK/XII/2026"></div>
    <div class="field"><label for="sp-p">Potong gaji (%) · dicatat saja</label><input id="sp-p" type="number" min="0" max="50" x-model="spf.potongan_gaji_persen" @input="spf.potongManual=true"></div></div>
  <div class="sm" x-show="spf.tingkat.startsWith('SP') && spf.tanggal" x-text="'Berlaku 6 bulan: sampai '+tglPendek(berlakuSp(spf.tanggal))"></div>
  <div class="field"><label for="sp-a">Pelanggaran / catatan (opsional)</label><textarea id="sp-a" rows="4" x-model="spf.alasan" placeholder="mis. tiga kali terlambat dalam satu periode"></textarea></div>
  <div class="field"><label for="sp-f">Scan surat bertanda tangan (PDF/foto, boleh menyusul)</label><input id="sp-f" type="file" accept="application/pdf,image/jpeg,image/png" @change="spf.surat=$event.target.files[0]||null"></div>
  <p class="err" x-show="spf.err" x-text="spf.err"></p>
  <button class="btn btn-primary btn-block" style="min-height:50px" :disabled="memuat">Simpan &amp; beri tahu satpam</button>
</form></div>

<!-- detail pelanggaran di balik SP / usulan -->
<div class="scrim" x-show="spd" x-cloak @click.self="spd=null" @keydown.escape.window="spd=null"><template x-if="spd"><div class="sheet stack" style="max-width:640px" role="dialog" aria-label="Detail pelanggaran">
  <div class="row between top"><div><h2 x-text="spd.nama"></h2><div class="sm muted" x-text="spd.judul"></div></div><button type="button" class="icon-btn plain" @click="spd=null" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
  <div class="b" x-show="spd.rincian?.ringkas" x-text="spd.rincian?.ringkas"></div>
  <?= view('partials_rincian', ['v' => 'spd.rincian', 'admin' => true]) ?>
  <div class="kotak" x-show="spd.alasan"><div class="xs b muted">CATATAN DI RIWAYAT SP</div><div class="sm multibaris" x-text="spd.alasan"></div></div>
</div></template></div>

<!-- kosongkan foto yang sudah diarsipkan -->
<div class="scrim" x-show="ar.hapus" x-cloak @click.self="!ar.hapus?.sibuk && (ar.hapus=null)" @keydown.escape.window="!ar.hapus?.sibuk && (ar.hapus=null)"><template x-if="ar.hapus"><form class="sheet stack" @submit.prevent="hapusFotoArsip()" role="dialog" aria-label="Hapus foto dari server">
  <div class="row between"><h2>Hapus foto dari server</h2><button type="button" class="icon-btn plain" @click="ar.hapus=null" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
  <div class="banner bad"><svg class="i"><use href="#i-alert"/></svg><div x-text="ar.hapus.m.arsip.bisa_dihapus+' foto patroli '+tglBln(ar.hapus.m.dari)+' – '+tglBln(ar.hapus.m.sampai)+' akan dihapus dari server. Setelah itu ZIP Anda menjadi satu-satunya salinan. Data patroli, jam, dan nilai tetap ada.'"></div></div>
  <div class="field"><label for="ar-f">1. Pilih file ZIP yang sudah Anda simpan</label><input id="ar-f" type="file" accept=".zip,application/zip" style="min-height:48px" @change="cekZip($event.target.files[0])"><div class="xs muted" x-text="ar.hapus.m.arsip.nama_file+' · hanya dicocokkan di perangkat ini, tidak diunggah'"></div></div>
  <div class="sm" x-show="ar.hapus.cek==='hitung'">Memeriksa file…</div><div class="banner ok" x-show="ar.hapus.cek==='cocok'"><svg class="i"><use href="#i-check"/></svg><div>File cocok dan utuh.</div></div>
  <label class="row sm" style="gap:10px;cursor:pointer"><input type="checkbox" x-model="ar.hapus.dua" style="width:22px;height:22px;flex:0 0 auto"><span>2. ZIP ini sudah saya simpan di dua tempat</span></label>
  <div class="field"><label for="ar-k">3. Ketik HAPUS</label><input id="ar-k" type="text" autocomplete="off" x-model="ar.hapus.ketik"></div>
  <p class="err" x-show="ar.hapus.err" x-text="ar.hapus.err"></p>
  <button class="btn btn-bad btn-block" style="min-height:50px" :disabled="ar.hapus.sibuk || ar.hapus.cek!=='cocok' || !ar.hapus.dua || ar.hapus.ketik.trim().toUpperCase()!=='HAPUS'" x-text="ar.hapus.sibuk ? 'Menghapus…' : 'Hapus foto dari server'"></button>
</form></template></div>

<!-- ekspor Excel absensi (penggajian) -->
<div class="scrim" x-show="ek.buka" x-cloak @click.self="ek.buka=false" @keydown.escape.window="ek.buka=false"><form class="sheet stack" @submit.prevent="unduhEkspor()" role="dialog" aria-label="Ekspor absensi">
  <div class="row between"><h2>Ekspor absensi ke Excel</h2><button type="button" class="icon-btn plain" @click="ek.buka=false" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
  <div class="sm muted">Untuk penggajian: rekap per satpam (hadir, jam kerja, terlambat, mangkir, libur/sakit/izin/cuti), detail harian, dan matriks tanggal.</div>
  <div class="field"><label for="ek-p">Rentang</label><select id="ek-p" x-model="ek.preset" @change="setPresetEkspor()">
    <option value="periode">Periode berjalan (tgl 26 – 25)</option><option value="periode_lalu">Periode lalu (tgl 26 – 25)</option><option value="bulan">Bulan ini (kalender)</option><option value="bulan_lalu">Bulan lalu (kalender)</option><option value="kustom">Pilih tanggal sendiri</option></select></div>
  <div class="grid g2"><div class="field"><label for="ek-d">Dari</label><input id="ek-d" type="date" x-model="ek.dari" @change="ek.preset='kustom'"></div><div class="field"><label for="ek-s">Sampai</label><input id="ek-s" type="date" x-model="ek.sampai" @change="ek.preset='kustom'"></div></div>
  <div class="field"><label for="ek-o">Satpam</label><select id="ek-o" x-model="ek.pengguna_id"><option value="">Semua satpam</option><template x-for="s in ek.satpam"><option :value="s.id" x-text="s.nama"></option></template></select></div>
  <p class="err" x-show="ek.err" x-text="ek.err"></p>
  <button class="btn btn-primary btn-block" style="min-height:50px" :disabled="memuat"><svg class="i"><use href="#i-download"/></svg>Unduh Excel</button>
  <div class="xs muted">Maksimal 93 hari. Tanggal = tanggal mulai shift. Data yang dibatalkan di Riwayat tidak dihitung.</div>
</form></div>

<!-- jejak perubahan riwayat -->
<div class="scrim" x-show="rw.jejak" x-cloak @click.self="rw.jejak=null" @keydown.escape.window="rw.jejak=null"><div class="sheet stack" role="dialog" aria-label="Jejak perubahan">
  <div class="row between"><h2>Jejak perubahan</h2><button class="icon-btn plain" @click="rw.jejak=null" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
  <div class="sm muted" x-text="rw.jejak?.judul"></div>
  <div class="muted sm" x-show="rw.jejak && !rw.jejak.data.length">Belum pernah diubah. Data asli dari aplikasi.</div>
  <template x-for="(j,i) in (rw.jejak?.data||[])" :key="i"><div class="kotak">
    <div class="row between"><b x-text="{TAMBAH:'Ditambah manual',UBAH:'Dikoreksi',BATAL:'Dibatalkan (dihapus)',PULIH:'Dipulihkan'}[j.aksi]"></b><span class="xs muted" x-text="tglJam(j.waktu)+' · '+j.oleh"></span></div>
    <template x-for="[k,v] in Object.entries(j.sesudah||{})"><div class="xs mono" x-text="k+': '+(j.sebelum && k in j.sebelum ? (j.sebelum[k]??'—')+' → ' : '')+(v??'—')"></div></template>
    <div class="sm" x-text="'Alasan: '+j.alasan"></div></div></template>
</div></div>

<!-- rincian nilai satpam -->
<div class="scrim" x-show="nl.detail" x-cloak @click.self="nl.detail=null" @keydown.escape.window="nl.detail=null"><div class="sheet stack" style="max-width:720px" role="dialog" aria-label="Rincian nilai">
  <template x-if="nl.detail"><div class="stack">
    <div class="row between top"><div><h2 x-text="nl.detail.pengguna.nama"></h2><div class="xs muted" x-text="'Periode '+nl.detail.nilai.label"></div></div><button class="icon-btn plain" @click="nl.detail=null" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
    <div class="row" style="align-items:flex-end;gap:8px"><span class="nilai-besar" x-text="angka(nl.detail.nilai.total)"></span><span class="muted b" style="padding-bottom:8px">/ 100</span><span class="kat" style="margin-bottom:8px" :class="nl.detail.nilai.kategori" x-text="nl.detail.nilai.kategori+' · '+nl.detail.nilai.kategori_nama"></span></div>
    <div class="row wrap" x-show="!nl.detail.nilai.ditutup && (jmlBerpoin>0 || nl.detail.pengembalian)">
      <button class="btn btn-primary btn-sm" x-show="jmlBerpoin>0" @click="kembalikan100()"><svg class="i"><use href="#i-refresh"/></svg>Kembalikan ke 100</button>
      <button class="btn btn-sm" x-show="nl.detail.pengembalian" @click="urungkan100(nl.detail.pengembalian.id)"><svg class="i"><use href="#i-chev-l"/></svg><span x-text="'Urungkan pengembalian ('+tglJam(nl.detail.pengembalian?.waktu)+')'"></span></button>
      <span class="xs muted" x-show="jmlBerpoin>0" x-text="jmlBerpoin+' temuan berpoin dibatalkan sekaligus; tetap tercatat & bisa diurungkan.'"></span></div>
    <template x-for="a in nl.detail.nilai.aspek" :key="a.kode"><div class="aspek-baris"><div class="row between sm"><span><b x-text="a.kode"></b> · <span x-text="a.nama"></span></span><b class="mono" x-text="angka(a.skor)+' / '+angka(a.bobot)"></b></div><div class="bar"><i :class="a.skor<a.bobot?'kurang':''" :style="'width:'+(a.bobot?100*a.skor/a.bobot:0)+'%'"></i></div></div></template>
    <div class="row between"><b x-text="'Temuan ('+nl.detail.temuan.length+')'"></b><button class="btn btn-sm" x-show="!nl.detail.nilai.ditutup" @click="bukaCatat(nl.detail.pengguna.id)"><svg class="i"><use href="#i-plus"/></svg>Catat temuan</button></div>
    <div class="muted sm" x-show="!nl.detail.temuan.length">Belum ada temuan pada periode ini.</div>
    <template x-for="t in nl.detail.temuan" :key="t.id"><article class="card flat stack-s temuan" :class="t.status==='DIBATALKAN'?'batal':''">
      <div class="row between top"><div class="grow"><div class="b" x-text="t.kode+' · '+t.nama"></div><div class="xs muted" x-text="tglJam(t.waktu)+' · '+(t.sumber==='OTOMATIS'?'otomatis':'dicatat '+(t.oleh||'manajemen'))+(t.sumber_bukti_label?' · '+t.sumber_bukti_label:'')"></div></div>
        <span class="poin" :class="t.poin>0?'':'nol'" x-text="t.poin>0?'−'+angka(t.poin):'0'"></span></div>
      <div class="sm" x-show="t.narasi" x-text="t.narasi"></div>
      <div class="row wrap" x-show="t.lampiran.length"><template x-for="b in t.lampiran"><img class="thumb-s" width="64" height="64" style="border-radius:10px;object-fit:cover;cursor:zoom-in" alt="Bukti" x-init="foto(b,$el)" @click="besar($el.src,'Bukti '+t.kode)"></template></div>
      <div class="kotak" x-show="t.klarifikasi"><div class="xs b muted">KLARIFIKASI SATPAM</div><div class="sm" x-text="t.klarifikasi?.narasi"></div></div>
      <div class="kotak" x-show="t.keputusan"><div class="xs b muted" x-text="'KEPUTUSAN: '+({TETAP:'tetap',KURANGI:'dikurangi',BATALKAN:'dibatalkan'}[t.keputusan?.aksi]||'')"></div><div class="sm" x-text="t.keputusan?.alasan"></div></div>
      <div class="row wrap"><span class="pill" :class="{AKTIF:'warn',DIKURANGI:'info',DIBATALKAN:'ok'}[t.status]" x-text="{AKTIF:'Berlaku',DIKURANGI:'Dikurangi',DIBATALKAN:'Dibatalkan'}[t.status]"></span><span class="pill" x-show="t.boleh_klarifikasi" x-text="'klarifikasi s.d. '+tglJam(t.batas_klarifikasi)"></span>
        <span class="grow"></span><button class="btn btn-sm" x-show="t.status!=='DIBATALKAN' && !nl.detail.nilai.ditutup" @click="bukaKeputusan({id:t.id,kode:t.kode,nama:t.nama,poin:t.poin,satpam:nl.detail.pengguna.nama,klarifikasi:t.klarifikasi})">Putuskan</button></div>
    </article></template>
  </div></template>
</div></div>

<!-- catat temuan manual -->
<div class="scrim" x-show="nl.form.buka" x-cloak @click.self="nl.form.buka=false" @keydown.escape.window="nl.form.buka=false"><form class="sheet stack" @submit.prevent="simpanTemuan()" role="dialog" aria-label="Catat temuan">
  <div class="row between"><h2>Catat temuan</h2><button type="button" class="icon-btn plain" @click="nl.form.buka=false" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
  <div class="field"><label for="tf-s">Satpam</label><select id="tf-s" x-model="nl.form.pengguna_id"><option value="">— pilih —</option><template x-for="s in (nl.data?.satpam||[])"><option :value="s.id" x-text="s.nama"></option></template></select></div>
  <div class="field"><label for="tf-k">Jenis temuan</label><select id="tf-k" x-model="nl.form.kode"><option value="">— pilih —</option><template x-for="k in (nl.data?.katalog||[])"><option :value="k.kode" x-text="k.kode+' · '+k.nama+' ('+(+k.poin?'−'+(+k.poin):'0')+')'"></option></template></select></div>
  <div class="grid g2"><div class="field"><label for="tf-w">Waktu kejadian</label><input id="tf-w" type="datetime-local" x-model="nl.form.waktu"></div>
    <div class="field"><label for="tf-b">Sumber bukti (opsional)</label><select id="tf-b" x-model="nl.form.sumber_bukti"><option value="">Tidak disebutkan</option><template x-for="[k,v] in Object.entries(nl.data?.sumber_bukti||{})"><option :value="k" x-text="v"></option></template></select></div></div>
  <div class="field"><label for="tf-n">Uraian (opsional)</label><textarea id="tf-n" x-model="nl.form.narasi" placeholder="Apa, di mana, siapa saksi/pengadu"></textarea></div>
  <div class="field"><label for="tf-l">Lampiran bukti (opsional, foto/tangkapan layar, maks 5)</label><input id="tf-l" type="file" accept="image/jpeg,image/png,image/webp" multiple @change="nl.form.files=[...$event.target.files].slice(0,5)"></div>
  <p class="err" x-show="nl.form.err" x-text="nl.form.err"></p>
  <button class="btn btn-primary btn-block" style="min-height:50px" :disabled="memuat">Simpan temuan</button>
</form></div>

<!-- keputusan GM -->
<div class="scrim" x-show="nl.kep.buka" x-cloak @click.self="nl.kep.buka=false" @keydown.escape.window="nl.kep.buka=false"><form class="sheet stack" @submit.prevent="simpanKeputusan()" role="dialog" aria-label="Keputusan temuan">
  <div class="row between"><h2>Keputusan temuan</h2><button type="button" class="icon-btn plain" @click="nl.kep.buka=false" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
  <div><div class="b" x-text="nl.kep.t?.satpam+' · '+nl.kep.t?.kode"></div><div class="sm muted" x-text="nl.kep.t?.nama"></div><div class="sm" x-text="'Poin berlaku sekarang: −'+angka(nl.kep.t?.poin||0)"></div></div>
  <div class="kotak" x-show="nl.kep.t?.klarifikasi"><div class="xs b muted">KLARIFIKASI SATPAM</div><div class="sm" x-text="nl.kep.t?.klarifikasi?.narasi"></div></div>
  <div class="seg" role="group" aria-label="Keputusan"><button type="button" :class="nl.kep.aksi==='TETAP'?'on':''" @click="nl.kep.aksi='TETAP'">Tetap</button><button type="button" :class="nl.kep.aksi==='KURANGI'?'on':''" @click="nl.kep.aksi='KURANGI'">Kurangi</button><button type="button" :class="nl.kep.aksi==='BATALKAN'?'on':''" @click="nl.kep.aksi='BATALKAN'">Batalkan</button></div>
  <div class="field" x-show="nl.kep.aksi==='KURANGI'"><label for="kp-p">Poin baru (pengurang)</label><input id="kp-p" type="number" min="0" step="0.5" x-model="nl.kep.poin"></div>
  <div class="field"><label for="kp-a">Catatan (opsional)</label><textarea id="kp-a" x-model="nl.kep.alasan" placeholder="Boleh dikosongkan"></textarea>
    <div class="chips-catatan"><template x-for="p in CATATAN.keputusan" :key="p"><button type="button" class="chip-catatan" :class="nl.kep.alasan.trim()===p?'on':''" @click="nl.kep.alasan = nl.kep.alasan.trim()===p ? '' : p" x-text="p"></button></template></div></div>
  <div class="xs muted">Keputusan oleh Superadmin (GM) dan tercatat permanen: siapa, kapan, poin sebelum → sesudah. Catatan opsional.</div>
  <p class="err" x-show="nl.kep.err" x-text="nl.kep.err"></p>
  <button class="btn btn-primary btn-block" style="min-height:50px" :disabled="memuat">Simpan keputusan</button>
</form></div>

<!-- pop-up tinjauan: lihat foto lalu putuskan di tempat; lanjut otomatis ke antrean berikutnya -->
<div class="scrim tp-scrim" x-show="tp" x-cloak @click.self="tutupTp()" @keydown.escape.window="zoom ? null : tutupTp()" @keydown.arrow-right.window="tp && !zoom && document.activeElement?.tagName!=='INPUT' && tpGeser(1)" @keydown.arrow-left.window="tp && !zoom && document.activeElement?.tagName!=='INPUT' && tpGeser(-1)">
  <div class="sheet tp-sheet" role="dialog" aria-modal="true" aria-label="Tinjau">
    <template x-if="tpX"><div class="tp-isi">
      <div class="row top" style="gap:12px"><span class="avatar" style="width:44px;height:44px" x-data="ava" x-effect="set(tpX?.pengguna_id, fp(tpX?.pengguna_id), tpX?.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span>
        <div class="grow" style="min-width:0"><h2 x-text="tpX.nama+' · '+tpX.judul"></h2><div class="sm muted" x-text="tpX.detail"></div></div>
        <button class="icon-btn plain" @click="tutupTp()" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>
      <div class="tp-foto">
        <template x-if="tpX.sub==='patroli'"><div class="stack-s">
          <div class="skel" style="height:220px" x-show="!tp.pat"></div>
          <template x-if="tp.pat"><div class="stack-s">
            <div class="sm muted" x-text="(tp.pat.mulai_at||'').substring(11,16)+(tp.pat.selesai_at?'–'+tp.pat.selesai_at.substring(11,16):'')+' · '+tp.pat.terisi+'/'+tp.pat.total+' foto · '+(tp.pat.kondisi||'')"></div>
            <div class="banner bad" x-show="tp.pat.narasi"><svg class="i"><use href="#i-alert"/></svg><div x-text="tp.pat.narasi"></div></div>
            <div class="galeri"><template x-for="t in [...tp.pat.titik,...tp.pat.foto_temuan]" :key="t.id"><figure><img x-show="t.berkas_id" alt="" x-init="t.berkas_id && foto(t.berkas_id,$el)" @click="besar($el.src,t.nama_titik)"><div class="g-arsip" x-show="t.diarsipkan">Sudah diarsipkan</div><figcaption><b x-text="t.nama_titik"></b><br><span class="muted" x-text="(t.diambil_at||'').substring(11,16)"></span></figcaption></figure></template></div>
          </div></template>
        </div></template>
        <template x-if="tpX.sub!=='patroli'"><div class="center">
          <template x-if="tpX.berkas_id"><img class="tp-besar" alt="Swafoto" x-init="foto(tpX.berkas_id,$el)" @click="besar($el.src,tpX.nama)"></template>
          <div class="empty" x-show="!tpX.berkas_id"><svg class="i"><use href="#i-image"/></svg><div>Tidak ada foto.</div></div>
        </div></template>
      </div>
      <div class="tp-aksi">
        <input type="text" x-model="tp.catatan" maxlength="255" placeholder="Catatan (opsional), mis. sudah dikonfirmasi lewat telepon" aria-label="Catatan tinjauan">
        <div class="grid g2"><button class="btn btn-ok btn-block" style="min-height:48px" :disabled="tp.sibuk" @click="tpPutus('TERIMA')"><svg class="i"><use href="#i-check"/></svg><span x-text="tp.catatan.trim()?'Terima dengan catatan':'Terima'"></span></button>
          <button class="btn btn-block" style="min-height:48px" :disabled="tp.sibuk" @click="tpPutus('TEMUAN')" x-text="'Jadikan temuan'+(tpX.kode?' '+tpX.kode:'')"></button></div>
        <div class="row between sm"><button class="btn btn-sm btn-ghost" :disabled="tp.i===0" @click="tpGeser(-1)"><svg class="i"><use href="#i-chev-l"/></svg>Sebelumnya</button>
          <span class="muted b" x-text="(tp.i+1)+' dari '+tp.daftar.length"></span>
          <button class="btn btn-sm btn-ghost" :disabled="tp.i>=tp.daftar.length-1" @click="tpGeser(1)">Berikutnya<svg class="i"><use href="#i-chev-r"/></svg></button></div>
      </div>
    </div></template>
  </div>
</div>

<div class="scrim" style="align-items:center;background:rgba(0,0,0,.88);z-index:5000" x-show="zoom" x-cloak @click="zoom=null" @keydown.escape.window="zoom=null">
  <div class="stack-s center" style="max-width:96vw"><img :src="zoom?.src" style="max-width:96vw;max-height:78vh;border-radius:10px" alt=""><div style="color:#fff" class="sm" x-text="zoom?.cap"></div>
    <button class="btn zoom-putar" x-show="zoom?.id" @click.stop="putarZoom()" :disabled="zoom?.sibuk"><svg class="i"><use href="#i-refresh"/></svg><span x-text="zoom?.sibuk ? 'Menyimpan…' : 'Putar foto'"></span></button></div>
</div>

<?= view('partials_ui') ?>

<script src="<?= aset('/assets/js/core.js') ?>"></script>
<script src="<?= aset('/assets/js/ui.js') ?>"></script>
<script src="<?= aset('/assets/js/admin.js') ?>"></script>
<script defer src="<?= aset('/assets/vendor/alpine.min.js') ?>"></script>
</body>
</html>
