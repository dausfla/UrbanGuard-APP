# Urban Guard — Arsitektur & Rancangan (Langkah 1)

Acuan: PRD-UG-2026-V1.1. Fokus: **Tahap 1**, skema sudah mencakup Tahap 2, 3, dan backlog v1.1.
Skema SQL: [`database/schema.sql`](../database/schema.sql) · [`triggers.sql`](../database/triggers.sql) · [`seed_casa_nawasena.sql`](../database/seed_casa_nawasena.sql)

---

## 0. Penyederhanaan alur (26 Nov 2026) — MENGGANTIKAN sebagian §4–§5 di bawah

Keputusan Product Owner agar alur mudah dipahami satpam. Bagian lama di bawah dibiarkan sebagai catatan rancangan awal; **bila bertentangan, bagian ini yang berlaku.**

| Hal | Sebelumnya | Sekarang |
|---|---|---|
| Peran | SATPAM, ADMIN, SUPERADMIN | **SATPAM, SUPERADMIN** (ENUM diperkecil; `admin1` dikonversi). Endpoint `admin/*` kini `role:SUPERADMIN`. Notifikasi "admin" dikirim ke Superadmin. |
| Patroli | minta izin → rekan SETUJUI (terkunci standby) → MULAI | **MULAI PATROLI langsung** dari slot yang jatuh tempo: `POST satpam/patroli/mulai {slot_id}`. Rekan hanya menerima notifikasi `REKAN_PATROLI`. `patroli.izin_keluar_id` = NULL. |
| Izin keluar pos (toilet/bantu penghuni) | menu Izin Pos + persetujuan | **Dihapus** dari UI & API (`satpam/izin*`). Tabel `izin_keluar_pos` & `IzinService::tick()` dibiarkan untuk data lama. |
| BR-08 urutan Pos 1 dulu (14.00/02.00) | Pos 2 menunggu laporan Pos 1 / 30 menit | **Dihapus.** Pengaturan `patroli.pos2_buka_otomatis_menit`, `izin.*` dibuang. |
| Patroli AWAL petugas baru | menunggu serah terima DITERIMA | **Tidak menunggu**; TERIMA SERAH TERIMA tampil berdampingan, tidak mengunci. |
| Laporan Akhir | hanya bila pengganti sudah BERTUGAS | Dibuka `laporan.akhir_buka_menit_sebelum` (60) menit sebelum shift selesai, atau lebih awal bila pengganti sudah absen. Boleh tanpa pengganti (`serah_terima.jadwal_baru_id` = jadwal pengganti terjadwal / NULL). |
| Absen Pulang (BR-13) | DITERIMA + LAPORAN AWAL pengganti, atau override | **Laporan Akhir sendiri terkirim** dan (jam shift sudah selesai **atau** pengganti sudah BERTUGAS). Override Superadmin tetap ada. |
| Beranda satpam | 11 prioritas tombol | CEK_KEHADIRAN › ABSEN_MASUK › LANJUT_PATROLI › TERIMA_SERAH_TERIMA › MULAI_PATROLI › KIRIM_LAPORAN_AKHIR › ABSEN_PULANG. Ditambah `langkah` (checklist "Tugas shift ini": SELESAI/SEKARANG/NANTI/TERLEWAT). |
| Cek kehadiran acak | — | **Tetap** seperti semula. |
| Penilaian kinerja (PRD §13, ditambahkan 26 Nov 2026) | Tahap 2 | **Aktif.** `PenilaianService`: periode 26–25 (kunci `YYYY-MM` = bulan berakhir), 100 poin = bobot A–E, skor aspek ≥ 0, kategori A/B/C/D, temuan otomatis (T-01/02/03/04/05/06/07/20) + dari antrean tinjauan (T-09/T-06) + manual bersumber bukti, klarifikasi ≤ 3 hari, keputusan GM (TETAP/KURANGI/BATALKAN, alasan wajib), tutup buku (penilaian_bulanan + peringkat; trigger mengunci periode), rekomendasi tindak lanjut §13.4. Katalog = §13.3 (+T-21, T-08 nonaktif). Migrasi: `database/migrasi/2026-11-26-penilaian.sql`. `Tx::run` kini `transException(true)` agar galat trigger tidak tertelan. |
| Tahap 3 (29 Nov 2026) | — | **FR-42** `SanksiService` + menu Sanksi & SP: rekomendasi BR-19 dari temuan periode berjalan yang belum ditindaklanjuti (tidak dirujuk SP & dicatat setelah sanksi terakhir) + kategori periode tertutup (C → teguran tertulis, C 2× / D → SP naik); pencatatan manual (nomor wajib untuk SP, berlaku 6 bulan −1 hari otomatis, potong gaji ≤ 50%/bulan BR-20, scan PDF/foto `berkas.kategori=SP` tanpa retensi), batal = `sp.dibatalkan_at` + alasan. **FR-46** `EksporPenilaianService` (Rekap Kinerja, Temuan, SP & Teguran). **FR-55** `CekKehadiranService::statistik` + `GET admin/cek-kehadiran/statistik`. **FR-20** `PatroliService::pengingat` (Pos `urutan_patroli=1`, jam lapor di `patroli.pengingat_tutup_gerbang`). **FR-49** lihat §12. Migrasi: `database/migrasi/2026-11-29-tahap3.sql`. |
| Riwayat (Superadmin) | baca per tanggal | Filter hari/minggu/bulan/tanggal + cari nama; **CRUD dengan jejak** (`RiwayatService`): tambah manual (absensi/laporan/kendala), koreksi kolom tertentu, hapus = `dibatalkan_at` (bisa dipulihkan). Trigger tetap menolak UPDATE/DELETE langsung; UPDATE hanya bila `@ug_koreksi` disetel setelah jejak ditulis ke `koreksi_riwayat` (permanen). Temuan berpoin terkait disesuaikan otomatis. Migrasi: `database/migrasi/2026-11-26-riwayat-crud.sql` + muat ulang `triggers.sql`. |

## 1. Keputusan Teknis

| Area | Keputusan | Alasan |
|---|---|---|
| Backend | **PHP 8.2+**, CodeIgniter **4.7**, MySQL 8.0.16+ **atau MariaDB 10.4+** | CI 4.4 (satu-satunya yang jalan di PHP 8.0) punya 7 advisori keamanan. XAMPP di mesin ini PHP 8.0 → dipakai PHP 8.3 terpisah (`~/.ug-tools/php83`), MySQL XAMPP tetap. |
| Frontend | **Bootstrap 5.3 + Alpine.js + Vanilla JS, tanpa build step** | Tailwind butuh toolchain Node; Alpine ±15 KB, cocok HP RAM 2 GB. Aset di-self-host agar bisa di-cache Service Worker. |
| Pola | Shell HTML dirender CI4, semua data lewat **JSON API `/api/v1`**. Logika bisnis hanya di `Services`, controller tipis. | Satu sumber aturan; mudah diuji; PWA tinggal memanggil API. |
| Sesi | Token **opaque** di tabel `sesi_login` (bukan JWT). | Harus bisa dicabut seketika saat Superadmin reset perangkat. |
| Waktu | `App::$appTimezone = 'Asia/Jakarta'`, kolom `DATETIME` (bukan `TIMESTAMP`), semua `now()` lewat satu `ClockService`. | Tidak ada konversi zona diam-diam; mudah di-mock saat tes. |
| Penjadwal | `php spark ug:tick` dipanggil **cron tiap 1 menit**. | CI4 tak punya queue/scheduler. Aturan penting dihitung *lazy* saat request; tick hanya untuk efek samping (notifikasi, kedaluwarsa, temuan). |
| Push | Web Push (VAPID) lewat `minishlink/web-push`; butuh HTTPS + ekstensi `gmp`/`openssl`. | FR-47. |
| Foto | Dikompres + diberi watermark di klien; server **menimpa ulang dengan stempel server**, hitung `sha256` dan `dHash`. | Lihat §6 (batasan jujur BR-21). |

Syarat hosting: HTTPS, cron 1 menit, akun DB dengan hak `TRIGGER`, PHP ext `intl mbstring gd(atau imagick) gmp openssl`, folder penyimpanan foto **di luar webroot**.

---

## 2. Struktur Folder

```
urbanguardapp/
├── app/
│   ├── Config/                  Routes.php, Filters.php, Ug.php (konstanta & nama kunci pengaturan)
│   ├── Controllers/
│   │   ├── Web/                 ShellController (render halaman PWA: /, /admin, /login)
│   │   └── Api/V1/
│   │       ├── AuthController   login, unlock-pin, logout, me
│   │       ├── Satpam/          Beranda, Absensi, Izin, Patroli, Laporan, SerahTerima,
│   │       │                    CekKehadiran, Kendala, JadwalSaya, Push
│   │       ├── Admin/           Dashboard, Jadwal, Tinjauan, CekKehadiranAdmin, FotoUnit, Riwayat
│   │       └── Superadmin/      Pengguna, Perangkat, Pengaturan, Titik/Unit, KatalogTemuan
│   ├── Filters/
│   │   ├── AuthFilter           validasi token sesi, kadaluarsa 30 hari
│   │   ├── PinIdleFilter        idle > 12 jam → 401 PIN_REQUIRED
│   │   ├── DeviceLockFilter     token perangkat di header == perangkat AKTIF milik akun (satpam)
│   │   ├── RoleFilter           `role:ADMIN,SUPERADMIN` per rute (RBAC server-side)
│   │   ├── ProyekScopeFilter    set proyek_id aktif; tolak bila tak ada di akses_proyek
│   │   ├── CekKehadiranGate     bila ada cek AKTIF: semua endpoint satpam ditolak kecuali respons cek
│   │   └── ThrottleFilter       rate-limit login & endpoint tulis
│   ├── Services/                ← SEMUA ATURAN BISNIS DI SINI
│   │   ├── ClockService, SettingService, AuditService, NotifikasiService, PushService
│   │   ├── AuthService, DeviceService
│   │   ├── JadwalService, JadwalImportService (Excel), SlotGenerator
│   │   ├── AbsensiService, GeoService (haversine)
│   │   ├── PresenceStateService     ← status Standby/Patroli/Di Luar Pos + kunci
│   │   ├── IzinService, PatroliService, LaporanService, SerahTerimaService
│   │   ├── CekKehadiranService, FotoService (validasi, watermark server, hash, retensi)
│   │   └── BerandaResolver          ← memilih tombol raksasa (§4.8)
│   ├── Models/                  tipis: query & validasi kolom; tanpa aturan bisnis
│   ├── Entities/ Enums/         PHP 8.1 enum: KodeShift, StatusIzin, StatusPetugas, JenisSlot, ...
│   ├── Exceptions/              AturanBisnisException(kode, pesan) → dipetakan ke HTTP 409/422
│   ├── Commands/                ug:tick, ug:seed-users, ug:vapid (DB dipasang dari database/*.sql, bukan Migration CI)
│   └── Views/ {layouts, satpam, admin, auth}/
├── public/
│   ├── index.php, manifest.webmanifest, sw.js, offline.html, icons/
│   └── assets/
│       ├── vendor/ (bootstrap, alpine — self-host)
│       ├── css/app.css
│       └── js/ core/{api,clock,store,router}.js
│                device/{camera,compress,watermark,geo,fingerprint,push,idb-queue}.js
│                satpam/{beranda,patroli,serah-terima,cek-kehadiran,...}.js
│                admin/{dashboard,jadwal,foto-unit,...}.js
├── writable/uploads/            foto (di luar webroot; disajikan lewat controller + otorisasi)
├── database/                    schema.sql, triggers.sql, seed_casa_nawasena.sql
├── docs/                        dokumen ini
└── tests/                       unit (Services) + feature (API) — TC-01..TC-20 PRD jadi test otomatis
```

**Aturan arsitektur:** controller → service → model. Service membuka transaksi dan melempar `AturanBisnisException`. Tidak ada aturan bisnis di JS; JS hanya menampilkan apa yang dikatakan `BerandaResolver` dan memvalidasi UX (server tetap memvalidasi ulang).

---

## 3. Model Data Ringkas (42 tabel)

| Kelompok | Tabel |
|---|---|
| Master lokasi | `proyek`, `pos`, `unit`, `titik_foto` |
| Akses | `pengguna`, `akses_proyek`, `perangkat`, `sesi_login`, `percobaan_login`, `push_subscription` |
| Berkas | `berkas`, `lampiran` (bukti polimorfik) |
| Konfigurasi | `pengaturan` (JSON per kunci), `template_slot`, `aspek_penilaian`, `cek_kehadiran_aturan` |
| Operasional **T1** | `jadwal`, `jadwal_perubahan`, `slot_laporan`, `absensi`, `status_petugas`, `izin_keluar_pos`, `patroli`, `foto_patroli`, `laporan`*, `catatan_tambahan`*, `kendala`*, `serah_terima`, `cek_kehadiran`, `cek_kehadiran_target`, `notifikasi` |
| Penilaian **T2/T3** | `katalog_temuan`, `temuan`, `klarifikasi`, `keputusan_temuan`*, `penilaian_bulanan`, `sp`, `audit_log`* |
| Backlog **v1.1** | `paket`, `paket_penyerahan`, `buka_pintu`, `kejadian` |

`*` = dijaga trigger (tidak bisa UPDATE/DELETE).

### Keputusan skema yang perlu diketahui

1. **Multi-proyek:** `proyek_id` ada di semua tabel operasional; akses lewat pivot `akses_proyek`. Tidak ada angka pos/unit/jam yang di-hardcode di kode — semua dari `pos`, `titik_foto`, `template_slot`, `pengaturan`.
2. **`jadwal.tanggal` = tanggal MULAI shift.** Shift M tgl 26 mulai 26 20.00, berakhir 27 08.00. Slot 02.00 memakai `hari_offset=1`.
3. **Penjamin invarian di level DB** (bukan hanya aplikasi), memakai generated column + UNIQUE:
   - maks 1 perangkat `AKTIF` per akun (`perangkat.aktif_key`),
   - maks 1 izin aktif per peminta dan maks 1 izin yang ditopang per penyetuju (`izin_keluar_pos`),
   - maks 1 patroli non-batal per slot (`patroli.aktif_slot_key`).
4. **Checklist patroli = baris `foto_patroli` yang dibuat saat patroli mulai** (snapshot `titik_foto`, `berkas_id` NULL). Tombol Selesai aktif bila tak ada baris `TITIK` dengan `berkas_id` NULL (TC-04). Perubahan rute di Pengaturan tak merusak patroli yang berjalan/riwayat.
5. **FR-51 (foto per unit):** `foto_patroli(proyek_id, unit_id, diambil_at)` sudah berindeks → satu query terurut.
6. **Tahap 1 menyimpan semua timestamp yang dibutuhkan mesin temuan Tahap 2** (`absensi.menit_terlambat`, `slot_laporan.batas_kirim_at`, `patroli.melebihi_batas`, `izin.kedaluwarsa_at`, `cek_kehadiran_target.batas_at`, ...). Temuan bisa dihitung ulang tanpa migrasi; `temuan.dedupe_key` membuat mesin idempoten.
7. **`klien_uuid`** di tabel tulis = kunci idempotensi (anti dobel-klik; siap antrean sinyal-lemah FR-49).
8. **Cek kehadiran acak:** jam acak dibuat saat petugas absen masuk dan disimpan di `cek_kehadiran.waktu_dijadwalkan` — kolom ini **tidak pernah diserialisasi ke API satpam**.

---

## 4. State Machine

Prinsip: **server satu-satunya pemutus transisi.** Setiap transisi = satu transaksi DB yang `SELECT … FOR UPDATE` baris `status_petugas` semua petugas bertugas di proyek, **diurutkan menurut `jadwal_id`** (cegah deadlock), lalu validasi guard, lalu tulis.

### 4.1 Siklus shift (`jadwal.status`)

```mermaid
stateDiagram-v2
  [*] --> TERJADWAL
  TERJADWAL --> BERTUGAS: absen masuk (buka H-60 menit)
  TERJADWAL --> MANGKIR: tick: > 2 jam setelah mulai tanpa absen (T-03)
  TERJADWAL --> DIBATALKAN: jadwal diubah Admin
  BERTUGAS --> SELESAI: absen pulang (guard BR-13)
  SELESAI --> [*]
```

### 4.2 Status posisi petugas (`status_petugas.status`) — FR-12

| Dari | Peristiwa | Guard | Ke | Efek samping |
|---|---|---|---|---|
| (belum ada) | Absen masuk | jadwal `TERJADWAL`, dalam jendela absen | `STANDBY` | buat baris `status_petugas`; jadwal→`BERTUGAS`; generate jam cek acak |
| `STANDBY` | Rekan menyetujui izin **saya** + saya tekan **Mulai Patroli** | izin `DISETUJUI` | `PATROLI` | izin→`BERLANGSUNG`; buat `patroli` + checklist |
| `STANDBY` | Rekan menyetujui izin **saya** (Bantu Penghuni/Toilet) | izin `DISETUJUI` | `DI_LUAR_POS` | izin→`BERLANGSUNG` otomatis |
| `PATROLI` | Kirim laporan patroli | semua `TITIK` terfoto; bila ADA TEMUAN ≥1 foto + narasi ≥20 | `STANDBY` | `laporan` dibuat, izin→`SELESAI`, kunci rekan dibuka |
| `DI_LUAR_POS` | Kembali ke Pos | — | `STANDBY` | izin→`SELESAI`, kunci rekan dibuka |
| `STANDBY` | Saya menyetujui izin rekan | saya `STANDBY`, tidak terkunci, tidak punya izin aktif | `STANDBY` + `kunci_untuk_izin_id` | rekan dapat notifikasi |

Petugas lama yang masih di pos saat pergantian shift dihitung `STANDBY` (BR-06) — otomatis, karena jadwalnya masih `BERTUGAS`.

### 4.3 Izin keluar pos (`izin_keluar_pos.status`)

```mermaid
stateDiagram-v2
  [*] --> MENUNGGU: minta izin (guard BR-06/FR-15; patroli: guard BR-08)
  MENUNGGU --> DISETUJUI: rekan Standby tekan "Setuju – saya standby"
  MENUNGGU --> KEDALUWARSA: 10 menit tanpa respons → notif Admin (+T-08 usulan)
  MENUNGGU --> DIBATALKAN: peminta batalkan
  DISETUJUI --> BERLANGSUNG: Mulai Patroli / otomatis (non-patroli)
  DISETUJUI --> DIBATALKAN: peminta batalkan
  DISETUJUI --> HANGUS: tidak dimulai dalam batas (usulan 5 menit)
  BERLANGSUNG --> SELESAI: laporan patroli terkirim / Kembali ke Pos
```

**Guard `minta izin` (urut, pesan error berbeda tiap guard):**
1. peminta `BERTUGAS` dan `STANDBY`, tak punya izin aktif, tak terkunci sebagai penyetuju;
2. ada ≥1 petugas **lain** `BERTUGAS` + `STANDBY` + tidak terkunci → jika tidak: `"Tunggu rekan kembali ke pos"` (TC-01);
3. jenis `PATROLI`: slot patroli peminta berstatus `MENUNGGU` & jam lapor sudah tiba; bila `pos1_dulu` dan pos peminta bukan `urutan_patroli=1` → harus ada laporan Pos 1 pada `jam_lapor` yang sama, **atau** `now ≥ jam_lapor + 30 menit`, **atau** tidak ada slot Pos 1 → jika tidak: `"Tunggu laporan Pos 1"` (TC-03).

**Penyetuju:** siapa pun yang memenuhi syarat 2 — pencatat waktu persetujuan pertama menang; yang kedua mendapat 409 (dijamin oleh UNIQUE di DB). Notifikasi ke kandidat lain dibatalkan via `kunci_ganti`.

### 4.4 Patroli & slot laporan

```mermaid
stateDiagram-v2
  [*] --> BERJALAN: Mulai Patroli (izin DISETUJUI) → timer 30 menit, checklist dibuat
  BERJALAN --> SELESAI: kirim (13/13 titik, kondisi AMAN | ADA TEMUAN+foto+narasi)
  BERJALAN --> DIBATALKAN: Admin (kasus khusus)
```

Slot (`slot_laporan.status`): `MENUNGGU → TEPAT_WAKTU | TERLAMBAT` saat laporan terkirim (≤/> `batas_kirim_at`); `MENUNGGU → TIDAK_DIKIRIM` oleh tick setelah batas lewat. Setelah kirim: patroli `SELESAI`, laporan dibuat (immutable), `durasi` dihitung; `<10 menit` → `terlalu_singkat`+antrean tinjauan; `>30 menit` → `melebihi_batas`.

### 4.5 Serah terima & Absen Pulang (BR-12, BR-13)

```mermaid
stateDiagram-v2
  [*] --> MENUNGGU: petugas lama kirim LAPORAN AKHIR & SERAH TERIMA (setelah pengganti absen masuk)
  MENUNGGU --> DITERIMA: pengganti tekan DITERIMA
  MENUNGGU --> DITERIMA_DENGAN_CATATAN: + narasi wajib
  MENUNGGU --> MENUNGGU: 15 menit → pengingat + T-04
```

**Guard Absen Pulang (server):**
`serah_terima.status ∈ {DITERIMA, DITERIMA_DENGAN_CATATAN}` **dan** `slot AWAL` milik `jadwal_baru` berstatus `TEPAT_WAKTU|TERLAMBAT` (laporan terkirim) — **atau** `override_at` terisi oleh Admin (§9 butir 4). Respons tombol nonaktif membawa `alasan` (TC-09).

### 4.6 Cek kehadiran

`cek_kehadiran`: `DIJADWALKAN → AKTIF → SELESAI` (atau `DIBATALKAN`). `cek_kehadiran_target`: `MENUNGGU → DIRESPONS | TERLEWAT` (+ temuan T-20 oleh mesin T2). Saat target `MENUNGGU` berlaku: `CekKehadiranGate` menolak endpoint satpam lain dengan `423 CEK_KEHADIRAN_AKTIF` sehingga PWA menampilkan overlay penuh (TC-19). Respons saat patroli diterima, patroli tidak terganggu (TC-20) karena tabelnya terpisah; `status_petugas_saat_respons` dicatat.

### 4.7 Pergantian shift — urutan yang dipaksa sistem

| # | Aktor | Layar/tombol | Dibuka oleh |
|---|---|---|---|
| 1 | Baru | ABSEN MASUK | jam ≥ mulai − 60 menit |
| 2 | Lama | KIRIM LAPORAN AKHIR & SERAH TERIMA | pengganti sudah absen masuk |
| 3 | Baru | CEK & TERIMA SERAH TERIMA | `serah_terima.status = MENUNGGU` |
| 4 | Baru | MINTA IZIN PATROLI → … → LAPORAN AWAL | serah terima dikonfirmasi *(lihat §9 butir 7)* |
| 5 | Lama | ABSEN PULANG | serah terima OK **dan** LAPORAN AWAL baru terkirim |

### 4.8 Resolver tombol Beranda Satpam (`BerandaResolver`)

`GET /api/v1/satpam/beranda` mengembalikan: info shift, status diri, status rekan, slot berikutnya + sisa detik, dan **`aksi_utama[]` (maks 2)**. Dievaluasi dari atas ke bawah; yang pertama cocok menjadi `aksi_utama[0]`:

| Prioritas | Kondisi | Aksi |
|---|---|---|
| 1 | ada `cek_kehadiran_target` `MENUNGGU` | `CEK_KEHADIRAN` (overlay penuh, menimpa semua) |
| 2 | ada izin rekan `MENUNGGU` yang boleh saya setujui | `SETUJUI_STANDBY` |
| 3 | jadwal hari ini `TERJADWAL` & dalam jendela absen | `ABSEN_MASUK` |
| 4 | saya `PATROLI` | `LANJUT_PATROLI` (checklist + selesai & kirim) |
| 5 | saya `DI_LUAR_POS` | `KEMBALI_KE_POS` |
| 6 | saya punya izin `DISETUJUI` | `MULAI_PATROLI` (atau info "izin disetujui") |
| 7 | ada `serah_terima` `MENUNGGU` untuk saya (sebagai pengganti) | `TERIMA_SERAH_TERIMA` |
| 8 | serah terima saya `DITERIMA*` **dan** AWAL pengganti terkirim | `ABSEN_PULANG` |
| 9 | pengganti sudah absen masuk, serah terima belum dikirim | `KIRIM_LAPORAN_AKHIR` |
| 10 | slot patroli saya sudah jatuh tempo & guard §4.3 lolos | `MINTA_IZIN_PATROLI` |
| 11 | saya punya izin `MENUNGGU` | info "menunggu persetujuan" + `BATALKAN` |
| 12 | lainnya | tidak ada tombol raksasa (hanya info + hitung mundur) |

Tombol kecil tetap: Kendala · Izin Keluar Pos · Temuan Saya · Jadwal Saya. Bila guard gagal, API mengembalikan aksi dengan `aktif:false` dan `alasan` agar tombol tampil nonaktif dengan penjelasan (TC-01/03/09).

---

## 5. Autentikasi, Device Lock, RBAC

**Login satpam** `POST /auth/login {username, pin, device_token?}`
1. akun terkunci (`terkunci_sampai`)? → 423. Hash PIN salah → `gagal_login++`; ke-5 → kunci 15 menit.
2. Tidak ada perangkat `AKTIF` → daftarkan (klien membuat token acak 256-bit; server menyimpan SHA-256-nya).
3. Ada perangkat `AKTIF`: `device_token` harus cocok, selain itu → **403 `PERANGKAT_TERKUNCI`** (FR-02, TC-14) sampai Superadmin `DIRESET` (semua `sesi_login` perangkat itu dicabut, `audit_log` dicatat).
4. Buat `sesi_login` (30 hari). Tiap request: `terakhir_aktif_at` diperbarui; idle > 12 jam → 401 `PIN_REQUIRED` → `POST /auth/unlock {pin}`.

**Admin/Superadmin:** username + password **+ PIN** (tanpa device lock). **Fingerprint** hanya informasi pendamping; yang mengikat adalah token acak di server.

**Catatan jujur:** PIN 6 digit hanya 10⁶ kombinasi → pertahanan sebenarnya adalah kunci 5×/15 menit + rate-limit per IP + device token. Token di localStorage hilang bila satpam "Hapus data situs" → terkunci → wajib reset oleh Superadmin (sesuai PRD; masukkan ke pelatihan). Token juga disalin ke IndexedDB sebagai cadangan.

**RBAC:** `RoleFilter` per grup rute (`satpam/*`, `admin/*`, `superadmin/*`) + pemeriksaan kepemilikan di service (satpam hanya bisa membaca/menulis data jadwal & absennya sendiri). `ProyekScopeFilter` memaksa `proyek_id` dari sesi, **bukan dari input klien**.

---

## 6. Foto: kamera, kompresi, watermark (BR-21, D-07)

Alur klien: `getUserMedia({video:{facingMode}})` → `<canvas>` → resize (sisi panjang ~1280) → kompres JPEG iteratif hingga **≤ 300 KB** → watermark (Nama · Pos · Titik/Unit · waktu) → `multipart` + `klien_uuid` + GPS. Tidak ada `<input type=file>` sama sekali. Jam watermark memakai **jam server tersinkron** (`GET /waktu` saat layar kamera dibuka, simpan offset).

**Batasan yang harus Anda ketahui:** peramban tidak bisa *membuktikan* bahwa gambar berasal dari kamera. Pengguna teknis bisa memanggil API langsung. Karena itu BR-21 ditegakkan sebagai **pencegahan berlapis**, bukan jaminan mutlak:
- Server tidak mempercayai watermark klien: `FotoService` menambahkan **stempel server** (waktu server + ID) di bagian bawah gambar;
- `berkas.diterima_at` = waktu server; `selisih_klien_detik` besar → ditandai;
- `sha256` identik / `phash` mirip dengan foto lama milik pengguna yang sama → ditandai untuk tinjauan (RSK-04);
- Ukuran/dimensi/EXIF dasar divalidasi; endpoint upload hanya menerima JPEG hasil re-encode server.

---

## 7. Notifikasi & Tick

`NotifikasiService::kirim()` menulis baris `notifikasi` (selalu, agar bisa dibaca saat app dibuka — RSK-05) lalu mengirim push. Push gagal 404/410 → `push_subscription.aktif=0`.

`ug:tick` (tiap menit, idempoten, satu proses via `GET_LOCK`):

| Pekerjaan | Aturan |
|---|---|
| Buat slot laporan | dari `template_slot` untuk jadwal ≥ hari ini (juga dipanggil saat jadwal disimpan) |
| Izin `MENUNGGU` lewat `kedaluwarsa_at` | → `KEDALUWARSA`, notif Admin (FR-14) |
| Izin `DISETUJUI` lewat `batas_mulai_at` | → `HANGUS`, kunci rekan dibuka |
| Jadwal `TERJADWAL` +30 menit tanpa absen | notif Admin + petugas yang menunggu (FR-11); +2 jam → `MANGKIR` |
| Slot lewat `batas_kirim_at` | → `TIDAK_DIKIRIM` |
| `serah_terima` `MENUNGGU` ≥15 menit | pengingat sekali (`pengingat_at`) |
| `cek_kehadiran` `DIJADWALKAN` jatuh tempo | buat target untuk petugas `BERTUGAS`, kirim push (BR-23) |
| target cek lewat `batas_at` | → `TERLEWAT`, notif Admin |
| *(belum dibuat)* penghapusan foto lewat `retensi_sampai` | `retensi_sampai` sudah diisi tiap unggahan (unit 90 hari, lain 365 hari); pembersih berkas menyusul sebelum foto pertama jatuh tempo (± 90 hari setelah go-live) |

Karena aturan "Pos 2 terbuka setelah 30 menit" dihitung *saat request*, tick yang terlambat sedetik tidak membuat aturan salah — hanya notifikasinya yang mundur.

---

## 8. Peta Tahap 1 → Tabel & Layanan

| FR | Tabel | Service |
|---|---|---|
| 01–04 | `pengguna perangkat sesi_login percobaan_login akses_proyek` | AuthService, DeviceService |
| 05–06 | `jadwal jadwal_perubahan slot_laporan template_slot` | JadwalService, JadwalImportService, SlotGenerator |
| 08–11 | `absensi berkas status_petugas` | AbsensiService, GeoService |
| 12–16 | `izin_keluar_pos status_petugas` | IzinService, PresenceStateService |
| 17–18 | `patroli foto_patroli titik_foto unit` | PatroliService |
| 21–28 | `slot_laporan laporan catatan_tambahan kendala serah_terima` | LaporanService, SerahTerimaService |
| 43, 47, 48, 51 | `notifikasi push_subscription pengaturan` + query atas semuanya | Dashboard, PushService, SettingService |
| 52–54 | `cek_kehadiran_aturan cek_kehadiran cek_kehadiran_target` | CekKehadiranService |

---

## 9. Asumsi, Celah PRD, dan Usulan — mohon dikonfirmasi

Ditandai **(usulan)** di kode/seed; semuanya dapat diubah di Pengaturan.

1. **Daftar unit, urutan rute fisik, dan koordinat Pos 1** — PRD §15.1 butir 6–7 menyatakan *wajib dikonfirmasi sebelum Tahap 1*. Seed memakai urutan penulisan PRD. **Koordinat Pos 1 sudah diisi (29 Nov 2026)** dari pin Google Maps "Kost Putri Casa Nawasena - IPB Dramaga Bogor" (https://maps.app.goo.gl/YhYh9DTNvzD6UrJT8): −6.5674757, 106.7299187, radius 150 m. Pin peta bisa meleset beberapa puluh meter dari pos fisik; uji absen di Pos 1 & Pos 2.
2. **Batas 30 menit patroli = batas lunak.** Timer terus berjalan, patroli ditandai `melebihi_batas` (dasar T-07, Tahap 2), tidak dipotong paksa. Kalau ingin batas keras, beri tahu saya.
3. **Izin sudah `DISETUJUI` tapi peminta tidak menekan Mulai** → penyetuju terkunci selamanya. Usulan: `HANGUS` setelah 5 menit (`izin.batas_mulai_menit`).
4. **Pengganti tidak hadir (mangkir) → petugas lama tidak bisa Absen Pulang** (BR-13 mengunci). PRD tak menjawab. Usulan: Admin dapat **override** (`serah_terima.override_*`, alasan wajib, tercatat audit). Perlu persetujuan karena ini celah terhadap BR-13.
5. **Batas kirim LAPORAN AKHIR** — PRD hanya mengatur AWAL/AREA (+60 menit). Usulan: AKHIR memakai +60 menit juga (`template_slot.batas_kirim_menit`).
6. **Cek kehadiran acak:** satu baris per petugas per jam acak; jam dipilih saat absen masuk dengan jarak minimal antar cek 60 menit. Cek MANUAL boleh menarget banyak petugas.
7. **Kapan patroli AWAL baru boleh diminta?** PRD §5.2 menunjukkan Malam masih menyetujui lalu AWAL baru dikerjakan petugas baru, tetapi tidak menyebut apakah harus *setelah DITERIMA*. Saya pakai: **ya, setelah serah terima dikonfirmasi** (urutan kerja dikunci, prinsip §4 PRD).
8. **PIN tidak bisa dipulihkan** — hanya direset Superadmin (FR-04). Satpam tidak punya "lupa PIN".
9. **Pos 2 dan geofence:** satu titik pusat + radius per proyek (PRD: "150 m dari Pos 1"). Bila Pos 2 > 150 m dari Pos 1 maka absen Pos 2 selalu "di luar area" — **cek jarak fisik** Pos 1–Pos 2.
10. **Masa adaptasi 7 hari** (`temuan.masa_adaptasi`, `poin_efektif=0`) disiapkan; baru dipakai di Tahap 2.
11. **Tidak termasuk (sengaja):** iOS/Safari, notifikasi WhatsApp, QR/NFC, modul v1.1.

---

## 9b. Tambahan setelah implementasi (Langkah 2)

12. **Laporan terlambat vs tidak dikirim.** PRD menyebut TC-07 (15.05 = *Terlambat*) dan TC-08 (tak terkirim = *Tidak dikirim*). Tick menandai `TIDAK_DIKIRIM` tepat pada jam lapor + 60 menit (dasar T-06), **tetapi laporan masih bisa dikirim** dan berubah menjadi `TERLAMBAT` sampai jam lapor + `laporan.maks_terlambat_menit` (usulan 180). Mesin temuan Tahap 2 harus memakai status akhir.
13. **Izin disetujui** hangus 5 menit bila patroli tak dimulai (`izin.batas_mulai_menit`).
14. **Override Absen Pulang** disimpan di `jadwal.pulang_override_*` (bukan `serah_terima`, karena bila pengganti mangkir serah terima tidak ada).
15. **Foto:** server men-decode & meng-encode ulang JPEG, menambah stempel server, menyimpan sha256 berkas asli; foto identik milik pengguna sama ditandai `duplikat_dari_id`. Perbandingan *perceptual* (`phash`) disimpan tetapi belum dipakai menandai (foto tampak depan unit memang mirip tiap hari).
16. **Web Push** (VAPID) sudah dikodekan tetapi **belum diuji pengiriman nyata** — butuh HTTPS + kunci VAPID.

17. **Login tanpa PIN (keputusan Product Owner, mengubah FR-01/FR-03).** Semua peran login dengan username + password (satpam min. 6 karakter, admin min. 8). Kunci 5× salah/15 menit, device lock satpam, dan password ulang setelah idle 12 jam tetap berlaku. Kolom `pin_hash` dihapus; `password_hash` wajib.
18. **Satu pintu login.** Form login hanya ada di `/`. Setelah login, `peran` menentukan tujuan: `SATPAM` tetap di `/`, `ADMIN`/`SUPERADMIN` → `/admin`. `/admin` tanpa sesi dikembalikan ke `/`; satpam yang membuka `/admin` dikembalikan ke `/`. Hak akses tetap ditegakkan di server (RoleFilter), bukan oleh pengalihan ini.
19. **UI/UX.** Sistem desain sendiri (`ug.css`, tema terang/gelap/otomatis malam 18.00–06.00, ikon SVG, tanpa Bootstrap). Patroli terpandu (kamera berantai otomatis), panduan izin HP, suara+getar peringatan, dialog (bukan `prompt()`), dasbor admin responsif (sidebar ↔ bottom nav, tabel→kartu di HP).

## 10. Hasil Verifikasi

**Implementasi Tahap 1 (Langkah 2):** 163 uji E2E backend (satu hari kerja penuh, jam simulasi) dan 366 uji Chrome asli (6 ukuran layar, kamera palsu) lulus. **Belum teruji:** HP Android sungguhan (kamera fisik, GPS nyata), Service Worker & Web Push, performa di HP RAM 2 GB/3G (NFR-02), dan MySQL 8 asli.

**Tahap 3 (29 Nov 2026):** 418 uji E2E backend (termasuk 59 baru untuk FR-20/42/46/49/55) dan 922 uji Chrome asli (6 ukuran layar; termasuk patroli dengan 3 foto + laporan tanpa sinyal yang terkirim otomatis setelah sinyal kembali) lulus. Migrasi `2026-11-29-tahap3.sql` diuji pada DB berskema lama. Diuji di MariaDB 10.4 (server sementara, port 3307). **Belum teruji:** mode sinyal lemah di HP Android sungguhan (IndexedDB menyimpan foto, mode pesawat), dan absen di lokasi asli dengan koordinat baru.

### Skema (Langkah 1)

Dimuat bersih ke MariaDB 10.4.28: **42 tabel, 15 trigger**, seed menghasilkan 13 titik/pos dan slot P=3, M=3, L=5. Diuji langsung di DB: perangkat aktif kedua ditolak lalu diterima setelah reset; izin kedua untuk peminta/penyetuju yang sama ditolak; `UPDATE`/`DELETE` pada `laporan` ditolak; `titik_foto` tipe UNIT tanpa `unit_id` ditolak; temuan baru pada periode `DITUTUP` ditolak. **Belum** diuji di MySQL 8 asli (hanya MariaDB).


### Saklar kunci perangkat
FR-02 dapat dimatikan sementara lewat `pengaturan: keamanan.kunci_perangkat` (bawaan seed `true`). Saat mati: satpam login tanpa token perangkat, tidak ada perangkat yang didaftarkan, dan `AuthFilter` tidak memeriksa perangkat. Saat dinyalakan kembali, sesi tanpa perangkat terdaftar langsung ditolak (403) sehingga satpam login ulang dan HP-nya terdaftar. DB pengembangan saat ini: **mati** (keputusan PO); wajib dinyalakan sebelum go-live.

## 11. Status butir PRD §15.1 ("Perlu Konfirmasi Product Owner")

Semua nilai awal sudah tersimpan dan **dapat diubah Superadmin lewat panel tanpa mengubah kode**. Yang masih menunggu keputusan manusia ditandai ❓.

| No | Hal | Nilai awal | Tersimpan di | Diubah lewat | Bekerja di Tahap 1? |
|---|---|---|---|---|---|
| 1 | T-07 patroli > 30 mnt | −2 ringan | `katalog_temuan` (usulan) | Katalog Temuan | Terdeteksi (`melebihi_batas`); poin: Tahap 2 |
| 2 | T-08 tak respons izin | −3 ringan | `katalog_temuan` (usulan) | Katalog Temuan | Izin kedaluwarsa tercatat; poin: Tahap 2 |
| 3 | T-12 / T-13 | −5 sedang / −10 berat | `katalog_temuan` (usulan) | Katalog Temuan | Temuan manual: Tahap 2 |
| 4 | Batas mangkir | 2 jam | `pengaturan` | Pengaturan | Ya (jadwal → MANGKIR) |
| 5 | Patroli < 10 mnt ditandai | aktif, tanpa poin | `pengaturan` | Pengaturan | Ya (antrean tinjauan) |
| 6 | Radius & titik pusat | 150 m | `proyek` | Pengaturan → Area absen | Ya. Koordinat dari Google Maps (−6.5674757, 106.7299187); ❓ uji di lokasi |
| 7 | Daftar unit & urutan rute | sesuai tulisan PRD (19 unit) | `unit`, `titik_foto` | **Rute & Unit** | Ya. ❓ belum dikonfirmasi PO |
| 8 | Masa adaptasi | 7 hari setelah live | `pengaturan` | Pengaturan (tanggal) | Mekanisme: Tahap 2. ❓ tanggal go-live |
| 9 | T-20 & maks cek/shift | −5 sedang; 2×/shift | `katalog_temuan`, `cek_kehadiran_aturan` | Katalog Temuan; Pengaturan → Cek acak | Maks/shift & jam acak: ya; poin: Tahap 2 |

Catatan teknis: batas waktu menjawab cek kehadiran kini **satu sumber** (`pengaturan: cek_kehadiran.batas_respons_menit`) dan dibaca saat cek dipicu — sebelumnya cek acak memakai angka lain yang tersembunyi di tabel aturan (kolom itu dihapus). Perubahan rute berlaku mulai patroli berikutnya (checklist patroli adalah snapshot saat dimulai).

## 12. Mode sinyal lemah (FR-49)

**Cakupan:** foto patroli (titik & temuan), *Selesai & kirim laporan* patroli, Lapor Kendala. **Tidak** termasuk: absen masuk/pulang, mulai patroli, laporan akhir/serah terima, cek kehadiran, karena semuanya butuh waktu dan lokasi saat itu juga (cek kehadiran memang untuk membuktikan petugas hadir *sekarang*).

**Klien** (`core.js` → `UG.antre`): `UG.api(..., { antre: {label, kunci, meta}, batasMs })`. Bila fetch gagal (offline) atau melewati `batasMs` (sinyal lemah: foto 25 dtk), permintaan disimpan di IndexedDB `ug` v2, store `antre` (FormData beserta blob foto), ditambah `tertunda=1` & `klien_at` (jam HP yang sudah disinkronkan ke jam server). Permintaan dengan `kunci` sama yang masih ada di antrean langsung diantrekan agar urutan foto → selesai terjaga. Pengiriman FIFO saat event `online`, tiap 20 dtk, dan sebelum beranda dimuat. Status 0/401/423/429/5xx (≤ 8×) = coba lagi nanti; 4xx lain = dipindah ke daftar *gagal* (ditampilkan di beranda). Item hanya dikirim untuk pengguna yang membuatnya (`uid`). Layar patroli menggabungkan foto yang masih di antrean (`gabungAntre`) sehingga checklist dan tombol Selesai tetap jalan tanpa sinyal.

**Server** (`TertundaService::waktu`): bila `tertunda` + `klien_at`, waktu kejadian = `klien_at`, dengan syarat: dipotong ke *sekarang* bila di masa depan, tidak lebih awal dari batas bawah (mulai patroli / foto terakhir), dan paling lama `offline.maks_tertunda_menit` (240) sebelum diterima. Lebih dari itu ditolak `409 TERTUNDA_KEDALUWARSA`. Tercatat: `berkas.tertunda` + `selisih_klien_detik`, `foto_patroli.diambil_at` = jam di HP, `laporan.tertunda` + `diterima_server_at` (dikirim_at = jam di HP → status tepat/terlambat & durasi patroli dihitung dari jam itu), `kendala.tertunda` + `diterima_server_at`. Bila tick sempat membuat **T-06** untuk slot itu padahal laporan dibuat sebelum batas, T-06 dibatalkan otomatis dengan alasan tercatat di `keputusan_temuan`. Riwayat (laporan, patroli, kendala) menampilkan pil **tertunda N mnt**; rekap Excel kinerja memuat jumlah laporan tertunda per satpam. Idempoten lewat `klien_uuid` (berkas, laporan, kendala; foto temuan tidak digandakan).

**Batas yang disengaja:** jam HP pada dasarnya bisa dimanipulasi. Mitigasinya: jam disinkronkan ke server, ada jendela 240 menit, tanda *tertunda* + selisih selalu tampil ke Superadmin, dan stempel foto server mencantumkan "diambil HH:MM (tertunda)".

