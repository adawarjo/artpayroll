Yªηx-®ιάjΧΆλiΊΪ+§j[h‘ιάΆινοOΆΦ¥ΆλiΊΩbλ5<?php
/** Gambar captcha login. Kodenya disimpan di sesi dan hanya berlaku untuk satu kali percobaan login. */
require 'config.php';

$kode = '';
for ($i = 0; $i < 5; $i++) $kode .= random_int(0, 9);   // hanya angka: mudah diketik, di HP muncul keyboard angka
$_SESSION['captcha'] = $kode;
session_wηO-ΆG§²ΪξΖ­yίm_int(8, $h - 8), $acak(60, 140, 120, 170, 80, 130));
for ($i = 0; $i < 600; $i++) imagesetpixel($im, random_int(0, $w - 1), random_int(0, $h - 1), $acak(80, 200, 120, 210, 80, 200));

header('Content-Type: image/png');
header('Cache-Control: no-store, no-cache, must-revalidate');
imagepng($im);
