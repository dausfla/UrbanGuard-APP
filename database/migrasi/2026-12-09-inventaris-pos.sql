-- Migrasi 9 Des 2026: inventaris pos (cek tiap pergantian satpam). Aman dijalankan berulang.
SET NAMES utf8mb4;
-- Inventaris barang per pos (dicek tiap pergantian satpam di Laporan Akhir; 9 Des 2026).
-- Hasil cek disimpan sebagai SNAPSHOT di serah_terima.perlengkapan_json, jadi mengubah daftar ini tidak mengubah riwayat.
CREATE TABLE IF NOT EXISTS inventaris_pos (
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

SET @p := (SELECT id FROM proyek WHERE kode='CASA');
SET @pos1 := (SELECT id FROM pos WHERE proyek_id=@p AND kode='POS1');
SET @pos2 := (SELECT id FROM pos WHERE proyek_id=@p AND kode='POS2');
INSERT INTO inventaris_pos (proyek_id, pos_id, nama, jumlah, urutan)
SELECT * FROM (
SELECT @p a,@pos1 b,'Keranjang paket' c,4 d,1 e
 UNION ALL SELECT @p a,@pos1 b,'Meja' c,1 d,2 e
 UNION ALL SELECT @p a,@pos1 b,'Kursi' c,1 d,3 e
 UNION ALL SELECT @p a,@pos1 b,'Senter besar' c,1 d,4 e
 UNION ALL SELECT @p a,@pos1 b,'Buku log paket' c,1 d,5 e
 UNION ALL SELECT @p a,@pos1 b,'Penggaris' c,1 d,6 e
 UNION ALL SELECT @p a,@pos1 b,'APAR' c,1 d,7 e
 UNION ALL SELECT @p a,@pos1 b,'Dispenser' c,1 d,8 e
 UNION ALL SELECT @p a,@pos1 b,'Kipas' c,1 d,9 e
 UNION ALL SELECT @p a,@pos1 b,'Kunci gerbang' c,1 d,10 e
 UNION ALL SELECT @p a,@pos2 b,'Keranjang paket' c,3 d,1 e
 UNION ALL SELECT @p a,@pos2 b,'Kipas' c,1 d,2 e
 UNION ALL SELECT @p a,@pos2 b,'Tabung gas' c,5 d,3 e
 UNION ALL SELECT @p a,@pos2 b,'Payung' c,1 d,4 e
 UNION ALL SELECT @p a,@pos2 b,'Senter kecil' c,1 d,5 e
 UNION ALL SELECT @p a,@pos2 b,'Meja' c,1 d,6 e
 UNION ALL SELECT @p a,@pos2 b,'Kursi' c,2 d,7 e
 UNION ALL SELECT @p a,@pos2 b,'Buku log paket' c,1 d,8 e
 UNION ALL SELECT @p a,@pos2 b,'Kunci gerbang' c,1 d,9 e
) x WHERE NOT EXISTS (SELECT 1 FROM inventaris_pos);
