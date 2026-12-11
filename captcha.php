<?php
/** Gambar captcha login. Kodenya disimpan di sesi dan hanya berlaku untuk satu kali percobaan login. */
require 'config.php';

$kode = '';
for ($i = 0; $i < 5; $i++) $kode .= random_int(0, 9);   // hanya angka: mudah diketik, di HP muncul keyboard angka
$_SESSION['captcha'] = $kode;
session_write_close();

$w = 220; $h = 64;
$im = imagecreatetruecolor($w, $h);
imagefilledrectangle($im, 0, 0, $w, $h, imagecolorallocate($im, 236, 246, 240));
$acak = fn($r1, $r2, $g1, $g2, $b1, $b2) => imagecolorallocate($im, random_int($r1, $r2), random_int($g1, $g2), random_int($b1, $b2));
for ($i = 0; $i < 4; $i++) imageline($im, 0, random_int(0, $h), $w, random_int(0, $h), $acak(150, 200, 180, 220, 150, 200));

$font = current(array_filter([
    'C:/Windows/Fonts/arialbd.ttf',
    '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',   // Debian / Ubuntu
    '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',            // CentOS 7
    '/usr/share/fonts/dejavu-sans-fonts/DejaVuSans-Bold.ttf', // AlmaLinux / Rocky (cPanel)
], 'is_file'));
foreach (str_split($kode) as $i => $c) {
    $warna = $acak(0, 50, 70, 120, 30, 70);
    if ($font && function_exists('imagettftext')) imagettftext($im, 30, random_int(-20, 20), 18 + $i * 38 + random_int(-3, 3), 47 + random_int(-4, 4), $warna, $font, $c);
    else {   // tanpa FreeType / font: angka bawaan GD (9×15 px) digambar kecil lalu diperbesar 3×
        $kecil = imagecreatetruecolor(9, 15);
        imagefill($kecil, 0, 0, $latar = imagecolorallocate($kecil, 255, 0, 255));
        imagecolortransparent($kecil, $latar);
        imagestring($kecil, 5, 0, 0, $c, $warna);
        imagecopyresized($im, $kecil, 22 + $i * 38 + random_int(-3, 3), random_int(8, 14), 0, 0, 27, 45, 9, 15);
    }
}
for ($i = 0; $i < 3; $i++) imageline($im, 0, random_int(8, $h - 8), $w, random_int(8, $h - 8), $acak(60, 140, 120, 170, 80, 130));
for ($i = 0; $i < 600; $i++) imagesetpixel($im, random_int(0, $w - 1), random_int(0, $h - 1), $acak(80, 200, 120, 210, 80, 200));

header('Content-Type: image/png');
header('Cache-Control: no-store, no-cache, must-revalidate');
imagepng($im);
