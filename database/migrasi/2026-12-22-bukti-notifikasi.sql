-- Migrasi 22 Des 2026: bukti notifikasi cek kehadiran + notifikasi wajib aktif sebelum absen masuk. Aman dijalankan berulang (MariaDB).
SET NAMES utf8mb4;
ALTER TABLE cek_kehadiran_target
  ADD COLUMN IF NOT EXISTS push_antre_at DATETIME NULL AFTER push_terkirim_at,
  ADD COLUMN IF NOT EXISTS push_percobaan SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER push_antre_at,
  ADD COLUMN IF NOT EXISTS tampil_at DATETIME NULL AFTER push_percobaan,
  ADD COLUMN IF NOT EXISTS dibuka_at DATETIME NULL AFTER tampil_at,
  ADD COLUMN IF NOT EXISTS layar_at DATETIME NULL AFTER dibuka_at;
ALTER TABLE push_subscription
  ADD COLUMN IF NOT EXISTS mati_at DATETIME NULL AFTER gagal_berturut,
  ADD COLUMN IF NOT EXISTS terakhir_tampil_at DATETIME NULL AFTER mati_at;
ALTER TABLE pengguna
  ADD COLUMN IF NOT EXISTS notif_dikecualikan TINYINT(1) NOT NULL DEFAULT 0 AFTER foto_profil;
SET @p := (SELECT id FROM proyek WHERE kode='CASA');
INSERT INTO pengaturan (proyek_id, kunci, nilai, deskripsi)
SELECT * FROM (
 SELECT @p a,'notifikasi.wajib_absen' b,'1' c,'1 = notifikasi HP wajib aktif sebelum absen masuk (0 = tidak wajib). Pengecualian per satpam diatur di menu Cek Kehadiran' d
) x WHERE NOT EXISTS (SELECT 1 FROM pengaturan WHERE proyek_id=@p AND kunci=x.b);
