-- 3 Des 2026 (keputusan PO):
-- 1) Tepat waktu = absen paling lambat JAM MULAI SHIFT (bukan H-10 menit).
-- 2) Satpam tidak diminta password ulang (kode: AuthService); deskripsi pengaturan disesuaikan.
-- Aman dijalankan berulang.
SET NAMES utf8mb4;
UPDATE pengaturan SET nilai = '0',
       deskripsi = 'Batas tepat waktu = jam mulai shift dikurangi nilai ini (0 = tepat jam 08.00 / 20.00)'
 WHERE kunci = 'absen.wajib_datang_menit';
UPDATE pengaturan SET deskripsi = 'FR-01: hanya Superadmin (satpam tidak diminta password ulang); 0 = mati'
 WHERE kunci = 'sesi.idle_jam_minta_password';
UPDATE katalog_temuan SET nama = 'Terlambat ≤ 15 menit dari jam mulai shift (dicatat)'
 WHERE kode = 'T-01';
