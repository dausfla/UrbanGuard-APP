-- Migrasi 22 Des 2026: arah tampil foto (derajat searah jarum jam). File asli, hash, dan waktu TIDAK diubah. Aman dijalankan berulang (MariaDB).
SET NAMES utf8mb4;
ALTER TABLE berkas ADD COLUMN IF NOT EXISTS rotasi SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER tinggi;
