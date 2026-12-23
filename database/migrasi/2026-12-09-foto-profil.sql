-- Foto profil pengguna (diatur Superadmin; tampil di panel admin & HP satpam). Aman dijalankan ulang.
ALTER TABLE pengguna ADD COLUMN IF NOT EXISTS foto_profil VARCHAR(40) NULL AFTER no_hp;
