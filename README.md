# Gaji ART — Aplikasi Penggajian Asisten Rumah Tangga

PHP 8 + MySQL/MariaDB (PDO), Bootstrap 5, SweetAlert2.

## Upgrade sistem lama

> **Jangan import `database.sql` ke database lama** karena itu untuk instalasi baru. Upgrade mempertahankan data yang sudah ada.

1. **Buat backup.** Dari aplikasi lama, buka **Pengaturan → Unduh backup**. Simpan juga salinan database melalui phpMyAdmin atau `mysqldump` sebelum melanjutkan.
2. **Perbarui file aplikasi.** Salin file versi terbaru ke folder aplikasi lama. Pertahankan `config.php` agar alamat database dan kredensial tetap sesuai. Jangan ikut menyalin file percakapan atau data lokal.
3. **Jalankan migrasi.** Login kembali, buka **`upgrade.php`**, lalu klik **Upgrade Sekarang**. Halaman ini menambahkan kolom/tabel yang diperlukan (termasuk bon cicilan, hari libur, login tersimpan, dan riwayat perubahan) dan aman dibuka ulang.
4. **Pastikan selesai.** Tunggu sampai halaman menyatakan database versi terbaru. Buka dashboard, lalu periksa menu **Rekap → Rekap Biaya Rumah Tangga** dan **Riwayat Perubahan**.

Jika halaman `upgrade.php` tidak dapat digunakan, pilih database aplikasi di phpMyAdmin dan import berurutan: **`upgrade_v2.sql`**, lalu **`upgrade_v3_riwayat.sql`**. Skrip v3 juga menyiapkan tabel login tersimpan. Jangan jalankan `database.sql` pada database yang sudah berisi data.

Instalasi baru cukup membuat database kosong lalu mengimpor `database.sql`.


## Instalasi (XAMPP / Laragon)
1. Salin folder `payroll-art` ke `htdocs` (XAMPP) atau `www` (Laragon).
2. Buka phpMyAdmin → buat database `payroll_art` (collation `utf8mb4_unicode_ci`) →
   pilih database itu → tab **Import** → pilih `database.sql` → Go.
3. Sesuaikan nama database dan user/password MySQL di `config.php` bila perlu.
4. Buka `http://localhost/payroll-art/`
5. Login: **admin / admin123**. Aplikasi langsung meminta password diganti di Pengaturan;
   menu lain terbuka setelah password diganti.

## Pindah ke hosting
- Buat database lewat cPanel (namanya biasanya berawalan, mis. `u12345_payroll`), lalu import
  `database.sql` seperti di atas dan isi `config.php` sesuai hosting.
- Jangan unggah `chat.text` dan file `.sql` ke hosting. `.htaccess` sudah memblokir file
  `.sql`, `.md`, `.text`, `.txt`, `.log`, `.bak` dan folder `inc/` dari browser, tapi hanya di
  Apache / LiteSpeed (tidak berlaku di Nginx).
- Pindahkan data dari Laragon lewat **Pengaturan → Unduh backup**, lalu di hosting
  **Pengaturan → Pulihkan**. Akun dan password ikut pindah.
- Butuh PHP 8.0+ dengan ekstensi GD (captcha) dan zip (ekspor Excel). Aktifkan HTTPS.

## Fitur
- **Data ART** — tipe gaji bulanan atau harian.
- **Absensi harian** — status Hadir/Izin/Sakit/Alpa, jam berangkat & pulang
  (default Senin–Kamis **06:30 – 17:00**, Jumat **07:30 – 13:00**, Sabtu **07:30 – 13:00**;
  ketiganya diatur terpisah di Pengaturan), tombol "Semua Hadir", "1 Bulan Hadir", dan tombol jam "sekarang". **Hari Minggu otomatis libur** dan terkunci.
- **Rekap absensi bulanan** per ART, termasuk menit telat & lembur, bisa dicetak.
- **Bon / kasbon** — langsung dipotong penuh **atau dicicil per bulan**; sisa,
  progres, dan riwayat potongan terlihat di menu Bon. Bon yang sudah mulai
  dipotong hanya bisa diubah besar cicilan & keterangannya.
- **Hari libur nasional** — atur tanggal merah/cuti bersama di menu Hari Libur;
  tidak dihitung hari kerja sehingga tidak memotong gaji. Tombol **Isi otomatis** mengambil
  daftar per tahun dari kalender Google "Hari Libur di Indonesia" (perlu internet; ada pratinjau
  untuk memilih tanggal, yang sudah ada tidak ditimpa). Dashboard mengingatkan bila tahun ini kosong.
- **Cuti** — status absensi "Cuti", dibayar, dengan jatah per tahun (default 12 hari).
- **Masuk hari Minggu/libur** — tombol "Ada ART yang masuk" di halaman absensi;
  dibayar upah hari libur (default 1× upah harian, bisa diatur nominalnya).
- **Bonus** — otomatis ditambahkan saat gaji diproses.
- **Penggajian** — hitung, bayar (dikunci), batalkan, dan cetak **slip gaji**.
- **Rekap gaji** (menu Rekap) — gaji bersih per ART per bulan dalam setahun, tanda bulan yang
  belum dibayar, rincian semua pembayaran beserta total, bisa difilter per ART dan dicetak.
- **Ekspor Excel (.xlsx)** — rekap gaji (2 sheet) dan rekap absensi; butuh ekstensi zip.
- **Kirim slip lewat WhatsApp** — dari slip gaji / kartu penggajian (pakai No. HP ART bila diisi).
- **Backup & pulihkan** (Pengaturan) — unduh semua data sebagai JSON; pemulihan hanya memasukkan
  tabel/kolom yang dikenal, dalam satu transaksi, dan mengunduh backup data saat ini lebih dulu.
- **Hapus ART aman** — ART yang sudah punya riwayat gaji hanya bisa dinonaktifkan/diaktifkan lagi.
- **Lupa password** — pakai kode pemulihan sekali pakai yang dibuat di Pengaturan (disimpan sebagai hash).
- **Login** — captcha gambar (perlu ekstensi GD) dan pilihan **simpan login 1 bulan**
  (token di tabel `user_tokens`; dihapus saat Keluar, token perangkat lain dihapus saat ganti password).
- **Keamanan CSRF** — semua aksi yang mengubah data (api.php, login, logout, upgrade) wajib POST dengan
  token sesi (`csrf_valid()`), ditolak bila Origin / Sec-Fetch-Site dari situs lain; cookie sesi
  `GAJIART_SESS` HttpOnly + SameSite=Lax; halaman tidak bisa dimuat di iframe situs lain.
- **PWA** — bisa di-install sebagai aplikasi (ikon di layar utama, tampil tanpa bilah browser).
  Service worker hanya aktif di **HTTPS** atau **localhost**; halaman & data selalu diambil dari server.

## Aturan perhitungan
- Hari kerja = Senin–Sabtu dalam bulan, dikurangi hari libur nasional.
- **Bulanan**: gaji pokok − (gaji pokok ÷ hari kerja × hari alpa/izin).
  Sakit tetap dibayar (bisa dimatikan di Pengaturan).
- **Harian**: tarif harian × (hari hadir + hari cuti).
- Masuk hari Minggu/libur: + upah hari libur per hari.
- Bon dicicil: dipotong sebesar cicilan tiap bulan sampai lunas.
- Pembatalan penggajian harus dari bulan terakhir (agar sisa bon tetap benar).
- Telat: jika berangkat melewati jam default + toleransi, menit telat dihitung
  dari jam default × potongan per menit (default 0 = tidak dipotong).
- Lembur: menit setelah jam pulang default × tarif per jam (default 0).
- Bon & bonus yang belum diproses s.d. akhir bulan periode ikut dihitung.
  Setelah dibayar, data terkunci; membatalkan penggajian membuka kembali.
