<!-- Kamera dalam aplikasi: TIDAK ada input file / galeri (BR-21, D-07) -->
<div class="cam" x-show="$store.cam.buka" x-cloak role="dialog" aria-modal="true" aria-label="Kamera">
  <video id="ugVideo" playsinline muted autoplay x-show="$store.cam.tahap==='live'"></video>
  <canvas id="ugLihat" aria-hidden="true" x-show="$store.cam.tahap==='live' && $store.cam.siap"></canvas>
  <div class="cam-tunggu" role="status" x-show="$store.cam.tahap==='live' && !$store.cam.siap && !$store.cam.galat">Membuka kamera…</div>
  <img class="prev" :class="$store.cam.pegang % 180 ? 'miring' : ''" :style="$store.cam.gayaPratinjau()" :src="$store.cam.url" x-show="$store.cam.tahap==='pratinjau'" alt="Pratinjau foto">
  <div class="cam-top">
    <div class="grow"><div class="b" style="font-size:1.1rem" x-text="$store.cam.judul"></div><div class="sm" style="opacity:.85" x-text="$store.cam.petunjuk"></div></div>
    <div class="pill" style="background:rgba(0,0,0,.45);color:#fff;align-self:flex-start"><svg class="i"><use href="#i-pin"/></svg><span x-text="$store.cam.gps"></span></div>
  </div>
  <div class="cam-msg" x-show="$store.cam.galat" x-text="$store.cam.galat"></div>
  <div class="cam-bot cam-live" x-show="$store.cam.tahap==='live'">
    <button class="btn" @click="$store.cam.batal()"><svg class="i"><use href="#i-x"/></svg>Batal</button>
    <button class="shutter" aria-label="Ambil foto" @click="$store.cam.jepret()" :disabled="!$store.cam.siap || $store.cam.sibuk || !!$store.cam.galat"></button>
    <button class="btn" aria-label="Balik kamera" @click="$store.cam.flip()"><svg class="i"><use href="#i-flip"/></svg>Balik</button>
  </div>
  <div class="cam-bot cam-pra" x-show="$store.cam.tahap==='pratinjau'">
    <button class="btn" @click="$store.cam.ulang()"><svg class="i"><use href="#i-refresh"/></svg>Ulangi</button>
    <button class="btn" aria-label="Putar foto" @click="$store.cam.putar()" :disabled="$store.cam.sibuk"><svg class="i"><use href="#i-flip"/></svg>Putar</button>
    <button class="btn btn-ok cam-pakai" @click="$store.cam.pakai()" :disabled="$store.cam.sibuk"><svg class="i"><use href="#i-check"/></svg><span x-text="$store.cam.sibuk ? 'Menunggu lokasi…' : 'Pakai foto'"></span></button>
  </div>
</div>
