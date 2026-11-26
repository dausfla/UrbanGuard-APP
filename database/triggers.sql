-- =====================================================================
-- URBAN GUARD — Trigger penjaga immutability (BR-11, D-08, FR-38)
-- Jalankan SETELAH schema.sql, dengan klien yang mendukung DELIMITER (mysql CLI).
-- Di CodeIgniter 4 jalankan lewat `php spark db:triggers` (membaca berkas ini),
-- bukan lewat $forge/Migration biasa. Butuh hak TRIGGER pada akun DB.
-- =====================================================================

DELIMITER $$

-- Tabel yang TIDAK BOLEH di-UPDATE maupun di-DELETE.
-- Pengecualian UPDATE: koreksi resmi Superadmin lewat RiwayatService, yang lebih dulu menulis jejak ke
-- koreksi_riwayat lalu menyetel variabel sesi @ug_koreksi (berlaku di koneksi itu saja). DELETE tetap ditolak.
CREATE TRIGGER trg_laporan_bu BEFORE UPDATE ON laporan FOR EACH ROW
BEGIN IF @ug_koreksi IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAPORAN_IMMUTABLE'; END IF; END$$
CREATE TRIGGER trg_laporan_bd BEFORE DELETE ON laporan FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LAPORAN_IMMUTABLE'; END$$

CREATE TRIGGER trg_catatan_bu BEFORE UPDATE ON catatan_tambahan FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'CATATAN_IMMUTABLE'; END$$
CREATE TRIGGER trg_catatan_bd BEFORE DELETE ON catatan_tambahan FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'CATATAN_IMMUTABLE'; END$$

CREATE TRIGGER trg_kendala_bu BEFORE UPDATE ON kendala FOR EACH ROW
BEGIN IF @ug_koreksi IS NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'KENDALA_IMMUTABLE'; END IF; END$$
CREATE TRIGGER trg_kendala_bd BEFORE DELETE ON kendala FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'KENDALA_IMMUTABLE'; END$$

CREATE TRIGGER trg_audit_bu BEFORE UPDATE ON audit_log FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'AUDIT_IMMUTABLE'; END$$
CREATE TRIGGER trg_audit_bd BEFORE DELETE ON audit_log FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'AUDIT_IMMUTABLE'; END$$

CREATE TRIGGER trg_kputusan_bu BEFORE UPDATE ON keputusan_temuan FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'KEPUTUSAN_IMMUTABLE'; END$$
CREATE TRIGGER trg_kputusan_bd BEFORE DELETE ON keputusan_temuan FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'KEPUTUSAN_IMMUTABLE'; END$$

-- Absensi: isi bukti tidak boleh berubah; hanya kolom tinjauan Admin yang boleh.
CREATE TRIGGER trg_absensi_bu BEFORE UPDATE ON absensi FOR EACH ROW
BEGIN
  IF @ug_koreksi IS NULL AND NOT (OLD.waktu_server <=> NEW.waktu_server AND OLD.berkas_id <=> NEW.berkas_id
      AND OLD.lat <=> NEW.lat AND OLD.lng <=> NEW.lng AND OLD.jarak_m <=> NEW.jarak_m
      AND OLD.jadwal_id = NEW.jadwal_id AND OLD.jenis = NEW.jenis) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ABSENSI_BUKTI_IMMUTABLE';
  END IF;
END$$
CREATE TRIGGER trg_absensi_bd BEFORE DELETE ON absensi FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ABSENSI_IMMUTABLE'; END$$

-- Jejak koreksi riwayat: permanen.
CREATE TRIGGER trg_koreksi_bu BEFORE UPDATE ON koreksi_riwayat FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'KOREKSI_IMMUTABLE'; END$$
CREATE TRIGGER trg_koreksi_bd BEFORE DELETE ON koreksi_riwayat FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'KOREKSI_IMMUTABLE'; END$$

-- Berkas: isi/hash/waktu tidak boleh berubah; hanya dihapus_at (job retensi) yang boleh.
CREATE TRIGGER trg_berkas_bu BEFORE UPDATE ON berkas FOR EACH ROW
BEGIN
  IF NOT (OLD.sha256 = NEW.sha256 AND OLD.diterima_at = NEW.diterima_at
      AND OLD.pemilik_id = NEW.pemilik_id AND OLD.path_relatif = NEW.path_relatif) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BERKAS_IMMUTABLE';
  END IF;
END$$

-- Temuan pada periode yang sudah ditutup terkunci (FR-40, TC-17).
CREATE TRIGGER trg_temuan_bi BEFORE INSERT ON temuan FOR EACH ROW
BEGIN
  IF EXISTS (SELECT 1 FROM penilaian_bulanan p
             WHERE p.proyek_id = NEW.proyek_id AND p.pengguna_id = NEW.pengguna_id
               AND p.periode = NEW.periode AND p.status = 'DITUTUP') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'PERIODE_SUDAH_DITUTUP';
  END IF;
END$$
CREATE TRIGGER trg_temuan_bu BEFORE UPDATE ON temuan FOR EACH ROW
BEGIN
  IF EXISTS (SELECT 1 FROM penilaian_bulanan p
             WHERE p.proyek_id = OLD.proyek_id AND p.pengguna_id = OLD.pengguna_id
               AND p.periode = OLD.periode AND p.status = 'DITUTUP') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'PERIODE_SUDAH_DITUTUP';
  END IF;
END$$

DELIMITER ;
