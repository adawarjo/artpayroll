-- =========================================================
-- ArtPayroll: upgrade v3 (Riwayat Perubahan)
-- Jalankan pada database ArtPayroll yang sudah menggunakan skema v2.
-- Di phpMyAdmin: pilih database aplikasi, buka Import, lalu pilih file ini.
-- Aman dijalankan berulang kali.
-- =========================================================

CREATE TABLE IF NOT EXISTS user_tokens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  selector CHAR(24) NOT NULL UNIQUE,
  validator_hash CHAR(64) NOT NULL,
  expires DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_log (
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

-- Rekap Biaya Rumah Tangga memakai tabel penggajian dan bon yang sudah ada;
-- tidak memerlukan tabel atau kolom tambahan.
