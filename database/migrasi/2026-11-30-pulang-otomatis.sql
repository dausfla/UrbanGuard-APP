-- Migrasi 30 Nov 2026: absen pulang otomatis sesuai jadwal (tanpa Superadmin).
-- Jalankan SEKALI pada DB lama:  mysql DB < database/migrasi/2026-11-30-pulang-otomatis.sql
SET NAMES utf8mb4;
INSERT IGNORE INTO pengaturan (proyek_id, kunci, nilai, deskripsi)
SELECT id, 'absen.pulang_otomatis_jam', '2', 'Shift yang lupa absen pulang ditutup otomatis sekian jam setelah jam selesai (tercatat "tidak absen pulang")' FROM proyek WHERE kode = 'CASA';
