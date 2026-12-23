<!doctype html>
<html lang="id">
<head>
<?= view('partials_head') ?>
<title>Urban Guard</title>
</head>
<body x-data="satpam()" x-cloak x-effect="$store.toast.nonav = ['patroli','akhir','terima','login','unlock'].includes(view)">
<?= view('partials_icons') ?>

<!-- ================= LOGIN ================= -->
<template x-if="view==='login'">
  <main class="login">
    <form class="card stack" @submit.prevent="login()" autocomplete="on">
      <img class="logo" src="/icons/ug-192-any.png" alt="Urban Guard">
      <div class="center"><h1>Urban Guard</h1><div class="muted">Sistem Kinerja Satpam · Casa Nawasena</div></div>
      <div class="field"><label for="u">Username</label>
        <div class="input-wrap"><svg class="i"><use href="#i-user"/></svg><input id="u" type="text" name="username" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" inputmode="text" x-model="f.username" placeholder="Username Anda"></div></div>
      <div class="field"><label for="p">Password</label>
        <div class="input-wrap"><svg class="i"><use href="#i-lock"/></svg><input id="p" :type="f.tampil?'text':'password'" name="password" autocomplete="current-password" x-model="f.password" placeholder="Password Anda">
          <button type="button" class="icon-btn plain eye" style="width:40px;height:40px" @click="f.tampil=!f.tampil" :aria-label="f.tampil?'Sembunyikan password':'Tampilkan password'"><svg class="i"><use :href="f.tampil?'#i-eye-off':'#i-eye'"/></svg></button></div></div>
      <p class="err" x-show="err" x-text="err" role="alert"></p>
      <button class="btn btn-primary btn-block" style="min-height:54px;font-size:1.05rem" :disabled="loading||!f.username||!f.password"><span x-text="loading?'Memproses…':'Masuk'"></span></button>
      <p class="xs muted center" x-show="UG.info?.kunci_perangkat"><svg class="i"><use href="#i-info"/></svg> Akun satpam hanya bisa dipakai di satu HP. Ganti HP? Hubungi Superadmin.</p>
      <div class="row wrap" style="justify-content:center"><a class="btn btn-ghost btn-sm" href="/panduan"><svg class="i"><use href="#i-file"/></svg>Panduan penggunaan</a></div>
    </form>
  </main>
</template>

<!-- ================= PASSWORD ULANG (idle 12 jam) ================= -->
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

<!-- ================= BERANDA (sederhana: satu tombol besar untuk tugas sekarang) ================= -->
<template x-if="['beranda','kendala','jadwal','notif','nilai','saya'].includes(view)">
  <div>
    <!-- kepala beranda: foto, nama, lonceng, satu baris status -->
    <header class="sb-head" x-show="view==='beranda'">
      <div class="row" style="gap:12px">
        <button class="sb-foto" @click="view='saya'" aria-label="Buka profil saya"><span class="avatar" style="width:52px;height:52px;font-size:1.1rem" x-data="ava" x-effect="set(me.id, me.foto, me.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span></button>
        <div class="grow" style="min-width:0"><div class="sm" style="opacity:.8" x-text="UG.salam()+','"></div><div class="sb-nama" x-text="me.nama"></div></div>
        <button class="icon-btn sb-lonceng" @click="bukaNotif()" :aria-label="'Notifikasi'+(notifBaru?', '+notifBaru+' baru':'')"><svg class="i"><use href="#i-bell"/></svg><span class="badge" x-show="notifBaru>0" x-text="notifBaru"></span></button>
      </div>
      <div class="sb-status" x-show="b"><span class="dot" :class="b?.status_diri?'ok':''"></span>
        <span x-text="b?.jadwal ? posLabel(b.jadwal.pos?.kode)+' · '+namaShift(b.jadwal.kode)+' '+UG.clock.jam(b.jadwal.mulai_at).substring(0,2)+'–'+UG.clock.jam(b.jadwal.selesai_at).substring(0,2) : 'Tidak ada jadwal'"></span>
        <b class="grow" style="text-align:right" x-text="statusDiri"></b></div>
    </header>
    <header class="topbar" x-show="view!=='beranda'">
      <button class="icon-btn" x-show="['kendala','notif'].includes(view)" @click="view=view==='kendala'?'saya':'beranda'" aria-label="Kembali"><svg class="i"><use href="#i-chev-l"/></svg></button>
      <h1 x-text="{nilai:'Nilai Saya',kendala:'Lapor Kendala',jadwal:'Jadwal Saya',notif:'Notifikasi',saya:'Saya'}[view]"></h1>
    </header>

    <!-- BERANDA -->
    <main class="page beranda" x-show="view==='beranda'">
      <div class="banner bad" x-show="!online" role="alert"><svg class="i"><use href="#i-wifi-off"/></svg><div>Tidak ada sinyal. Foto patroli tetap bisa diambil — tersimpan di HP dan dikirim otomatis. Absen butuh sinyal.</div></div>
      <div class="banner info banner-aksi" x-show="antre>0" role="status"><svg class="i"><use href="#i-upload"/></svg><div class="grow"><b x-text="antre+' data tersimpan di HP'"></b><div class="xs" style="font-weight:500">Dikirim otomatis saat ada sinyal. Jangan hapus data Chrome.</div></div><button class="btn btn-sm" :disabled="busy" @click="kirimAntre()">Kirim sekarang</button></div>
      <div class="banner bad" x-show="antreGagal.length" role="alert"><svg class="i"><use href="#i-alert"/></svg><div class="grow"><b>Data tertunda ditolak server</b><template x-for="g in antreGagal.slice(0,3)"><div class="xs" style="font-weight:500" x-text="g.label+' ('+g.dibuat.substring(11,16)+'): '+g.galat"></div></template></div><button class="icon-btn plain" @click="UG.antre.gagal=[];antreGagal=[]" aria-label="Tutup"><svg class="i"><use href="#i-x"/></svg></button></div>

      <template x-if="!b"><div class="skel" style="height:260px;border-radius:20px"></div></template>

      <!-- cek kehadiran (menimpa semua) -->
      <template x-if="b && b.cek_kehadiran"><button class="btn-giant gb-bad" :disabled="busy" @click="cekRespons()"><span class="row"><svg class="i" style="width:28px;height:28px"><use href="#i-pin"/></svg><span>CEK KEHADIRAN – AMBIL SWAFOTO</span></span><span class="sub">Swafoto sekarang, sebelum waktu habis</span></button></template>

      <!-- notifikasi HP belum aktif: wajib sebelum absen masuk -->
      <section class="card stack-s" x-show="notifMati" role="alert" data-uji="notif-mati">
        <div class="row"><svg class="i t-bad"><use href="#i-bell"/></svg><div class="grow"><b>Notifikasi HP belum aktif</b><div class="xs muted" x-text="b?.notif_hp?.wajib && !b?.status_diri ? 'Wajib aktif sebelum absen masuk.' : 'Cek kehadiran tidak akan berbunyi di HP ini.'"></div></div></div>
        <button class="btn btn-primary btn-block" x-show="push==='default' || push==='granted'" :disabled="busy" @click="aktifkanPush()">Aktifkan notifikasi</button>
        <div class="sm" x-show="push==='denied'">Notifikasi diblokir. Izinkan lewat ikon gembok di samping alamat, lalu muat ulang.</div>
        <div class="sm" x-show="push==='unsupported'" x-text="UG.push.saran()"></div>
        <div class="xs muted">Tetap tidak bisa? Hubungi Superadmin.</div>
      </section>

      <!-- SEKARANG: hanya tugas yang bisa dikerjakan saat ini -->
      <section class="card sb-now" x-show="b && (b.tugas||[]).length" aria-live="polite">
        <template x-if="tugasAktifSemua.length"><div class="stack">
          <div class="sb-label">SEKARANG</div>
          <template x-for="(t,i) in tugasAktifSemua" :key="t.kode+(t.data?.slot_id||'')+i"><div class="stack-s">
            <button class="btn-giant" :class="warna(t.kode)" :disabled="busy" @click="aksi(t)">
              <span class="row"><svg class="i" style="width:28px;height:28px"><use :href="ikon(t.kode)"/></svg><span x-text="labelTombol(t)"></span></span>
              <span class="sub" x-text="subAksi(t)"></span></button>
            <div class="sm t-warn b center" x-show="ketTugas(t)" x-text="ketTugas(t)"></div>
          </div></template>
        </div></template>
        <template x-if="!tugasAktifSemua.length && tugasTunggu"><div class="sb-tunggu giliran" data-uji="tunggu-giliran">
          <span class="ikon"><svg class="i"><use href="#i-clock"/></svg></span>
          <div class="grow"><div class="b" style="font-size:1.15rem">Tunggu giliran patroli</div><div class="sm" x-text="tugasTunggu.alasan"></div></div>
          <span class="mono b" style="font-size:1.25rem" x-show="tugasTunggu.data?.buka_otomatis_at" x-text="UG.hms(sisaBuka(tugasTunggu))"></span></div></template>
        <template x-if="!tugasAktifSemua.length && tugasBerikut && !tugasTunggu"><div class="sb-tunggu">
          <span class="ikon"><svg class="i"><use :href="b?.status_diri ? '#i-shield' : '#i-clock'"/></svg></span>
          <div class="grow"><div class="b" style="font-size:1.15rem" x-text="b?.status_diri ? 'Jaga pos' : 'Belum waktunya'"></div><div class="sm muted" x-text="'Berikutnya: '+tugasBerikut.label+((tugasBerikut.label||'').includes(tugasBerikut.jam)?'':' pukul '+tugasBerikut.jam)"></div></div>
          <span class="mono b" style="font-size:1.25rem" x-text="UG.hms(sisaTugas(tugasBerikut))"></span></div></template>
        <template x-if="!tugasAktifSemua.length && !tugasBerikut && !tugasTunggu"><div class="sb-tunggu">
          <span class="ikon"><svg class="i"><use href="#i-check"/></svg></span>
          <div class="grow"><div class="b" style="font-size:1.15rem" x-text="tugasSelesai===(b?.tugas||[]).length ? 'Semua tugas selesai' : 'Jaga pos'"></div><div class="sm muted" x-text="tugasSelesai===(b?.tugas||[]).length ? 'Terima kasih. Selamat beristirahat.' : 'Tidak ada tugas yang perlu dikerjakan sekarang.'"></div></div></div></template>
      </section>

      <!-- daftar tugas: baris ringkas, tanpa tombol -->
      <section class="card sb-tugas" x-show="b && (b.tugas||[]).length" aria-label="Tugas shift ini">
        <div class="row between"><b>Tugas shift ini</b><span class="sm muted b" x-text="tugasSelesai+' / '+(b?.tugas||[]).length"></span></div>
        <div class="tugas-progres" aria-hidden="true"><i :style="'width:'+((b?.tugas||[]).length ? 100*tugasSelesai/b.tugas.length : 0)+'%'"></i></div>
        <ol>
          <template x-for="(t,i) in (b?.tugas||[])" :key="t.kode+(t.data?.slot_id||'')+i"><li :class="t.status.toLowerCase()">
            <span class="tnd"><svg class="i" x-show="t.status==='SELESAI'"><use href="#i-check"/></svg><svg class="i" x-show="t.status==='AKTIF'"><use href="#i-play"/></svg><svg class="i" x-show="t.status==='TERLEWAT'"><use href="#i-alert"/></svg><svg class="i" x-show="t.status==='NANTI'||t.status==='TERKUNCI'"><use href="#i-lock"/></svg><svg class="i" x-show="t.status==='TUNGGU'"><use href="#i-clock"/></svg></span>
            <div class="grow" style="min-width:0"><div class="nm" x-text="t.label"></div><div class="xs muted" x-show="t.status!=='AKTIF' && ketTugas(t)" x-text="ketTugas(t)"></div></div>
            <span class="jm" x-text="ketKanan(t)"></span>
          </li></template>
        </ol>
      </section>

      <div class="card center stack-s" x-show="b && !(b.tugas||[]).length && !b.cek_kehadiran">
        <svg class="i" style="width:30px;height:30px;color:var(--info);margin:0 auto"><use href="#i-calendar"/></svg>
        <div class="b">Belum ada jadwal</div>
        <div class="sm muted" x-text="b?.info || 'Tidak ada jadwal saat ini. Hubungi Superadmin.'"></div>
      </div>

      <!-- rekan bertugas -->
      <section class="card stack-s" x-show="b && b.status_diri && (b.rekan||[]).length">
        <b>Rekan bertugas</b>
        <template x-for="r in (b?.rekan||[])"><div class="row"><span class="avatar" x-data="ava" x-effect="set(r.id, r.foto, r.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span>
          <div class="grow"><div class="b sm" x-text="r.nama"></div><div class="xs muted" x-text="posLabel(r.pos)"></div></div>
          <span class="pill" :class="r.status==='PATROLI'?'info':'ok'" x-text="labelStatus(r.status)"></span></div></template>
      </section>

      <!-- siapkan HP (sekali saja) -->
      <section class="card" x-show="!onbSelesai">
        <div class="card-title"><svg class="i"><use href="#i-sliders"/></svg>Siapkan HP Anda</div>
        <div class="sm muted" style="margin-bottom:6px">Sekali saja, agar absen dan patroli lancar:</div>
        <template x-for="o in onb" :key="o.k">
          <div class="chk"><span class="dot" :class="o.ok?'ok':'warn'"></span><div class="grow"><div class="b sm" x-text="o.t"></div><div class="xs muted" x-text="o.d"></div></div>
            <button class="btn btn-sm btn-primary" x-show="!o.ok && o.a" @click="o.a()">Izinkan</button><svg class="i t-ok" x-show="o.ok"><use href="#i-check"/></svg></div>
        </template>
      </section>
    </main>

    <!-- SAYA: profil + menu lain (kendala, notifikasi, tampilan, panduan, keluar) -->
    <main class="page stack" x-show="view==='saya'">
      <section class="center stack-s" style="align-items:center;padding:8px 0 4px">
        <span class="avatar" style="width:112px;height:112px;font-size:2.2rem;border:3px solid var(--ok)" x-data="ava" x-effect="set(me.id, me.foto, me.nama)"><img x-show="src" :src="src" alt=""><span x-show="!src" x-text="ini"></span></span>
        <div class="b" style="font-size:1.4rem" x-text="me.nama"></div>
        <div class="muted" x-text="'Satpam · @'+(UG.store.user?.username||'')"></div>
        <div class="xs muted row" style="gap:6px;justify-content:center"><svg class="i" style="width:14px;height:14px"><use href="#i-lock"/></svg>Foto diatur oleh Superadmin</div>
      </section>
      <button class="card sb-nilai" x-show="b && b.nilai" @click="bukaNilai()">
        <div class="grow" style="text-align:left"><div class="sm muted">Nilai saya</div><div class="xs muted" x-text="'Periode '+(b?.nilai?.label||'')"></div></div>
        <span class="nilai-besar" style="font-size:2rem" x-text="angka(b?.nilai?.total)"></span><svg class="i faint"><use href="#i-chev-r"/></svg>
      </button>
      <section class="card" style="padding-top:4px;padding-bottom:4px">
        <button class="set-row" @click="bukaKendala()"><svg class="i t-warn"><use href="#i-alert"/></svg><span class="grow"><b>Laporkan kendala</b><div class="xs muted">HP mati, sinyal, sakit, dll.</div></span><svg class="i faint"><use href="#i-chev-r"/></svg></button>
        <button class="set-row" @click="bukaNotif()"><svg class="i"><use href="#i-bell"/></svg><span class="grow"><b>Notifikasi</b></span><span class="badge" style="position:static" x-show="notifBaru>0" x-text="notifBaru"></span><svg class="i faint"><use href="#i-chev-r"/></svg></button>
        <button class="set-row" @click="UG.ui.tema.putar()"><svg class="i"><use href="#i-moon"/></svg><span class="grow"><b>Tampilan</b><div class="xs muted" x-text="UG.ui.tema.label()"></div></span><svg class="i faint"><use href="#i-chev-r"/></svg></button>
        <button class="set-row" @click="bunyi=!bunyi;UG.ui.bunyi.aktif=bunyi;bunyi&&UG.ui.bunyi.peringatan('izin')" role="switch" :aria-checked="bunyi"><svg class="i"><use href="#i-vol"/></svg><span class="grow"><b>Suara & getar peringatan</b><div class="xs muted">Saat ada cek kehadiran</div></span><span class="sw" :class="bunyi?'on':''"></span></button>
        <button class="set-row" x-show="push==='default'" @click="aktifkanPush()"><svg class="i"><use href="#i-bell"/></svg><span class="grow"><b>Aktifkan notifikasi</b><div class="xs muted">Agar peringatan masuk walau aplikasi tertutup</div></span><svg class="i faint"><use href="#i-chev-r"/></svg></button>
        <button class="set-row" x-show="push==='granted' && b?.notif_hp?.aktif" :disabled="tes==='tunggu'" @click="tesNotif()"><svg class="i"><use href="#i-bell"/></svg><span class="grow"><b>Tes notifikasi</b><div class="xs" :class="{ok:'t-ok',gagal:'t-bad'}[tes]||'muted'" x-text="{tunggu:'Menunggu notifikasi tampil di HP ini…',ok:'Berhasil. Notifikasi tampil di HP ini.',gagal:'Belum tampil. Matikan mode hemat baterai untuk Chrome, periksa internet, lalu coba lagi.'}[tes]||'Pastikan cek kehadiran berbunyi di HP ini'"></div></span><svg class="i faint"><use href="#i-chev-r"/></svg></button>
        <div class="set-row" x-show="push==='denied'"><svg class="i t-bad"><use href="#i-bell"/></svg><span class="grow"><b>Notifikasi diblokir</b><div class="xs muted">Izinkan lewat ikon gembok di samping alamat, lalu muat ulang.</div></span></div>
        <div class="set-row" x-show="push==='unsupported'"><svg class="i t-warn"><use href="#i-bell"/></svg><span class="grow"><b>Notifikasi belum bisa di peramban ini</b><div class="xs muted" x-text="UG.push.saran()"></div></span></div>
        <button class="set-row" x-show="installEvt" @click="pasang()"><svg class="i"><use href="#i-download"/></svg><span class="grow"><b>Pasang di layar utama</b><div class="xs muted">Buka seperti aplikasi biasa</div></span><svg class="i faint"><use href="#i-chev-r"/></svg></button>
        <a class="set-row" href="/panduan" style="text-decoration:none;color:inherit;border-bottom:0"><svg class="i"><use href="#i-file"/></svg><span class="grow"><b>Panduan penggunaan</b></span><svg class="i faint"><use href="#i-chev-r"/></svg></a>
      </section>
      <button class="btn btn-block" style="min-height:54px;color:var(--bad)" @click="keluar()"><svg class="i"><use href="#i-logout"/></svg>Keluar akun</button>
      <div class="xs muted center">Urban Guard · Casa Nawasena · RBK Land</div>
    </main>

    <!-- NILAI SAYA -->
    <main class="page stack" x-show="view==='nilai'">
      <template x-if="!nl"><div class="skel" style="height:180px"></div></template>
      <template x-if="nl"><div class="stack">
        <select x-show="nl.daftar_periode.length>1" x-model="nlPeriode" @change="muatNilai()" aria-label="Periode"><template x-for="p in nl.daftar_periode"><option :value="p.periode" x-text="p.label+(p.berjalan?' (berjalan)':'')"></option></template></select>
        <section class="card hero stack">
          <div class="row between"><div class="sm" style="opacity:.85" x-text="'Periode '+nl.nilai.label+(nl.nilai.ditutup?' · ditutup':'')"></div><span class="pill" style="background:rgba(255,255,255,.2);color:#fff" x-text="nl.nilai.kategori+' · '+nl.nilai.kategori_nama"></span></div>
          <div class="row" style="align-items:flex-end;gap:6px"><span class="nilai-besar" x-text="angka(nl.nilai.total)"></span><span class="b" style="opacity:.8;padding-bottom:8px">/ 100</span></div>
          <div class="sm" style="opacity:.9">Setiap periode mulai dari 100. Poin berkurang bila ada temuan, dan kembali 100 tiap tanggal 26.</div>
        </section>
        <section class="card stack-s">
          <div class="card-title"><svg class="i"><use href="#i-award"/></svg>Nilai per aspek</div>
          <template x-for="a in nl.nilai.aspek" :key="a.kode"><div class="aspek-baris">
            <div class="row between sm"><span><b x-text="a.kode"></b> · <span x-text="a.nama"></span></span><b class="mono" x-text="angka(a.skor)+' / '+angka(a.bobot)"></b></div>
            <div class="bar"><i :class="a.skor<a.bobot?'kurang':''" :style="'width:'+(a.bobot?100*a.skor/a.bobot:0)+'%'"></i></div></div></template>
        </section>
        <!-- FR-42: SP / teguran yang tercatat -->
        <section class="card stack-s" x-show="nl.sp && nl.sp.length">
          <div class="card-title"><svg class="i"><use href="#i-alert"/></svg>Surat peringatan &amp; teguran</div>
          <template x-for="s in (nl.sp||[])" :key="s.id"><div class="kotak">
            <div class="row between"><b x-text="s.label+(s.nomor?' · '+s.nomor:'')"></b><span class="pill" :class="s.status==='BERLAKU'?'bad':''" x-text="{BERLAKU:'Berlaku',BERAKHIR:'Berakhir',TERCATAT:'Tercatat'}[s.status]"></span></div>
            <div class="xs muted" x-text="'Tanggal '+s.tanggal+(s.berlaku_sampai?' · berlaku sampai '+s.berlaku_sampai:'')+(s.potongan_gaji_persen?' · potong gaji '+s.potongan_gaji_persen+'%':'')"></div>
            <div class="sm multibaris" x-text="s.rincian?.ringkas||s.alasan"></div>
            <template x-if="s.rincian"><details><summary class="b" style="cursor:pointer;padding:10px 0">Lihat rincian pelanggaran</summary><?= view('partials_rincian', ['v' => 's.rincian']) ?></details></template>
            <button class="btn btn-sm" style="align-self:flex-start" x-show="s.berkas_id" @click="UG.blobUrl(s.berkas_id).then(u=>u&&window.open(u,'_blank'))"><svg class="i"><use href="#i-eye"/></svg>Lihat surat</button></div></template>
        </section>
        <div class="card-title" style="margin:6px 2px 0"><svg class="i"><use href="#i-file"/></svg>Temuan saya <span class="pill" x-text="nl.temuan.length"></span></div>
        <div class="card center muted" x-show="!nl.temuan.length"><svg class="i" style="width:28px;height:28px;color:var(--ok)"><use href="#i-check"/></svg><div class="b" style="margin-top:6px">Belum ada temuan</div><div class="sm">Pertahankan! Nilai Anda masih penuh.</div></div>
        <template x-for="t in nl.temuan" :key="t.id"><article class="card stack-s temuan" :class="t.status==='DIBATALKAN'?'batal':''">
          <div class="row between top"><div class="grow"><div class="b" x-text="t.nama"></div><div class="xs muted" x-text="t.kode+' · Aspek '+(t.aspek||'-')+' · '+tglJam(t.waktu)"></div></div>
            <span class="poin" :class="t.poin>0?'':'nol'" x-text="t.poin>0 ? '−'+angka(t.poin) : '0'"></span></div>
          <div class="sm" x-show="t.narasi" x-text="t.narasi"></div>
          <div class="row wrap"><span class="pill" :class="{AKTIF:'warn',DIKURANGI:'info',DIBATALKAN:'ok'}[t.status]" x-text="{AKTIF:'Berlaku',DIKURANGI:'Poin dikurangi',DIBATALKAN:'Dibatalkan'}[t.status]"></span>
            <span class="pill" x-text="t.sumber==='OTOMATIS'?'Tercatat otomatis':'Dicatat manajemen'"></span><span class="pill" x-show="t.masa_adaptasi">Masa adaptasi</span></div>
          <div class="kotak" x-show="t.klarifikasi"><div class="xs b muted">KLARIFIKASI ANDA</div><div class="sm" x-text="t.klarifikasi?.narasi"></div><div class="xs" :class="t.klarifikasi?.status==='MENUNGGU'?'t-warn b':'muted'" x-text="t.klarifikasi?.status==='MENUNGGU'?'Menunggu keputusan General Manager':'Sudah diputuskan'"></div></div>
          <div class="kotak" x-show="t.keputusan"><div class="xs b muted">KEPUTUSAN</div><div class="sm" x-text="t.keputusan?.alasan"></div></div>
          <button class="btn btn-block" x-show="t.boleh_klarifikasi" @click="ajukanKlarifikasi(t)"><svg class="i"><use href="#i-send"/></svg><span x-text="'Ajukan klarifikasi (sampai '+tglJam(t.batas_klarifikasi)+')'"></span></button>
        </article></template>
        <div class="xs muted center">Klarifikasi paling lambat 3 hari sejak temuan dicatat. Yang tidak diklarifikasi dianggap diterima. Keputusan membatalkan/mengurangi poin hanya oleh General Manager.</div>
      </div></template>
    </main>

    <!-- KENDALA -->
    <main class="page stack" x-show="view==='kendala'">
      <div class="card stack">
        <div class="field"><label for="kj">Jenis kendala</label>
          <select id="kj" x-model="kd.jenis"><option value="HP_MATI">HP mati / baterai habis</option><option value="SINYAL">Sinyal / kuota bermasalah</option><option value="MENANGANI_KEJADIAN">Sedang menangani kejadian</option><option value="SAKIT">Sakit</option><option value="LAINNYA">Lainnya</option></select></div>
        <div class="field"><label for="kn">Penjelasan (wajib)</label><textarea id="kn" x-model="kd.narasi" placeholder="Ceritakan singkat apa yang terjadi"></textarea></div>
        <div class="xs muted">Pakai ini bila ada hal yang membuat Anda tidak bisa absen/patroli tepat waktu. Superadmin akan membacanya.</div>
        <button class="btn btn-primary btn-block" style="min-height:54px" :disabled="busy||kd.narasi.trim().length<5" @click="kirimKendala()"><svg class="i"><use href="#i-send"/></svg>Kirim kendala</button>
      </div>
    </main>

    <!-- JADWAL -->
    <main class="page stack" x-show="view==='jadwal'">
      <div class="card pad0"><template x-for="j in jadwal" :key="j.id"><div class="row" style="padding:14px 16px;border-bottom:1px solid var(--line)">
        <div class="grow"><div class="b" x-text="tglIndo(j.tanggal)"></div><div class="xs muted" x-text="j.kode_shift==='OFF'?'Libur':('Pos '+(j.pos||'').replace('POS',''))"></div></div>
        <span class="pill" :class="j.kode_shift==='OFF'?'':'info'" x-text="j.kode_shift==='OFF'?'LIBUR':namaShift(j.kode_shift)"></span></div></template>
        <div class="empty" x-show="!jadwal.length"><svg class="i"><use href="#i-calendar"/></svg><div>Belum ada jadwal.</div></div></div>
    </main>

    <!-- NOTIFIKASI -->
    <main class="page stack" x-show="view==='notif'">
      <div class="row between" x-show="notif.length"><span class="xs muted">Notifikasi lebih dari 14 hari terhapus otomatis.</span>
        <button class="btn btn-sm" :disabled="busy" @click="bersihkanNotif()"><svg class="i"><use href="#i-x"/></svg>Bersihkan</button></div>
      <div class="card pad0"><template x-for="n in notif" :key="n.id"><div class="notif-item" :class="[n.dibaca_at?'':'baru', n.prioritas==='TINGGI'?'penting':'']">
        <div class="row between top" style="gap:10px"><div class="b grow" x-text="n.judul"></div><span class="xs muted nowrap" x-text="waktuNotif(n.dibuat_at)"></span></div>
        <div class="sm" x-show="n.isi" x-text="n.isi"></div></div></template>
        <div class="empty" x-show="!notif.length"><svg class="i"><use href="#i-bell"/></svg><div>Belum ada notifikasi.</div></div></div>
    </main>

    <nav class="nav-b keep" aria-label="Menu utama"><div>
      <button :class="view==='beranda'?'on':''" @click="view='beranda';refresh()"><svg class="i"><use href="#i-home"/></svg>Beranda</button>
      <button :class="view==='jadwal'?'on':''" @click="bukaJadwal()"><svg class="i"><use href="#i-calendar"/></svg>Jadwal</button>
      <button :class="view==='nilai'?'on':''" @click="bukaNilai()"><svg class="i"><use href="#i-award"/></svg>Nilai</button>
      <button :class="['saya','kendala','notif'].includes(view)?'on':''" @click="view='saya'"><svg class="i"><use href="#i-user"/></svg>Saya</button>
    </div></nav>
  </div>
</template>

<!-- ================= PATROLI TERPANDU ================= -->
<template x-if="view==='patroli' && p">
  <div>
    <header class="topbar">
      <button class="icon-btn" @click="view='beranda';refresh()" aria-label="Kembali"><svg class="i"><use href="#i-chev-l"/></svg></button>
      <h1 x-text="'Patroli · '+posLabel(b?.jadwal?.pos?.kode)"></h1>
      <span class="timer" :class="sisaPatroli<0?'late':''" aria-label="Sisa waktu patroli"><svg class="i"><use href="#i-clock"/></svg><span x-text="sisaPatroli>=0 ? UG.hms(sisaPatroli) : '+'+UG.hms(-sisaPatroli)"></span></span>
    </header>
    <main class="page nonav stack">
      <section class="card stack-s">
        <div class="row between"><b x-text="p.terisi+' dari '+p.total+' titik'"></b><span class="sm muted" x-text="Math.round(p.total?100*p.terisi/p.total:0)+'%'"></span></div>
        <div class="bar"><i :style="'width:'+(p.total?100*p.terisi/p.total:0)+'%'"></i></div>
        <div class="chips" x-ref="chips"><template x-for="(t,i) in p.titik" :key="t.id"><button class="chip" :class="[t.terfoto?'done':'', t.tertunda?'tunda':'', i===idxNext?'cur':'']" @click="titikKlik(t,i)" :aria-label="'Titik '+(i+1)+(t.terfoto?' selesai':'')"><span x-text="t.terfoto?'✓':(i+1)"></span></button></template></div>
        <div class="banner" x-show="sisaPatroli<0"><svg class="i"><use href="#i-alert"/></svg><div>Waktu patroli 30 menit terlewati. Segera selesaikan.</div></div>
        <div class="banner info" x-show="p.tertunda"><svg class="i"><use href="#i-wifi-off"/></svg><div x-text="p.tertunda+' foto/laporan tersimpan di HP (garis putus-putus) · dikirim otomatis saat ada sinyal'"></div></div>
      </section>
      <!-- FR-20: pengingat tutup gerbang (patroli Pos 1 pukul 14.00 & 02.00) -->
      <template x-for="g in (p.pengingat||[])" :key="g.kode"><section class="card stack-s pengingat" role="alert">
        <div class="row"><span class="avatar" style="background:var(--warn-bg);color:var(--warn)"><svg class="i"><use href="#i-door"/></svg></span><div class="grow"><div class="b" style="font-size:1.1rem" x-text="g.judul"></div><div class="sm" x-text="g.isi"></div></div></div>
      </section></template>

      <section class="card stack" x-show="!p.siap_selesai && cur">
        <div class="pt-big"><div class="pt-num" x-text="(idxNext>=0?idxNext:0)+1"></div>
          <div class="grow"><div class="xs muted b" style="text-transform:uppercase;letter-spacing:.4px" x-text="cur?.unit_kode ? 'Tampak depan unit' : (/^Swafoto/i.test(cur?.nama_titik||'') ? 'Swafoto berseragam' : 'Foto area')"></div>
            <div class="b" style="font-size:1.35rem;line-height:1.2" x-text="cur?.nama_titik"></div></div></div>
        <button class="btn-giant gb-main" :disabled="busy" @click="fotoTitik(cur, idxNext)"><span class="row"><svg class="i" style="width:28px;height:28px"><use href="#i-camera"/></svg><span>Ambil foto</span></span></button>
        <button class="saklar" @click="toggleAuto()" role="switch" :aria-checked="autoNext"><span class="grow"><b>Lanjut otomatis</b><span class="xs muted">Kamera terbuka lagi untuk titik berikutnya</span></span><span class="sw" :class="autoNext?'on':''"></span></button>
      </section>

      <section class="card stack" x-show="p.siap_selesai">
        <div class="row"><span class="avatar" style="background:var(--ok-bg);color:var(--ok)"><svg class="i"><use href="#i-check"/></svg></span><div><div class="b">Semua foto lengkap</div><div class="sm muted">Pilih kondisi lalu kirim laporan.</div></div></div>
        <div class="seg" role="group" aria-label="Kondisi"><button class="ok" :class="pf.kondisi==='AMAN'?'on ok':''" @click="pf.kondisi='AMAN'">AMAN</button><button class="bad" :class="pf.kondisi==='ADA_TEMUAN'?'on bad':''" @click="pf.kondisi='ADA_TEMUAN'">ADA TEMUAN</button></div>
        <div class="stack" x-show="pf.kondisi==='ADA_TEMUAN'">
          <div class="field"><label for="nr">Temuan (apa, di mana, tindakan)</label><textarea id="nr" x-model="pf.narasi" placeholder="Minimal 20 karakter"></textarea>
            <span class="xs" :class="pf.narasi.trim().length>=20?'t-ok':'t-bad'" x-text="pf.narasi.trim().length+' / 20 karakter'"></span></div>
          <button class="btn btn-block" style="min-height:52px" @click="fotoTemuan()"><svg class="i"><use href="#i-camera"/></svg><span x-text="'Tambah foto temuan'+(p.foto_temuan.length?' ('+p.foto_temuan.length+')':'')"></span></button>
        </div>
        <div class="hitung" x-show="butuhPaket"><div><div class="b">Paket belum diambil</div><div class="xs muted">Hitung di rak paket</div></div>
          <div class="stepper"><button @click="pf.paket=Math.max(0,pf.paket-1)" aria-label="Kurangi">−</button><output x-text="pf.paket"></output><button @click="pf.paket++" aria-label="Tambah">+</button></div></div>
      </section>
      <button class="btn btn-block btn-lg" x-show="!p.siap_selesai" @click="fotoTemuan()"><svg class="i"><use href="#i-alert"/></svg><span x-text="'Tambah foto temuan'+(p.foto_temuan.length?' ('+p.foto_temuan.length+')':'')"></span></button>
    </main>
    <div class="sticky-bar"><div class="stack-s">
      <div class="bar-ket" x-show="alasanPatroli" x-text="alasanPatroli"></div>
      <button class="btn-giant btn-kirim gb-ok" :disabled="busy || !bisaKirimPatroli" @click="selesaiPatroli()"><span class="row"><svg class="i"><use href="#i-send"/></svg><span>Selesai & kirim laporan</span></span></button>
    </div></div>
  </div>
</template>

<!-- ================= LAPORAN AKHIR & SERAH TERIMA ================= -->
<template x-if="view==='akhir'">
  <div>
    <header class="topbar"><button class="icon-btn" @click="view='beranda'" aria-label="Kembali"><svg class="i"><use href="#i-chev-l"/></svg></button><h1>Laporan Akhir</h1></header>
    <main class="page nonav stack">
      <div class="banner info"><svg class="i"><use href="#i-info"/></svg><div>Isi ringkasan shift Anda. Setelah dikirim, Anda <b>langsung bisa Absen Pulang</b>.</div></div>
      <section class="card stack" x-show="akhir.pos1">
        <div class="card-title"><svg class="i"><use href="#i-box"/></svg>Paket & pintu kamar</div>
        <template x-for="f in [['paket_masuk','Paket masuk'],['paket_diambil','Paket diambil'],['paket_sisa','Paket sisa di rak'],['pintu_kamar_dibukakan','Pintu kamar dibukakan']]" :key="f[0]">
          <div class="hitung garis"><span class="b" x-text="f[1]"></span>
            <div class="stepper"><button @click="akhir[f[0]]=Math.max(0,akhir[f[0]]-1)" aria-label="Kurangi">−</button><output x-text="akhir[f[0]]"></output><button @click="akhir[f[0]]++" aria-label="Tambah">+</button></div></div></template>
        <div class="stack-s"><div class="b">Foto rak paket <span class="t-bad">*</span></div>
          <img class="photo" :src="akhir.rakUrl" x-show="akhir.rakUrl" alt="Foto rak paket">
          <button class="btn btn-block" style="min-height:52px" @click="fotoRak()"><svg class="i"><use href="#i-camera"/></svg><span x-text="akhir.rak?'Ulangi foto rak':'Foto rak paket'"></span></button></div>
      </section>
      <section class="card stack" x-show="akhir.inv.length">
        <div class="row between"><div class="card-title" style="margin:0"><svg class="i"><use href="#i-check"/></svg>Cek inventaris pos</div>
          <span class="xs muted b" x-text="akhir.inv.filter(b=>b.kondisi).length+' / '+akhir.inv.length"></span></div>
        <button class="btn btn-block" :class="akhir.inv.every(b=>b.kondisi==='LENGKAP')?'btn-primary':''" style="min-height:52px" @click="akhir.inv.forEach(b=>{ if(!b.kondisi) b.kondisi='LENGKAP' })"><svg class="i"><use href="#i-check"/></svg><span x-text="akhir.inv.some(b=>b.kondisi&&b.kondisi!=='LENGKAP') ? 'Sisanya lengkap' : 'Semua lengkap'"></span></button>
        <template x-for="b in akhir.inv" :key="b.id">
          <div class="stack-s" style="padding:8px 0;border-top:1px solid var(--line)">
            <div class="row between"><span class="b" x-text="b.nama"></span><span class="pill info" data-uji="inv-qty" x-text="b.jumlah+' buah'"></span></div>
            <div class="seg" role="group" :aria-label="'Kondisi '+b.nama">
              <button class="ok" style="min-height:44px" :class="b.kondisi==='LENGKAP'?'on ok':''" @click="b.kondisi='LENGKAP'">Lengkap</button>
              <button style="min-height:44px" :class="b.kondisi==='KURANG'?'on':''" @click="b.kondisi='KURANG'">Kurang</button>
              <button class="bad" style="min-height:44px" :class="b.kondisi==='RUSAK'?'on bad':''" @click="b.kondisi='RUSAK'">Rusak</button></div>
            <input type="text" x-show="b.kondisi==='KURANG'||b.kondisi==='RUSAK'" x-model="b.catatan" :aria-label="'Catatan '+b.nama" :placeholder="b.kondisi==='KURANG' ? 'Catatan (wajib), mis. tinggal '+Math.max(0,b.jumlah-1)+', 1 hilang' : 'Catatan (wajib), mis. kabel putus'">
          </div>
        </template>
      </section>
      <section class="card stack">
        <div class="hitung"><span class="b">Jumlah tamu</span><div class="stepper"><button @click="akhir.jumlah_tamu=Math.max(0,akhir.jumlah_tamu-1)" aria-label="Kurangi">−</button><output x-text="akhir.jumlah_tamu"></output><button @click="akhir.jumlah_tamu++" aria-label="Tambah">+</button></div></div>
        <div class="field"><label for="kj2">Kejadian (opsional)</label><textarea id="kj2" x-model="akhir.kejadian" style="min-height:80px"></textarea></div>
        <div class="field"><label for="ps2">Pesan untuk petugas baru (opsional)</label><textarea id="ps2" x-model="akhir.pesan" style="min-height:80px"></textarea></div>
      </section>
    </main>
    <div class="sticky-bar"><div class="stack-s"><div class="bar-ket" x-show="akhir.pos1 && !akhir.rak">Foto rak paket wajib diambil.</div><div class="bar-ket" x-show="!invSiap && !(akhir.pos1 && !akhir.rak)">Lengkapi cek inventaris pos.</div>
      <button class="btn-giant btn-kirim gb-main" :disabled="busy || (akhir.pos1 && !akhir.rak) || !invSiap" @click="kirimAkhir()"><span class="row"><svg class="i"><use href="#i-send"/></svg><span>Kirim laporan akhir</span></span></button></div></div>
  </div>
</template>

<!-- ================= TERIMA SERAH TERIMA ================= -->
<template x-if="view==='terima' && st">
  <div>
    <header class="topbar"><button class="icon-btn" @click="view='beranda'" aria-label="Kembali"><svg class="i"><use href="#i-chev-l"/></svg></button><h1>Terima Serah Terima</h1></header>
    <main class="page nonav stack">
      <section class="card stack">
        <div class="row"><span class="avatar" x-text="UG.inisial(st.nama_lama)"></span><div><div class="b" x-text="'Dari '+st.nama_lama"></div><div class="xs muted" x-text="st.pos+' · dikirim '+UG.clock.jam(st.laporan_at)"></div></div></div>
        <div class="grid g4 center" x-show="st.paket_sisa!=null">
          <template x-for="f in [['paket_masuk','Masuk'],['paket_diambil','Diambil'],['paket_sisa','Sisa'],['pintu_kamar_dibukakan','Pintu']]"><div><div class="b" style="font-size:1.6rem" x-text="st[f[0]]"></div><div class="xs muted" x-text="f[1]"></div></div></template></div>
        <div class="sm" x-show="st.jumlah_tamu!=null">Tamu: <b x-text="st.jumlah_tamu"></b></div>
        <div x-show="st.kejadian"><div class="xs muted b">KEJADIAN</div><div x-text="st.kejadian"></div></div>
        <div x-show="st.pesan"><div class="xs muted b">PESAN</div><div x-text="st.pesan"></div></div>
        <div x-show="st.perlengkapan && st.perlengkapan.length"><div class="xs muted b">INVENTARIS POS</div>
          <div class="sm b t-ok" x-show="(st.perlengkapan||[]).every(b=>b.kondisi==='LENGKAP')" x-text="'Semua lengkap ('+(st.perlengkapan||[]).length+' barang)'"></div>
          <template x-for="b in (st.perlengkapan||[]).filter(b=>b.kondisi!=='LENGKAP')" :key="b.id"><div class="sm t-bad" x-text="b.nama+(b.kondisi==='RUSAK'?' rusak':(b.ada!=null?' kurang: ada '+b.ada+' dari '+b.standar:' kurang dari '+b.standar))+' — '+b.catatan"></div></template>
          <div class="xs muted">Cocokkan dengan barang di pos. Bila berbeda, pilih "Diterima dengan catatan".</div></div>
        <img class="photo" :src="stFoto" x-show="stFoto" alt="Foto rak paket">
        <div class="banner info"><svg class="i"><use href="#i-info"/></svg><div>Baca catatan di atas dan cek pos sebentar, lalu tekan DITERIMA.</div></div>
      </section>
      <section class="card stack" x-show="catat"><div class="field"><label for="ct">Catatan (apa yang tidak sesuai)</label><textarea id="ct" x-model="catatan"></textarea></div></section>
    </main>
    <div class="sticky-bar"><div class="stack-s">
      <button class="btn-giant btn-kirim gb-ok" :disabled="busy" x-show="!catat" @click="konfirmasi('DITERIMA')"><span class="row"><svg class="i"><use href="#i-check"/></svg><span>DITERIMA</span></span></button>
      <button class="btn btn-warn btn-block btn-lg" x-show="!catat" @click="catat=true">Diterima dengan catatan</button>
      <button class="btn-giant btn-kirim gb-warn" x-show="catat" :disabled="busy||catatan.trim().length<5" @click="konfirmasi('DITERIMA_DENGAN_CATATAN')">Kirim: diterima dengan catatan</button>
      <button class="btn btn-ghost btn-block btn-lg" x-show="catat" @click="catat=false">Batal</button>
    </div></div>
  </div>
</template>

<!-- ================= OVERLAY CEK KEHADIRAN (menimpa semua layar) ================= -->
<div class="overlay-cek" x-show="cek" x-cloak role="alertdialog" aria-live="assertive">
  <div class="pulse" style="width:96px;height:96px;border-radius:50%;background:rgba(255,255,255,.18);display:grid;place-items:center"><svg class="i" style="width:48px;height:48px"><use href="#i-pin"/></svg></div>
  <h1 style="font-size:2rem">CEK KEHADIRAN</h1>
  <p style="font-size:1.1rem;max-width:380px">Ambil swafoto sekarang untuk membuktikan Anda berada di pos.</p>
  <div class="count" x-text="UG.hms(sisaCek)"></div>
  <button class="btn-giant" :disabled="busy" @click="cekRespons()"><span class="row"><svg class="i" style="width:28px;height:28px"><use href="#i-camera"/></svg><span>AMBIL SWAFOTO</span></span></button>
  <div class="sm" x-show="cekErr" x-text="cekErr"></div>
</div>

<?= view('partials_cam') ?>
<?= view('partials_ui') ?>

<script src="<?= aset('/assets/js/core.js') ?>"></script>
<script src="<?= aset('/assets/js/ui.js') ?>"></script>
<script src="<?= aset('/assets/js/device.js') ?>"></script>
<script src="<?= aset('/assets/js/satpam.js') ?>"></script>
<script defer src="<?= aset('/assets/vendor/alpine.min.js') ?>"></script>
</body>
</html>
