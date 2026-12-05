# Gaji ART — Aplikasi Penggajian Asisten Rumah Tangga

PHP 8 + MySQL/MariaDB (PDO), Bootstrap 5, dan PWA.

## Instalasi XAMPP / Laragon
1. Salin folder ke `htdocs/artpayroll` atau `www/artpayroll`.
2. Buat database `payroll_art` (utf8mb4_unicode_ci) lalu import `database.sql`.
3. Salin `config.example.php` menjadi `config.php` dan sesuaikan kredensial.
4. Buka `http://localhost/artpayroll/`.
5. Login awal **admin / admin123**, lalu segera ganti password.

## Instalasi cPanel
Buat database dan user di cPanel, berikan hak akses penuh, import `database.sql`, upload file aplikasi, buat `config.php` dari `config.example.php`, lalu aktifkan HTTPS. Memerlukan PHP 8.0+ dan PDO MySQL.

## Fitur
- Dashboard ringkasan ART, absensi, pengeluaran gaji, dan sisa bon.
- Data ART bulanan/harian dan status aktif.
- Absensi harian: Hadir, Izin, Sakit, Alpa, Cuti.
- Bon/kasbon dengan cicilan bulanan dan sisa saldo.
- Proses penggajian bulanan, pembayaran, dan slip siap cetak.
- Ubah password administrator dan PWA dasar.

## Perhitungan versi 1.0
Hari kerja Senin–Sabtu (belum termasuk kalender hari libur). Gaji bulanan dikurangi proporsional atas Izin/Alpa; Sakit dan Cuti dibayar. Gaji harian dihitung dari Hadir, Sakit, dan Cuti. Bon dipotong sesuai cicilan hingga saldo habis, dibatasi agar gaji bersih tidak negatif. Snapshot payroll tersimpan saat diproses.

**Penting:** verifikasi rumus dan kebijakan cuti/sakit/lembur sebelum dipakai untuk pembayaran aktual. Proses penggajian periode hanya sekali; pada versi awal belum tersedia pembatalan payroll/refund cicilan otomatis. Backup database secara berkala.
