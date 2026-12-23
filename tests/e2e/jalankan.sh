#!/bin/zsh
# Uji E2E terhadap database TERPISAH `urbanguard_test` (tidak menyentuh `urbanguard`).
set -e
R=${0:A:h:h:h}
PHP=${UG_PHP:-/Users/firdaus/.ug-tools/php83/php}
PORT=${UG_DB_PORT:-3306}
M=${UG_MYSQL:-/Applications/XAMPP/xamppfiles/bin/mysql}
MY=($M --no-defaults -uroot -h127.0.0.1 -P$PORT)   # UG_DB_PORT: arahkan ke server DB lain (bawaan XAMPP 3306)
ENVX=(env CI_ENVIRONMENT=development UG_DB=urbanguard_test UG_NO_THROTTLE=1 UG_DB_PORT=$PORT UG_UPLOADS=uploads-test)

$MY -e "DROP DATABASE IF EXISTS urbanguard_test; CREATE DATABASE urbanguard_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
for f in schema triggers seed_casa_nawasena; do $MY urbanguard_test < $R/database/$f.sql; done
$MY urbanguard_test -e "UPDATE proyek SET pusat_lat=-6.2000000, pusat_lng=106.8166660 WHERE kode='CASA'"
(cd $R && "${ENVX[@]}" $PHP spark ug:seed-users --demo >/dev/null)
rm -rf $R/writable/uploads-test $R/writable/arsip-uploads-test   # folder foto KHUSUS uji (foto asli di writable/uploads tidak disentuh)
mkdir -p $R/writable/logs
(cd $R && "${ENVX[@]}" $PHP spark serve --port 8089 >$R/writable/logs/e2e-serve.log 2>&1 &)
trap 'pkill -f "spark serve --port 8089" 2>/dev/null; pkill -f "localhost:8089" 2>/dev/null; $MY -e "DROP DATABASE IF EXISTS urbanguard_test" 2>/dev/null; rm -rf $R/writable/tmp-e2e $R/writable/uploads-test $R/writable/arsip-uploads-test; true' EXIT
sleep 3
cd $R && UG_BASE=http://localhost:8089 UG_PHP=$PHP $PHP tests/e2e/run.php "$@"
