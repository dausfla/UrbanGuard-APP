<?php
// Ikon PWA sederhana (perisai + centang) — dibuat sekali.
foreach ([192, 512] as $sz) {
    foreach (['any' => 0.0, 'maskable' => 0.18] as $nama => $pad) {
        $im = imagecreatetruecolor($sz, $sz);
        imagesavealpha($im, true);
        $bg = imagecolorallocate($im, 15, 76, 129);
        imagefilledrectangle($im, 0, 0, $sz, $sz, $bg);
        $m = $sz * (0.14 + $pad); $w = $sz - 2 * $m;
        $pts = [$sz / 2, $m, $sz - $m, $m + $w * 0.18, $sz - $m, $m + $w * 0.55, $sz / 2, $sz - $m, $m, $m + $w * 0.55, $m, $m + $w * 0.18];
        imagefilledpolygon($im, array_map('intval', $pts), imagecolorallocate($im, 255, 255, 255));
        $in = [$sz / 2, $m + $w * 0.1, $sz - $m - $w * 0.1, $m + $w * 0.25, $sz - $m - $w * 0.1, $m + $w * 0.53, $sz / 2, $sz - $m - $w * 0.1, $m + $w * 0.1, $m + $w * 0.53, $m + $w * 0.1, $m + $w * 0.25];
        imagefilledpolygon($im, array_map('intval', $in), imagecolorallocate($im, 25, 135, 84));
        imagesetthickness($im, max(4, (int) ($sz / 22)));
        $ck = imagecolorallocate($im, 255, 255, 255);
        imageline($im, (int) ($sz * 0.34), (int) ($sz * 0.52), (int) ($sz * 0.46), (int) ($sz * 0.64), $ck);
        imageline($im, (int) ($sz * 0.46), (int) ($sz * 0.64), (int) ($sz * 0.68), (int) ($sz * 0.38), $ck);
        imagepng($im, __DIR__ . "/../public/icons/ug-$sz-$nama.png");
    }
}
echo "ok\n";
