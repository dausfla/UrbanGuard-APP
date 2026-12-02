-- Migrasi 26 Nov 2026: CRUD modul Riwayat dengan jejak (Superadmin). Jalankan SEKALI, lalu muat ulang trigger:
--   mysql DB < database/migrasi/2026-11-26-riwayat-crud.sql
--   (hapus semua trigger lama)  lalu  mysql DB < database/triggers.sql
SET NAMES utf8mb4;
ALTER TABLE absensi      MODIFY berkas_id BIGINT UNSIGNED NULL,
  ADD COLUMN manual TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN dikoreksi_at DATETIME NULL, ADD COLUMN dibatalkan_at DATETIME NULL;
ALTER TABLE laporan      ADD COLUMN manual TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN dikoreksi_at DATETIME NULL, ADD COLUMN dibatalkan_at DATETIME NULL;
ALTER TABLE kendala      ADD COLUMN manual TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN dikoreksi_at DATETIME NULL, ADD COLUMN dibatalkan_at DATETIME NULL;
ALTER TABLE patroli      ADD COLUMN manual TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN dikoreksi_at DATETIME NULL, ADD COLUMN dibatalkan_at DATETIME NULL;
ALTER TABLE serah_terima ADD COLUMN manual TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN dikoreksi_at DATETIME NULL, ADD COLUMN dibatalkan_at DATETIME NULL;
CREATE TABLE IF NOT EXISTS koreksi_riwayat (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, proyek_id BIGINT UNSIGNED NOT NULL, entitas VARCHAR(20) NOT NULL, entitas_id BIGINT UNSIGNED NOT NULL,
  aksi ENUM('TAMBAH','UBAH','BATAL','PULIH') NOT NULL, sebelum_json JSON NULL, sesudah_json JSON NULL, alasan TEXT NOT NULL,
  oleh BIGINT UNSIGNED NOT NULL, dibuat_at DATETIME NOT NULL, PRIMARY KEY (id), KEY ix_koreksi_entitas (entitas, entitas_id),
  CONSTRAINT fk_koreksi_proyek FOREIGN KEY (proyek_id) REFERENCES proyek(id), CONSTRAINT fk_koreksi_oleh FOREIGN KEY (oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
