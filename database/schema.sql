-- =====================================================================
-- URBAN GUARD — Skema Database (PRD-UG-2026-V1.1, Bab 11.1)
-- Target : MySQL 8.0.16+ (atau MariaDB 10.5+), InnoDB, utf8mb4
-- Waktu  : seluruh kolom waktu = DATETIME dalam Asia/Jakarta (WIB, +07:00).
--          Sengaja BUKAN TIMESTAMP agar tidak ada konversi zona waktu diam-diam.
-- Cakupan: Tahap 1 + 2 + 3 + backlog v1.1 (agar tidak perlu migrasi merusak).
--          Tabel yang baru aktif di tahap berikutnya ditandai [T2] / [T3] / [v1.1].
-- Trigger immutability ada di berkas terpisah: database/triggers.sql
-- Konvensi: id BIGINT UNSIGNED, proyek_id ada di semua tabel operasional
--           (multi-proyek, FR-50), klien_uuid = kunci idempotensi (anti dobel-klik
--           dan aman untuk antrean sinyal-lemah FR-49).
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET time_zone = '+07:00';

-- ---------------------------------------------------------------------
-- 1. PROYEK, POS, UNIT, TITIK FOTO  (master lokasi)
-- ---------------------------------------------------------------------
CREATE TABLE proyek (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  kode          VARCHAR(20)  NOT NULL,                -- CASA, SSV, LUMINA
  nama          VARCHAR(150) NOT NULL,
  pusat_lat     DECIMAL(10,7) NULL,                   -- titik pusat geofence absen (FR-48)
  pusat_lng     DECIMAL(10,7) NULL,
  radius_m      SMALLINT UNSIGNED NOT NULL DEFAULT 150,
  aktif         TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_proyek_kode (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pos (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  kode             VARCHAR(10)  NOT NULL,             -- POS1, POS2
  nama             VARCHAR(100) NOT NULL,
  urutan_patroli   TINYINT UNSIGNED NOT NULL,         -- 1 = patroli lebih dulu (BR-08)
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pos_kode (proyek_id, kode),
  UNIQUE KEY uq_pos_urutan (proyek_id, urutan_patroli),
  CONSTRAINT fk_pos_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE unit (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id   BIGINT UNSIGNED NOT NULL,
  pos_id      BIGINT UNSIGNED NOT NULL,               -- pos yang bertanggung jawab
  kode        VARCHAR(10)  NOT NULL,                  -- A1, B12A, C15 ...
  nama        VARCHAR(100) NULL,
  aktif       TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_unit_kode (proyek_id, kode),
  KEY ix_unit_pos (pos_id),
  CONSTRAINT fk_unit_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id),
  CONSTRAINT fk_unit_pos    FOREIGN KEY (pos_id)    REFERENCES pos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Titik foto wajib per pos, berurut sesuai rute patroli (FR-17, FR-48).
CREATE TABLE titik_foto (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id     BIGINT UNSIGNED NOT NULL,
  pos_id        BIGINT UNSIGNED NOT NULL,
  tipe          ENUM('SWAFOTO_POS','PERIMETER_LUAR','AREA','UNIT') NOT NULL,
  nama          VARCHAR(100) NOT NULL,                -- tampil di kamera & watermark
  unit_id       BIGINT UNSIGNED NULL,                 -- wajib terisi bila tipe = UNIT
  urutan_rute   SMALLINT UNSIGNED NOT NULL,
  aktif         TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_titik_urutan (pos_id, urutan_rute),
  KEY ix_titik_unit (unit_id),
  CONSTRAINT fk_titik_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id),
  CONSTRAINT fk_titik_pos    FOREIGN KEY (pos_id)    REFERENCES pos(id),
  CONSTRAINT fk_titik_unit   FOREIGN KEY (unit_id)   REFERENCES unit(id),
  CONSTRAINT ck_titik_unit   CHECK ((tipe = 'UNIT') = (unit_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. PENGGUNA, AKSES PROYEK, PERANGKAT, SESI  (FR-01..04)
-- ---------------------------------------------------------------------
CREATE TABLE pengguna (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  username         VARCHAR(50)  NOT NULL,
  nama_lengkap     VARCHAR(150) NOT NULL,
  peran            ENUM('SATPAM','SUPERADMIN') NOT NULL,
  password_hash    VARCHAR(255) NOT NULL,             -- password_hash(); login = username + password (semua peran)
  no_hp            VARCHAR(20)  NULL,
  foto_profil      VARCHAR(40)  NULL,                 -- nama file di writable/uploads/profil (diatur Superadmin)
  notif_dikecualikan TINYINT(1) NOT NULL DEFAULT 0,   -- 1 = boleh absen masuk walau notifikasi HP tidak aktif
  aktif            TINYINT(1) NOT NULL DEFAULT 1,
  gagal_login      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  terkunci_sampai  DATETIME NULL,                     -- 5x salah = kunci 15 menit (NFR-05)
  password_diubah_at DATETIME NULL,
  terakhir_login_at DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at       DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pengguna_username (username),
  KEY ix_pengguna_peran (peran, aktif)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pengguna boleh bekerja di proyek mana (multi-tenant). Superadmin: semua baris proyek.
CREATE TABLE akses_proyek (
  pengguna_id BIGINT UNSIGNED NOT NULL,
  proyek_id   BIGINT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (pengguna_id, proyek_id),
  CONSTRAINT fk_akses_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id),
  CONSTRAINT fk_akses_proyek   FOREIGN KEY (proyek_id)   REFERENCES proyek(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Device lock hanya untuk SATPAM (FR-02, BR-22). Admin tidak didaftarkan di sini.
CREATE TABLE perangkat (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pengguna_id       BIGINT UNSIGNED NOT NULL,
  token_hash        CHAR(64) NOT NULL,                -- SHA-256 dari token acak 256-bit di localStorage/IndexedDB
  fingerprint_hash  CHAR(64) NULL,                    -- hanya informasi tambahan, TIDAK dipakai sbg bukti
  user_agent        VARCHAR(255) NULL,
  info_perangkat    VARCHAR(255) NULL,
  status            ENUM('AKTIF','DIRESET') NOT NULL DEFAULT 'AKTIF',
  didaftarkan_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  terakhir_dipakai_at DATETIME NULL,
  direset_oleh      BIGINT UNSIGNED NULL,
  direset_at        DATETIME NULL,
  alasan_reset      VARCHAR(255) NULL,
  -- Penjamin DB: maksimal 1 perangkat AKTIF per pengguna (NULL tidak bentrok di UNIQUE).
  aktif_key         BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'AKTIF', pengguna_id, NULL)) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_perangkat_aktif (aktif_key),
  UNIQUE KEY uq_perangkat_token (token_hash),
  KEY ix_perangkat_pengguna (pengguna_id),
  CONSTRAINT fk_perangkat_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id),
  CONSTRAINT fk_perangkat_reset    FOREIGN KEY (direset_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Token sesi opaque (bukan JWT) agar bisa dicabut seketika saat reset perangkat.
CREATE TABLE sesi_login (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pengguna_id        BIGINT UNSIGNED NOT NULL,
  perangkat_id       BIGINT UNSIGNED NULL,
  token_hash         CHAR(64) NOT NULL,
  dibuat_at          DATETIME NOT NULL,
  kadaluarsa_at      DATETIME NOT NULL,               -- dibuat_at + 30 hari
  terakhir_aktif_at  DATETIME NOT NULL,               -- idle > 12 jam => wajib password ulang
  terverifikasi_at   DATETIME NOT NULL,
  ip                 VARCHAR(45) NULL,
  dicabut_at         DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sesi_token (token_hash),
  KEY ix_sesi_pengguna (pengguna_id, dicabut_at),
  CONSTRAINT fk_sesi_pengguna  FOREIGN KEY (pengguna_id)  REFERENCES pengguna(id),
  CONSTRAINT fk_sesi_perangkat FOREIGN KEY (perangkat_id) REFERENCES perangkat(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE percobaan_login (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(50) NOT NULL,
  pengguna_id   BIGINT UNSIGNED NULL,
  berhasil      TINYINT(1) NOT NULL,
  alasan        VARCHAR(50) NULL,                     -- PASSWORD_SALAH, PERANGKAT_TERKUNCI, AKUN_TERKUNCI ...
  ip            VARCHAR(45) NULL,
  dibuat_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_login_username (username, dibuat_at),
  KEY ix_login_ip (ip, dibuat_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE push_subscription (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pengguna_id   BIGINT UNSIGNED NOT NULL,
  perangkat_id  BIGINT UNSIGNED NULL,
  endpoint      VARCHAR(512) NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,                    -- SHA-256(endpoint) utk UNIQUE
  p256dh        VARCHAR(255) NOT NULL,
  auth          VARCHAR(255) NOT NULL,
  aktif         TINYINT(1) NOT NULL DEFAULT 1,
  gagal_berturut TINYINT UNSIGNED NOT NULL DEFAULT 0, -- nonaktifkan bila 404/410
  mati_at       DATETIME NULL,                        -- endpoint mati permanen: HP harus membuat langganan baru
  terakhir_tampil_at DATETIME NULL,                   -- bukti terakhir notifikasi tampil di HP ini
  dibuat_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_push_endpoint (endpoint_hash),
  KEY ix_push_pengguna (pengguna_id, aktif),
  CONSTRAINT fk_push_pengguna  FOREIGN KEY (pengguna_id)  REFERENCES pengguna(id),
  CONSTRAINT fk_push_perangkat FOREIGN KEY (perangkat_id) REFERENCES perangkat(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. BERKAS (foto/dokumen) & LAMPIRAN
-- ---------------------------------------------------------------------
CREATE TABLE berkas (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id         BIGINT UNSIGNED NOT NULL,
  pemilik_id        BIGINT UNSIGNED NOT NULL,         -- pengunggah
  jenis             ENUM('FOTO','DOKUMEN','VIDEO') NOT NULL DEFAULT 'FOTO',
  kategori          ENUM('ABSEN','PATROLI','PATROLI_TEMUAN','CEK_KEHADIRAN','SERAH_TERIMA',
                         'BUKTI','SP','PAKET','KEJADIAN','LAINNYA') NOT NULL,
  path_relatif      VARCHAR(255) NOT NULL,            -- di luar webroot; disajikan lewat controller berotorisasi
  mime              VARCHAR(100) NOT NULL,
  ukuran_byte       INT UNSIGNED NOT NULL,
  lebar             SMALLINT UNSIGNED NULL,
  tinggi            SMALLINT UNSIGNED NULL,
  rotasi            SMALLINT UNSIGNED NOT NULL DEFAULT 0, -- arah tampil: 0/90/180/270 searah jarum jam (file asli tidak diubah)
  sha256            CHAR(64) NOT NULL,                -- deteksi foto identik/dipakai ulang (RSK-04)
  phash             BIGINT UNSIGNED NULL,             -- dHash 64-bit: deteksi foto mirip
  duplikat_dari_id  BIGINT UNSIGNED NULL,             -- diisi bila sha256/phash sama dgn foto lama pengguna yg sama
  watermark_teks    VARCHAR(255) NULL,
  lat               DECIMAL(10,7) NULL,
  lng               DECIMAL(10,7) NULL,
  akurasi_m         DECIMAL(8,2) NULL,
  diterima_at       DATETIME NOT NULL,                -- WAKTU SERVER (otoritatif)
  klien_diambil_at  DATETIME NULL,                    -- jam di HP (informasi)
  selisih_klien_detik INT NULL,                       -- diterima_at - klien_diambil_at
  tertunda          TINYINT(1) NOT NULL DEFAULT 0,    -- dikirim dari antrean offline (FR-49)
  retensi_sampai    DATE NULL,                        -- foto unit 90 hari, lainnya 12 bulan (NFR-06)
  dihapus_at        DATETIME NULL,                    -- diisi job purge; baris tetap sbg jejak
  klien_uuid        CHAR(36) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_berkas_uuid (klien_uuid),
  KEY ix_berkas_sha (sha256),
  KEY ix_berkas_phash (phash),
  KEY ix_berkas_retensi (retensi_sampai, dihapus_at),
  KEY ix_berkas_pemilik (pemilik_id, diterima_at),
  CONSTRAINT fk_berkas_proyek  FOREIGN KEY (proyek_id)  REFERENCES proyek(id),
  CONSTRAINT fk_berkas_pemilik FOREIGN KEY (pemilik_id) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lampiran polimorfik: bukti untuk temuan, klarifikasi, kendala, SP, dst.
CREATE TABLE lampiran (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id     BIGINT UNSIGNED NOT NULL,
  pemilik_tipe  ENUM('TEMUAN','KLARIFIKASI','KENDALA','KEPUTUSAN','SP','KEJADIAN','CATATAN_TAMBAHAN') NOT NULL,
  pemilik_id    BIGINT UNSIGNED NOT NULL,
  berkas_id     BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lampiran (pemilik_tipe, pemilik_id, berkas_id),
  CONSTRAINT fk_lampiran_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id),
  CONSTRAINT fk_lampiran_berkas FOREIGN KEY (berkas_id) REFERENCES berkas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. PENGATURAN  (FR-48) — nilai dinamis tanpa ubah kode
-- ---------------------------------------------------------------------
CREATE TABLE pengaturan (
  proyek_id    BIGINT UNSIGNED NOT NULL,
  kunci        VARCHAR(80) NOT NULL,
  nilai        JSON NOT NULL,
  deskripsi    VARCHAR(255) NULL,
  diubah_oleh  BIGINT UNSIGNED NULL,
  diubah_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (proyek_id, kunci),
  CONSTRAINT fk_pengaturan_proyek FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_pengaturan_oleh   FOREIGN KEY (diubah_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Template slot laporan per kode shift (FR-21). Jam lapor bisa diubah Superadmin.
CREATE TABLE template_slot (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  kode_shift       ENUM('L','P','M') NOT NULL,
  jenis            ENUM('AWAL','AREA','AKHIR') NOT NULL,
  jam              TIME NOT NULL,
  hari_offset      TINYINT UNSIGNED NOT NULL DEFAULT 0, -- 1 = lewat tengah malam (tanggal shift + 1)
  patroli          TINYINT(1) NOT NULL,                 -- AWAL/AREA = 1, AKHIR = 0
  pos1_dulu        TINYINT(1) NOT NULL DEFAULT 0,       -- BR-08 (14.00 & 02.00)
  batas_kirim_menit SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  PRIMARY KEY (id),
  UNIQUE KEY uq_template_slot (proyek_id, kode_shift, jenis, jam),
  CONSTRAINT fk_tslot_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. JADWAL & SLOT LAPORAN  (FR-05, FR-06, FR-21)
-- ---------------------------------------------------------------------
CREATE TABLE jadwal (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id     BIGINT UNSIGNED NOT NULL,
  pengguna_id   BIGINT UNSIGNED NOT NULL,
  tanggal       DATE NOT NULL,                        -- tanggal MULAI shift (M: mulai 20.00 tgl ini)
  kode_shift    ENUM('L','P','M','OFF') NOT NULL,
  jenis_off     ENUM('LIBUR','IZIN','SAKIT','CUTI') NULL,
  pos_id        BIGINT UNSIGNED NULL,                 -- L->Pos2, P/M->Pos1 (BR-01); NULL bila OFF
  mulai_at      DATETIME NULL,
  selesai_at    DATETIME NULL,
  status        ENUM('TERJADWAL','BERTUGAS','SELESAI','MANGKIR','DIBATALKAN') NOT NULL DEFAULT 'TERJADWAL',
  pulang_override_oleh   BIGINT UNSIGNED NULL,       -- Admin membuka Absen Pulang bila pengganti tak hadir (usulan doc §9.4)
  pulang_override_alasan VARCHAR(255) NULL,
  pulang_override_at     DATETIME NULL,
  created_by    BIGINT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_jadwal_orang_tgl (pengguna_id, tanggal),
  KEY ix_jadwal_tgl (proyek_id, tanggal, kode_shift),
  KEY ix_jadwal_status (proyek_id, status, mulai_at),
  CONSTRAINT fk_jadwal_proyek   FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_jadwal_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id),
  CONSTRAINT fk_jadwal_pos      FOREIGN KEY (pos_id)      REFERENCES pos(id),
  CONSTRAINT fk_jadwal_oleh     FOREIGN KEY (created_by)  REFERENCES pengguna(id),
  CONSTRAINT fk_jadwal_override FOREIGN KEY (pulang_override_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jadwal_perubahan (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id     BIGINT UNSIGNED NOT NULL,
  jadwal_id     BIGINT UNSIGNED NOT NULL,
  kode_lama     ENUM('L','P','M','OFF') NULL,
  kode_baru     ENUM('L','P','M','OFF') NOT NULL,
  jenis         ENUM('INPUT','IMPOR','TUKAR','IZIN','SAKIT','KOREKSI') NOT NULL,
  alasan        VARCHAR(255) NULL,                    -- wajib utk selain INPUT/IMPOR (FR-06, divalidasi di app)
  diubah_oleh   BIGINT UNSIGNED NOT NULL,
  diubah_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_jperub_jadwal (jadwal_id),
  CONSTRAINT fk_jperub_jadwal FOREIGN KEY (jadwal_id)   REFERENCES jadwal(id),
  CONSTRAINT fk_jperub_oleh   FOREIGN KEY (diubah_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE slot_laporan (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id       BIGINT UNSIGNED NOT NULL,
  jadwal_id       BIGINT UNSIGNED NOT NULL,
  pengguna_id     BIGINT UNSIGNED NOT NULL,
  pos_id          BIGINT UNSIGNED NOT NULL,
  jenis           ENUM('AWAL','AREA','AKHIR') NOT NULL,
  patroli         TINYINT(1) NOT NULL,
  pos1_dulu       TINYINT(1) NOT NULL DEFAULT 0,
  jam_lapor       DATETIME NOT NULL,
  batas_kirim_at  DATETIME NOT NULL,                  -- jam_lapor + batas_kirim_menit (default 60)
  status          ENUM('MENUNGGU','TEPAT_WAKTU','TERLAMBAT','TIDAK_DIKIRIM') NOT NULL DEFAULT 'MENUNGGU',
  dikirim_at      DATETIME NULL,
  pengingat_at    DATETIME NULL,                      -- push H-15 menit sudah dikirim (FR-19)
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_slot (jadwal_id, jenis, jam_lapor),
  KEY ix_slot_jam (proyek_id, jam_lapor, pos_id),     -- cek urutan Pos1 -> Pos2 (BR-08)
  KEY ix_slot_tick (status, batas_kirim_at),          -- job penanda TIDAK_DIKIRIM
  KEY ix_slot_orang (pengguna_id, jam_lapor),
  CONSTRAINT fk_slot_proyek   FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_slot_jadwal   FOREIGN KEY (jadwal_id)   REFERENCES jadwal(id),
  CONSTRAINT fk_slot_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id),
  CONSTRAINT fk_slot_pos      FOREIGN KEY (pos_id)      REFERENCES pos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. ABSENSI  (FR-08..11)
-- ---------------------------------------------------------------------
CREATE TABLE absensi (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  jadwal_id        BIGINT UNSIGNED NOT NULL,
  pengguna_id      BIGINT UNSIGNED NOT NULL,
  jenis            ENUM('MASUK','PULANG') NOT NULL,
  waktu_server     DATETIME NOT NULL,
  berkas_id        BIGINT UNSIGNED NULL,              -- swafoto (NULL = absen manual oleh Superadmin)
  lat              DECIMAL(10,7) NULL,
  lng              DECIMAL(10,7) NULL,
  akurasi_m        DECIMAL(8,2) NULL,
  jarak_m          INT UNSIGNED NULL,
  di_luar_area     TINYINT(1) NOT NULL DEFAULT 0,
  status_waktu     ENUM('TEPAT_WAKTU','TERLAMBAT_RINGAN','TERLAMBAT') NULL, -- hanya MASUK (BR-02/03)
  menit_terlambat  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  tinjauan_status  ENUM('TIDAK_PERLU','MENUNGGU','DITERIMA','DIJADIKAN_TEMUAN') NOT NULL DEFAULT 'TIDAK_PERLU',
  ditinjau_oleh    BIGINT UNSIGNED NULL,
  ditinjau_at      DATETIME NULL,
  catatan_tinjauan VARCHAR(255) NULL,
  klien_uuid       CHAR(36) NULL,
  manual           TINYINT(1) NOT NULL DEFAULT 0,     -- dicatat manual oleh Superadmin (modul Riwayat)
  dikoreksi_at     DATETIME NULL,                     -- terakhir dikoreksi (jejak di koreksi_riwayat)
  dibatalkan_at    DATETIME NULL,                     -- "dihapus" dari riwayat: disembunyikan, bisa dipulihkan
  PRIMARY KEY (id),
  UNIQUE KEY uq_absensi (jadwal_id, jenis),
  UNIQUE KEY uq_absensi_uuid (klien_uuid),
  KEY ix_absensi_tinjau (proyek_id, tinjauan_status),
  KEY ix_absensi_waktu (proyek_id, waktu_server),
  CONSTRAINT fk_absen_proyek   FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_absen_jadwal   FOREIGN KEY (jadwal_id)   REFERENCES jadwal(id),
  CONSTRAINT fk_absen_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id),
  CONSTRAINT fk_absen_berkas   FOREIGN KEY (berkas_id)   REFERENCES berkas(id),
  CONSTRAINT fk_absen_tinjau   FOREIGN KEY (ditinjau_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. IZIN KELUAR POS & STATUS PETUGAS  (FR-12..15, BR-06/07)
-- ---------------------------------------------------------------------
CREATE TABLE izin_keluar_pos (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id          BIGINT UNSIGNED NOT NULL,
  jenis              ENUM('PATROLI','BANTU_PENGHUNI','TOILET_IBADAH') NOT NULL,
  peminta_id         BIGINT UNSIGNED NOT NULL,
  peminta_jadwal_id  BIGINT UNSIGNED NOT NULL,
  pos_id             BIGINT UNSIGNED NOT NULL,        -- pos asal peminta
  slot_laporan_id    BIGINT UNSIGNED NULL,            -- wajib bila jenis = PATROLI
  penyetuju_id       BIGINT UNSIGNED NULL,
  penyetuju_jadwal_id BIGINT UNSIGNED NULL,
  status             ENUM('MENUNGGU','DISETUJUI','BERLANGSUNG','SELESAI',
                          'DIBATALKAN','KEDALUWARSA','HANGUS') NOT NULL DEFAULT 'MENUNGGU',
  diminta_at         DATETIME NOT NULL,
  kedaluwarsa_at     DATETIME NOT NULL,               -- diminta_at + 10 menit (BR-07)
  disetujui_at       DATETIME NULL,
  batas_mulai_at     DATETIME NULL,                   -- HANGUS bila tak dimulai (USULAN, lihat doc §9)
  mulai_at           DATETIME NULL,                   -- tombol MULAI PATROLI / otomatis utk non-patroli
  kembali_at         DATETIME NULL,                   -- KEMBALI KE POS / patroli terkirim
  catatan            VARCHAR(255) NULL,
  admin_diberi_tahu_at DATETIME NULL,
  klien_uuid         CHAR(36) NULL,
  -- Penjamin DB (BR-06): 1 izin aktif per peminta, 1 izin yang ditopang per penyetuju.
  aktif_peminta_key  BIGINT UNSIGNED GENERATED ALWAYS AS
      (IF(status IN ('MENUNGGU','DISETUJUI','BERLANGSUNG'), peminta_id, NULL)) STORED,
  aktif_penyetuju_key BIGINT UNSIGNED GENERATED ALWAYS AS
      (IF(status IN ('DISETUJUI','BERLANGSUNG'), penyetuju_id, NULL)) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_izin_peminta_aktif (aktif_peminta_key),
  UNIQUE KEY uq_izin_penyetuju_aktif (aktif_penyetuju_key),
  UNIQUE KEY uq_izin_uuid (klien_uuid),
  KEY ix_izin_status (proyek_id, status, kedaluwarsa_at),
  KEY ix_izin_slot (slot_laporan_id),
  CONSTRAINT fk_izin_proyek    FOREIGN KEY (proyek_id)         REFERENCES proyek(id),
  CONSTRAINT fk_izin_peminta   FOREIGN KEY (peminta_id)        REFERENCES pengguna(id),
  CONSTRAINT fk_izin_pjadwal   FOREIGN KEY (peminta_jadwal_id) REFERENCES jadwal(id),
  CONSTRAINT fk_izin_pos       FOREIGN KEY (pos_id)            REFERENCES pos(id),
  CONSTRAINT fk_izin_slot      FOREIGN KEY (slot_laporan_id)   REFERENCES slot_laporan(id),
  CONSTRAINT fk_izin_penyetuju FOREIGN KEY (penyetuju_id)      REFERENCES pengguna(id),
  CONSTRAINT fk_izin_sjadwal   FOREIGN KEY (penyetuju_jadwal_id) REFERENCES jadwal(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Satu baris per shift yang sedang/pernah bertugas. Baris ini yang di-LOCK saat transisi.
CREATE TABLE status_petugas (
  jadwal_id        BIGINT UNSIGNED NOT NULL,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  pengguna_id      BIGINT UNSIGNED NOT NULL,
  pos_id           BIGINT UNSIGNED NOT NULL,
  status           ENUM('STANDBY','PATROLI','DI_LUAR_POS') NOT NULL DEFAULT 'STANDBY',
  izin_keluar_id   BIGINT UNSIGNED NULL,              -- izin milik sendiri yang sedang berjalan
  kunci_untuk_izin_id BIGINT UNSIGNED NULL,           -- terkunci Standby karena menyetujui izin rekan
  versi            INT UNSIGNED NOT NULL DEFAULT 0,   -- optimistic lock tambahan
  diubah_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (jadwal_id),
  KEY ix_stpetugas_proyek (proyek_id, status),
  CONSTRAINT fk_stp_jadwal   FOREIGN KEY (jadwal_id)           REFERENCES jadwal(id),
  CONSTRAINT fk_stp_proyek   FOREIGN KEY (proyek_id)           REFERENCES proyek(id),
  CONSTRAINT fk_stp_pengguna FOREIGN KEY (pengguna_id)         REFERENCES pengguna(id),
  CONSTRAINT fk_stp_pos      FOREIGN KEY (pos_id)              REFERENCES pos(id),
  CONSTRAINT fk_stp_izin     FOREIGN KEY (izin_keluar_id)      REFERENCES izin_keluar_pos(id),
  CONSTRAINT fk_stp_kunci    FOREIGN KEY (kunci_untuk_izin_id) REFERENCES izin_keluar_pos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8. PATROLI  (FR-17, FR-18, BR-09)
-- ---------------------------------------------------------------------
CREATE TABLE patroli (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  slot_laporan_id  BIGINT UNSIGNED NOT NULL,
  jadwal_id        BIGINT UNSIGNED NOT NULL,
  pengguna_id      BIGINT UNSIGNED NOT NULL,
  pos_id           BIGINT UNSIGNED NOT NULL,
  izin_keluar_id   BIGINT UNSIGNED NULL,
  status           ENUM('BERJALAN','SELESAI','DIBATALKAN') NOT NULL DEFAULT 'BERJALAN',
  mulai_at         DATETIME NOT NULL,
  batas_selesai_at DATETIME NOT NULL,                 -- mulai + 30 menit (acuan timer UI)
  selesai_at       DATETIME NULL,
  durasi_detik     INT UNSIGNED NULL,
  kondisi          ENUM('AMAN','ADA_TEMUAN') NULL,
  narasi           TEXT NULL,                         -- wajib >= 20 karakter bila ADA_TEMUAN
  melebihi_batas   TINYINT(1) NOT NULL DEFAULT 0,     -- > 30 menit (dasar T-07)
  terlalu_singkat  TINYINT(1) NOT NULL DEFAULT 0,     -- < 10 menit -> antrean tinjauan (BR-09)
  tinjauan_status  ENUM('TIDAK_PERLU','MENUNGGU','DITERIMA','DIJADIKAN_TEMUAN') NOT NULL DEFAULT 'TIDAK_PERLU',
  klien_uuid       CHAR(36) NULL,
  manual           TINYINT(1) NOT NULL DEFAULT 0,     -- dicatat manual oleh Superadmin (modul Riwayat)
  dikoreksi_at     DATETIME NULL,                     -- terakhir dikoreksi (jejak di koreksi_riwayat)
  dibatalkan_at    DATETIME NULL,                     -- "dihapus" dari riwayat: disembunyikan, bisa dipulihkan
  -- Maksimal 1 patroli non-batal per slot.
  aktif_slot_key   BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status <> 'DIBATALKAN', slot_laporan_id, NULL)) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_patroli_slot (aktif_slot_key),
  UNIQUE KEY uq_patroli_uuid (klien_uuid),
  KEY ix_patroli_tinjau (proyek_id, tinjauan_status),
  KEY ix_patroli_mulai (proyek_id, mulai_at),
  CONSTRAINT fk_patroli_proyek   FOREIGN KEY (proyek_id)       REFERENCES proyek(id),
  CONSTRAINT fk_patroli_slot     FOREIGN KEY (slot_laporan_id) REFERENCES slot_laporan(id),
  CONSTRAINT fk_patroli_jadwal   FOREIGN KEY (jadwal_id)       REFERENCES jadwal(id),
  CONSTRAINT fk_patroli_pengguna FOREIGN KEY (pengguna_id)     REFERENCES pengguna(id),
  CONSTRAINT fk_patroli_pos      FOREIGN KEY (pos_id)          REFERENCES pos(id),
  CONSTRAINT fk_patroli_izin     FOREIGN KEY (izin_keluar_id)  REFERENCES izin_keluar_pos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Checklist = baris yang dibuat saat patroli dimulai (snapshot titik_foto), foto_id NULL
-- sampai difoto. Foto TEMUAN ditambah belakangan. Tombol Selesai terkunci selama masih
-- ada baris jenis TITIK dengan berkas_id NULL (TC-04).
CREATE TABLE foto_patroli (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  patroli_id       BIGINT UNSIGNED NOT NULL,
  jenis            ENUM('TITIK','TEMUAN') NOT NULL,
  titik_foto_id    BIGINT UNSIGNED NULL,              -- NULL utk TEMUAN
  nama_titik       VARCHAR(100) NULL,                 -- snapshot nama saat patroli
  urutan_rute      SMALLINT UNSIGNED NULL,
  unit_id          BIGINT UNSIGNED NULL,              -- terisi bila titik = tampak depan unit
  berkas_id        BIGINT UNSIGNED NULL,
  diambil_at       DATETIME NULL,                     -- waktu server; dasar FR-51
  percobaan        TINYINT UNSIGNED NOT NULL DEFAULT 0, -- jumlah ambil ulang sebelum kirim
  klien_uuid       CHAR(36) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_fp_titik (patroli_id, titik_foto_id),
  UNIQUE KEY uq_fp_uuid (klien_uuid),
  KEY ix_fp_unit (proyek_id, unit_id, diambil_at),    -- FR-51: cari foto per unit & tanggal
  KEY ix_fp_patroli (patroli_id, jenis),
  CONSTRAINT fk_fp_proyek  FOREIGN KEY (proyek_id)     REFERENCES proyek(id),
  CONSTRAINT fk_fp_patroli FOREIGN KEY (patroli_id)    REFERENCES patroli(id),
  CONSTRAINT fk_fp_titik   FOREIGN KEY (titik_foto_id) REFERENCES titik_foto(id),
  CONSTRAINT fk_fp_unit    FOREIGN KEY (unit_id)       REFERENCES unit(id),
  CONSTRAINT fk_fp_berkas  FOREIGN KEY (berkas_id)     REFERENCES berkas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9. LAPORAN, CATATAN TAMBAHAN, KENDALA, SERAH TERIMA  (FR-22..28)
-- ---------------------------------------------------------------------
-- IMMUTABLE (trigger di triggers.sql): tidak boleh UPDATE/DELETE (BR-11, D-08).
CREATE TABLE laporan (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  slot_laporan_id  BIGINT UNSIGNED NOT NULL,
  jenis            ENUM('AWAL','AREA','AKHIR') NOT NULL,
  pengguna_id      BIGINT UNSIGNED NOT NULL,
  jadwal_id        BIGINT UNSIGNED NOT NULL,
  pos_id           BIGINT UNSIGNED NOT NULL,
  patroli_id       BIGINT UNSIGNED NULL,              -- AWAL/AREA
  kondisi          ENUM('AMAN','ADA_TEMUAN') NULL,
  narasi           TEXT NULL,
  lampu_mati_jumlah SMALLINT UNSIGNED NULL,
  paket_belum_diambil SMALLINT UNSIGNED NULL,         -- diisi angka (FR-22)
  isi_json         JSON NULL,                         -- checklist perlengkapan pos, dsb (fleksibel)
  status_waktu     ENUM('TEPAT_WAKTU','TERLAMBAT') NOT NULL,
  menit_terlambat  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  dikirim_at       DATETIME NOT NULL,                 -- waktu server; bila tertunda = waktu di HP (jam tersinkron server)
  tertunda         TINYINT(1) NOT NULL DEFAULT 0,     -- dikirim dari antrean HP tanpa sinyal (FR-49)
  diterima_server_at DATETIME NULL,                   -- bila tertunda: saat server menerima (selisih = ini - dikirim_at)
  klien_uuid       CHAR(36) NULL,
  manual           TINYINT(1) NOT NULL DEFAULT 0,     -- dicatat manual oleh Superadmin (modul Riwayat)
  dikoreksi_at     DATETIME NULL,                     -- terakhir dikoreksi (jejak di koreksi_riwayat)
  dibatalkan_at    DATETIME NULL,                     -- "dihapus" dari riwayat: disembunyikan, bisa dipulihkan
  PRIMARY KEY (id),
  UNIQUE KEY uq_laporan_slot (slot_laporan_id),
  UNIQUE KEY uq_laporan_uuid (klien_uuid),
  KEY ix_laporan_proyek (proyek_id, dikirim_at),
  KEY ix_laporan_orang (pengguna_id, dikirim_at),
  CONSTRAINT fk_laporan_proyek   FOREIGN KEY (proyek_id)       REFERENCES proyek(id),
  CONSTRAINT fk_laporan_slot     FOREIGN KEY (slot_laporan_id) REFERENCES slot_laporan(id),
  CONSTRAINT fk_laporan_pengguna FOREIGN KEY (pengguna_id)     REFERENCES pengguna(id),
  CONSTRAINT fk_laporan_jadwal   FOREIGN KEY (jadwal_id)       REFERENCES jadwal(id),
  CONSTRAINT fk_laporan_pos      FOREIGN KEY (pos_id)          REFERENCES pos(id),
  CONSTRAINT fk_laporan_patroli  FOREIGN KEY (patroli_id)      REFERENCES patroli(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- IMMUTABLE
CREATE TABLE catatan_tambahan (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id    BIGINT UNSIGNED NOT NULL,
  laporan_id   BIGINT UNSIGNED NOT NULL,
  pengguna_id  BIGINT UNSIGNED NOT NULL,
  narasi       TEXT NOT NULL,
  dibuat_at    DATETIME NOT NULL,
  klien_uuid   CHAR(36) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_catatan_uuid (klien_uuid),
  KEY ix_catatan_laporan (laporan_id),
  CONSTRAINT fk_catatan_proyek   FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_catatan_laporan  FOREIGN KEY (laporan_id)  REFERENCES laporan(id),
  CONSTRAINT fk_catatan_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- IMMUTABLE. Pendukung klarifikasi; tidak menghapus temuan otomatis (FR-25, BR-16).
CREATE TABLE kendala (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  pengguna_id      BIGINT UNSIGNED NOT NULL,
  jadwal_id        BIGINT UNSIGNED NULL,
  slot_laporan_id  BIGINT UNSIGNED NULL,
  jenis            ENUM('HP_MATI','SINYAL','MENANGANI_KEJADIAN','SAKIT','LAINNYA') NOT NULL,
  narasi           TEXT NOT NULL,
  dibuat_at        DATETIME NOT NULL,
  tertunda         TINYINT(1) NOT NULL DEFAULT 0,     -- FR-49
  diterima_server_at DATETIME NULL,
  klien_uuid       CHAR(36) NULL,
  manual           TINYINT(1) NOT NULL DEFAULT 0,     -- dicatat manual oleh Superadmin (modul Riwayat)
  dikoreksi_at     DATETIME NULL,                     -- terakhir dikoreksi (jejak di koreksi_riwayat)
  dibatalkan_at    DATETIME NULL,                     -- "dihapus" dari riwayat: disembunyikan, bisa dipulihkan
  PRIMARY KEY (id),
  UNIQUE KEY uq_kendala_uuid (klien_uuid),
  KEY ix_kendala_orang (pengguna_id, dibuat_at),
  CONSTRAINT fk_kendala_proyek   FOREIGN KEY (proyek_id)       REFERENCES proyek(id),
  CONSTRAINT fk_kendala_pengguna FOREIGN KEY (pengguna_id)     REFERENCES pengguna(id),
  CONSTRAINT fk_kendala_jadwal   FOREIGN KEY (jadwal_id)       REFERENCES jadwal(id),
  CONSTRAINT fk_kendala_slot     FOREIGN KEY (slot_laporan_id) REFERENCES slot_laporan(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE serah_terima (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id          BIGINT UNSIGNED NOT NULL,
  pos_id             BIGINT UNSIGNED NOT NULL,
  jadwal_lama_id     BIGINT UNSIGNED NOT NULL,
  jadwal_baru_id     BIGINT UNSIGNED NULL,            -- NULL bila pengganti tidak ada/OFF (butuh override)
  laporan_akhir_id   BIGINT UNSIGNED NOT NULL,        -- laporan AKHIR (immutable) milik petugas lama
  perlengkapan_json  JSON NULL,                       -- snapshot cek inventaris pos [{id,nama,standar,kondisi,ada,catatan}]
  kejadian_teks      TEXT NULL,
  pesan_petugas_baru TEXT NULL,
  paket_masuk        SMALLINT UNSIGNED NULL,          -- angka; semua pos (keranjang paket di Pos 1 & 2)
  paket_diambil      SMALLINT UNSIGNED NULL,
  paket_sisa         SMALLINT UNSIGNED NULL,
  pintu_kamar_dibukakan SMALLINT UNSIGNED NULL,
  jumlah_tamu        SMALLINT UNSIGNED NULL,          -- D-10: cukup angka
  foto_rak_berkas_id BIGINT UNSIGNED NULL,            -- wajib utk Pos 1 (divalidasi di app)
  dikirim_at         DATETIME NOT NULL,
  status             ENUM('MENUNGGU','DITERIMA','DITERIMA_DENGAN_CATATAN') NOT NULL DEFAULT 'MENUNGGU',
  dikonfirmasi_oleh  BIGINT UNSIGNED NULL,
  dikonfirmasi_at    DATETIME NULL,
  catatan_penerima   TEXT NULL,                       -- wajib bila DITERIMA_DENGAN_CATATAN
  batas_konfirmasi_at DATETIME NOT NULL,              -- dikirim_at + 15 menit (FR-28)
  pengingat_at       DATETIME NULL,
  klien_uuid         CHAR(36) NULL,
  manual           TINYINT(1) NOT NULL DEFAULT 0,     -- dicatat manual oleh Superadmin (modul Riwayat)
  dikoreksi_at     DATETIME NULL,                     -- terakhir dikoreksi (jejak di koreksi_riwayat)
  dibatalkan_at    DATETIME NULL,                     -- "dihapus" dari riwayat: disembunyikan, bisa dipulihkan
  PRIMARY KEY (id),
  UNIQUE KEY uq_st_laporan (laporan_akhir_id),
  UNIQUE KEY uq_st_lama (jadwal_lama_id),
  UNIQUE KEY uq_st_uuid (klien_uuid),
  KEY ix_st_baru (jadwal_baru_id, status),
  KEY ix_st_tick (status, batas_konfirmasi_at),
  CONSTRAINT fk_st_proyek   FOREIGN KEY (proyek_id)         REFERENCES proyek(id),
  CONSTRAINT fk_st_pos      FOREIGN KEY (pos_id)            REFERENCES pos(id),
  CONSTRAINT fk_st_lama     FOREIGN KEY (jadwal_lama_id)    REFERENCES jadwal(id),
  CONSTRAINT fk_st_baru     FOREIGN KEY (jadwal_baru_id)    REFERENCES jadwal(id),
  CONSTRAINT fk_st_laporan  FOREIGN KEY (laporan_akhir_id)  REFERENCES laporan(id),
  CONSTRAINT fk_st_rak      FOREIGN KEY (foto_rak_berkas_id) REFERENCES berkas(id),
  CONSTRAINT fk_st_konfirm  FOREIGN KEY (dikonfirmasi_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 10. CEK KEHADIRAN ACAK  (FR-52..55, BR-23)
-- ---------------------------------------------------------------------
CREATE TABLE cek_kehadiran_aturan (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id          BIGINT UNSIGNED NOT NULL,
  kode_shift         ENUM('L','P','M') NOT NULL,
  aktif              TINYINT(1) NOT NULL DEFAULT 1,
  maks_per_shift     TINYINT UNSIGNED NOT NULL DEFAULT 2,
  mulai_offset_menit SMALLINT UNSIGNED NOT NULL DEFAULT 60,  -- dari mulai shift
  selesai_offset_menit SMALLINT UNSIGNED NOT NULL DEFAULT 660,
  jarak_minimal_menit SMALLINT UNSIGNED NOT NULL DEFAULT 60, -- antar cek dalam 1 shift
  diubah_oleh        BIGINT UNSIGNED NULL,
  diubah_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cek_aturan (proyek_id, kode_shift),
  CONSTRAINT fk_cekat_proyek FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_cekat_oleh   FOREIGN KEY (diubah_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ACAK: satu baris per (jadwal, waktu acak), dibuat saat petugas absen masuk.
-- MANUAL: satu baris, target = 1..n petugas yang sedang bertugas.
CREATE TABLE cek_kehadiran (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id         BIGINT UNSIGNED NOT NULL,
  pemicu            ENUM('MANUAL','ACAK') NOT NULL,
  dipicu_oleh       BIGINT UNSIGNED NULL,
  aturan_id         BIGINT UNSIGNED NULL,
  jadwal_id         BIGINT UNSIGNED NULL,             -- terisi utk ACAK
  status            ENUM('DIJADWALKAN','AKTIF','SELESAI','DIBATALKAN') NOT NULL,
  waktu_dijadwalkan DATETIME NULL,                    -- RAHASIA: tidak pernah dikirim ke API satpam
  dikirim_at        DATETIME NULL,                    -- saat benar-benar dipicu
  batas_respons_menit SMALLINT UNSIGNED NOT NULL DEFAULT 10,  -- snapshot informasi; batas berlaku dibaca dari Pengaturan saat dipicu
  catatan           VARCHAR(255) NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_cek_tick (status, waktu_dijadwalkan),
  KEY ix_cek_proyek (proyek_id, dikirim_at),
  CONSTRAINT fk_cek_proyek FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_cek_oleh   FOREIGN KEY (dipicu_oleh) REFERENCES pengguna(id),
  CONSTRAINT fk_cek_aturan FOREIGN KEY (aturan_id)   REFERENCES cek_kehadiran_aturan(id),
  CONSTRAINT fk_cek_jadwal FOREIGN KEY (jadwal_id)   REFERENCES jadwal(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cek_kehadiran_target (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  cek_id           BIGINT UNSIGNED NOT NULL,
  pengguna_id      BIGINT UNSIGNED NOT NULL,
  jadwal_id        BIGINT UNSIGNED NOT NULL,
  pos_id           BIGINT UNSIGNED NOT NULL,
  status           ENUM('MENUNGGU','DIRESPONS','TERLEWAT') NOT NULL DEFAULT 'MENUNGGU',
  dikirim_at       DATETIME NOT NULL,
  batas_at         DATETIME NOT NULL,
  respons_at       DATETIME NULL,
  lama_respons_detik INT UNSIGNED NULL,
  status_petugas_saat_respons ENUM('STANDBY','PATROLI','DI_LUAR_POS') NULL, -- TC-20
  berkas_id        BIGINT UNSIGNED NULL,
  lat              DECIMAL(10,7) NULL,
  lng              DECIMAL(10,7) NULL,
  akurasi_m        DECIMAL(8,2) NULL,
  jarak_m          INT UNSIGNED NULL,
  di_luar_area     TINYINT(1) NOT NULL DEFAULT 0,
  tinjauan_status  ENUM('TIDAK_PERLU','MENUNGGU','DITERIMA','DIJADIKAN_TEMUAN') NOT NULL DEFAULT 'TIDAK_PERLU',
  push_terkirim_at DATETIME NULL,                     -- diterima server push (Google/Apple), BELUM tentu sampai di HP
  push_antre_at    DATETIME NULL,                     -- terakhir kali push diantrekan (jeda kirim ulang)
  push_percobaan   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  tampil_at        DATETIME NULL,                     -- bukti: notifikasi tampil di HP (laporan service worker)
  dibuka_at        DATETIME NULL,                     -- bukti: notifikasi ditekan
  layar_at         DATETIME NULL,                     -- bukti: layar cek kehadiran tampil di aplikasi
  klien_uuid       CHAR(36) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cekt (cek_id, pengguna_id),
  UNIQUE KEY uq_cekt_uuid (klien_uuid),
  KEY ix_cekt_tick (status, batas_at),
  KEY ix_cekt_orang (pengguna_id, dikirim_at),
  CONSTRAINT fk_cekt_proyek   FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_cekt_cek      FOREIGN KEY (cek_id)      REFERENCES cek_kehadiran(id),
  CONSTRAINT fk_cekt_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id),
  CONSTRAINT fk_cekt_jadwal   FOREIGN KEY (jadwal_id)   REFERENCES jadwal(id),
  CONSTRAINT fk_cekt_pos      FOREIGN KEY (pos_id)      REFERENCES pos(id),
  CONSTRAINT fk_cekt_berkas   FOREIGN KEY (berkas_id)   REFERENCES berkas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 11. TEMUAN, KLARIFIKASI, KEPUTUSAN  [T2]  (FR-34..38, BR-17/18)
--     Struktur sudah ada agar data Tahap 1 bisa dihitung ulang (Bab 13).
-- ---------------------------------------------------------------------
CREATE TABLE aspek_penilaian (
  proyek_id  BIGINT UNSIGNED NOT NULL,
  kode       CHAR(1) NOT NULL,                        -- A..E
  nama       VARCHAR(100) NOT NULL,
  bobot      DECIMAL(5,2) NOT NULL,
  PRIMARY KEY (proyek_id, kode),
  CONSTRAINT fk_aspek_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE katalog_temuan (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id   BIGINT UNSIGNED NOT NULL,
  kode        VARCHAR(10) NOT NULL,                   -- T-01 .. T-20
  nama        VARCHAR(255) NOT NULL,
  deteksi     ENUM('OTOMATIS','MANUAL','MANUAL_DARI_ANTREAN') NOT NULL,
  aspek       CHAR(1) NULL,
  poin        DECIMAL(5,2) NOT NULL DEFAULT 0,        -- nilai positif = pengurang
  tingkat     ENUM('RINGAN','SEDANG','BERAT','SANGAT_BERAT') NOT NULL,
  usulan      TINYINT(1) NOT NULL DEFAULT 0,          -- ditandai (usulan) di PRD
  aktif       TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_katalog (proyek_id, kode),
  CONSTRAINT fk_katalog_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE temuan (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  pengguna_id      BIGINT UNSIGNED NOT NULL,
  katalog_id       BIGINT UNSIGNED NOT NULL,
  kode             VARCHAR(10) NOT NULL,              -- snapshot
  aspek            CHAR(1) NULL,
  tingkat          ENUM('RINGAN','SEDANG','BERAT','SANGAT_BERAT') NOT NULL,
  poin_katalog     DECIMAL(5,2) NOT NULL,             -- snapshot poin saat dibuat
  poin_efektif     DECIMAL(5,2) NOT NULL,             -- setelah pengecualian / masa adaptasi (=0)
  sumber           ENUM('OTOMATIS','MANUAL') NOT NULL,
  sumber_bukti     VARCHAR(30) NULL,                  -- PRD §13.2: DATA_APLIKASI, ADUAN_PENGHUNI, KESAKSIAN_MANAJEMEN, CCTV, WHATSAPP, BUKU, SAKSI_LAIN
  status           ENUM('AKTIF','DIKURANGI','DIBATALKAN') NOT NULL DEFAULT 'AKTIF',
  periode          CHAR(7) NOT NULL,                  -- 'YYYY-MM'
  tanggal_kejadian DATETIME NOT NULL,
  jadwal_id        BIGINT UNSIGNED NULL,
  rujukan_tipe     VARCHAR(30) NULL,                  -- 'slot_laporan','absensi','cek_kehadiran_target',...
  rujukan_id       BIGINT UNSIGNED NULL,
  narasi           TEXT NULL,
  masa_adaptasi    TINYINT(1) NOT NULL DEFAULT 0,
  dedupe_key       VARCHAR(120) NULL,                 -- idempotensi mesin otomatis, mis. 'T-05:slot:123'
  dibuat_oleh      BIGINT UNSIGNED NULL,              -- NULL = sistem
  dibuat_at        DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_temuan_dedupe (dedupe_key),
  KEY ix_temuan_orang (pengguna_id, periode),
  KEY ix_temuan_periode (proyek_id, periode, status),
  CONSTRAINT fk_temuan_proyek   FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_temuan_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id),
  CONSTRAINT fk_temuan_katalog  FOREIGN KEY (katalog_id)  REFERENCES katalog_temuan(id),
  CONSTRAINT fk_temuan_jadwal   FOREIGN KEY (jadwal_id)   REFERENCES jadwal(id),
  CONSTRAINT fk_temuan_oleh     FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE klarifikasi (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id      BIGINT UNSIGNED NOT NULL,
  temuan_id      BIGINT UNSIGNED NOT NULL,
  pengguna_id    BIGINT UNSIGNED NOT NULL,
  narasi         TEXT NOT NULL,
  diajukan_at    DATETIME NOT NULL,                   -- paling lambat temuan.dibuat_at + 3 hari (BR-18)
  catatan_admin  TEXT NULL,
  catatan_admin_oleh BIGINT UNSIGNED NULL,
  status         ENUM('MENUNGGU','DIPUTUSKAN') NOT NULL DEFAULT 'MENUNGGU',
  PRIMARY KEY (id),
  UNIQUE KEY uq_klarifikasi_temuan (temuan_id),
  CONSTRAINT fk_klar_proyek   FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_klar_temuan   FOREIGN KEY (temuan_id)   REFERENCES temuan(id),
  CONSTRAINT fk_klar_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id),
  CONSTRAINT fk_klar_admin    FOREIGN KEY (catatan_admin_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Log usulan (Admin) dan keputusan (Superadmin). Append-only.
CREATE TABLE keputusan_temuan (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id   BIGINT UNSIGNED NOT NULL,
  temuan_id   BIGINT UNSIGNED NOT NULL,
  tipe        ENUM('USULAN','KEPUTUSAN') NOT NULL,
  aksi        ENUM('TETAP','KURANGI','BATALKAN') NOT NULL,
  poin_sebelum DECIMAL(5,2) NOT NULL,
  poin_sesudah DECIMAL(5,2) NOT NULL,
  alasan      TEXT NOT NULL,
  oleh        BIGINT UNSIGNED NOT NULL,
  dibuat_at   DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_kputusan_temuan (temuan_id, dibuat_at),
  CONSTRAINT fk_kput_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id),
  CONSTRAINT fk_kput_temuan FOREIGN KEY (temuan_id) REFERENCES temuan(id),
  CONSTRAINT fk_kput_oleh   FOREIGN KEY (oleh)      REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 12. PENILAIAN BULANAN & SP  [T2/T3]  (FR-39..42, BR-17..20)
-- ---------------------------------------------------------------------
CREATE TABLE penilaian_bulanan (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id     BIGINT UNSIGNED NOT NULL,
  pengguna_id   BIGINT UNSIGNED NOT NULL,
  periode       CHAR(7) NOT NULL,
  skor_a        DECIMAL(5,2) NOT NULL DEFAULT 0,
  skor_b        DECIMAL(5,2) NOT NULL DEFAULT 0,
  skor_c        DECIMAL(5,2) NOT NULL DEFAULT 0,
  skor_d        DECIMAL(5,2) NOT NULL DEFAULT 0,
  skor_e        DECIMAL(5,2) NOT NULL DEFAULT 0,
  total         DECIMAL(5,2) NOT NULL DEFAULT 0,
  kategori      ENUM('A','B','C','D') NULL,
  peringkat     TINYINT UNSIGNED NULL,
  bobot_json    JSON NULL,                            -- snapshot bobot saat tutup buku
  status        ENUM('DRAFT','DITUTUP') NOT NULL DEFAULT 'DRAFT',
  ditutup_oleh  BIGINT UNSIGNED NULL,
  ditutup_at    DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_penilaian (proyek_id, pengguna_id, periode),
  CONSTRAINT fk_nilai_proyek   FOREIGN KEY (proyek_id)    REFERENCES proyek(id),
  CONSTRAINT fk_nilai_pengguna FOREIGN KEY (pengguna_id)  REFERENCES pengguna(id),
  CONSTRAINT fk_nilai_tutup    FOREIGN KEY (ditutup_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sp (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  pengguna_id      BIGINT UNSIGNED NOT NULL,
  tingkat          ENUM('TEGURAN_LISAN','TEGURAN_TERTULIS','SP1','SP2','SP3') NOT NULL,
  nomor            VARCHAR(60) NULL,
  tanggal          DATE NOT NULL,
  berlaku_sampai   DATE NULL,                         -- tanggal + 6 bulan (BR-20)
  potongan_gaji_persen TINYINT UNSIGNED NULL,         -- hanya dicatat; potong gaji di luar sistem
  temuan_id        BIGINT UNSIGNED NULL,
  periode_penilaian CHAR(7) NULL,
  alasan           TEXT NULL,
  berkas_id        BIGINT UNSIGNED NULL,              -- scan surat bertanda tangan
  dicatat_oleh     BIGINT UNSIGNED NOT NULL,
  dicatat_at       DATETIME NOT NULL,
  dibatalkan_at    DATETIME NULL,                     -- salah catat: dibatalkan dengan alasan, baris tetap ada
  dibatalkan_oleh  BIGINT UNSIGNED NULL,
  alasan_batal     TEXT NULL,
  PRIMARY KEY (id),
  KEY ix_sp_orang (pengguna_id, berlaku_sampai),
  CONSTRAINT fk_sp_proyek   FOREIGN KEY (proyek_id)    REFERENCES proyek(id),
  CONSTRAINT fk_sp_pengguna FOREIGN KEY (pengguna_id)  REFERENCES pengguna(id),
  CONSTRAINT fk_sp_temuan   FOREIGN KEY (temuan_id)    REFERENCES temuan(id),
  CONSTRAINT fk_sp_berkas   FOREIGN KEY (berkas_id)    REFERENCES berkas(id),
  CONSTRAINT fk_sp_oleh     FOREIGN KEY (dicatat_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rincian pelanggaran di balik SP, dibekukan saat SP dicatat (tidak berubah walau poin diubah kemudian)
CREATE TABLE sp_rincian (
  sp_id        BIGINT UNSIGNED NOT NULL,
  rincian_json LONGTEXT NOT NULL,                  -- ringkasan, nilai, pelanggaran (tanggal, poin, bukti, klarifikasi), alasan tingkat
  dibuat_at    DATETIME NOT NULL,
  PRIMARY KEY (sp_id),
  CONSTRAINT fk_sprinci_sp FOREIGN KEY (sp_id) REFERENCES sp(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 13. NOTIFIKASI & AUDIT LOG  (FR-47, FR-38)
-- ---------------------------------------------------------------------
CREATE TABLE notifikasi (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id      BIGINT UNSIGNED NOT NULL,
  pengguna_id    BIGINT UNSIGNED NOT NULL,            -- penerima
  tipe           VARCHAR(40) NOT NULL,                -- IZIN_MASUK, CEK_KEHADIRAN, IZIN_KEDALUWARSA, ...
  judul          VARCHAR(150) NOT NULL,
  isi            VARCHAR(500) NULL,
  data_json      JSON NULL,                           -- {"url":"/", "izin_id":12}
  prioritas      ENUM('NORMAL','TINGGI') NOT NULL DEFAULT 'NORMAL',
  kunci_ganti    VARCHAR(80) NULL,                    -- collapse key (notifikasi usang diganti)
  dibuat_at      DATETIME NOT NULL,
  dibaca_at      DATETIME NULL,
  push_status    ENUM('ANTRE','TERKIRIM','GAGAL','TIDAK_ADA_SUBSCRIPTION','KEDALUWARSA') NOT NULL DEFAULT 'ANTRE',
  push_dikirim_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY ix_notif_orang (pengguna_id, dibaca_at, dibuat_at),
  KEY ix_notif_push (push_status, dibuat_at),
  CONSTRAINT fk_notif_proyek   FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_notif_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- APPEND-ONLY (trigger di triggers.sql).
-- Jejak CRUD modul Riwayat (Superadmin): tambah manual, koreksi, batal, pulih. Permanen (trigger).
CREATE TABLE koreksi_riwayat (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id     BIGINT UNSIGNED NOT NULL,
  entitas       VARCHAR(20) NOT NULL,                -- absensi | laporan | kendala | patroli | serah_terima
  entitas_id    BIGINT UNSIGNED NOT NULL,
  aksi          ENUM('TAMBAH','UBAH','BATAL','PULIH') NOT NULL,
  sebelum_json  JSON NULL,
  sesudah_json  JSON NULL,
  alasan        TEXT NOT NULL,
  oleh          BIGINT UNSIGNED NOT NULL,
  dibuat_at     DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_koreksi_entitas (entitas, entitas_id),
  CONSTRAINT fk_koreksi_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id),
  CONSTRAINT fk_koreksi_oleh   FOREIGN KEY (oleh)      REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Arsip patroli per minggu (ZIP) dan daftar foto di dalamnya.
CREATE TABLE arsip (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  periode          CHAR(7) NOT NULL,                  -- 'YYYY-MM' (periode 26-25)
  dari             DATE NOT NULL,
  sampai           DATE NOT NULL,
  status           ENUM('ANTRE','DIBUAT','SIAP','GAGAL') NOT NULL DEFAULT 'ANTRE',
  percobaan        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  galat            VARCHAR(255) NULL,
  jumlah_patroli   INT UNSIGNED NOT NULL DEFAULT 0,
  jumlah_foto      INT UNSIGNED NOT NULL DEFAULT 0,
  nama_file        VARCHAR(120) NULL,                 -- di writable/arsip
  ukuran_byte      BIGINT UNSIGNED NULL,
  sha256           CHAR(64) NULL,                     -- sidik ZIP; dicocokkan dengan file di komputer Superadmin sebelum foto dihapus
  token_hash       CHAR(64) NULL,                     -- tautan unduh sementara
  token_sampai     DATETIME NULL,
  dibuat_oleh      BIGINT UNSIGNED NOT NULL,
  dibuat_at        DATETIME NOT NULL,
  siap_at          DATETIME NULL,
  diunduh_at       DATETIME NULL,
  zip_dihapus_at   DATETIME NULL,                     -- ZIP dibersihkan dari server (sidik & daftar foto tetap)
  foto_dihapus_at  DATETIME NULL,
  foto_dihapus_oleh BIGINT UNSIGNED NULL,
  foto_dihapus_jumlah INT UNSIGNED NOT NULL DEFAULT 0,
  foto_dihapus_byte BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_arsip_rentang (proyek_id, dari),
  KEY ix_arsip_status (status),
  CONSTRAINT fk_arsip_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id),
  CONSTRAINT fk_arsip_oleh   FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE arsip_berkas (             -- foto yang TERBUKTI ada di dalam ZIP; hanya ini yang boleh dihapus
  arsip_id   BIGINT UNSIGNED NOT NULL,
  berkas_id  BIGINT UNSIGNED NOT NULL,
  patroli_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (arsip_id, berkas_id),
  KEY ix_ab_berkas (berkas_id),
  CONSTRAINT fk_ab_arsip  FOREIGN KEY (arsip_id)  REFERENCES arsip(id),
  CONSTRAINT fk_ab_berkas FOREIGN KEY (berkas_id) REFERENCES berkas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id     BIGINT UNSIGNED NULL,
  aktor_id      BIGINT UNSIGNED NULL,                 -- NULL = sistem
  aktor_peran   VARCHAR(20) NULL,
  aksi          VARCHAR(60) NOT NULL,                 -- IZIN_DISETUJUI, PERANGKAT_DIRESET, JADWAL_DIUBAH ...
  entitas_tipe  VARCHAR(40) NOT NULL,
  entitas_id    BIGINT UNSIGNED NULL,
  sebelum_json  JSON NULL,
  sesudah_json  JSON NULL,
  alasan        VARCHAR(500) NULL,
  ip            VARCHAR(45) NULL,
  user_agent    VARCHAR(255) NULL,
  dibuat_at     DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_audit_entitas (entitas_tipe, entitas_id),
  KEY ix_audit_aktor (aktor_id, dibuat_at),
  KEY ix_audit_proyek (proyek_id, dibuat_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 14. BACKLOG v1.1 — paket, buka pintu kamar, kejadian  (FR-29..33)
--     Disiapkan sekarang; TIDAK dipakai kode Tahap 1.
-- ---------------------------------------------------------------------
CREATE TABLE paket (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  nomor_urut       INT UNSIGNED NOT NULL,
  unit_id          BIGINT UNSIGNED NOT NULL,
  nomor_kamar      VARCHAR(20) NOT NULL,              -- mis. A4-101
  nama_penerima    VARCHAR(150) NOT NULL,
  ekspedisi        VARCHAR(60) NULL,
  kondisi          ENUM('BAIK','RUSAK') NOT NULL,
  foto_label_id    BIGINT UNSIGNED NOT NULL,
  foto_rusak_id    BIGINT UNSIGNED NULL,
  diterima_oleh    BIGINT UNSIGNED NOT NULL,
  diterima_at      DATETIME NOT NULL,
  status           ENUM('DI_RAK','DISERAHKAN','DISERAHKAN_KE_MANAJEMEN') NOT NULL DEFAULT 'DI_RAK',
  notif_umur_at    DATETIME NULL,                     -- notifikasi > 6 hari terkirim
  PRIMARY KEY (id),
  UNIQUE KEY uq_paket_nomor (proyek_id, nomor_urut),
  KEY ix_paket_status (proyek_id, status, diterima_at),
  CONSTRAINT fk_paket_proyek FOREIGN KEY (proyek_id)     REFERENCES proyek(id),
  CONSTRAINT fk_paket_unit   FOREIGN KEY (unit_id)       REFERENCES unit(id),
  CONSTRAINT fk_paket_label  FOREIGN KEY (foto_label_id) REFERENCES berkas(id),
  CONSTRAINT fk_paket_rusak  FOREIGN KEY (foto_rusak_id) REFERENCES berkas(id),
  CONSTRAINT fk_paket_oleh   FOREIGN KEY (diterima_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE paket_penyerahan (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  paket_id         BIGINT UNSIGNED NOT NULL,
  pengambil        ENUM('PEMILIK','WAKIL') NOT NULL,
  nama_pengambil   VARCHAR(150) NOT NULL,
  foto_bukti_wa_id BIGINT UNSIGNED NULL,              -- wajib bila WAKIL
  tanda_tangan_id  BIGINT UNSIGNED NULL,
  diserahkan_oleh  BIGINT UNSIGNED NOT NULL,
  diserahkan_at    DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_penyerahan_paket (paket_id),
  CONSTRAINT fk_pnyr_proyek FOREIGN KEY (proyek_id)        REFERENCES proyek(id),
  CONSTRAINT fk_pnyr_paket  FOREIGN KEY (paket_id)         REFERENCES paket(id),
  CONSTRAINT fk_pnyr_wa     FOREIGN KEY (foto_bukti_wa_id) REFERENCES berkas(id),
  CONSTRAINT fk_pnyr_ttd    FOREIGN KEY (tanda_tangan_id)  REFERENCES berkas(id),
  CONSTRAINT fk_pnyr_oleh   FOREIGN KEY (diserahkan_oleh)  REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE buka_pintu (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id         BIGINT UNSIGNED NOT NULL,
  unit_id           BIGINT UNSIGNED NOT NULL,
  nomor_kamar       VARCHAR(20) NOT NULL,
  nama_penghuni     VARCHAR(150) NOT NULL,
  alasan            VARCHAR(255) NOT NULL,
  identitas_dicocokkan TINYINT(1) NOT NULL,
  dibuat_oleh       BIGINT UNSIGNED NOT NULL,
  dibuat_at         DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_bukapintu (proyek_id, dibuat_at),
  CONSTRAINT fk_bp_proyek FOREIGN KEY (proyek_id)   REFERENCES proyek(id),
  CONSTRAINT fk_bp_unit   FOREIGN KEY (unit_id)     REFERENCES unit(id),
  CONSTRAINT fk_bp_oleh   FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kejadian (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id        BIGINT UNSIGNED NOT NULL,
  jenis            VARCHAR(60) NOT NULL,
  lokasi           VARCHAR(150) NOT NULL,
  narasi           TEXT NOT NULL,
  tindakan         TEXT NULL,
  butuh_bantuan    TINYINT(1) NOT NULL DEFAULT 0,
  dilaporkan_oleh  BIGINT UNSIGNED NOT NULL,
  dilaporkan_at    DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_kejadian (proyek_id, dilaporkan_at),
  CONSTRAINT fk_kej_proyek FOREIGN KEY (proyek_id)       REFERENCES proyek(id),
  CONSTRAINT fk_kej_oleh   FOREIGN KEY (dilaporkan_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inventaris barang per pos (dicek tiap pergantian satpam di Laporan Akhir; 9 Des 2026).
-- Hasil cek disimpan sebagai SNAPSHOT di serah_terima.perlengkapan_json, jadi mengubah daftar ini tidak mengubah riwayat.
CREATE TABLE inventaris_pos (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proyek_id  BIGINT UNSIGNED NOT NULL,
  pos_id     BIGINT UNSIGNED NOT NULL,
  nama       VARCHAR(100) NOT NULL,
  jumlah     SMALLINT UNSIGNED NOT NULL DEFAULT 1,      -- jumlah standar
  urutan     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  aktif      TINYINT(1) NOT NULL DEFAULT 1,
  dibuat_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diubah_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_inv_pos (pos_id, aktif, urutan),
  CONSTRAINT fk_inv_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id),
  CONSTRAINT fk_inv_pos    FOREIGN KEY (pos_id)    REFERENCES pos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pengingat yang sudah dikirim ke HP satpam (1 kali per kunci; 9 Des 2026). Dibersihkan otomatis setelah 14 hari.
CREATE TABLE pengingat_terkirim (
  kunci       VARCHAR(80) NOT NULL,                  -- mis. patroli:123, akhir-telat:45
  pengguna_id BIGINT UNSIGNED NOT NULL,
  dibuat_at   DATETIME NOT NULL,
  PRIMARY KEY (kunci),
  KEY ix_pengingat_waktu (dibuat_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
