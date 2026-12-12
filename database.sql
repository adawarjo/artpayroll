-- =========================================================
--  Database: payroll_art  (Aplikasi Penggajian Asisten Rumah Tangga)
--  Buat database dulu (collation utf8mb4_unicode_ci) lewat phpMyAdmin / cPanel,
--  pilih database itu, baru Import file ini. Di hosting nama database biasanya
--  berawalan, mis. u12345_payroll: sesuaikan DB_NAME di config.php.
-- =========================================================

-- Pengguna (login). Default: admin / admin123  -> segera ganti!
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  nama VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

INSERT INTO users (username, password, nama) VALUES
('admin', '$2y$10$laZSl5.GMoHp1H2ZuIkAm.V6PbomJmqvHRL0ZA1ZmDr.he6tgfGLq', 'Administrator');

-- Token "simpan login 1 bulan" (cookie berisi selector:validator, di sini hanya hash validator)
CREATE TABLE user_tokens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  selector CHAR(24) NOT NULL UNIQUE,
  validator_hash CHAR(64) NOT NULL,
  expires DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Pengaturan umum
CREATE TABLE pengaturan (
  kunci VARCHAR(50) PRIMARY KEY,
  nilai VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

INSERT INTO pengaturan (kunci, nilai) VALUES
('nama_rumah',            'Keluarga Saya'),
('jam_berangkat',         '06:30'),
('jam_pulang',            '17:00'),
('jam_berangkat_jumat',   '07:30'),  -- jam kerja Jumat
('jam_pulang_jumat',      '13:00'),
('jam_berangkat_sabtu',   '07:30'),  -- jam kerja Sabtu
('jam_pulang_sabtu',      '13:00'),
('toleransi_telat',       '10'),     -- menit
('potongan_telat_menit',  '0'),      -- Rp per menit telat (0 = tidak dipotong)
('tarif_lembur_jam',      '0'),      -- Rp per jam lewat jam pulang (0 = tidak dihitung)
('sakit_dibayar',         '1'),      -- 1 = sakit tetap digaji (gaji bulanan)
('jatah_cuti',            '12'),     -- hari cuti dibayar per tahun
('upah_libur',            '0');      -- Rp per hari masuk di hari Minggu/libur (0 = otomatis 1x upah harian)

-- Data ART
CREATE TABLE art (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  no_hp VARCHAR(20),
  alamat VARCHAR(255),
  tipe_gaji ENUM('harian','bulanan') NOT NULL DEFAULT 'bulanan',
  gaji_pokok DECIMAL(12,0) NOT NULL DEFAULT 0,   -- per hari (harian) atau per bulan (bulanan)
  tanggal_masuk DATE,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Penggajian (dibuat saat gaji diproses / dibayar)
CREATE TABLE penggajian (
  id INT AUTO_INCREMENT PRIMARY KEY,
  art_id INT NOT NULL,
  tahun SMALLINT NOT NULL,
  bulan TINYINT NOT NULL,
  hari_kerja INT NOT NULL,
  hadir INT NOT NULL,
  izin INT NOT NULL,
  sakit INT NOT NULL,
  alpa INT NOT NULL,
  cuti INT NOT NULL DEFAULT 0,
  masuk_libur INT NOT NULL DEFAULT 0,
  menit_telat INT NOT NULL DEFAULT 0,
  menit_lembur INT NOT NULL DEFAULT 0,
  gaji_pokok DECIMAL(12,0) NOT NULL,
  potongan_absen DECIMAL(12,0) NOT NULL DEFAULT 0,
  potongan_telat DECIMAL(12,0) NOT NULL DEFAULT 0,
  uang_lembur DECIMAL(12,0) NOT NULL DEFAULT 0,
  uang_libur DECIMAL(12,0) NOT NULL DEFAULT 0,
  total_bonus DECIMAL(12,0) NOT NULL DEFAULT 0,
  total_bon DECIMAL(12,0) NOT NULL DEFAULT 0,
  gaji_bersih DECIMAL(12,0) NOT NULL,
  tanggal_bayar DATE NOT NULL,
  catatan VARCHAR(255),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_periode (art_id, tahun, bulan),
  FOREIGN KEY (art_id) REFERENCES art(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Absensi harian
CREATE TABLE absensi (
  id INT AUTO_INCREMENT PRIMARY KEY,
  art_id INT NOT NULL,
  tanggal DATE NOT NULL,
  status ENUM('hadir','izin','sakit','alpa','cuti') NOT NULL DEFAULT 'hadir',
  jam_berangkat TIME NULL,
  jam_pulang TIME NULL,
  keterangan VARCHAR(255),
  UNIQUE KEY uq_absen (art_id, tanggal),
  FOREIGN KEY (art_id) REFERENCES art(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Bon / kasbon (dipotong dari gaji, bisa dicicil)
CREATE TABLE bon (
  id INT AUTO_INCREMENT PRIMARY KEY,
  art_id INT NOT NULL,
  tanggal DATE NOT NULL,
  jumlah DECIMAL(12,0) NOT NULL,
  cicilan DECIMAL(12,0) NOT NULL DEFAULT 0,   -- potongan per bulan; 0 = langsung dipotong penuh
  keterangan VARCHAR(255),
  FOREIGN KEY (art_id) REFERENCES art(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Pembayaran bon (satu baris per potongan gaji)
CREATE TABLE bon_bayar (
  id INT AUTO_INCREMENT PRIMARY KEY,
  bon_id INT NOT NULL,
  penggajian_id INT NOT NULL,
  jumlah DECIMAL(12,0) NOT NULL,
  sisa DECIMAL(12,0) NOT NULL,                -- sisa bon setelah potongan ini
  FOREIGN KEY (bon_id) REFERENCES bon(id) ON DELETE CASCADE,
  FOREIGN KEY (penggajian_id) REFERENCES penggajian(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Bonus (ditambahkan ke gaji)
CREATE TABLE bonus (
  id INT AUTO_INCREMENT PRIMARY KEY,
  art_id INT NOT NULL,
  tanggal DATE NOT NULL,
  jumlah DECIMAL(12,0) NOT NULL,
  keterangan VARCHAR(255),
  penggajian_id INT NULL,          -- terisi = sudah dibayarkan
  FOREIGN KEY (art_id) REFERENCES art(id) ON DELETE CASCADE,
  FOREIGN KEY (penggajian_id) REFERENCES penggajian(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Hari libur nasional / cuti bersama (Minggu sudah otomatis libur)
CREATE TABLE hari_libur (
  tanggal DATE PRIMARY KEY,
  keterangan VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

-- Riwayat perubahan data bisnis (tidak ikut backup agar histori tetap tersedia setelah pemulihan)
CREATE TABLE audit_log (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  actor_id INT NULL,
  actor_name VARCHAR(100) NOT NULL,
  action VARCHAR(64) NOT NULL,
  entity VARCHAR(40) NOT NULL,
  record_id VARCHAR(100) NOT NULL,
  operation ENUM('buat','ubah','hapus') NOT NULL,
  old_data LONGTEXT NULL,
  new_data LONGTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_created (created_at),
  KEY idx_audit_entity (entity, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
