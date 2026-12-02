#!/bin/sh
# Backup harian Urban Guard: DB tiap hari (simpan 14), foto tiap Minggu (simpan 4).
set -e
cd /opt/urbanguard; . ./.db.env; T=$(date +%F)
docker exec urbanguard-db mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --triggers --default-character-set=utf8mb4 urbanguard | gzip > backup/db-$T.sql.gz
[ "$(date +%u)" = 7 ] && tar -czf backup/foto-$T.tgz -C writable uploads
find backup -name "db-*.sql.gz" -mtime +14 -delete
find backup -name "foto-*.tgz" -mtime +28 -delete
exit 0
