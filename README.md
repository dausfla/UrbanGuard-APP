# Urban Guard — Sistem Informasi Kinerja Satpam (Tahap 1–3)

PWA + API untuk Casa Nawasena (RBK Land). Acuan: PRD-UG-2026-V1.1. Rancangan: [docs/01-arsitektur.md](docs/01-arsitektur.md).

> **Panduan pengguna** (bahasa awam, lengkap dengan screenshot): buka **`/panduan`** di aplikasi (tanpa login), atau tombol "Panduan penggunaan" di halaman login. Bisa dicetak ke PDF dari browser. Screenshot dibuat ulang dengan `tests/ui/panduan.sh` (memakai salinan DB `urbanguard_panduan`) bila tampilan berubah.

> **Alur disederhanakan (26 Nov 2026, keputusan PO).** Hanya **2 peran: Superadmin & Satpam** (peran Admin dihapus). Satpam cukup 5 langkah: **Absen masuk → Mulai patroli (tiap jam patroli) → Jaga pos → Kirim laporan akhir → Absen pulang**. Dihapus: izin keluar pos & persetujuan rekan (BR-06/07), urutan Pos 1 dulu (BR-08), kunci pulang menunggu DITERIMA + laporan awal pengganti (BR-13), dan kunci patroli awal menunggu serah terima. Cek kehadiran acak tetap ada. Detail: [docs/01-arsitektur.md §0](docs/01-arsitektur.md).

> **Penilaian kinerja (PRD §13) aktif.** Periode 26–25 (pertama 26 Nov – 25 Des 2026), 100 poin per periode (A 20 · B 30 · C 20 · D 15 · E 15), temuan otomatis & manual, klarifikasi 3 hari, keputusan GM, tutup buku. Satpam: menu **Nilai**; Superadmin: **Penilaian Kinerja** + kartu di Dashboard. DB lama: jalankan `database/migrasi/2026-11-26-penilaian.sql`. Uji fungsional: [docs/02-test-case-uji-fungsional.md](docs/02-test-case-uji-fungsional.md).

> **Penyederhanaan (2 Des 2026).** Lokasi absen/cek kehadiran **tidak wajib** (`lokasi.wajib_area`, bawaan mati; lokasi tetap dicatat & tampil di **Detail** absensi: foto masuk/pulang + Google Maps). Notifikasi ditulis ulang, bisa **dibersihkan** (satpam & Superadmin), > 14 hari terhapus otomatis. Aksi Superadmin yang bisa dibatalkan memakai **Urungkan** (tanpa dialog). Web Push butuh kunci VAPID di `.env` (`php spark ug:vapid`). Uji otomatis memakai folder foto terpisah `writable/uploads-test` (foto asli di `writable/uploads` tidak disentuh). DB lama: `database/migrasi/2026-11-30-notifikasi-lokasi.sql`.

> **Jam masuk & sesi (3 Des 2026, keputusan PO).** Tepat waktu = absen paling lambat **jam mulai shift** sesuai jadwal (08.00 / 20.00); lewat dari itu baru terlambat (`absen.wajib_datang_menit` = 0). Satpam **tidak diminta password ulang**. DB lama: `database/migrasi/2026-12-03-jam-masuk-sesi.sql`.

> **Arsip patroli (22 Des 2026).** `ArsipService` + `php spark ug:arsip` (cron tiap menit, terpisah dari `ug:tick`): ZIP per minggu di `writable/arsip` (rekap Excel, `buka-galeri.html`, foto dengan EXIF Orientation), isi dicocokkan byte demi byte lalu dicatat di `arsip_berkas`. Foto dihapus dari server hanya atas perintah Superadmin yang menunjukkan SHA-256 ZIP simpanannya; foto terkait temuan/tinjauan/lampiran dilindungi. `arsip.hapus_min_hari` (0), `arsip.simpan_zip_hari` (7). DB lama: `database/migrasi/2026-12-22-arsip.sql`.

> **Foto tegak otomatis (22 Des 2026).** Aplikasi terkunci potret, jadi `UG.posisiHp` (sensor gravitasi) menegakkan foto saat dijepret, sebelum watermark. `berkas.rotasi` (0/90/180/270 searah jarum jam) = arah tampil: dikirim lewat header `X-Rotasi` dan diputar di klien (`UG.blobUrl`); file asli & hash tidak diubah. Superadmin memutar lewat foto besar (`POST admin/berkas/{id}/putar`, tercatat di audit). DB lama: `database/migrasi/2026-12-22-putar-foto.sql`.

> **Bukti notifikasi & anti-bentrok cek kehadiran (22 Des 2026).** Cek kehadiran tidak bisa dipicu saat satpam sedang patroli (sampai `batas_selesai_at`) atau masih dicek: manual dilewati, acak ditunda (`CekKehadiranService::sibuk`). Service worker melapor balik saat notifikasi tampil/dibuka (`POST push/bukti`, token HMAC), push diulang tiap menit sampai terbukti sampai; T-20 otomatis hanya bila terbukti sampai, selain itu masuk Tinjauan. Notifikasi HP wajib aktif sebelum absen masuk (`notifikasi.wajib_absen`, pengecualian per satpam di menu Cek Kehadiran). DB lama: `database/migrasi/2026-12-22-bukti-notifikasi.sql`.

> **Giliran patroli (10 Des 2026).** `GiliranService`: hanya satu satpam patroli pada satu waktu dan Pos 1 (`pos.urutan_patroli` = 1) duluan pada jam yang sama. Pos 2 baru bisa patroli setelah Pos 1 selesai; pengaman: petugas Pos 1 tidak bertugas atau slot Pos 1 sudah lewat batas kirim (TIDAK_DIKIRIM), dan patroli berjalan lebih dari `patroli.maks_menit` + 10 menit tidak lagi mengunci. Selama menunggu, `ug:tick` menggeser `slot_laporan.batas_kirim_at` ke sekarang + `laporan.batas_kirim_menit`, dan yang mendapat giliran diberi notifikasi sekali. Matikan dengan `patroli.giliran_aktif` = 0. Migrasi: `database/migrasi/2026-12-10-giliran-patroli.sql`.

> **Pengingat ke HP (9 Des 2026).** `PengingatService` (dipanggil `ug:tick` tiap menit) mengirim notifikasi/push sekali per tugas: N menit sebelum absen masuk, patroli, dan laporan akhir dibuka (`pengingat.sebelum_menit`, 10); patroli belum dimulai (`pengingat.patroli_belum_mulai_menit`, 15); hampir lewat batas patroli / shift selesai tanpa laporan akhir (`pengingat.hampir_telat_menit`, 10); cek kehadiran tinggal separuh waktu. Nilai 0 = mati. Anti-dobel lewat tabel `pengingat_terkirim` (dibersihkan setelah 14 hari). Migrasi: `database/migrasi/2026-12-09-pengingat.sql`.

> **Inventaris pos (9 Des 2026).** Satpam yang pulang wajib mengecek daftar barang pos di Laporan Akhir (Lengkap / Kurang / Rusak + catatan); hasilnya disimpan sebagai snapshot di `serah_terima.perlengkapan_json` dan tampil ke petugas baru. Barang kurang/rusak dan "diterima dengan catatan" → notifikasi ke Superadmin. Daftar barang diatur di Admin → Atur → Inventaris Pos. Server lama: jalankan `database/migrasi/2026-12-09-inventaris-pos.sql`.

> **Foto profil & tampilan satpam baru (9 Des 2026).** Foto profil diatur hanya oleh Superadmin (Pengguna → Kelola → Pasang foto); disimpan di `writable/uploads/profil/` (tidak ikut pembersihan foto kerja). HP satpam: beranda dengan satu tombol besar untuk tugas sekarang, notifikasi lewat lonceng, menu bawah Beranda · Jadwal · Nilai · Saya. Server lama: jalankan `database/migrasi/2026-12-09-foto-profil.sql`.

> **Absen pulang otomatis (30 Nov 2026).** Terbuka sendiri saat jam shift selesai (tanpa Superadmin); lupa absen pulang → shift ditutup `ug:tick` setelah `absen.pulang_otomatis_jam` (2) jam. DB lama: `database/migrasi/2026-11-30-pulang-otomatis.sql`.

> **Tahap 3 (29 Nov 2026).** Pencatatan **SP & teguran** + rekomendasi sanksi otomatis BR-19 (menu **Sanksi & SP**), **rekap Excel kinerja** per periode (Penilaian Kinerja → Ekspor Excel), **statistik cek kehadiran** per satpam, **pengingat tutup gerbang** (patroli Pos 1 pukul 14.00 & 02.00), dan **mode sinyal lemah**: foto patroli, laporan patroli, dan kendala disimpan di HP lalu dikirim otomatis, ditandai *tertunda* + selisihnya. Koordinat Pos 1 diisi dari Google Maps (−6.5674757, 106.7299187). DB lama: jalankan `database/migrasi/2026-11-29-tahap3.sql`.

## Kebutuhan
- **PHP 8.2+** (diuji 8.3) dengan ekstensi `intl mbstring gd mysqli openssl curl zip gmp`. CodeIgniter 4.7.
- MySQL 8 / MariaDB 10.4+ (diuji MariaDB 10.4 XAMPP). Akun DB perlu hak `TRIGGER`.
- **HTTPS wajib di server/HP sungguhan** — kamera (`getUserMedia`), GPS, Service Worker, dan Web Push hanya jalan di konteks aman. `localhost` dikecualikan.

## Menjalankan (lokal)
```bash
composer install                       # jika vendor/ belum ada
mysql -uroot -e "CREATE DATABASE urbanguard CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
for f in schema triggers seed_casa_nawasena; do mysql -uroot urbanguard < database/$f.sql; done
php spark ug:seed-users --demo         # akun contoh (GANTI sebelum dipakai sungguhan)
php spark serve                        # http://localhost:8080  — SATU pintu login untuk semua peran
while true; do php spark ug:tick; sleep 60; done   # penjadwal; produksi: cron tiap menit
```
Salin `env` → `.env` dan sesuaikan DB/`app.baseURL`. Web Push: `php spark ug:vapid` lalu isi `ug.vapid*` di `.env`.

Login = **username + password** untuk semua peran (tanpa PIN), **satu halaman login di `/`**: satpam otomatis masuk aplikasi satpam, Superadmin otomatis diarahkan ke `/admin`. Akun contoh untuk DB uji (`--demo`): `superadmin` / `Demo#Uji-2026` · `satpam1`..`satpam5` / `uji-satpam-26`. **Password akun di server sungguhan tidak dicantumkan di repo** — diberikan terpisah oleh Superadmin. Satpam tetap masuk selama tidak menekan Keluar (masa sesi 30 hari bergeser dari pemakaian terakhir); Superadmin yang idle 12 jam diminta password ulang.

**Kunci perangkat (1 akun satpam = 1 HP, FR-02)** dapat dimatikan sementara di Pengaturan → `keamanan.kunci_perangkat`. Bawaan seed: **aktif**. Database pengembangan saat ini: **mati** (permintaan PO, agar tim bebas mencoba). **Nyalakan sebelum go-live.**

**Sebelum satpam memakai:** periksa koordinat Pos 1 + radius (sudah diisi dari pin Google Maps; koreksi lewat Pengaturan → Pakai lokasi saya bila absen di pos masih "di luar area"), konfirmasi daftar unit & urutan rute (`titik_foto`), ganti semua password.

## Naik ke produksi (checklist)
1. **Server**: PHP 8.2+ (ekstensi di atas), MySQL/MariaDB, **domain + HTTPS** (ngrok hanya untuk uji coba). **Document root = folder `public/`**, bukan akar proyek (agar `.env`, `writable/`, `tests/` tidak terbuka ke internet). Folder `writable/` bisa ditulis web server.
2. **Kode**: `composer install --no-dev -o`.
3. **`.env`**: `CI_ENVIRONMENT = production`, `app.baseURL = 'https://domain/'`, `app.forceGlobalSecureRequests = true`, akun DB khusus (bukan root, punya hak `TRIGGER`), kunci VAPID **baru** (`php spark ug:vapid`) + `ug.vapidSubject = 'mailto:<email pengelola asli>'`.
4. **Database baru** (jangan salin DB uji coba): `schema.sql` → `triggers.sql` → `seed_casa_nawasena.sql` → `php spark ug:seed-users` (tanpa `--demo`; password superadmin acak tampil sekali, `--demo` ditolak di production).
5. **Cron tiap menit**: `* * * * * cd /path/app && php spark ug:tick >/dev/null 2>&1`. Tanpa ini cek kehadiran acak, mangkir, pulang otomatis, pengingat, dan push terjadwal **tidak jalan**.
6. **Di panel Superadmin**: Pengaturan → `penilaian.masa_adaptasi_sampai` = tanggal go-live + 7 hari; `keamanan.kunci_perangkat` aktif (bawaan); periksa koordinat Pos 1 & titik foto. Buat akun satpam asli, isi jadwal bulan berjalan (impor Excel di menu Jadwal).
7. **Backup harian**: DB (`mysqldump --single-transaction --triggers`) + folder `writable/uploads/`.
8. **Uji di HP sungguhan** (lewat domain HTTPS): login, absen masuk (kamera), patroli, laporan, notifikasi push (iPhone: Safari → Bagikan → Tambahkan ke Layar Utama).

## Pengujian
```bash
tests/e2e/jalankan.sh      # 416 uji backend: hari kerja penuh dengan jam simulasi (header X-UG-Now)
(cd tests/ui && npm install) && tests/ui/chrome.sh [hp-kecil hp hp-landscape tablet laptop layar-lebar]
                           # Chrome ASLI di 6 ukuran layar: kamera palsu (getUserMedia sungguhan), GPS tiruan,
                           # alur satpam + superadmin, cek overflow/tap target/galat console, screenshot ke writable/shots/
```
Keduanya memakai database terpisah `urbanguard_test` (dihapus otomatis setelah selesai) dan menolak berjalan bila server tidak memakainya. `UG_DB_PORT=3307` mengarahkan uji ke server MySQL/MariaDB lain (bawaan 3306). Variabel `UG_DB`, `UG_DB_PORT`, `UG_NO_THROTTLE`, `UG_NOW`, header `X-UG-Now` **hanya berlaku di luar `production`**. Butuh Google Chrome terpasang (`UG_CHROME` untuk lokasi lain).

## Data dummy (untuk melihat sistem "sudah berjalan")
```bash
php spark ug:seed-users --demo --satpam=2        # DB kosong + 2 satpam
env CI_ENVIRONMENT=development UG_NO_THROTTLE=1 php spark serve --port 8090 &
UG_BASE=http://localhost:8090 php tools/isi-dummy.php   # ±14 hari lewat API asli + jam simulasi
```
Jangan jalankan `ug:tick` waktu-nyata selama pengisian (ia akan menandai jadwal lampau sebagai mangkir). Data dummy memakai koordinat Pos 1 asli.

## Struktur
`app/Services` (semua aturan bisnis) · `app/Controllers/Api` (tipis) · `app/Filters` (auth, RBAC, device lock, gerbang cek kehadiran) · `public/assets/js` + `css/ug.css` (PWA, sistem desain sendiri tanpa framework CSS) · `database/` (DDL, trigger, seed) · `tests/`.
