-- Migrasi 9 Des 2026: pengingat sebelum tugas & hampir terlambat. Aman dijalankan berulang.
SET NAMES utf8mb4;
-- Pengingat yang sudah dikirim ke HP satpam (1 kali per kunci; 9 Des 2026). Dibersihkan otomatis setelah 14 hari.
CREATE TABLE IF NOT EXISTS pengingat_terkirim (
  kunci       VARCHAR(80) NOT NULL,                  -- mis. patroli:123, akhir-telat:45
  pengguna_id BIGINT UNSIGNED NOT NULL,
  dibuat_at   DATETIME NOT NULL,
  PRIMARY KEY (kunci),
  KEY ix_pengingat_waktu (dibuat_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @p := (SELECT id FROM proyek WHERE kode='CASA');
INSERT INTO pengaturan (proyek_id, kunci, nilai, deskripsi)
SELECT * FROM (
 SELECT @p a,'pengingat.sebelum_menit' b,'10' c,'Pengingat ke HP satpam sekian menit sebelum absen masuk, patroli, dan laporan akhir dibuka (0 = mati)' d
 UNION ALL SELECT @p,'pengingat.hampir_telat_menit','10','Pengingat "hampir terlambat" sekian menit sebelum batas kirim patroli / shift selesai (0 = mati)'
 UNION ALL SELECT @p,'pengingat.patroli_belum_mulai_menit','15','Pengingat bila patroli belum dimulai sekian menit setelah jamnya (0 = mati)'
) x WHERE NOT EXISTS (SELECT 1 FROM pengaturan WHERE proyek_id=@p AND kunci=x.b);
