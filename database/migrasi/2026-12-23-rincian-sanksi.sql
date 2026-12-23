-- Migrasi 23 Des 2026: rincian pelanggaran yang mendasari SP/teguran, dibekukan saat SP dicatat. Hanya menambah tabel. Aman dijalankan berulang.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS sp_rincian (
  sp_id        BIGINT UNSIGNED NOT NULL,
  rincian_json LONGTEXT NOT NULL,                  -- ringkasan, nilai, pelanggaran (tanggal, poin, bukti, klarifikasi), alasan tingkat
  dibuat_at    DATETIME NOT NULL,
  PRIMARY KEY (sp_id),
  CONSTRAINT fk_sprinci_sp FOREIGN KEY (sp_id) REFERENCES sp(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
