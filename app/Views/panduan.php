<!doctype html>
<html lang="id">
<head>
<?= view('partials_head') ?>
<title>Panduan Pengguna — Urban Guard</title>
<style>
.pg{max-width:1120px;margin:0 auto;padding:0 16px 80px}
.pg-top{background:var(--brand);color:#fff;padding:calc(14px + var(--sat)) 16px 14px;position:sticky;top:0;z-index:50;display:flex;align-items:center;gap:12px}
.pg-top h1{font-size:1.05rem;flex:1}.pg-top a{color:#fff}
.pg-wrap{display:grid;grid-template-columns:minmax(0,1fr);gap:24px;margin-top:20px}
.isi{min-width:0}
.toc{background:var(--surface);border:1px solid var(--line);border-radius:var(--r);padding:14px 16px}
.toc summary{font-weight:800;cursor:pointer;min-height:44px;display:flex;align-items:center}
.toc a{display:block;padding:7px 0;color:var(--text);text-decoration:none;border-bottom:1px solid var(--line);font-size:.93rem}.toc a:last-child{border:0}.toc a b{color:var(--primary)}
.toc .sub{padding-left:14px;color:var(--muted);font-size:.86rem}
@media(min-width:1000px){.pg-wrap{grid-template-columns:260px minmax(0,1fr);align-items:start}.toc{position:sticky;top:76px;max-height:calc(100vh - 100px);overflow:auto}.toc summary{pointer-events:none}.toc[open]>summary::marker,.toc summary::marker{content:""}}
.isi section{margin-bottom:42px;scroll-margin-top:76px}
.isi h2{font-size:1.5rem;margin:0 0 6px;padding-top:6px;border-top:3px solid var(--primary)}
.isi h3{font-size:1.15rem;margin:26px 0 8px}
.isi p,.isi li{line-height:1.65}.isi ul,.isi ol{padding-left:22px;margin:8px 0}
.lead{font-size:1.08rem;color:var(--muted)}
.step{display:grid;grid-template-columns:minmax(0,1fr);gap:14px;margin:16px 0 26px;padding:16px;background:var(--surface);border:1px solid var(--line);border-radius:var(--r);box-shadow:var(--shadow)}
.step .no{display:inline-grid;place-items:center;width:30px;height:30px;border-radius:50%;background:var(--primary);color:var(--on-primary);font-weight:800;margin-right:8px;flex:0 0 auto}
.step h3{margin:0 0 6px;display:flex;align-items:center}
figure.shot{margin:0;text-align:center}figure.shot img{max-width:100%;border-radius:18px;border:1px solid var(--line);box-shadow:0 6px 20px rgba(15,30,50,.15);background:var(--surface-2)}
figure.shot.phone img{width:250px}figure.shot.wide img{width:100%;border-radius:12px}
figure.shot figcaption{font-size:.8rem;color:var(--muted);margin-top:6px}
.two{display:grid;gap:14px;grid-template-columns:minmax(0,1fr)}
.duo{display:flex;gap:14px;justify-content:center;flex-wrap:wrap}
@media(min-width:720px){.step.with-fig{grid-template-columns:minmax(0,1fr) 270px;align-items:start}.two{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}}
.callout{display:flex;gap:10px;padding:12px 14px;border-radius:14px;margin:12px 0;font-size:.95rem;line-height:1.55}
.callout.tip{background:var(--ok-bg);color:var(--text)}.callout.warn{background:var(--warn-bg);color:var(--text)}.callout.info{background:var(--info-bg);color:var(--text)}.callout.bad{background:var(--bad-bg);color:var(--text)}
.callout b.k{white-space:nowrap}.callout>span{min-width:0;overflow-wrap:anywhere}.isi{overflow-wrap:break-word}
table.gl{width:100%;border-collapse:collapse;font-size:.94rem;margin:10px 0}
.gl th,.gl td{border:1px solid var(--line);padding:9px 11px;text-align:left;vertical-align:top}.gl th{background:var(--surface-2);font-size:.8rem;text-transform:uppercase;letter-spacing:.3px;color:var(--muted)}
.tw{overflow-x:auto}
.jam{display:flex;flex-wrap:wrap;gap:8px;margin:10px 0}.jam .pill{font-size:.82rem;white-space:normal;line-height:1.3}
details.faq{border:1px solid var(--line);border-radius:14px;background:var(--surface);margin:8px 0;padding:0 14px}details.faq summary{cursor:pointer;font-weight:700;padding:13px 0;min-height:44px}details.faq p{margin:0 0 12px}
.alur5{display:grid;grid-template-columns:minmax(0,1fr);gap:10px;margin:14px 0;counter-reset:a;padding:0;list-style:none}
.alur5 li{display:flex;gap:12px;align-items:center;background:var(--surface);border:1px solid var(--line);border-radius:14px;padding:12px 14px;line-height:1.4}
.alur5 li::before{counter-increment:a;content:counter(a);display:grid;place-items:center;width:36px;height:36px;border-radius:50%;background:var(--primary);color:var(--on-primary);font-weight:800;flex:0 0 auto}
.alur5 li b{display:block;font-size:1.02rem}.alur5 li span{color:var(--muted);font-size:.9rem}
@media(min-width:900px){.alur5{grid-template-columns:repeat(5,minmax(0,1fr))}.alur5 li{flex-direction:column;text-align:center}}
.kbd{display:inline-block;padding:1px 9px;border-radius:8px;background:var(--surface-2);border:1px solid var(--line);font-weight:700;font-size:.9em}
@media print{.pg-top,.toc,.nav-b{display:none!important}.pg{padding:0}.pg-wrap{display:block}.step,figure,table,details{break-inside:avoid}body{background:#fff}.isi section{break-before:auto}}
</style>
</head>
<body>
<header class="pg-top"><svg class="i" style="width:26px;height:26px"><use href="#i-shield"/></svg><h1>Panduan Pengguna Urban Guard</h1><a class="btn btn-sm" style="color:#fff;border-color:rgba(255,255,255,.5);background:transparent" href="/">Ke aplikasi</a><button class="icon-btn" onclick="window.print()" aria-label="Cetak"><svg class="i"><use href="#i-file"/></svg></button></header>
<?= view('partials_icons') ?>

<div class="pg"><div class="pg-wrap">
<details class="toc" open>
  <summary>Daftar isi</summary>
  <a href="#mulai"><b>1.</b> Mulai di sini</a>
  <a href="#masuk"><b>2.</b> Masuk &amp; pasang di HP</a>
  <a href="#satpam"><b>3.</b> Panduan Satpam</a>
  <a class="sub" href="#s-siap">Persiapan HP</a><a class="sub" href="#s-alur">Alur 5 langkah</a><a class="sub" href="#s-absen">1 · Absen masuk</a><a class="sub" href="#s-patroli">2 · Patroli</a><a class="sub" href="#s-terima">Menerima serah terima</a><a class="sub" href="#s-akhir">3–4 · Laporan akhir &amp; pulang</a><a class="sub" href="#s-cek">Cek kehadiran</a><a class="sub" href="#s-nilai">Nilai saya &amp; klarifikasi</a><a class="sub" href="#s-lain">Kendala, jadwal, notifikasi</a>
  <a href="#admin"><b>4.</b> Superadmin: memantau</a>
  <a class="sub" href="#a-nilai">Penilaian kinerja</a>
  <a class="sub" href="#a-sanksi">Sanksi &amp; SP</a>
  <a href="#superadmin"><b>5.</b> Superadmin: mengelola</a>
  <a class="sub" href="#su-pengaturan">Pengaturan umum</a><a class="sub" href="#su-cek">Cek acak per shift</a><a class="sub" href="#su-rute">Rute &amp; unit</a><a class="sub" href="#su-katalog">Katalog temuan &amp; poin</a>
  <a href="#aturan"><b>6.</b> Aturan yang dijaga sistem</a>
  <a href="#faq"><b>7.</b> Pertanyaan &amp; masalah umum</a>
  <a href="#belum"><b>8.</b> Yang belum ada</a>
  <a href="#lampiran"><b>9.</b> Lampiran</a>
</details>

<main class="isi">

<section id="mulai">
<h2>1. Mulai di sini</h2>
<p class="lead">Urban Guard menggantikan grup WhatsApp untuk pekerjaan satpam Casa Nawasena: absen, patroli, dan laporan. Satpam <b>cukup menekan tombol besar yang muncul di layar</b>; aplikasi yang mengingatkan apa yang harus dilakukan dan kapan. Semua bukti (foto, lokasi, waktu) dibuat otomatis.</p>

<h3>Alur satpam dalam satu shift</h3>
<ol class="alur5">
<li><div><b>Absen masuk</b><span>swafoto di pos</span></div></li>
<li><div><b>Patroli</b><span>tiap jam patroli, foto 13 titik</span></div></li>
<li><div><b>Jaga pos</b><span>tunggu tombol berikutnya</span></div></li>
<li><div><b>Laporan akhir</b><span>ringkasan shift</span></div></li>
<li><div><b>Absen pulang</b><span>swafoto, selesai</span></div></li>
</ol>
<p>Itu saja. Tidak perlu minta izin rekan untuk patroli, tidak ada urutan Pos 1/Pos 2, dan tidak perlu menunggu pengganti untuk pulang.</p>

<h3>Siapa memakai apa</h3>
<div class="tw"><table class="gl">
<tr><th>Peran</th><th>Siapa</th><th>Apa yang dilakukan</th></tr>
<tr><td><b>Satpam</b></td><td>Petugas di pos</td><td>Mengikuti 5 langkah di atas dari HP. Tombol besar, hampir tanpa mengetik.</td></tr>
<tr><td><b>Superadmin</b></td><td>General Manager / pengelola</td><td>Memantau pos secara langsung, mengatur jadwal, meninjau kejadian janggal, melihat foto &amp; riwayat, mengelola akun dan pengaturan.</td></tr>
</table></div>

<h3>Istilah yang perlu dipahami</h3>
<div class="tw"><table class="gl">
<tr><th>Istilah</th><th>Artinya</th></tr>
<tr><td><b>Pos 1 / Pos 2</b></td><td>Pos 1 = gerbang utama (dijaga shift <b>Pagi</b> dan <b>Malam</b>). Pos 2 = akses makam/warga (dijaga shift <b>Long</b> 24 jam).</td></tr>
<tr><td><b>Shift</b></td><td><b>Pagi</b> 08.00–20.00 · <b>Malam</b> 20.00–08.00 · <b>Long</b> 08.00–08.00 · <b>Libur</b>. Kodenya P, M, L, OFF.</td></tr>
<tr><td><b>Status petugas</b></td><td><b>Jaga pos</b> = di pos dan siap. <b>Sedang patroli</b> = sedang keliling.</td></tr>
<tr><td><b>Laporan</b></td><td>Setiap patroli otomatis menjadi laporan (<b>Awal</b> di jam mulai shift, <b>Area</b> pukul 14.00 &amp; 02.00). Di akhir shift ada <b>Laporan Akhir</b> yang sekaligus menjadi catatan serah terima untuk pengganti. Setelah terkirim <b>tidak bisa diubah</b>; koreksi lewat "catatan tambahan".</td></tr>
<tr><td><b>Lokasi</b></td><td>Saat absen dan cek kehadiran, lokasi GPS ikut dicatat. Absen <b>tidak harus</b> di dalam radius pos; satpam tidak diberi tanda apa pun. Superadmin bisa melihat lokasi &amp; foto lewat tombol <b>Detail</b> di Riwayat → Absensi.</td></tr>
</table></div>

<div class="callout info"><b class="k">Penting</b><span>Tahap 1 ini fokus pada <b>mencatat dan menegakkan urutan kerja</b>. Penilaian otomatis (poin, peringkat, SP) belum aktif — lihat bagian <a href="#belum">Yang belum ada</a>.</span></div>
</section>

<section id="masuk">
<h2>2. Masuk &amp; pasang di HP</h2>
<p>Semua peran masuk lewat <b>satu halaman yang sama</b>: alamat utama aplikasi. Setelah login, aplikasi mengarahkan Anda otomatis (satpam ke aplikasi satpam, Superadmin ke panel <span class="kbd">/admin</span>).</p>
<div class="step with-fig"><div>
<h3><span class="no">1</span>Isi username &amp; password</h3>
<ul><li>Gunakan username dan password dari Superadmin. Tidak ada PIN.</li>
<li>Ikon mata menampilkan password supaya tidak salah ketik.</li>
<li><b>Salah 5 kali</b> = akun terkunci 15 menit (Superadmin bisa membukanya).</li>
<li>Satpam <b>tetap masuk</b> selama tidak menekan Keluar (HP terkunci untuk akun Anda). Superadmin yang tidak aktif <b>12 jam</b> diminta memasukkan password lagi.</li></ul>
<div class="callout warn"><b class="k">Satu akun, satu HP</b><span>Bila <b>kunci perangkat</b> aktif, akun satpam terikat ke HP yang dipakai saat login pertama, dan login dari HP lain <b>ditolak</b> sampai Superadmin menekan <b>Reset HP</b>. Ini mencegah titip absen. <b>Selama masa pengembangan kunci ini dimatikan</b> agar tim bebas mencoba dari perangkat mana pun; Superadmin menyalakannya lagi di <b>Pengaturan → keamanan.kunci_perangkat</b> sebelum dipakai sungguhan.</span></div>
<div class="callout tip"><b class="k">Pasang seperti aplikasi</b><span>Di Chrome Android: ikon <b>pengaturan</b> (kanan atas) → <b>Pasang di layar utama</b>. Aplikasi lalu terbuka layar penuh dari ikon di HP.</span></div>
</div>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/login.jpg" alt="Halaman login"><figcaption>Halaman login — sama untuk semua peran</figcaption></figure></div>
</section>

<section id="satpam">
<h2>3. Panduan Satpam</h2>
<p class="lead">Di Beranda ada kartu <b>"Tugas shift ini"</b> berisi <b>semua tombol</b> shift Anda sesuai urutan: Absen masuk → Patroli → Laporan akhir → Absen pulang. Tombol yang <b>sudah waktunya</b> tampil besar berwarna dan bisa ditekan. Tombol yang <b>belum waktunya</b> tetap terlihat tetapi <b>abu-abu bergembok</b> (tidak bisa ditekan) dengan jam bukanya. Yang sudah selesai dicentang, yang terlewat ditandai merah.</p>

<h3 id="s-siap">3.1 Persiapan HP (sekali saja)</h3>
<div class="step with-fig"><div>
<p>Saat pertama masuk, kartu <b>"Siapkan HP Anda"</b> muncul di Beranda. Tekan <b>Izinkan</b> untuk tiga hal:</p>
<ul><li><b>Kamera</b> — untuk absen, patroli, cek kehadiran. Foto hanya dari kamera aplikasi; tidak bisa memilih dari galeri.</li>
<li><b>Lokasi (GPS)</b> — untuk memastikan Anda di area.</li>
<li><b>Notifikasi</b> — supaya cek kehadiran tidak terlewat walau aplikasi tertutup. HP juga mendapat <b>pengingat</b>: 10 menit sebelum absen masuk, patroli, dan laporan akhir dibuka; saat patroli belum dimulai 15 menit setelah jamnya; 10 menit sebelum batas patroli atau shift selesai; dan saat waktu cek kehadiran tinggal separuh.</li></ul>
<div class="callout"><b class="k">Giliran patroli</b><span>Patroli dilakukan <b>satu per satu</b> dan <b>Pos 1 duluan</b>. Bila tombol berganti menjadi <b>Tunggu giliran patroli</b>, tetap jaga pos: HP akan berbunyi <i>"Sekarang giliran Anda patroli"</i>. Tidak perlu saling menelepon. Pos 2 baru bisa patroli setelah Pos 1 selesai. Waktu menunggu tidak dihitung terlambat.</span></div>
<div class="callout warn"><b class="k">Hemat baterai</b><span>Di Android: Setelan → Baterai → Chrome/Urban Guard → <b>Tanpa pembatasan</b>. Kalau tidak, notifikasi bisa tertahan.</span></div>
</div>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/beranda-onboarding.jpg" alt="Kartu siapkan HP"><figcaption>Kartu "Siapkan HP Anda"</figcaption></figure></div>

<h3 id="s-alur">3.2 Alur 5 langkah — kapan tombolnya muncul</h3>
<div class="tw"><table class="gl">
<tr><th>Langkah</th><th>Tombol di Beranda</th><th>Kapan bisa ditekan (sebelumnya tampil terkunci)</th></tr>
<tr><td>1. Absen masuk</td><td><b>ABSEN MASUK</b></td><td>60 menit sebelum shift. Tepat waktu bila absen paling lambat jam mulai shift (08.00 / 20.00).</td></tr>
<tr><td>2. Patroli</td><td><b>MULAI PATROLI</b></td><td>Tepat di jam patroli: jam mulai shift (08.00/20.00), 14.00, dan 02.00 (shift Long juga 20.00).</td></tr>
<tr><td>3. Jaga pos</td><td><i>(tidak ada tombol aktif)</i></td><td>Di antara jam patroli. Kartu tugas menampilkan <b>Jaga pos</b> dan hitung mundur ke tugas berikutnya.</td></tr>
<tr><td>4. Laporan akhir</td><td><b>KIRIM LAPORAN AKHIR</b></td><td>60 menit sebelum shift selesai, atau lebih awal bila pengganti sudah absen masuk.</td></tr>
<tr><td>5. Absen pulang</td><td><b>ABSEN PULANG</b></td><td>Terbuka <b>otomatis sesuai jadwal</b> saat jam shift selesai (lebih awal bila Laporan Akhir terkirim dan pengganti sudah datang). Tidak perlu dibuka Superadmin.</td></tr>
</table></div>
<div class="step with-fig"><div>
<h3><span class="no">3</span>Saat belum ada tombol aktif: jaga pos</h3>
<p>Di antara jam patroli, kartu tugas menampilkan <b>Jaga pos</b> dan hitung mundur ke tugas berikutnya. Semua tombol tetap terlihat tetapi terkunci; tombol berikutnya <b>aktif sendiri</b> pada waktunya.</p></div>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/beranda-jaga.jpg" alt="Beranda jaga pos"><figcaption>Jaga pos + tugas shift ini</figcaption></figure></div>
<div class="callout info"><b class="k">Sewaktu-waktu</b><span>Ada dua hal yang bisa muncul di tengah shift: <b>CEK KEHADIRAN</b> (layar merah, swafoto dalam 10 menit) dan <b>CEK &amp; TERIMA SERAH TERIMA</b> (catatan dari petugas sebelumnya). Keduanya dijelaskan di bawah.</span></div>

<h3 id="s-absen">3.3 Langkah 1 — Absen masuk</h3>
<div class="step with-fig"><div>
<h3><span class="no">1</span>Tekan ABSEN MASUK</h3>
<p>Terlambat sampai 15 menit = catatan ringan; lebih dari itu dicatat sebagai terlambat.</p>
<h3><span class="no">2</span>Swafoto, lalu "Pakai foto"</h3>
<p>Hadap kamera berseragam. Tombol bulat besar = ambil foto. Foto diberi cap nama, pos, dan <b>waktu server</b>. Jika salah, tekan <b>Ulangi</b>. HP boleh dipegang tegak atau mendatar: foto otomatis tersimpan tegak. Bila arahnya masih salah, tekan <b>Putar</b>.</p>
<div class="callout tip"><b class="k">Lokasi</b><span>Absen tidak harus tepat di pos; lokasi hanya dicatat. Tetap nyalakan GPS.</span></div>
</div>
<div class="duo"><figure class="shot phone"><img loading="lazy" src="/assets/panduan/beranda-absen.jpg" alt="Beranda sebelum absen"><figcaption>Beranda sebelum absen</figcaption></figure>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/kamera.jpg" alt="Kamera"><figcaption>Kamera (di sini video contoh)</figcaption></figure></div></div>
<div class="step with-fig"><div>
<h3><span class="no">3</span>Selesai — status JAGA POS</h3>
<p>Beranda kini menampilkan tugas berikutnya, daftar <b>Tugas shift ini</b>, dan rekan yang bertugas.</p></div>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/beranda-standby.jpg" alt="Beranda jaga pos"><figcaption>Setelah absen: Jaga pos</figcaption></figure></div>

<h3 id="s-patroli">3.4 Langkah 2 — Patroli (13 foto)</h3>
<div class="step with-fig"><div>
<h3><span class="no">1</span>Tekan MULAI PATROLI</h3>
<p>Tombol muncul sendiri saat jam patroli tiba. <b>Langsung tekan</b> — tidak perlu izin atau persetujuan rekan. Rekan yang bertugas otomatis diberi tahu bahwa Anda sedang patroli. Timer 30 menit mulai berjalan.</p></div>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/beranda-mulai.jpg" alt="Tombol mulai patroli"><figcaption>Tombol MULAI PATROLI</figcaption></figure></div>
<div class="step with-fig"><div>
<h3><span class="no">2</span>Foto 13 titik berurutan</h3>
<ul><li>Aplikasi menunjukkan <b>titik yang sedang giliran</b>: gerbang, perimeter luar, area, lalu <b>tampak depan tiap unit</b>.</li>
<li>Tekan <b>Ambil foto</b>. Dengan <b>"Lanjut otomatis"</b> menyala, kamera langsung terbuka lagi untuk titik berikutnya.</li>
<li>Salah foto? Ketuk nomornya di baris kotak-kotak untuk mengulang.</li>
<li><b>Patroli Pos 1 pukul 14.00 dan 02.00</b>: muncul kotak kuning <b>Tutup gerbang</b>. Pastikan gerbang utama tertutup sebelum berkeliling.</li>
<li><b>Sinyal hilang di tengah patroli?</b> Lanjutkan saja. Foto disimpan di HP (kotak nomornya bergaris putus-putus) dan <b>dikirim otomatis</b> saat sinyal kembali. Tombol Selesai juga tetap bisa ditekan.</li></ul>
</div>
<div class="duo"><figure class="shot phone"><img loading="lazy" src="/assets/panduan/patroli.jpg" alt="Layar patroli"><figcaption>Titik pertama</figcaption></figure>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/patroli-tengah.jpg" alt="Patroli berjalan"><figcaption>6 dari 13 selesai</figcaption></figure></div></div>
<div class="step with-fig"><div>
<h3><span class="no">3</span>Pilih AMAN atau ADA TEMUAN, lalu kirim</h3>
<ul><li><b>AMAN</b> — tanpa mengetik. Isi jumlah paket yang belum diambil di keranjang paket (tombol + dan −).</li>
<li><b>ADA TEMUAN</b> — tulis <b>apa, di mana, tindakan</b> (minimal 20 karakter) dan tambah 1 foto temuan.</li></ul>
<p>Tekan <b>Selesai &amp; kirim laporan</b>. Selesai — status kembali <b>Jaga pos</b>.</p>
<div class="callout tip"><b class="k">Lewat 30 menit?</b><span>Patroli tidak dipotong, tapi ditandai. Kurang dari 10 menit juga ditandai untuk ditinjau. Lakukan patroli dengan wajar.</span></div>
</div>
<div class="duo"><figure class="shot phone"><img loading="lazy" src="/assets/panduan/patroli-lengkap.jpg" alt="Patroli lengkap"><figcaption>Semua foto lengkap</figcaption></figure>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/beranda-selesai.jpg" alt="Setelah patroli"><figcaption>Kembali jaga pos</figcaption></figure></div></div>

<h3 id="s-terima">3.5 Menerima serah terima dari petugas sebelumnya</h3>
<div class="step with-fig"><div>
<p>Bila petugas sebelumnya sudah mengirim Laporan Akhir, tombol <b>CEK &amp; TERIMA SERAH TERIMA</b> muncul setelah Anda absen masuk.</p>
<ol><li>Baca ringkasannya: paket, pintu kamar, tamu, kejadian, pesan, foto rak paket, dan <b>hasil cek inventaris pos</b>.</li>
<li>Tekan <b>DITERIMA</b> (atau <b>Diterima dengan catatan</b> bila ada yang tidak sesuai).</li></ol>
<div class="callout info"><b class="k">Tidak mengunci</b><span>Serah terima <b>tidak menghalangi</b> patroli Anda, dan petugas sebelumnya tidak perlu menunggu Anda menekannya untuk pulang. Tekan saja saat sempat.</span></div>
</div>
<div class="duo"><figure class="shot phone"><img loading="lazy" src="/assets/panduan/beranda-terima.jpg" alt="Tombol terima"><figcaption>Tombol muncul di Beranda</figcaption></figure>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/terima.jpg" alt="Layar terima"><figcaption>Ringkasan serah terima</figcaption></figure></div></div>

<h3 id="s-akhir">3.6 Langkah 4 &amp; 5 — Laporan akhir lalu absen pulang</h3>
<div class="step with-fig"><div>
<p>Menjelang shift selesai, tombol <b>KIRIM LAPORAN AKHIR</b> muncul.</p>
<ol><li>Isi angka <b>paket masuk, diambil, sisa</b>, <b>pintu kamar dibukakan</b>, dan ambil <b>foto rak paket</b>.</li>
<li>Isi jumlah tamu; tulis kejadian/pesan untuk pengganti bila ada (opsional).</li>
<li><b>Cek inventaris pos</b>: tiap barang menampilkan <b>jumlahnya</b> (mis. <i>4 buah</i>, ditentukan Superadmin). Cocokkan dengan barang di pos, lalu tekan <b>Semua lengkap</b> bila semua sesuai, atau tandai <b>Kurang</b> / <b>Rusak</b> dengan catatan singkat (mis. <i>tinggal 3, 1 dipinjam</i>). Barang kurang/rusak langsung dilaporkan ke Superadmin.</li>
<li>Tekan <b>Kirim laporan akhir</b>.</li></ol></div>
<div class="duo"><figure class="shot phone"><img loading="lazy" src="/assets/panduan/beranda-akhir.jpg" alt="Tombol laporan akhir"><figcaption>Tombol laporan akhir</figcaption></figure>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/akhir-form.jpg" alt="Form laporan akhir"><figcaption>Form (paket &amp; foto rak)</figcaption></figure></div></div>
<div class="step with-fig"><div>
<h3><span class="no">5</span>Tekan ABSEN PULANG</h3>
<p>Tombol <b>ABSEN PULANG</b> terbuka <b>otomatis saat jam shift selesai</b> (atau lebih awal bila Laporan Akhir sudah terkirim dan pengganti sudah datang). Swafoto, selesai. Tidak perlu menunggu pengganti menekan DITERIMA, dan tidak perlu dibuka Superadmin. Kalau Laporan Akhir belum dikirim, aplikasi mengingatkan dulu; bila tetap pulang, laporan akhir tercatat tidak dikirim. <b>Lupa absen pulang?</b> Sistem menutup shift otomatis 2 jam setelah jam selesai dan mencatatnya "tidak absen pulang".</p>
<div class="callout info"><b class="k">Belum jam pulang?</b><span>Pos tidak boleh ditinggal sebelum jam shift selesai, kecuali pengganti sudah datang (absen masuk). Alasannya selalu tertulis di bawah tombol.</span></div></div>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/beranda-pulang.jpg" alt="Absen pulang"><figcaption>Absen pulang terbuka</figcaption></figure></div>

<h3 id="s-cek">3.7 Cek kehadiran (mendadak)</h3>
<div class="step with-fig"><div>
<p>Sewaktu-waktu sistem atau Superadmin meminta bukti Anda ada di pos. <b>Layar merah penuh</b> muncul dengan hitung mundur <b>10 menit</b>.</p>
<ol><li>Tekan <b>AMBIL SWAFOTO</b>.</li><li>Ambil foto, lalu <b>Pakai foto</b>.</li></ol>
<p>Tidak merespons dalam 10 menit = tercatat <b>terlewat</b>. Waktu cek acak tidak diketahui sebelumnya.</p></div>
<figure class="shot phone"><img loading="lazy" src="/assets/panduan/cek-kehadiran.jpg" alt="Cek kehadiran"><figcaption>Layar cek kehadiran (tampil di atas semuanya)</figcaption></figure></div>

<h3 id="s-nilai">3.9 Nilai saya &amp; klarifikasi</h3>
<div class="step"><div>
<p>Kartu <b>Nilai saya</b> di Beranda (dan menu <b>Nilai</b>) menunjukkan nilai Anda pada periode berjalan.</p>
<ul><li>Periode penilaian: <b>tanggal 26 sampai 25</b> bulan berikutnya. Periode pertama 26 Nov – 25 Des 2026. Setiap periode Anda mulai dari <b>100 poin</b> dan kembali 100 tiap tanggal 26.</li>
<li>100 poin dibagi 5 aspek: <b>A</b> Kehadiran, serah terima, cek kehadiran (20) · <b>B</b> Laporan (30) · <b>C</b> Jaga pos &amp; patroli (20) · <b>D</b> Buku Paket &amp; buku tamu (15) · <b>E</b> Respons instruksi, sikap, penampilan (15). Skor aspek tidak bisa di bawah 0.</li>
<li>Poin berkurang bila ada <b>temuan</b>: sebagian tercatat otomatis oleh aplikasi (terlambat, mangkir, laporan terlambat/tidak dikirim, patroli &gt; 30 menit, tidak menjawab cek kehadiran, serah terima tidak diterima 15 menit), sebagian dicatat manajemen dengan bukti.</li>
<li>Setiap temuan baru masuk notifikasi. Merasa tidak salah? Tekan <b>Ajukan klarifikasi</b> paling lambat <b>3 hari</b>. Yang tidak diklarifikasi dianggap diterima. Keputusan membatalkan/mengurangi poin hanya oleh General Manager.</li></ul>
<div class="tw"><table class="gl"><tr><th>Nilai</th><th>Kategori</th><th>Tindak lanjut</th></tr>
<tr><td>90–100</td><td>A – Sangat Baik</td><td>Dipertahankan.</td></tr><tr><td>75–89</td><td>B – Baik</td><td>Dipertahankan, dengan catatan perbaikan bila ada.</td></tr>
<tr><td>60–74</td><td>C – Perlu Perbaikan</td><td>Teguran tertulis &amp; pembinaan. C dua periode berturut-turut = SP 1 (atau naik satu tingkat).</td></tr>
<tr><td>&lt; 60</td><td>D – Buruk</td><td>Surat Peringatan naik satu tingkat dari SP yang berlaku; bila SP 2 masih berlaku → SP 3 (PHK).</td></tr></table></div>
</div></div>

<h3 id="s-lain">3.10 Menu bawah: Beranda, Jadwal, Nilai, Saya</h3>
<p>Beranda hanya menampilkan <b>satu tombol besar</b> untuk tugas yang harus dikerjakan sekarang; tugas lain tampil sebagai daftar singkat beserta jamnya. <b>Notifikasi</b> dibuka lewat <b>ikon lonceng</b> di kanan atas. Ketuk <b>foto Anda</b> (atau menu <b>Saya</b>) untuk profil, lapor kendala, tampilan, panduan, dan keluar. Foto profil dipasang oleh Superadmin.</p>
<div class="two">
<div class="card stack"><b>Kendala (menu Saya → Laporkan kendala)</b><p class="sm">HP mati, sinyal bermasalah, sedang menangani kejadian, sakit. Tulis singkat; Superadmin akan membacanya. Laporan tetap dikirim secepatnya.</p><figure class="shot phone"><img loading="lazy" src="/assets/panduan/kendala.jpg" alt="Kendala"></figure></div>
<div class="card stack"><b>Jadwal saya</b><p class="sm">Daftar shift Anda beberapa hari ke depan (Pagi/Malam/Long/Libur). Jadwal diatur Superadmin; Anda diberi tahu bila berubah.</p><figure class="shot phone"><img loading="lazy" src="/assets/panduan/jadwal-saya.jpg" alt="Jadwal"></figure></div>
<div class="card stack"><b>Notifikasi (ikon lonceng)</b><p class="sm">Riwayat pemberitahuan: rekan sedang patroli, serah terima, cek kehadiran, dll. Yang baru ditandai warna.</p><figure class="shot phone"><img loading="lazy" src="/assets/panduan/notifikasi.jpg" alt="Notifikasi"></figure></div>
<div class="card stack"><b>Saya</b><p class="sm">Foto &amp; nama Anda, nilai periode ini, <b>Laporkan kendala</b>, notifikasi, <b>Tampilan</b> (otomatis gelap pukul 18.00–06.00), <b>Suara &amp; getar</b>, aktifkan notifikasi, pasang di layar utama, <b>Keluar</b>.</p><figure class="shot phone"><img loading="lazy" src="/assets/panduan/pengaturan-satpam.jpg" alt="Saya"></figure></div>
</div>
</section>

<section id="admin">
<h2>4. Panduan Superadmin — memantau</h2>
<p class="lead">Hanya ada dua peran: <b>Satpam</b> dan <b>Superadmin</b>. Superadmin membuka alamat aplikasi, login, dan otomatis masuk panel. Di laptop menu ada di kiri; di HP ada di bawah. Ganti tampilan terang/gelap lewat ikon di navbar atas.</p>
<div class="tw"><table class="gl"><tr><th>Menu</th><th>Isi (sub-menu di atas konten)</th></tr>
<tr><td><b>Beranda</b></td><td><b>Perlu tindakan</b> (tinjauan, klarifikasi, rekomendasi SP, kendala, shift selesai belum pulang — langsung Terima / Jadikan temuan / Putuskan dari sini, plus <b>Terima yang wajar</b> untuk di luar area ≤ 300 m), Bertugas sekarang, Kehadiran 7 hari, Hari ini, Terbaik periode, Nilai satpam, Jadwal laporan.</td></tr>
<tr><td><b>Kinerja</b></td><td>Penilaian · Sanksi &amp; SP · Tinjauan</td></tr>
<tr><td><b>Bukti</b></td><td>Riwayat · Foto per Unit · Cek Kehadiran · Arsip</td></tr>
<tr><td><b>Tim</b></td><td>Jadwal · Pengguna</td></tr>
<tr><td><b>Atur</b></td><td>Rute &amp; Unit · Inventaris Pos · Katalog Temuan · Pengaturan</td></tr></table></div>
<p class="sm">Kolom <b>Cari satpam atau menu</b> di navbar (laptop) langsung membuka menu atau rincian nilai satpam. Tangkapan layar di panduan ini masih tampilan lama; letak tombol di tiap menu tetap sama.</p>

<h3>4.1 Dashboard — memantau secara langsung</h3>
<div class="step"><div>
<ul><li><b>Empat kotak atas</b>: petugas bertugas, laporan masuk (yang sudah jatuh tempo), petugas yang <b>sedang patroli</b>, dan <b>perlu tinjauan</b> (klik untuk membuka antrean).</li>
<li><b>Kartu Pos 1 / Pos 2</b>: siapa yang bertugas, jam masuk (tepat waktu/terlambat), statusnya (Standby/Patroli), dan penanda <b>di luar area</b>. Pos tanpa petugas berwarna merah <b>KOSONG</b>.</li>
<li><b>Absen pulang tidak perlu dibuka manual.</b> Terbuka otomatis sesuai jadwal; shift yang lupa absen pulang ditutup sistem 2 jam setelah selesai (<code>absen.pulang_otomatis_jam</code>).</li>
<li><b>Picu cek kehadiran</b>: meminta petugas yang sedang bertugas swafoto dalam 10 menit. Petugas yang <b>sedang patroli</b> (sampai batas waktu patrolinya) atau <b>masih dicek</b> dilewati otomatis; tombol mati bila semuanya sibuk. Selama cek berjalan, Beranda menunjukkan apakah notifikasi sudah terbukti sampai di HP dan menyediakan tombol <b>Telepon</b>.</li>
<li><b>Kesiapan petugas</b> (menu Cek Kehadiran): status notifikasi HP tiap satpam. Notifikasi wajib aktif sebelum absen masuk; <b>Kecualikan</b> hanya untuk HP bermasalah. Cek yang tidak dijawab padahal notifikasinya terbukti sampai menjadi temuan T-20 otomatis; bila tidak terbukti sampai, masuk <b>Tinjauan</b> untuk Anda putuskan.</li>
<li><b>Slot laporan</b>: tiap laporan wajib berikut statusnya — Tepat waktu, Terlambat, <b>Belum masuk</b>, Menunggu.</li></ul></div>
<figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-dashboard.jpg" alt="Dashboard admin"><figcaption>Dashboard (halaman menyegarkan diri tiap 8 detik)</figcaption></figure></div>

<h3>4.2 Jadwal</h3>
<div class="step"><div>
<ul><li>Pilih <b>bulan</b>. Klik sel (orang × tanggal) → pilih <b>L / P / M / OFF</b> → Simpan. Pos terisi otomatis (L→Pos 2, P &amp; M→Pos 1).</li>
<li>Mengubah jadwal yang sudah ada <b>wajib diberi alasan</b> (tukar shift, izin, sakit, koreksi). Semua tercatat.</li>
<li>Tanggal yang sudah lewat atau shift yang sudah berjalan <b>tidak bisa diubah</b>.</li>
<li><b>Impor Excel</b>: unduh <b>Template</b>, isi (kolom = tanggal 1..31, isi L/P/M/OFF), unggah. Bila ada satu kesalahan, <b>tidak ada yang berubah</b> dan semua kesalahan ditampilkan.</li>
<li>Kotak kuning memperingatkan tanggal yang tidak berisi tepat 1 orang per shift.</li></ul></div>
<div class="two"><figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-jadwal.jpg" alt="Jadwal"><figcaption>Jadwal bulanan</figcaption></figure><figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-jadwal-edit.jpg" alt="Ubah jadwal"><figcaption>Mengubah satu sel</figcaption></figure></div></div>

<h3>4.3 Foto per Unit — acuan untuk rekaman CCTV</h3>
<div class="step"><div>
<p>Pilih <b>kode unit</b> (mis. A1) dan rentang tanggal → <b>Cari foto</b>. Hasilnya semua foto <b>tampak depan unit itu, berurutan menurut jam</b>. Dipakai saat ada kejadian di sebuah unit: lihat jam foto sebelum dan sesudah kejadian untuk mempersempit pencarian rekaman CCTV. Klik foto untuk memperbesar.</p></div>
<figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-foto-unit.jpg" alt="Foto per unit"></figure></div>

<h3>4.4 Riwayat</h3>
<div class="step"><div>
<p>Pilih jenis (<b>Absensi, Patroli, Laporan, Serah terima, Kendala</b>), lalu rentang <b>Hari ini / Minggu ini / Bulan ini / Tanggal</b>, dan ketik <b>nama satpam</b> untuk menyaring. Pada <b>Patroli</b>, klik barisnya untuk melihat <b>13 foto + foto temuan + narasi</b>.</p>
<ul><li><b>Tambah</b> (Absensi, Laporan, Kendala): mencatat manual, mis. absen saat HP satpam mati atau laporan yang masuk lewat WhatsApp. Absen masuk manual pada shift yang tercatat mangkir otomatis membatalkan temuan mangkir. Patroli &amp; serah terima tidak bisa ditambah manual (wajib foto di lokasi).</li>
<li><b>Ubah</b>: koreksi data (mis. jam absen, kondisi/narasi laporan, angka paket). Status tepat waktu/terlambat dan temuan berpoin dihitung ulang otomatis. <b>Nilai lama tetap tersimpan</b>.</li>
<li><b>Hapus</b>: data <b>dibatalkan</b>, tidak dihapus permanen. Hilang dari riwayat &amp; temuan berpoinnya ikut dibatalkan. Centang <b>Tampilkan yang dibatalkan</b> lalu <b>Pulihkan</b> bila keliru.</li>
<li><b>Jejak</b>: siapa, kapan, alasan, dan nilai sebelum → sesudah. Semua aksi wajib alasan; jejak tidak bisa dihapus.</li></ul>
<div class="callout tip"><b class="k">Ekspor Excel (penggajian)</b><span>Di Riwayat → <b>Absensi</b>, tombol <b>Ekspor Excel</b>: pilih periode (26–25, bulan kalender, atau tanggal sendiri) dan satpam (semua / satu orang). Berkas berisi <b>Rekap</b> per satpam (shift terjadwal, hadir per L/P/M, jam kerja jadwal &amp; aktual, terlambat, total menit terlambat, mangkir, libur/izin/sakit/cuti, absen manual), <b>Detail Harian</b>, dan <b>Matriks</b> tanggal berwarna. Data yang dibatalkan tidak dihitung; koreksi &amp; absen manual ikut dihitung.</span></div></div>
<div class="two"><figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-riwayat.jpg" alt="Riwayat"></figure><figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-patroli-detail.jpg" alt="Detail patroli"></figure></div></div>

<h3>4.5 Antrean Tinjauan</h3>
<div class="step"><div>
<p>Tempat hal-hal janggal yang <b>perlu keputusan manusia</b>: patroli kurang dari 10 menit dan laporan tanpa sinyal yang lewat batas. (Absen/cek di luar area hanya masuk sini bila Pengaturan → <code>lokasi.wajib_area</code> dinyalakan.)</p>
<p><b>Lihat foto</b> (di Beranda → Perlu tindakan maupun di Tinjauan) membuka <b>pop-up</b> berisi foto patroli/swafoto beserta tombol <b>Terima</b> (isi catatan bila perlu → "Terima dengan catatan") dan <b>Jadikan temuan</b>. Setelah memilih, pop-up <b>langsung lanjut ke antrean berikutnya</b>; tombol <b>Urungkan</b> muncul beberapa detik bila salah pilih. Panah kiri/kanan di keyboard untuk berpindah item.</p>
<ul><li><b>Terima</b> atau <b>Jadikan temuan</b> langsung tersimpan tanpa dialog. Salah tekan? Tekan <b>Urungkan</b> di notifikasi bawah layar (temuan dibatalkan dan pemberitahuan ke satpam ditarik).</li></ul>
<p>Untuk patroli singkat, tombol <b>Lihat foto</b> membantu memutuskan.</p><p>Foto tampil utuh sesuai bentuk aslinya. Bila ada yang miring, ketuk fotonya lalu tekan <b>Putar foto</b>; arahnya tersimpan permanen dan file asli tidak berubah.</p></div>
<figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-tinjauan.jpg" alt="Tinjauan"></figure></div>

<h3 id="a-nilai">4.6 Penilaian Kinerja</h3>
<div class="step"><div>
<ul><li><b>Dashboard</b> menampilkan kartu <b>Nilai satpam</b> (semua satpam, periode berjalan). Menu <b>Penilaian Kinerja</b> berisi rekap lengkap: nilai, kategori A–D, skor per aspek, jumlah temuan, dan <b>tindak lanjut</b> sesuai §13.4.</li>
<li><b>Catat temuan</b> (manual): pilih satpam, jenis temuan (katalog §13.3), waktu kejadian, <b>sumber bukti</b> (data aplikasi, aduan penghuni, kesaksian manajemen, CCTV, WhatsApp, buku paket/tamu, saksi lain), uraian, dan lampiran foto/tangkapan layar bila ada.</li>
<li><b>Klarifikasi menunggu keputusan</b> tampil di atas rekap. Tekan <b>Putuskan</b>: <b>Tetap</b>, <b>Kurangi</b> (isi poin baru), atau <b>Batalkan</b> — wajib alasan tertulis, tercatat permanen.</li>
<li>Klik baris satpam untuk <b>rincian</b>: semua temuan, klarifikasi, keputusan, dan bukti.</li>
<li><b>Kembalikan ke 100</b> (di rincian satpam): semua temuan berpoin satpam itu pada periode terbuka dibatalkan sekaligus. Temuannya tetap tercatat (status Dibatalkan) dan bisa <b>diurungkan</b> lewat tombol di notifikasi atau di rincian.</li>
<li><b>Catatan/alasan Superadmin opsional</b> di semua tempat (temuan, keputusan, tinjauan, riwayat, SP, jadwal, reset HP). Ada pilihan catatan sekali ketuk. Bila dikosongkan, jejak tetap tercatat dengan teks "Tanpa catatan".</li>
<li><b>Tutup buku</b> (setelah tanggal 25 lewat dan semua klarifikasi diputuskan): nilai akhir, kategori, dan peringkat disimpan; temuan periode itu terkunci.</li>
<li><b>Ekspor Excel</b>: rekap kinerja periode yang dipilih (3 sheet: <b>Rekap Kinerja</b> per satpam: nilai, aspek A–E, laporan tepat/terlambat/tidak dikirim, laporan tertunda, cek kehadiran, SP berlaku, tindak lanjut; <b>Temuan</b>; <b>SP &amp; Teguran</b>).</li></ul>
<div class="callout info"><b class="k">Masa adaptasi</b><span>Bila <b>Pengaturan → penilaian.masa_adaptasi_sampai</b> diisi, temuan sampai tanggal itu tetap tercatat tetapi <b>0 poin</b>.</span></div></div></div>

<h3>4.7 Cek Kehadiran</h3>
<div class="step"><div>
<p>Riwayat semua cek (acak dan manual): siapa, status (Direspons/Terlewat), lama respons, jarak, dan fotonya. Tombol merah memicu cek sekarang. Cek acak dibuat sistem saat petugas absen masuk (maksimal 2× per shift) dan waktunya <b>tidak diketahui satpam</b>.</p>
<p><b>Statistik per satpam</b> (bawaan: periode berjalan 26–25; bisa periode lalu, 7/30 hari, atau tanggal sendiri): jumlah cek, direspons, terlewat, <b>% respons</b>, rata-rata/tercepat/terlama waktu respons, dan respons di luar area. Tekan <b>Riwayat</b> pada baris untuk menyaring daftar cek satpam itu.</p></div>
<figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-cek.jpg" alt="Cek kehadiran admin"></figure></div>

<h3 id="a-detail">Detail absensi, notifikasi, Urungkan</h3>
<div class="step"><div><ul>
<li><b>Detail absensi</b>: Riwayat → Absensi → tombol <b>Detail</b> (atau ketuk nama petugas di Beranda → Bertugas sekarang). Isinya foto absen masuk &amp; pulang, jam, status terlambat, jarak dari Pos 1, akurasi GPS, tombol <b>Buka di Google Maps</b>, dan foto cek kehadiran shift itu.</li>
<li><b>Bersihkan notifikasi</b>: Tim → Pengguna → <b>Bersihkan notifikasi satpam</b> (semua) atau di detail satu satpam. Satpam juga punya tombol <b>Bersihkan</b> sendiri; notifikasi lebih dari 14 hari hilang otomatis.</li>
<li><b>Urungkan</b>: aksi yang bisa dibatalkan (Terima/Jadikan temuan, Kembalikan ke 100, hapus/pulihkan riwayat, batalkan SP, nonaktifkan akun, picu cek kehadiran) langsung jalan tanpa dialog; tombol <b>Urungkan</b> muncul beberapa detik di bawah layar. Dialog konfirmasi hanya untuk hapus akun, reset HP, ubah password, hapus titik rute, dan tutup buku.</li></ul></div></div>

<h3 id="a-arsip">Arsip patroli &amp; mengosongkan foto</h3>
<p>Menu <b>Bukti → Arsip</b>. Setiap periode (26–25) dibagi 4 bagian, masing-masing satu file ZIP berisi rekap Excel, foto, dan galeri yang bisa dibuka tanpa internet.</p>
<ol><li>Pilih periode, tekan <b>Buat arsip</b> pada minggu yang sudah selesai. ZIP dibuat di latar belakang; Anda diberi notifikasi saat siap.</li>
<li>Tekan <b>Unduh ZIP</b>, lalu simpan di dua tempat (mis. laptop dan Google Drive). Jangan diubah atau dikompres ulang.</li>
<li>Untuk meringankan server, tekan <b>Hapus foto dari server</b>, pilih file ZIP yang sudah disimpan (dicocokkan otomatis), centang, dan ketik HAPUS.</li></ol>
<p>Yang dihapus hanya file fotonya. Data patroli dan nilai tetap ada. Foto terkait temuan atau yang belum ditinjau tetap di server. Foto tidak pernah dihapus otomatis; file ZIP di server dibersihkan setelah 7 hari dan bisa dibuat ulang selama fotonya masih ada.</p>
<h3 id="a-sanksi">4.8 Sanksi &amp; SP</h3>
<div class="step"><div>
<ul><li><b>Rekomendasi sanksi</b> dihitung otomatis sesuai tangga sanksi (BR-19): ringan ke-1 → teguran lisan, ke-2 → teguran tertulis, ke-3 dalam satu periode → dihitung sedang (SP 1); sedang → SP 1; berat → SP 2 + potong gaji 10%; sangat berat → SP 3 (PHK); pelanggaran sedang/berat saat SP masih berlaku → SP naik satu tingkat; nilai periode kategori D → SP naik, C → teguran tertulis.</li>
<li>Setiap rekomendasi menampilkan <b>rincian pelanggaran</b>: tanggal dan jam kejadian, shift, poin yang berkurang, bukti, klarifikasi, dan alasan tingkat sanksinya. Klarifikasi yang belum diputuskan diberi peringatan; SP tetap bisa dicatat. Setelah dicatat, rincian tersimpan di tombol <b>Detail</b> dan terlihat oleh satpam di menu <b>Nilai</b>.</li>
<li><b>Catat SP / teguran</b>: satpam, tingkat, tanggal &amp; nomor surat (nomor wajib untuk SP), potong gaji (hanya dicatat; maksimal 50% per bulan), alasan, dan <b>scan surat bertanda tangan</b> (PDF/foto, boleh diunggah menyusul). Masa berlaku SP <b>6 bulan</b> dihitung otomatis. Satpam diberi tahu dan dapat melihat suratnya di menu <b>Nilai</b>.</li>
<li>Salah catat? <b>Batalkan</b> dengan alasan. Catatan tetap tersimpan sebagai jejak.</li></ul>
<div class="callout info"><b class="k">Keputusan tetap manual</b><span>Sistem hanya merekomendasikan. Keputusan, nomor, dan tanda tangan surat oleh manajemen; pemotongan gaji dilakukan di luar aplikasi.</span></div></div></div>

<h3>4.9 Di HP</h3>
<div class="step"><div><p>Panel yang sama dapat dipakai di HP: menu pindah ke bawah dan tabel berubah menjadi kartu.</p></div>
<div class="duo"><figure class="shot phone"><img loading="lazy" src="/assets/panduan/admin-hp.jpg" alt="Admin di HP"></figure><figure class="shot phone"><img loading="lazy" src="/assets/panduan/admin-hp-menu.jpg" alt="Menu admin di HP"></figure></div></div>
</section>

<section id="superadmin">
<h2>5. Panduan Superadmin — mengelola</h2>
<p class="lead">Menu <b>Pengguna</b>, <b>Rute &amp; Unit</b>, <b>Katalog Temuan</b>, dan <b>Pengaturan</b>.</p>

<h3>5.1 Pengguna — tambah, ubah, hapus</h3>
<div class="step"><div>
<ul><li><b>Cari</b> berdasarkan nama/username/nomor HP; saring menurut peran dan status.</li>
<li><b>Tambah pengguna</b>: nama, username (huruf kecil/angka/titik), HP (opsional), peran (<b>Satpam</b> atau <b>Superadmin</b>), password (satpam min. 6 karakter, Superadmin min. 8).</li>
<li>Klik <b>Kelola</b> pada baris untuk melihat detail dan semua aksi:
 <ul><li><b>Pasang / Ganti foto</b> (di bawah inisial) — foto profil dari galeri atau kamera (JPG/PNG/WebP, maks. 8 MB), otomatis dipotong persegi. Tampil di HP satpam dan panel admin. <b>Hapus foto</b> mengembalikan ke inisial nama. Hanya Superadmin yang bisa mengatur foto.</li>
 <li><b>Ubah data</b> — nama, username, HP, peran. Mengubah peran/username mencabut sesi pengguna itu.</li>
 <li><b>Ubah password</b> — mencabut sesi aktif. Berikan password baru langsung ke orangnya.</li>
 <li><b>Reset HP</b> — khusus satpam yang ganti/rusak HP; wajib alasan. Sesi di HP lama langsung berakhir.</li>
 <li><b>Buka kunci login</b> — bila terkunci karena salah password berkali-kali.</li>
 <li><b>Nonaktifkan / Aktifkan kembali</b> — akun nonaktif tidak bisa login.</li>
 <li><b>Hapus akun</b> — akun tak bisa dipakai lagi dan jadwal mendatangnya dibatalkan, tetapi <b>riwayat absensi, patroli, dan laporan tetap tersimpan</b> sebagai bukti.</li></ul></li></ul>
<div class="callout warn"><b class="k">Pengaman</b><span>Anda tidak bisa menghapus, menonaktifkan, atau mengubah peran <b>akun sendiri</b>, dan tidak bisa menyingkirkan <b>satu-satunya Superadmin aktif</b>.</span></div></div>
<div class="two"><figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-pengguna.jpg" alt="Daftar pengguna"></figure><figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-pengguna-detail.jpg" alt="Detail pengguna"></figure><figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-pengguna-form.jpg" alt="Form pengguna"></figure></div></div>

<h3 id="su-pengaturan">5.2 Pengaturan umum</h3>
<div class="step"><div>
<ul><li><b>Area absen (geofence)</b>: titik pusat (Pos 1) dan radius. Tekan <b>Pakai lokasi saya</b> saat berada di Pos 1, lalu Simpan. <b>Selama kosong, semua absen ditandai "di luar area".</b></li>
<li><b>Pengaturan dinamis</b>: batas waktu (patroli, laporan akhir, serah terima, cek kehadiran, sesi, dll.). Ubah angkanya, perubahan langsung berlaku tanpa pemrograman. Setiap perubahan tercatat (nilai lama dan baru).</li>
<li><b>Masa adaptasi</b> (<code>penilaian.masa_adaptasi_sampai</code>): pilih tanggal berakhirnya masa adaptasi (default PRD: 7 hari setelah Tahap 1 live). Selama masa itu, temuan hanya dicatat tanpa mengurangi poin (berlaku saat Tahap 2 aktif).</li></ul></div>
<figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-pengaturan.jpg" alt="Pengaturan"></figure></div>

<h3 id="su-cek">5.3 Cek kehadiran acak per shift</h3>
<div class="step"><div>
<p>Di bagian bawah <b>Pengaturan</b>, kartu <b>Cek kehadiran acak</b> mengatur tiap shift (Pagi, Malam, Long):</p>
<ul><li><b>Aktif</b> — hidup/matikan cek acak untuk shift itu.</li><li><b>Maks per shift</b> — jumlah cek (default PRD: 2). Isi 0 untuk tidak ada.</li><li><b>Rentang</b> — dari menit ke berapa sejak awal shift sampai menit ke berapa cek boleh muncul, dan <b>jarak minimal</b> antar cek.</li></ul>
<div class="callout info"><b class="k">Kapan berlaku?</b><span>Jam acak dibuat saat petugas <b>absen masuk</b>, jadi perubahan berlaku untuk <b>shift yang belum dimulai</b>. Batas waktu menjawab (default 10 menit) berlaku untuk cek acak maupun manual, dan diatur di daftar pengaturan dinamis (<code>cek_kehadiran.batas_respons_menit</code>).</span></div></div>
<figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-pengaturan-cek.jpg" alt="Aturan cek acak"></figure></div>

<h3 id="su-rute">5.4 Rute patroli &amp; daftar unit</h3>
<div class="step"><div>
<p>Menu <b>Inventaris Pos</b> berisi daftar barang tiap pos (nama + jumlah standar). <b>Jumlah hanya diatur di sini</b>; satpam tidak mengisi angka, cukup mencocokkan. Tambah, ubah, nonaktifkan, hapus, atau geser urutannya. Daftar ini yang dicek satpam di Laporan Akhir setiap pergantian shift.</p>
<p>Menu <b>Rute &amp; Unit</b> berisi titik foto wajib tiap pos, <b>berurutan sesuai rute jalan kaki</b>. Setiap unit (A1, B12A, dst.) adalah satu titik "tampak depan".</p>
<ul><li><b>Geser</b> (panah naik/turun) untuk menyusun ulang urutan. Satpam akan difoto mengikuti urutan ini.</li>
<li><b>Tambah titik</b>: pilih jenis (tampak depan unit, area, perimeter luar, swafoto), isi kode unit atau nama. Titik baru masuk di akhir rute, lalu geser ke tempatnya.</li>
<li><b>Ubah</b>: ganti nama atau kode unit (mengganti kode berlaku di seluruh riwayat foto unit).</li>
<li><b>Nonaktifkan</b>: titik dilewati di patroli berikutnya tetapi riwayatnya utuh. <b>Hapus</b> hanya untuk titik yang belum pernah dipakai; yang sudah punya riwayat hanya bisa dinonaktifkan.</li></ul>
<div class="callout warn"><b class="k">Berlaku kapan?</b><span>Mulai <b>patroli berikutnya</b>. Patroli yang sedang berjalan memakai daftar titik saat dimulai, sehingga tidak berubah di tengah jalan. Aturan PRD: 13 titik per pos; sistem tidak memaksa angka itu, jadi periksa jumlah titik aktif di judul tiap pos.</span></div></div>
<div class="two"><figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-rute.jpg" alt="Rute dan unit"></figure><figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-rute-form.jpg" alt="Tambah titik"></figure></div></div>

<h3 id="su-katalog">5.5 Katalog temuan &amp; poin</h3>
<div class="step"><div>
<p>Menu <b>Katalog Temuan</b> memuat 20 jenis temuan (T-01 sampai T-20) beserta <b>poin pengurang</b>, tingkat (ringan/sedang/berat), dan aspek penilaian (A–E).</p>
<ul><li>Klik <b>Ubah</b> pada baris: ganti poin, tingkat, aspek, atau nonaktifkan jenis temuan. Alasan perubahan bisa ditulis dan tercatat di audit.</li>
<li>Tanda <span class="pill warn">USULAN</span> berarti angka itu belum dikonfirmasi Product Owner (PRD §15.1: T-07, T-08, T-12, T-13, T-20). Setelah disetujui, centang <b>Sudah dikonfirmasi Product Owner</b> agar tandanya hilang.</li></ul>
<div class="callout info"><b class="k">Catatan</b><span>Katalog sudah sesuai PRD §13.3. Perubahan poin berlaku untuk <b>temuan baru</b>; temuan lama menyimpan poin saat dicatat.</span></div></div>
<div class="two"><figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-katalog.jpg" alt="Katalog temuan"></figure><figure class="shot wide"><img loading="lazy" src="/assets/panduan/admin-katalog-form.jpg" alt="Ubah poin"></figure></div></div>
</section>

<section id="aturan">
<h2>6. Aturan yang dijaga sistem</h2>
<p>Satpam tidak bisa melompati aturan ini, apa pun yang ditekan:</p>
<div class="tw"><table class="gl">
<tr><th>Aturan</th><th>Dampak sehari-hari</th></tr>
<tr><td>Patroli sesuai jam</td><td>Tombol MULAI PATROLI hanya muncul di jam patroli; tanpa izin rekan dan tanpa urutan Pos 1/Pos 2.</td></tr>
<tr><td>Patroli harus lengkap</td><td>13 foto wajib; tombol selesai terkunci. ADA TEMUAN wajib narasi ≥ 20 karakter + foto.</td></tr>
<tr><td>Foto hanya dari kamera</td><td>Tidak ada pilihan galeri. Cap waktu memakai jam server, bukan jam HP.</td></tr>
<tr><td>Laporan final</td><td>Tidak bisa diedit/dihapus; koreksi lewat catatan tambahan bertanda waktu.</td></tr>
<tr><td>Absen pulang sesuai jadwal</td><td>Terbuka otomatis saat jam shift selesai (lebih awal hanya bila Laporan Akhir terkirim dan pengganti sudah datang). Laporan Akhir yang tidak dikirim tercatat sebagai temuan. Lupa absen pulang → shift ditutup otomatis 2 jam kemudian.</td></tr>
<tr><td>Satu akun satu HP <i>(bisa dimatikan sementara)</i></td><td>Bila aktif: login dari HP lain ditolak sampai di-reset Superadmin. Saklar: Pengaturan → <code>keamanan.kunci_perangkat</code>.</td></tr>
<tr><td>Lokasi tidak wajib</td><td>Absen &amp; cek kehadiran di mana pun tetap tercatat biasa; lokasi + foto bisa dilihat Superadmin di <b>Detail</b>.</td></tr>
</table></div>
<h3>Angka-angka penting (bisa diubah Superadmin)</h3>
<div class="jam"><span class="pill info">Absen terbuka H-60 menit</span><span class="pill info">Tepat waktu s.d. jam mulai shift</span><span class="pill info">Terlambat ringan ≤ 15 menit</span><span class="pill info">Batas kirim laporan 60 menit</span><span class="pill info">Laporan akhir dibuka H-60 menit</span><span class="pill info">Patroli maks 30 menit</span><span class="pill info">Patroli &lt; 10 menit ditandai</span><span class="pill info">Cek kehadiran 10 menit</span><span class="pill info">Serah terima diingatkan 15 menit</span><span class="pill info">Sesi 30 hari · password ulang idle 12 jam</span></div>
</section>

<section id="faq">
<h2>7. Pertanyaan &amp; masalah umum</h2>
<details class="faq"><summary>Tombol ABSEN MASUK tidak muncul.</summary><p>Tombol baru muncul 60 menit sebelum jam shift. Pastikan Superadmin sudah mengisi jadwal Anda untuk hari ini (menu Jadwal Saya).</p></details>
<details class="faq"><summary>Muncul "Perangkat ini tidak terdaftar" / login ditolak di HP baru.</summary><p>Kunci perangkat sedang aktif dan akun terikat ke HP pertama. Minta Superadmin menekan <b>Reset HP</b> pada akun Anda, lalu login lagi di HP baru. (Selama pengembangan kunci ini dimatikan.)</p></details>
<details class="faq"><summary>Tidak ada tombol sama sekali.</summary><p>Berarti tidak ada tugas saat ini: <b>jaga pos</b>. Layar menunjukkan jam tugas berikutnya dan hitung mundurnya. Tombol akan muncul sendiri.</p></details>
<details class="faq"><summary>Absen pulang terkunci.</summary><p>Sebelum jam shift selesai, absen pulang hanya terbuka bila Laporan Akhir sudah terkirim <b>dan</b> pengganti sudah datang. Tepat jam shift selesai, tombol terbuka otomatis. Tidak perlu menghubungi Superadmin.</p></details>
<details class="faq"><summary>Layar merah CEK KEHADIRAN tidak mau hilang.</summary><p>Memang harus dijawab: tekan AMBIL SWAFOTO, ambil foto, Pakai foto. Layar hilang bila sudah direspons atau waktu 10 menit habis.</p></details>
<details class="faq"><summary>Kamera tidak terbuka / "Izin kamera ditolak".</summary><p>Ketuk ikon gembok di kiri alamat Chrome → Izin → Kamera/Lokasi → Izinkan, lalu muat ulang. Kamera hanya bekerja di alamat berawalan <b>https://</b>.</p></details>
<details class="faq"><summary>Saya salah menulis laporan. Bisa diubah?</summary><p>Tidak. Laporan final. Tambahkan <b>catatan tambahan</b> untuk mengoreksi; isi asli tetap tersimpan sebagai bukti.</p></details>
<details class="faq"><summary>Notifikasi tidak muncul di HP.</summary><p>Di <b>Android</b>: buka lewat Chrome, tekan <b>Aktifkan notifikasi</b> di Pengaturan aplikasi. Di <b>iPhone</b>: Chrome tidak mendukung notifikasi; buka alamat aplikasi di <b>Safari</b> → <b>Bagikan</b> → <b>Tambahkan ke Layar Utama</b>, lalu buka dari ikon itu (iOS 16.4 ke atas).</p></details>
<details class="faq"><summary>Tidak ada sinyal.</summary><p><b>Foto patroli, laporan patroli, dan Lapor Kendala tetap bisa diisi.</b> Data disimpan di HP. Beranda menampilkan "X data tersimpan di HP", lalu data dikirim otomatis saat sinyal kembali (atau tekan <b>Kirim sekarang</b>). Data itu ditandai <b>tertunda</b> beserta selisih waktunya, dan jam yang dipakai adalah jam saat Anda mengisinya. <b>Absen masuk/pulang, mulai patroli, laporan akhir, dan cek kehadiran tetap butuh sinyal</b>: pindah ke tempat bersinyal / wifi pos. Jangan menghapus data Chrome selama masih ada data tersimpan. Data yang tertunda lebih dari 4 jam tidak diterima otomatis, jadi laporkan lewat Kendala.</p></details>
<details class="faq"><summary>Akun terkunci.</summary><p>Salah password 5 kali mengunci 15 menit. Tunggu, atau minta Superadmin menekan <b>Buka kunci login</b>.</p></details>
<details class="faq"><summary>Daftar unit atau urutan foto patroli tidak sesuai jalan kaki sebenarnya.</summary><p>Superadmin membuka <b>Rute &amp; Unit</b>, lalu menggeser atau mengubah titik. Berlaku mulai patroli berikutnya.</p></details>
<details class="faq"><summary>Pos 2 tampil KOSONG dan ada laporan "Belum masuk".</summary><p>Pos 2 belum dijaga (mis. hanya 2 satpam). Isi jadwal shift Long untuk Pos 2 agar laporannya terisi.</p></details>
</section>

<section id="belum">
<h2>8. Yang belum ada</h2>
<p>Supaya tidak ada salah harap, berikut yang <b>belum</b> aktif:</p>
<ul>
<li><b>Kartu penilaian PDF</b> per satpam (cetak). Sementara itu pakai <b>Ekspor Excel</b> di Penilaian Kinerja, atau cetak halaman rincian nilai dari browser.</li>
<li><b>Mode sinyal lemah</b> belum mencakup absen masuk/pulang, mulai patroli, laporan akhir/serah terima, dan cek kehadiran (sengaja: butuh waktu &amp; lokasi saat itu juga).</li>
<li><b>Versi 1.1</b>: modul paket (terima/serahkan), log buka pintu kamar, dan laporan kejadian. Sementara itu paket tetap di Buku Paket kertas; buka pintu dan kejadian tetap lewat WhatsApp. Instruksi khusus &amp; darurat juga tetap lewat WhatsApp.</li>
</ul>
</section>

<section id="lampiran">
<h2>9. Lampiran</h2>
<h3>Akun uji coba</h3>
<div class="tw"><table class="gl"><tr><th>Peran</th><th>Username</th><th>Password</th></tr>
<tr><td>Superadmin</td><td>superadmin, admin1</td><td><i>diberikan terpisah</i></td></tr>
<tr><td>Satpam (jadwal resmi Desember 2026)</td><td>erwin, robby, juan, ilham, yudi</td><td><i>diberikan terpisah oleh Superadmin</i></td></tr>
</table></div>
<div class="callout bad"><b class="k">Ganti sebelum dipakai</b><span>Ini hanya akun contoh. Ganti semua password lewat <b>Pengguna → Kelola → Ubah password</b> sebelum satpam memakai sistem sungguhan.</span></div>
<h3>Tentang data uji</h3>
<p>Data contoh lama sudah dihapus. Yang ada: jadwal resmi <b>Desember 2026</b> sesuai dokumen jadwal, ditambah <b>jadwal uji 26–30 November</b> untuk mencoba alur. Langkah uji lengkap ada di <code>docs/02-test-case-uji-fungsional.md</code>. Koordinat Pos 1 masih <b>fiktif</b> — isi lewat Pengaturan → Pakai lokasi saya.</p>
<h3>Di mana mengatur butir PRD §15.1?</h3>
<div class="tw"><table class="gl"><tr><th>No</th><th>Hal</th><th>Dimana diatur</th></tr>
<tr><td>1–3, 9</td><td>Poin T-07, T-08, T-12, T-13, T-20</td><td><b>Katalog Temuan</b> (tanda USULAN → dikonfirmasi)</td></tr>
<tr><td>4</td><td>Batas mangkir (2 jam)</td><td><b>Pengaturan</b> → <code>absen.mangkir_jam_setelah_mulai</code></td></tr>
<tr><td>5</td><td>Patroli &lt; 10 menit ditandai</td><td><b>Pengaturan</b> → <code>patroli.min_menit_tinjau</code></td></tr>
<tr><td>6</td><td>Radius &amp; titik pusat</td><td><b>Pengaturan</b> → Area absen</td></tr>
<tr><td>7</td><td>Daftar unit &amp; urutan rute</td><td><b>Rute &amp; Unit</b></td></tr>
<tr><td>8</td><td>Masa adaptasi</td><td><b>Pengaturan</b> → <code>penilaian.masa_adaptasi_sampai</code> (tanggal)</td></tr>
<tr><td>9</td><td>Maks cek kehadiran per shift</td><td><b>Pengaturan</b> → Cek kehadiran acak</td></tr></table></div>
<h3>Sebelum dipakai sungguhan (daftar periksa)</h3>
<ol><li>Jadwal <b>Desember 2026</b> (Pak Erwin, Robby, Juan, Ilham, Yudi) sudah dimasukkan sesuai dokumen jadwal; periksa di menu <b>Jadwal</b>.</li><li><b>Nyalakan kunci perangkat</b> (Pengaturan → <code>keamanan.kunci_perangkat</code> → Aktif).</li><li>Periksa koordinat &amp; radius Pos 1 (sudah diisi dari Google Maps: −6.5674757, 106.7299187, radius 150 m). Bila absen di pos masih "di luar area", tekan Pengaturan → Pakai lokasi saya saat berdiri di Pos 1.</li><li>Periksa <b>Rute &amp; Unit</b>: daftar unit dan urutan rute sesuai jalan kaki; konfirmasi nilai poin di <b>Katalog Temuan</b>.</li><li>Buat akun satpam asli; hapus akun contoh; ganti semua password.</li><li>Isi jadwal bulan berjalan.</li><li>Pasang di HP satpam dan latih 1 jam (izin kamera/lokasi/notifikasi, pengaturan baterai, 5 langkah alur).</li><li>Pakai alamat <b>https://</b> (kamera, GPS, dan notifikasi tidak jalan tanpa itu).</li><li>Uji coba 1 hari bersama seluruh satpam sebelum menggantikan WhatsApp.</li></ol>
</section>

</main></div></div>
</body>
</html>
