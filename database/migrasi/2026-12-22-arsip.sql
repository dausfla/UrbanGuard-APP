-- Migrasi 22 Des 2026: arsip patroli (ZIP per minggu) + pengosongan foto yang sudah diarsipkan. Aman dijalankan berulang (MariaDB).
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS arsip (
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
CREATE TABLE IF NOT EXISTS arsip_berkas (             -- foto yang TERBUKTI ada di dalam ZIP; hanya ini yang boleh dihapus
  arsip_id   BIGINT UNSIGNED NOT NULL,
  berkas_id  BIGINT UNSIGNED NOT NULL,
  patroli_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (arsip_id, berkas_id),
  KEY ix_ab_berkas (berkas_id),
  CONSTRAINT fk_ab_arsip  FOREIGN KEY (arsip_id)  REFERENCES arsip(id),
  CONSTRAINT fk_ab_berkas FOREIGN KEY (berkas_id) REFERENCES berkas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET @p := (SELECT id FROM proyek WHERE kode='CASA');
INSERT INTO pengaturan (proyek_id, kunci, nilai, deskripsi)
SELECT * FROM (
 SELECT @p a,'arsip.hapus_min_hari' b,'0' c,'Foto patroli baru boleh dihapus dari server setelah berumur sekian hari sejak akhir minggu arsip (0 = kapan saja setelah arsip dicocokkan)' d
 UNION ALL SELECT @p,'arsip.simpan_zip_hari','7','File ZIP arsip dibersihkan otomatis dari server setelah sekian hari (foto aslinya tidak ikut terhapus)'
) x WHERE NOT EXISTS (SELECT 1 FROM pengaturan WHERE proyek_id=@p AND kunci=x.b);
