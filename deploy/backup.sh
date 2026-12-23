#!/bin/sh
# Backup harian Urban Guard: DB (simpan 14 hari) + salinan foto berupa hardlink di backup/foto.
# Hardlink tidak memakai ruang tambahan; foto yang terhapus dari aplikasi masih bisa dipulihkan 14 hari.
# Catatan: masih satu disk dengan aplikasi, jadi bukan pengganti salinan di luar VPS (arsip ZIP Superadmin).
set -e
cd /opt/urbanguard; . ./.db.env; T=$(date +%F)
docker exec urbanguard-db mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --triggers --default-character-set=utf8mb4 urbanguard | gzip > backup/db-$T.sql.gz
mkdir -p backup/foto
cp -al -n writable/uploads/. backup/foto/
# links 1 = aslinya sudah dihapus dari aplikasi; ctime = saat dihapus.
find backup/foto -type f -links 1 -ctime +14 -delete
find backup -maxdepth 1 -name "db-*.sql.gz" -mtime +14 -delete
find backup -maxdepth 1 -name "foto-*.tgz" -mtime +28 -delete
exit 0
