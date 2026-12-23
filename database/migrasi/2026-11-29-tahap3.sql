-- Migrasi 29 Nov 2026: Tahap 3 (SP, mode sinyal lemah, pengingat tutup gerbang) + koordinat Pos 1.
-- Jalankan SEKALI pada DB lama:  mysql DB < database/migrasi/2026-11-29-tahap3.sql
-- (DB baru dari schema.sql + seed sudah berisi semua ini.)
SET NAMES utf8mb4;

-- Koordinat Pos 1 = pin Google Maps "Kost Putri Casa Nawasena - IPB Dramaga Bogor"
-- (https://maps.app.goo.gl/YhYh9DTNvzD6UrJT8). Radius tetap 150 m.
UPDATE proyek SET pusat_lat = -6.5674757, pusat_lng = 106.7299187 WHERE kode = 'CASA';

-- FR-49 mode sinyal lemah: isian yang dikirim dari antrean HP ditandai "tertunda" + kapan server menerimanya.
ALTER TABLE laporan ADD COLUMN tertunda TINYINT(1) NOT NULL DEFAULT 0 AFTER dikirim_at,
                    ADD COLUMN diterima_server_at DATETIME NULL AFTER tertunda;
ALTER TABLE kendala ADD COLUMN tertunda TINYINT(1) NOT NULL DEFAULT 0 AFTER dibuat_at,
                    ADD COLUMN diterima_server_at DATETIME NULL AFTER tertunda;

-- FR-42 pencatatan SP: pembatalan (salah catat) tercatat, baris tidak dihapus.
ALTER TABLE sp ADD COLUMN dibatalkan_at DATETIME NULL, ADD COLUMN dibatalkan_oleh BIGINT UNSIGNED NULL, ADD COLUMN alasan_batal TEXT NULL;

INSERT IGNORE INTO pengaturan (proyek_id, kunci, nilai, deskripsi)
SELECT id, 'patroli.pengingat_tutup_gerbang', '["14:00","02:00"]', 'FR-20: jam patroli Pos 1 yang menampilkan pengingat tutup gerbang' FROM proyek WHERE kode = 'CASA';
INSERT IGNORE INTO pengaturan (proyek_id, kunci, nilai, deskripsi)
SELECT id, 'offline.maks_tertunda_menit', '240', 'FR-49: isian dari HP tanpa sinyal diterima bila waktu di HP paling lama sekian menit sebelum terkirim' FROM proyek WHERE kode = 'CASA';
