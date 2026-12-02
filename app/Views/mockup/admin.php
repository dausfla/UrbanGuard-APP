<!doctype html>
<html lang="id">
<head>
<?= view('partials_head') ?>
<meta name="robots" content="noindex">
<title>Mockup Panel Superadmin</title>
<style>
/* ===== Mockup panel Superadmin — monokrom, terang & gelap mengikuti ug_tema ===== */
html[data-theme=light] .mk{
  --bg:#e9e9ec;--panel:#f6f6f7;--card:#fff;--card2:#f3f3f5;--line:#e3e3e7;--line2:#d4d4da;
  --text:#121214;--muted:#6a6a73;--faint:#a0a0a8;--pri:#121214;--pri-t:#fff;--bar:#121214;--bar2:#cfcfd5;
  --ok:#17784f;--ok-bg:#e3f3ea;--warn:#9a5a00;--warn-bg:#fbefdc;--bad:#b42d27;--bad-bg:#fbe6e4;--shadow:0 1px 2px rgba(0,0,0,.04),0 8px 24px -12px rgba(0,0,0,.12);
}
html[data-theme=dark] .mk{
  --bg:#09090b;--panel:#111113;--card:#17171a;--card2:#1e1e22;--line:rgba(255,255,255,.07);--line2:rgba(255,255,255,.12);
  --text:#f3f3f4;--muted:#8d8d96;--faint:#5b5b63;--pri:#f3f3f4;--pri-t:#0b0b0c;--bar:#f3f3f4;--bar2:#3a3a41;
  --ok:#5fd09a;--ok-bg:rgba(95,208,154,.12);--warn:#f0b35a;--warn-bg:rgba(240,179,90,.12);--bad:#ff7b72;--bad-bg:rgba(255,123,114,.12);--shadow:none;
}
html,body.mk{background:var(--bg)}
.mk{color:var(--text);font-feature-settings:"tnum" 1;letter-spacing:-.005em}
.mk *{box-sizing:border-box}
.mk button{font:inherit;color:inherit;cursor:pointer}
.mk .i{width:18px;height:18px;flex:0 0 auto}
.mk-app{display:grid;grid-template-columns:248px minmax(0,1fr);gap:14px;min-height:100vh;padding:14px}
/* sidebar */
.mk-side{background:var(--panel);border:1px solid var(--line);border-radius:22px;padding:16px 12px;display:flex;flex-direction:column;gap:4px;position:sticky;top:14px;height:calc(100vh - 28px)}
.mk-me{display:flex;align-items:center;gap:10px;padding:10px;border:1px solid var(--line);border-radius:16px;background:var(--card);margin-bottom:14px}
.mk-av{width:38px;height:38px;border-radius:50%;display:grid;place-items:center;font-weight:700;font-size:.82rem;background:var(--card2);border:1px solid var(--line2);flex:0 0 auto}
.mk-me b{display:block;font-size:.92rem}.mk-me small{color:var(--muted);font-size:.78rem;display:flex;align-items:center;gap:6px}
.mk-tag{font-style:normal;font-size:.66rem;font-weight:700;padding:1px 7px;border-radius:99px;background:var(--pri);color:var(--pri-t)}
.mk-lbl{font-size:.68rem;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--faint);padding:12px 10px 6px}
.mk-nav a{display:flex;align-items:center;gap:11px;padding:10px 11px;border-radius:12px;color:var(--muted);text-decoration:none;font-size:.92rem;font-weight:500;border:1px solid transparent;min-height:42px}
.mk-nav a:hover{color:var(--text);background:var(--card2)}
.mk-nav a.on{color:var(--text);background:var(--card);border-color:var(--line2);box-shadow:var(--shadow)}
.mk-nav .n{margin-left:auto;font-size:.7rem;font-weight:700;min-width:22px;height:20px;padding:0 6px;border-radius:99px;display:grid;place-items:center;background:var(--pri);color:var(--pri-t)}
.mk-side .grow{flex:1}
.mk-remind{border:1px solid var(--line);background:var(--card);border-radius:18px;padding:14px;display:flex;flex-direction:column;gap:8px}
.mk-remind small{color:var(--muted);font-size:.78rem;line-height:1.35}
.mk-remind b{font-size:.95rem}
/* main */
.mk-main{background:var(--panel);border:1px solid var(--line);border-radius:22px;min-width:0;display:flex;flex-direction:column}
.mk-top{display:flex;align-items:center;gap:10px;padding:14px 20px;border-bottom:1px solid var(--line)}
.mk-crumb{color:var(--muted);font-size:.9rem}.mk-crumb b{color:var(--text);font-weight:600}
.mk-tools{margin-left:auto;display:flex;align-items:center;gap:8px}
.mk-search{display:flex;align-items:center;gap:8px;height:40px;padding:0 12px;border:1px solid var(--line2);border-radius:12px;background:var(--card);color:var(--muted);width:240px}
.mk-search input{border:0;outline:0;background:transparent;color:var(--text);font:inherit;font-size:.88rem;width:100%;min-height:0;padding:0}
.mk-ic{width:40px;height:40px;border-radius:12px;border:1px solid var(--line2);background:var(--card);display:grid;place-items:center;position:relative}
.mk-ic .dot{position:absolute;top:9px;right:10px;width:7px;height:7px;border-radius:50%;background:var(--bad);border:2px solid var(--card)}
.mk-btn{height:40px;padding:0 16px;border-radius:12px;border:1px solid var(--line2);background:var(--card);font-weight:600;font-size:.88rem;display:inline-flex;align-items:center;gap:8px;white-space:nowrap}
.mk-btn.pri{background:var(--pri);color:var(--pri-t);border-color:var(--pri)}
.mk-btn.sm{height:34px;padding:0 12px;font-size:.82rem;border-radius:10px}
.mk-body{padding:22px 20px 28px;display:flex;flex-direction:column;gap:18px}
.mk-hello h1{margin:0;font-size:1.9rem;font-weight:600;letter-spacing:-.02em}
.mk-hello p{margin:6px 0 0;color:var(--muted)}
.mk-grid{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,1fr) 320px;gap:14px}
.span-2{grid-column:span 2}.span-3{grid-column:1/-1}
.mk-card{background:var(--card);border:1px solid var(--line);border-radius:20px;padding:18px;box-shadow:var(--shadow);min-width:0}
.mk-h{display:flex;align-items:center;gap:10px;margin-bottom:14px}
.mk-h h2{margin:0;font-size:1.05rem;font-weight:600}
.mk-h .sub{color:var(--muted);font-size:.82rem}
.mk-h .r{margin-left:auto;display:flex;gap:6px;align-items:center}
.mk-seg{display:flex;gap:2px;padding:3px;border-radius:12px;background:var(--card2);border:1px solid var(--line);overflow-x:auto;scrollbar-width:none}
.mk-seg button{border:0;background:transparent;color:var(--muted);font-size:.8rem;font-weight:600;padding:6px 10px;border-radius:9px;white-space:nowrap;min-height:30px}
.mk-seg button.on{background:var(--card);color:var(--text);box-shadow:0 1px 2px rgba(0,0,0,.12)}
html[data-theme=dark] .mk-seg button.on{background:var(--line2)}
/* inbox */
.mk-row{display:flex;align-items:center;gap:12px;padding:11px 12px;border:1px solid var(--line);border-radius:14px;background:var(--card2);transition:opacity .25s,transform .25s}
.mk-row+.mk-row{margin-top:8px}
.mk-row.pergi{opacity:0;transform:translateX(12px)}
.mk-row .t{min-width:0;flex:1}.mk-row .t b{font-size:.9rem;font-weight:600;display:block}
.mk-row .t span{color:var(--muted);font-size:.8rem;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.mk-type{font-size:.68rem;font-weight:700;padding:3px 8px;border-radius:99px;white-space:nowrap;text-transform:uppercase;letter-spacing:.04em}
.mk-type.tinjau{background:var(--warn-bg);color:var(--warn)}.mk-type.klar{background:var(--card);color:var(--text);border:1px solid var(--line2)}
.mk-type.sp{background:var(--bad-bg);color:var(--bad)}.mk-type.kendala{background:var(--card);color:var(--muted);border:1px solid var(--line2)}
.mk-act{display:flex;gap:6px}
.mk-empty{text-align:center;color:var(--muted);padding:26px 0 10px;font-size:.92rem}
/* bertugas */
.mk-duty{display:flex;flex-direction:column;gap:10px}
.mk-grid .duty{align-self:start}
.mk-person{display:flex;align-items:center;gap:11px;padding:11px;border:1px solid var(--line);border-radius:14px;background:var(--card2)}
.mk-person .t{flex:1;min-width:0}.mk-person b{font-size:.9rem;font-weight:600;display:block}.mk-person small{color:var(--muted);font-size:.78rem}
.mk-st{font-size:.72rem;font-weight:700;padding:4px 9px;border-radius:99px;white-space:nowrap}
.mk-st.jaga{background:var(--ok-bg);color:var(--ok)}.mk-st.patroli{background:var(--pri);color:var(--pri-t)}
.mk-next{display:flex;justify-content:space-between;align-items:center;font-size:.84rem;color:var(--muted);padding:4px 2px 0}
.mk-next b{color:var(--text);font-weight:600}
/* grafik */
.mk-legend{display:flex;gap:14px;color:var(--muted);font-size:.78rem;margin:-4px 0 14px}
.mk-legend i{display:inline-block;width:10px;height:6px;border-radius:3px;margin-right:6px;vertical-align:middle}
.mk-bars{display:grid;grid-template-columns:repeat(7,1fr);gap:10px;height:150px;align-items:end;border-bottom:1px dashed var(--line2);padding-bottom:2px}
.mk-day{display:flex;gap:4px;align-items:flex-end;justify-content:center;height:100%}
.mk-day i{width:12px;border-radius:5px 5px 2px 2px;display:block}
.mk-day i.a{background:linear-gradient(180deg,var(--bar) 0%,color-mix(in srgb,var(--bar) 25%,transparent) 100%)}
.mk-day i.b{background:var(--bar2)}
.mk-days{display:grid;grid-template-columns:repeat(7,1fr);gap:10px;color:var(--faint);font-size:.74rem;text-align:center;margin-top:8px}
.mk-big{display:flex;align-items:baseline;gap:8px;margin-top:16px;padding-top:14px;border-top:1px solid var(--line)}
.mk-big b{font-size:2rem;font-weight:500;letter-spacing:-.03em}.mk-big small{color:var(--muted)}
.mk-delta{margin-left:auto;font-size:.76rem;font-weight:700;padding:3px 8px;border-radius:99px;background:var(--card2);border:1px solid var(--line2)}
/* ringkasan */
.mk-kpis{display:grid;gap:10px}
.mk-kpi{padding:13px 14px;border:1px solid var(--line);border-radius:14px;background:var(--card2);display:flex;align-items:center;gap:12px}
.mk-kpi .t{flex:1}.mk-kpi small{color:var(--muted);font-size:.78rem;display:block}.mk-kpi b{font-size:1.35rem;font-weight:600;letter-spacing:-.02em}
.mk-ring{--p:0;width:44px;height:44px;border-radius:50%;background:conic-gradient(var(--bar) calc(var(--p)*1%),var(--bar2) 0);display:grid;place-items:center;flex:0 0 auto}
.mk-ring::after{content:"";width:34px;height:34px;border-radius:50%;background:var(--card2)}
/* terbaik */
.mk-best{display:flex;flex-direction:column;gap:12px}
.mk-best .top{display:flex;justify-content:space-between;align-items:flex-start}
.mk-best .av{width:52px;height:52px;border-radius:16px;font-size:1rem;font-weight:700;display:grid;place-items:center;border:1px solid var(--line2);background:var(--card2)}
.mk-best h3{margin:0;font-size:1.35rem;font-weight:600}.mk-best h3 span{color:var(--faint);font-weight:500}
.mk-best .kv{display:flex;justify-content:space-between;font-size:.88rem;color:var(--muted)}.mk-best .kv b{color:var(--text);font-weight:600}
.mk-best .btns{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:auto}
/* tabel nilai */
.mk-tbl{width:100%;border-collapse:collapse;font-size:.88rem}
.mk-tbl th{text-align:left;font-weight:500;color:var(--muted);font-size:.78rem;padding:8px 10px;border-bottom:1px solid var(--line)}
.mk-tbl td{padding:12px 10px;border-bottom:1px solid var(--line);vertical-align:middle}
.mk-tbl tr:last-child td{border-bottom:0}
.mk-who{display:flex;align-items:center;gap:10px}.mk-who .mk-av{width:32px;height:32px;font-size:.72rem}
.mk-who small{color:var(--muted);display:block;font-size:.76rem}
.mk-score{font-weight:700;font-size:.82rem;padding:4px 10px;border-radius:99px;border:1px solid var(--line2);display:inline-block;min-width:48px;text-align:center}
.mk-score.full{background:var(--pri);color:var(--pri-t);border-color:var(--pri)}
.mk-kat{font-weight:700;font-size:.78rem;width:26px;height:26px;border-radius:8px;display:inline-grid;place-items:center}
.mk-kat.A{background:var(--ok-bg);color:var(--ok)}.mk-kat.B{background:var(--card2);color:var(--text);border:1px solid var(--line2)}.mk-kat.C{background:var(--warn-bg);color:var(--warn)}.mk-kat.D{background:var(--bad-bg);color:var(--bad)}
.mk-asp{display:flex;gap:3px;align-items:flex-end;height:22px}
.mk-asp i{width:7px;border-radius:2px;background:var(--bar2);position:relative;height:22px;overflow:hidden}
.mk-asp i::after{content:"";position:absolute;left:0;right:0;bottom:0;height:calc(var(--v)*1%);background:var(--bar)}
.mk-spark{width:96px;height:28px;display:block}
.mk-spark path{fill:none;stroke:var(--text);stroke-width:1.6;stroke-linecap:round}
.mk-tbl .act{text-align:right;white-space:nowrap}
.mk-link{border:0;background:none;color:var(--text);font-weight:600;font-size:.84rem;padding:6px 8px;border-radius:8px}
.mk-link:hover{background:var(--card2)}
.mk-tblwrap{overflow-x:auto;margin:0 -6px}
/* nav HP */
.mk-tab{display:none}
.mk-note{position:fixed;right:16px;bottom:16px;font-size:.72rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;padding:6px 10px;border-radius:99px;background:var(--card);border:1px solid var(--line2);color:var(--muted);z-index:20}
@media(max-width:1200px){.mk-grid{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}.mk-grid .duty{grid-column:span 2}.mk-best{grid-column:span 2}}
@media(max-width:900px){
  .mk-app{grid-template-columns:1fr;padding:0;gap:0}
  .mk-side{display:none}
  .mk-main{border:0;border-radius:0;background:var(--bg)}
  .mk-top{padding:12px 16px;position:sticky;top:0;background:var(--bg);z-index:10}
  .mk-search,.mk-tools .pri{display:none}
  .mk-body{padding:16px 16px 100px}
  .mk-grid{grid-template-columns:1fr}.span-2,.mk-grid .duty,.mk-best{grid-column:auto}
  .mk-hello h1{font-size:1.5rem}
  .mk-row{flex-wrap:wrap}.mk-row .mk-act{width:100%}.mk-row .mk-act .mk-btn{flex:1;justify-content:center;height:40px}
  .mk-tab{display:grid;grid-template-columns:repeat(5,1fr);position:fixed;left:12px;right:12px;bottom:12px;background:var(--card);border:1px solid var(--line2);border-radius:20px;padding:6px;z-index:30;box-shadow:0 10px 30px -10px rgba(0,0,0,.35)}
  .mk-tab a{display:flex;flex-direction:column;align-items:center;gap:3px;padding:8px 0;border-radius:14px;color:var(--muted);text-decoration:none;font-size:.68rem;font-weight:600;min-height:48px;justify-content:center}
  .mk-tab a.on{color:var(--pri-t);background:var(--pri)}
  .mk-note{bottom:88px}
  .mk-tbl .hide-m{display:none}
  .mk-h .sub.hide-m{display:none}
  .mk-who small{white-space:nowrap}
}
</style>
</head>
<body class="mk">
<?= view('partials_icons') ?>
<div class="mk-app">
  <aside class="mk-side" aria-label="Navigasi">
    <div class="mk-me"><span class="mk-av">GM</span><div><b>Superadmin</b><small>Casa Nawasena <em class="mk-tag">GM</em></small></div></div>
    <div class="mk-lbl">Menu</div>
    <nav class="mk-nav">
      <a href="#" class="on"><svg class="i"><use href="#i-grid"/></svg>Beranda<span class="n" data-jml>6</span></a>
      <a href="#"><svg class="i"><use href="#i-award"/></svg>Kinerja</a>
      <a href="#"><svg class="i"><use href="#i-image"/></svg>Bukti</a>
      <a href="#"><svg class="i"><use href="#i-users"/></svg>Tim</a>
    </nav>
    <div class="mk-lbl">Lainnya</div>
    <nav class="mk-nav">
      <a href="#"><svg class="i"><use href="#i-sliders"/></svg>Atur</a>
      <a href="/panduan"><svg class="i"><use href="#i-file"/></svg>Panduan</a>
    </nav>
    <div class="grow"></div>
    <div class="mk-remind"><b>Tutup buku</b><small>Periode 26 Nov – 25 Des berakhir dalam 26 hari. Pastikan klarifikasi sudah diputuskan.</small><button class="mk-btn sm">Lihat penilaian</button></div>
  </aside>

  <main class="mk-main">
    <header class="mk-top">
      <div class="mk-crumb">Beranda / <b>Ringkasan</b></div>
      <div class="mk-tools">
        <label class="mk-search"><svg class="i"><use href="#i-search"/></svg><input type="search" placeholder="Cari satpam atau menu" aria-label="Cari"></label>
        <button class="mk-ic" aria-label="Notifikasi"><svg class="i"><use href="#i-bell"/></svg><span class="dot"></span></button>
        <button class="mk-ic" id="tema" aria-label="Ganti tampilan"><svg class="i"><use href="#i-sun"/></svg></button>
        <button class="mk-btn pri"><svg class="i"><use href="#i-pin"/></svg>Picu cek kehadiran</button>
      </div>
    </header>

    <div class="mk-body">
      <div class="mk-hello"><h1>Selamat siang, Pak GM</h1><p>Minggu, 29 November · 2 petugas bertugas · <span data-jml-teks>6 hal perlu dicek</span></p></div>

      <div class="mk-grid">
        <!-- Perlu tindakan -->
        <section class="mk-card span-2" aria-label="Perlu tindakan">
          <div class="mk-h"><h2>Perlu tindakan</h2><span class="sub" data-jml-sub>6 item</span>
            <div class="r"><button class="mk-btn sm" id="terimaSemua"><svg class="i"><use href="#i-check"/></svg>Terima yang wajar</button></div></div>
          <div class="mk-seg" role="tablist" style="margin-bottom:12px">
            <button class="on" data-f="semua">Semua</button><button data-f="tinjau">Tinjauan</button><button data-f="klar">Klarifikasi</button><button data-f="sp">SP</button><button data-f="kendala">Kendala</button>
          </div>
          <div id="inbox">
            <div class="mk-row" data-t="tinjau" data-wajar><span class="mk-type tinjau">Tinjauan</span><div class="t"><b>Ilham · absen 62 m di luar area</b><span>Masuk 07.48 · GPS ±40 m</span></div><div class="mk-act"><button class="mk-btn sm" data-ok>Terima</button><button class="mk-btn sm">Jadikan temuan</button></div></div>
            <div class="mk-row" data-t="tinjau"><span class="mk-type tinjau">Tinjauan</span><div class="t"><b>Robby · patroli 7 menit</b><span>Pos 1, 02.00 · 13 foto lengkap</span></div><div class="mk-act"><button class="mk-btn sm">Lihat foto</button><button class="mk-btn sm" data-ok>Terima</button></div></div>
            <div class="mk-row" data-t="tinjau" data-wajar><span class="mk-type tinjau">Tinjauan</span><div class="t"><b>Juan · laporan tanpa sinyal</b><span>Dibuat 14.24 di HP, diterima 15.20</span></div><div class="mk-act"><button class="mk-btn sm" data-ok>Terima</button><button class="mk-btn sm">Jadikan T-05</button></div></div>
            <div class="mk-row" data-t="klar"><span class="mk-type klar">Klarifikasi</span><div class="t"><b>Yudi · T-20 tidak merespons cek</b><span>“HP mati, baterai habis saat patroli.”</span></div><div class="mk-act"><button class="mk-btn sm" data-ok>Batalkan poin</button><button class="mk-btn sm" data-ok>Tetap</button></div></div>
            <div class="mk-row" data-t="sp"><span class="mk-type sp">Rekomendasi</span><div class="t"><b>Erwin · SP 1</b><span>Ringan ke-3 periode ini → dihitung sedang</span></div><div class="mk-act"><button class="mk-btn sm pri">Catat SP</button><button class="mk-btn sm" data-ok>Abaikan</button></div></div>
            <div class="mk-row" data-t="kendala"><span class="mk-type kendala">Kendala</span><div class="t"><b>Robby · sinyal hilang di belakang B9</b><span>02.30 · tertunda 3 jam</span></div><div class="mk-act"><button class="mk-btn sm" data-ok>Tandai dibaca</button></div></div>
          </div>
          <div class="mk-empty" id="kosong" hidden>Semua beres. Tidak ada yang perlu dicek.</div>
        </section>

        <!-- Bertugas sekarang -->
        <section class="mk-card duty" aria-label="Bertugas sekarang">
          <div class="mk-h"><h2>Bertugas sekarang</h2><div class="r"><span class="sub">Shift P &amp; L</span></div></div>
          <div class="mk-duty">
            <div class="mk-person"><span class="mk-av">IL</span><div class="t"><b>Ilham</b><small>Pos 1 · masuk 07.48</small></div><span class="mk-st jaga">Jaga pos</span></div>
            <div class="mk-person"><span class="mk-av">JU</span><div class="t"><b>Juan</b><small>Pos 2 · patroli 12 mnt</small></div><span class="mk-st patroli">Patroli</span></div>
            <div class="mk-next"><span>Patroli berikutnya</span><b>14.00 · 1 j 20 m lagi</b></div>
          </div>
        </section>

        <!-- Grafik kehadiran -->
        <section class="mk-card" aria-label="Kehadiran 7 hari">
          <div class="mk-h"><h2>Kehadiran 7 hari</h2><div class="r"><span class="sub">23–29 Nov</span></div></div>
          <div class="mk-legend"><span><i style="background:var(--bar)"></i>Tepat waktu</span><span><i style="background:var(--bar2)"></i>Terlambat</span></div>
          <div class="mk-bars" id="bars"></div>
          <div class="mk-days"><span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span><span>Min</span></div>
          <div class="mk-big"><b>94%</b><small>tepat waktu</small><span class="mk-delta">↑ 3% vs minggu lalu</span></div>
        </section>

        <!-- Ringkasan hari ini -->
        <section class="mk-card" aria-label="Hari ini">
          <div class="mk-h"><h2>Hari ini</h2></div>
          <div class="mk-kpis">
            <div class="mk-kpi"><div class="mk-ring" style="--p:82"></div><div class="t"><small>Laporan masuk</small><b>9 / 11</b></div></div>
            <div class="mk-kpi"><div class="mk-ring" style="--p:100"></div><div class="t"><small>Cek kehadiran direspons</small><b>100%</b></div></div>
            <div class="mk-kpi"><div class="mk-ring" style="--p:0"></div><div class="t"><small>Data tertunda (sinyal)</small><b>0</b></div></div>
          </div>
        </section>

        <!-- Terbaik periode ini -->
        <section class="mk-card mk-best" aria-label="Terbaik periode ini">
          <div class="top"><span class="av">JU</span><span class="mk-delta">Peringkat 1</span></div>
          <div><h3>Juan <span>Pos 2</span></h3><div class="sub" style="color:var(--muted);font-size:.86rem;margin-top:2px">Terbaik periode ini</div></div>
          <div class="kv"><span>Nilai</span><b>100</b></div>
          <div class="kv"><span>Laporan tepat waktu</span><b>28 / 28</b></div>
          <div class="btns"><button class="mk-btn">Rincian</button><button class="mk-btn pri"><svg class="i"><use href="#i-download"/></svg>Excel</button></div>
        </section>

        <!-- Nilai satpam -->
        <section class="mk-card span-3" aria-label="Nilai satpam">
          <div class="mk-h"><h2>Nilai satpam</h2><span class="sub hide-m">26 Nov – 25 Des</span>
            <div class="r"><div class="mk-seg"><button class="on">Periode ini</button><button>Periode lalu</button></div></div></div>
          <div class="mk-tblwrap"><table class="mk-tbl">
            <thead><tr><th>Satpam</th><th>Nilai</th><th>Kategori</th><th class="hide-m">Aspek A–E</th><th class="hide-m">Temuan</th><th class="hide-m">Tren</th><th></th></tr></thead>
            <tbody id="nilai"></tbody>
          </table></div>
        </section>
      </div>
    </div>
  </main>

  <nav class="mk-tab" aria-label="Navigasi HP">
    <a href="#" class="on"><svg class="i"><use href="#i-grid"/></svg>Beranda</a>
    <a href="#"><svg class="i"><use href="#i-award"/></svg>Kinerja</a>
    <a href="#"><svg class="i"><use href="#i-image"/></svg>Bukti</a>
    <a href="#"><svg class="i"><use href="#i-users"/></svg>Tim</a>
    <a href="#"><svg class="i"><use href="#i-sliders"/></svg>Atur</a>
  </nav>
</div>
<div class="mk-note">Mockup · data contoh</div>

<script src="<?= aset('/assets/js/core.js') ?>"></script>
<script src="<?= aset('/assets/js/ui.js') ?>"></script>
<script>
(function () {
  'use strict';
  // tema: ikon di navbar, sama dengan aplikasi (otomatis → terang → gelap)
  var bt = document.getElementById('tema');
  function ikon() { var m = UG.ui.tema.mode, d = document.documentElement.dataset.theme === 'dark'; bt.querySelector('use').setAttribute('href', m === 'auto' ? '#i-clock' : (d ? '#i-moon' : '#i-sun')); bt.title = 'Tampilan: ' + UG.ui.tema.label(); }
  bt.addEventListener('click', function () { UG.ui.tema.putar(); ikon(); }); ikon();

  // grafik 7 hari: [tepat waktu, terlambat] dalam % dari shift
  var data = [[92, 8], [100, 0], [86, 14], [95, 5], [100, 0], [90, 10], [96, 4]];
  document.getElementById('bars').innerHTML = data.map(function (d) { return '<div class="mk-day" title="' + d[0] + '% tepat waktu"><i class="a" style="height:' + d[0] + '%"></i><i class="b" style="height:' + Math.max(d[1], 3) + '%"></i></div>'; }).join('');

  // tabel nilai
  var org = [
    ['Juan', 'Pos 2 · L', 100, 'A', [20, 30, 20, 15, 15], 0, [96, 98, 100, 100, 100]],
    ['Ilham', 'Pos 1 · P', 95, 'A', [15, 30, 20, 15, 15], 1, [100, 100, 95, 95, 95]],
    ['Robby', 'Pos 1 · M', 88, 'B', [20, 25, 18, 15, 10], 3, [100, 97, 92, 90, 88]],
    ['Yudi', 'Pos 1 · M', 81, 'B', [15, 30, 16, 12, 8], 4, [100, 95, 90, 84, 81]],
    ['Erwin', 'Pos 2 · L', 68, 'C', [10, 20, 18, 12, 8], 6, [92, 85, 80, 72, 68]],
  ];
  var BOBOT = [20, 30, 20, 15, 15];
  function spark(v) { var w = 96, h = 28, mn = Math.min.apply(null, v) - 4, mx = Math.max.apply(null, v) + 2; return '<svg class="mk-spark" viewBox="0 0 ' + w + ' ' + h + '" aria-hidden="true"><path d="' + v.map(function (y, i) { return (i ? 'L' : 'M') + (i * (w - 4) / (v.length - 1) + 2).toFixed(1) + ' ' + (h - 3 - (y - mn) / (mx - mn) * (h - 6)).toFixed(1); }).join(' ') + '"/></svg>'; }
  function ini(n) { return n.substring(0, 2).toUpperCase(); }
  function gambarNilai() {
    document.getElementById('nilai').innerHTML = org.map(function (o, k) {
      return '<tr><td><div class="mk-who"><span class="mk-av">' + ini(o[0]) + '</span><div><b>' + o[0] + '</b><small>' + o[1] + '</small></div></div></td>'
        + '<td><span class="mk-score' + (o[2] === 100 ? ' full' : '') + '">' + o[2] + '</span></td>'
        + '<td><span class="mk-kat ' + o[3] + '">' + o[3] + '</span></td>'
        + '<td class="hide-m"><div class="mk-asp" title="A–E">' + o[4].map(function (v, i) { return '<i style="--v:' + Math.round(100 * v / BOBOT[i]) + '"></i>'; }).join('') + '</div></td>'
        + '<td class="hide-m">' + (o[5] ? o[5] + ' temuan' : '—') + '</td>'
        + '<td class="hide-m">' + spark(o[6]) + '</td>'
        + '<td class="act">' + (o[7] ? '<button class="mk-link" data-u="' + k + '">Urungkan</button>' : (o[2] < 100 ? '<button class="mk-link hide-m" data-k="' + k + '">Kembalikan ke 100</button>' : '')) + '<button class="mk-link">Rincian</button></td></tr>';
    }).join('');
  }
  gambarNilai();
  document.getElementById('nilai').addEventListener('click', function (e) {
    var b = e.target.closest('[data-k],[data-u]'); if (!b) return;
    if (b.dataset.u) { var u = org[+b.dataset.u]; var l = u[7]; u[2] = l[0]; u[3] = l[1]; u[4] = l[2]; u[5] = l[3]; u[7] = null; return gambarNilai(); }
    var o = org[+b.dataset.k]; o[7] = [o[2], o[3], o[4].slice(), o[5]]; o[2] = 100; o[3] = 'A'; o[4] = BOBOT.slice(); o[5] = 0; gambarNilai();
  });

  // kotak masuk: filter + aksi
  var seg = document.querySelector('[role=tablist]'), rows = function () { return [].slice.call(document.querySelectorAll('#inbox .mk-row')); };
  function hitung() {
    var n = rows().length; document.querySelector('[data-jml]').textContent = n; document.querySelector('[data-jml-sub]').textContent = n + ' item';
    document.querySelector('[data-jml-teks]').textContent = n ? n + ' hal perlu dicek' : 'semua beres'; document.getElementById('kosong').hidden = n > 0;
  }
  seg.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return; [].forEach.call(seg.children, function (x) { x.classList.toggle('on', x === b); });
    rows().forEach(function (r) { r.hidden = b.dataset.f !== 'semua' && r.dataset.t !== b.dataset.f; });
  });
  function pergi(r) { r.classList.add('pergi'); setTimeout(function () { r.remove(); hitung(); }, 250); }
  document.getElementById('inbox').addEventListener('click', function (e) { var b = e.target.closest('[data-ok]'); if (b) pergi(b.closest('.mk-row')); });
  document.getElementById('terimaSemua').addEventListener('click', function () { rows().filter(function (r) { return r.hasAttribute('data-wajar'); }).forEach(pergi); });
})();
</script>
</body>
</html>
