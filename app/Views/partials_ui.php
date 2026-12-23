<!-- Dialog & toast bersama -->
<div class="scrim" id="dlg" x-show="$store.dlg.buka" x-cloak @keydown.escape.window="$store.dlg.buka && $store.dlg.selesai(null)" @click.self="$store.dlg.selesai(null)">
  <div class="sheet stack" role="dialog" aria-modal="true">
    <h2 x-text="$store.dlg.judul"></h2>
    <p class="muted" x-show="$store.dlg.pesan" x-text="$store.dlg.pesan"></p>
    <template x-if="$store.dlg.tipe==='prompt'">
      <div class="field"><label x-text="$store.dlg.label" x-show="$store.dlg.label"></label>
        <textarea x-show="$store.dlg.multiline" x-model="$store.dlg.nilai" rows="3"></textarea>
        <input type="text" x-show="!$store.dlg.multiline" x-model="$store.dlg.nilai" @keydown.enter="$store.dlg.valid && $store.dlg.selesai($store.dlg.nilai.trim())">
        <span class="xs muted" x-show="$store.dlg.min" x-text="'Minimal '+$store.dlg.min+' karakter'"></span>
        <div class="chips-catatan" x-show="$store.dlg.pilihan.length"><template x-for="p in $store.dlg.pilihan" :key="p"><button type="button" class="chip-catatan" :class="$store.dlg.nilai.trim()===p?'on':''" @click="$store.dlg.pilih(p)" x-text="p"></button></template></div></div>
    </template>
    <div class="grid g2">
      <button class="btn btn-block" @click="$store.dlg.selesai(null)" x-text="$store.dlg.tidak"></button>
      <button class="btn btn-block" :class="$store.dlg.bahaya?'btn-bad':'btn-primary'" :disabled="!$store.dlg.valid" @click="$store.dlg.selesai($store.dlg.tipe==='prompt'?$store.dlg.nilai.trim():true)" x-text="$store.dlg.ya"></button>
    </div>
  </div>
</div>
<div class="toast" :class="[$store.toast.tipe, $store.toast.nonav ? 'nonav':'', $store.toast.aksi ? 'beraksi':'']" x-show="$store.toast.pesan" x-cloak role="status" @click="!$store.toast.aksi && ($store.toast.pesan='')">
  <svg class="i"><use :href="$store.toast.tipe==='bad' ? '#i-alert' : ($store.toast.tipe==='warn' ? '#i-wifi-off' : '#i-check')"/></svg><span x-text="$store.toast.pesan"></span>
  <button type="button" class="toast-aksi" x-show="$store.toast.aksi" @click.stop="$store.toast.jalankan()" x-text="$store.toast.aksi?.label"></button>
</div>
