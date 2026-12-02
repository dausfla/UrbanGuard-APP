#!/bin/sh
# Kirim versi terbaru (commit HEAD) ke VPS lalu ganti container aplikasi. Data (DB, foto, .env) tidak disentuh.
# Pakai dari Mac:  deploy/update.sh        (butuh alias SSH "vps" di ~/.ssh/config)
# Bila ada file database/migrasi/*.sql baru, jalankan manual (lihat deploy/README.md).
set -e
cd "$(dirname "$0")/.."
git archive --format=tar.gz -o /tmp/ug-kode.tgz HEAD
scp -q /tmp/ug-kode.tgz deploy/Dockerfile deploy/php.ini deploy/apache.conf vps:/opt/urbanguard/
rm -f /tmp/ug-kode.tgz
ssh vps 'set -e; cd /opt/urbanguard
rm -rf src && mkdir src && tar -xzf ug-kode.tgz -C src && rm ug-kode.tgz
docker build -q -t urbanguard-app:latest . >/dev/null
docker rm -f urbanguard-app >/dev/null
docker run -d --name urbanguard-app --network urbanguard-net --restart unless-stopped -e TZ=Asia/Jakarta \
  -p 127.0.0.1:8082:80 -v /opt/urbanguard/.env:/var/www/app/.env:ro -v /opt/urbanguard/writable:/var/www/app/writable \
  --memory 384m urbanguard-app:latest >/dev/null
docker image prune -f >/dev/null
sleep 3; curl -s -o /dev/null -w "urbanguard.my.id: %{http_code}\n" -H "Host: urbanguard.my.id" -H "X-Forwarded-Proto: https" http://127.0.0.1:8082/'
