-- Migrasi 10 Des 2026: giliran patroli (satu per satu; Pos 2 setelah Pos 1 selesai). Aman dijalankan berulang.
SET NAMES utf8mb4;
SET @p := (SELECT id FROM proyek WHERE kode='CASA');
INSERT INTO pengaturan (proyek_id, kunci, nilai, deskripsi)
SELECT * FROM (
 SELECT @p a,'patroli.giliran_aktif' b,'1' c,'1 = giliran patroli aktif: hanya satu satpam patroli dalam satu waktu dan Pos 1 duluan (0 = mati)' d
) x WHERE NOT EXISTS (SELECT 1 FROM pengaturan WHERE proyek_id=@p AND kunci=x.b);
