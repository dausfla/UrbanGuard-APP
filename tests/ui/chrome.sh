#!/bin/zsh
# Uji visual/responsif di Chrome asli terhadap DB terpisah urbanguard_test. Argumen opsional: nama viewport.
set -e
R=${0:A:h:h:h}
PHP=${UG_PHP:-/Users/firdaus/.ug-tools/php83/php}
PORT=${UG_DB_PORT:-3306}   # UG_DB_PORT: arahkan ke server DB lain (bawaan XAMPP 3306)
M="${UG_MYSQL:-/Applications/XAMPP/xamppfiles/bin/mysql} --no-defaults -uroot -h127.0.0.1 -P$PORT"
ENVX=(env CI_ENVIRONMENT=development UG_DB=urbanguard_test UG_NO_THROTTLE=1 UG_DB_PORT=$PORT UG_UPLOADS=uploads-test)
RESET="$M -e 'DROP DATABASE IF EXISTS urbanguard_test; CREATE DATABASE urbanguard_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci' && for f in schema triggers seed_casa_nawasena; do $M urbanguard_test < \"$R/database/\$f.sql\"; done && $M urbanguard_test -e \"UPDATE proyek SET pusat_lat=-6.2, pusat_lng=106.816666 WHERE kode='CASA'; UPDATE pengaturan SET nilai='0' WHERE kunci='notifikasi.wajib_absen'\" && cd \"$R\" && ${ENVX[*]} $PHP spark ug:seed-users --demo >/dev/null && rm -rf \"$R/writable/uploads-test\""
mkdir -p $R/writable/logs $R/writable/tmp-e2e
$PHP -r '$im=imagecreatetruecolor(640,480); for($i=0;$i<30;$i++){imagefilledrectangle($im,rand(0,600),rand(0,440),rand(40,640),rand(40,480),imagecolorallocate($im,rand(0,255),rand(0,255),rand(0,255)));} imagejpeg($im,$argv[1],70);' $R/writable/tmp-e2e/ui.jpg
(cd $R && "${ENVX[@]}" $PHP spark serve --port 8089 >$R/writable/logs/chrome-serve.log 2>&1 &)
trap 'pkill -f "spark serve --port 8089" 2>/dev/null; pkill -f "localhost:8089" 2>/dev/null; ${=M} -e "DROP DATABASE IF EXISTS urbanguard_test" 2>/dev/null; rm -rf $R/writable/tmp-e2e $R/writable/uploads-test $R/writable/arsip-uploads-test; true' EXIT
sleep 3
cd $R/tests/ui && UG_ROOT=$R UG_BASE=http://localhost:8089 UG_JPG=$R/writable/tmp-e2e/ui.jpg UG_ARSIP="cd \"$R\" && ${ENVX[*]} $PHP spark ug:arsip" UG_ARSIP_DIR=$R/writable/arsip-uploads-test UG_RESET="$RESET" UG_MYSQLQ="$M -N urbanguard_test -e" node ${UG_SKRIP:-chrome.mjs} "$@"
