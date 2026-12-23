-- Migrasi 30 Nov 2026: notifikasi rapi + lokasi tidak wajib.
-- Jalankan SEKALI pada DB lama:  mysql --default-character-set=utf8mb4 DB < database/migrasi/2026-11-30-notifikasi-lokasi.sql
SET NAMES utf8mb4;

-- 1. Perbaiki teks yang tersimpan dengan encoding ganda (mis. "≤" tampil "â‰¤"). Hanya baris yang
--    mengandung pola rusak (â diikuti karakter cp1252/latin1 tinggi) yang diubah.
UPDATE katalog_temuan SET nama = CONVERT(CAST(CONVERT(nama USING latin1) AS BINARY) USING utf8mb4) WHERE HEX(nama) REGEXP 'C3A2(E2|C2|C5|CB)';
UPDATE notifikasi SET judul = CONVERT(CAST(CONVERT(judul USING latin1) AS BINARY) USING utf8mb4) WHERE HEX(judul) REGEXP 'C3A2(E2|C2|C5|CB)';
UPDATE notifikasi SET isi = CONVERT(CAST(CONVERT(isi USING latin1) AS BINARY) USING utf8mb4) WHERE HEX(isi) REGEXP 'C3A2(E2|C2|C5|CB)';
UPDATE pengaturan SET deskripsi = CONVERT(CAST(CONVERT(deskripsi USING latin1) AS BINARY) USING utf8mb4) WHERE HEX(deskripsi) REGEXP 'C3A2(E2|C2|C5|CB)';

-- 2. Notifikasi push lama yang tidak sempat terkirim tidak dikirim belakangan (ditandai kedaluwarsa).
ALTER TABLE notifikasi MODIFY push_status ENUM('ANTRE','TERKIRIM','GAGAL','TIDAK_ADA_SUBSCRIPTION','KEDALUWARSA') NOT NULL DEFAULT 'ANTRE';
UPDATE notifikasi SET push_status = 'KEDALUWARSA' WHERE push_status = 'ANTRE' AND dibuat_at < NOW() - INTERVAL 30 MINUTE;

-- 3. Pengaturan baru
INSERT IGNORE INTO pengaturan (proyek_id, kunci, nilai, deskripsi)
SELECT id, 'lokasi.wajib_area', 'false', 'Bila aktif: absen & cek kehadiran di luar radius ditandai dan masuk antrean tinjauan. Mati: lokasi hanya dicatat (lihat Detail absensi).' FROM proyek WHERE kode = 'CASA';
INSERT IGNORE INTO pengaturan (proyek_id, kunci, nilai, deskripsi)
SELECT id, 'notifikasi.simpan_hari', '14', 'Notifikasi lebih lama dari sekian hari dihapus otomatis' FROM proyek WHERE kode = 'CASA';

-- 4. Lokasi tidak wajib: antrean tinjauan "di luar area" yang masih menunggu tidak perlu diputuskan lagi.
UPDATE absensi SET di_luar_area = 0, tinjauan_status = 'TIDAK_PERLU' WHERE tinjauan_status = 'MENUNGGU';
UPDATE cek_kehadiran_target SET di_luar_area = 0, tinjauan_status = 'TIDAK_PERLU' WHERE tinjauan_status = 'MENUNGGU';

-- 5. Notifikasi lebih dari 14 hari dihapus
DELETE FROM notifikasi WHERE dibuat_at < NOW() - INTERVAL 14 DAY;
