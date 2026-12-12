<?php
// ================== KONFIGURASI DATABASE ==================
define('DB_HOST', 'localhost');
define('DB_NAME', 'payroll_art');
define('DB_USER', 'root');
define('DB_PASS', '');
define('APP_NAME', 'Gaji ART');

date_default_timezone_set('Asia/Jakarta');

// Cookie sesi: nama sendiri (tidak tercampur aplikasi lain di localhost), tidak bisa dibaca JS,
// dan tidak ikut terkirim pada POST dari situs lain (SameSite=Lax) -> lapisan tambahan anti-CSRF
session_name('GAJIART_SESS');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Frame-Options: SAMEORIGIN');   // cegah halaman dimuat dalam iframe situs lain (clickjacking)
header("Content-Security-Policy: frame-ancestors 'self'");

require_once __DIR__ . '/inc/functions.php';
login_dari_cookie();   // "simpan login 1 bulan"
