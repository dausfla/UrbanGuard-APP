<?php /* Rincian pelanggaran sanksi. $v = ekspresi Alpine berisi rincian; $admin = tombol keputusan & zoom foto; $nama = ekspresi nama satpam. */ $admin ??= false; ?>
<template x-if="<?= $v ?>"><div class="rincian stack-s">
  <template x-for="n in <?= $v ?>.nilai" :key="n.label"><div class="kotak">
    <div class="row between wrap"><span class="xs b muted" x-text="'NILAI '+n.label.toUpperCase()"></span><b x-text="'100 − '+angka(n.kurang)+' = '+angka(n.total)+' ('+n.kategori+', '+n.kategori_nama+')'"></b></div>
    <template x-for="a in n.aspek" :key="a.nama"><div class="row between xs"><span x-text="a.nama"></span><span class="nowrap" x-text="'−'+angka(a.kurang)+' (sisa '+angka(a.skor)+' dari '+angka(a.bobot)+')'"></span></div></template>
    <template x-for="a in n.aspek.filter(a=>a.mentok)" :key="'m'+a.nama"><div class="xs t-warn" x-text="'Total pelanggaran '+a.nama+' −'+angka(a.poin)+' poin, tetapi nilai aspek ini hanya bisa berkurang maksimal '+angka(a.bobot)+'.'"></div></template></div></template>
  <div class="xs b muted" x-show="<?= $v ?>.pelanggaran.length" x-text="'PELANGGARAN ('+<?= $v ?>.pelanggaran.length+')'"></div>
  <template x-for="(p,i) in <?= $v ?>.pelanggaran" :key="p.id"><div class="temuan langgar" :class="p.sudah_ditindak?'lampau':''">
    <div class="row between top"><b class="grow" x-text="(i+1)+'. '+p.nama"></b><span class="poin" :class="p.poin>0?'':'nol'" x-text="p.poin>0?'−'+angka(p.poin)+' poin':'0 poin'"></span></div>
    <span class="pill info" x-show="p.sudah_ditindak" x-text="'Sudah ditindak: '+p.sudah_ditindak"></span>
    <dl><dt>Kejadian</dt><dd class="b" x-text="p.waktu_teks"></dd>
      <dt>Dicatat</dt><dd x-text="p.dicatat_teks"></dd>
      <dt>Shift</dt><dd x-text="p.shift||'Di luar jadwal shift'"></dd>
      <dt>Rincian</dt><dd x-text="p.narasi||'Tidak diisi'"></dd>
      <dt>Tingkat</dt><dd x-text="p.tingkat+(p.poin>0?'':', sanksi langsung')"></dd>
      <dt x-show="p.poin!==p.poin_awal">Poin</dt><dd x-show="p.poin!==p.poin_awal" x-text="'−'+angka(p.poin)+' (semula −'+angka(p.poin_awal)+')'+(p.alasan_poin?': '+p.alasan_poin:'')"></dd>
      <dt>Bukti</dt><dd x-text="(p.bukti||'Tidak diisi')+' · '+p.kode"></dd>
      <dt>Klarifikasi</dt><dd><span :class="p.klarifikasi.status==='MENUNGGU'?'t-warn b':''" x-text="p.klarifikasi.teks"></span><span x-show="p.klarifikasi.narasi" x-text="': “'+p.klarifikasi.narasi+'”'"></span></dd></dl>
    <div class="row wrap" x-show="p.lampiran.length"><template x-for="b in p.lampiran" :key="b"><img class="thumb-s" width="64" height="64" style="border-radius:10px;object-fit:cover;cursor:zoom-in" alt="Foto bukti" x-init="UG.blobUrl(b).then(u=>{if(u)$el.src=u})" @click="<?= $admin ? "besar(\$el.src,'Bukti '+p.kode)" : "\$el.src&&window.open(\$el.src,'_blank')" ?>"></template></div>
<?php if ($admin === 'putus'): ?>
    <button type="button" class="btn btn-sm" style="align-self:flex-start" x-show="p.klarifikasi.status==='MENUNGGU'" @click="bukaKeputusan({id:p.id,kode:p.kode,nama:p.nama,poin:p.poin,satpam:<?= $nama ?>,klarifikasi:p.klarifikasi})">Putuskan klarifikasi</button>
<?php endif ?>
  </div></template>
  <div class="kotak" x-show="<?= $v ?>.kenapa.length"><div class="xs b muted" x-text="'KENAPA '+(<?= $v ?>.usulan||'').toUpperCase()+'?'"></div><template x-for="k in <?= $v ?>.kenapa" :key="k"><div class="sm" x-text="k"></div></template></div>
  <div class="xs muted" x-show="<?= $v ?>.lama">Dicatat sebelum rincian lengkap tersedia. Hanya temuan rujukan terakhir yang tersimpan.</div>
</div></template>
