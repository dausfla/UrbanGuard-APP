#!/bin/zsh
# Memotret ulang gambar Panduan Pengguna (public/assets/panduan/*.jpg).
# Wajib: UG_PW_SUPERADMIN=... UG_PW_SATPAM=... zsh tests/ui/panduan.sh  (password akun di DB asli; tidak disimpan di repo)
# Memakai SALINAN DB `urbanguard_panduan` (DB asli `urbanguard` tidak disentuh). Opsional: BAGIAN=admin.
set -e
R=${0:A:h:h:h}
PHP=${UG_PHP:-/Users/firdaus/.ug-tools/php83/php}
M=${UG_MYSQL:-/Applications/XAMPP/xamppfiles/bin/mysql}
MD=${M:h}/mysqldump
ENVX=(env CI_ENVIRONMENT=development UG_DB=urbanguard_panduan UG_NO_THROTTLE=1)
$M --no-defaults -uroot -e "DROP DATABASE IF EXISTS urbanguard_panduan; CREATE DATABASE urbanguard_panduan CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
$MD --no-defaults -uroot --triggers urbanguard | $M --no-defaults -uroot urbanguard_panduan
D0=$(TZ=Asia/Jakarta date +%F)
# shift lama yang masih menggantung dianggap selesai; jadwal mulai hari ini dibuka ulang
$M --no-defaults -uroot urbanguard_panduan -e "UPDATE jadwal SET status='SELESAI' WHERE status='BERTUGAS'; UPDATE jadwal SET status='TERJADWAL' WHERE tanggal>='$D0' AND status IN ('MANGKIR','BERTUGAS'); UPDATE status_petugas SET status='STANDBY';"
mkdir -p $R/writable/logs $R/writable/tmp-e2e
$PHP -r '$im=imagecreatetruecolor(640,480); for($i=0;$i<30;$i++){imagefilledrectangle($im,rand(0,600),rand(0,440),rand(40,640),rand(40,480),imagecolorallocate($im,rand(0,255),rand(0,255),rand(0,255)));} imagejpeg($im,$argv[1],70);' $R/writable/tmp-e2e/panduan.jpg
(cd $R && "${ENVX[@]}" $PHP spark serve --port 8091 >$R/writable/logs/panduan-serve.log 2>&1 &)
trap 'pkill -f "spark serve --port 8091" 2>/dev/null; pkill -f "localhost:8091" 2>/dev/null; $M --no-defaults -uroot -e "DROP DATABASE IF EXISTS urbanguard_panduan" 2>/dev/null; rm -rf $R/writable/tmp-e2e; true' EXIT
sleep 3
cd $R/tests/ui && UG_ROOT=$R UG_BASE=http://localhost:8091 UG_JPG=$R/writable/tmp-e2e/panduan.jpg UG_PW_SUPERADMIN="$UG_PW_SUPERADMIN" UG_PW_SATPAM="$UG_PW_SATPAM" node foto-panduan.mjs
