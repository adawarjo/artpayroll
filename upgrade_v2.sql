-- =========================================================
--  UPGRADE ke v2 (bon cicilan, hari libur, cuti, masuk hari libur)
--  CARA TERMUDAH: login ke aplikasi lalu buka  upgrade.php  -> klik "Upgrade Sekarang".
--
--  File ini versi phpMyAdmin. AMAN DIJALANKAN BERKALI-KALI:
--  bagian yang sudah ada otomatis dilewati (tidak ada error "Duplicate column").
--  Pilih database aplikasi di phpMyAdmin dulu, baru Import file ini.
-- =========================================================

INSERT IGNORE INTO pengaturan (kunci, nilai) VALUES ('jatah_cuti','12'), ('upah_libur','0');

ALTER TABLE absensi MODIFY status ENUM('hadir','izin','sakit','alpa','cuti') NOT NULL DEFAULT 'hadir';

-- Kolom baru penggajian (hanya jika belum ada)
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='penggajian' AND COLUMN_NAME='cuti')=0,
  'ALTER TABLE penggajian ADD cuti INT NOT NULL DEFAULT 0 AFTER alpa', 'DO 0');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='penggajian' AND COLUMN_NAME='masuk_libur')=0,
  'ALTER TABLE penggajian ADD masuk_libur INT NOT NULL DEFAULT 0 AFTER cuti', 'DO 0');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='penggajian' AND COLUMN_NAME='uang_libur')=0,
  'ALTER TABLE penggajian ADD uang_libur DECIMAL(12,0) NOT NULL DEFAULT 0 AFTER uang_lembur', 'DO 0');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS hari_libur (
  tanggal DATE PRIMARY KEY,
  keterangan VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

-- Bon cicilan
SET @q = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='bon' AND COLUMN_NAME='cicilan')=0,
  'ALTER TABLE bon ADD cicilan DECIMAL(12,0) NOT NULL DEFAULT 0 AFTER jumlah', 'DO 0');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS bon_bayar (
  id INT AUTO_INCREMENT PRIMARY KEY,
  bon_id INT NOT NULL,
  penggajian_id INT NOT NULL,
  jumlah DECIMAL(12,0) NOT NULL,
  sisa DECIMAL(12,0) NOT NULL,
  FOREIGN KEY (bon_id) REFERENCES bon(id) ON DELETE CASCADE,
  FOREIGN KEY (penggajian_id) REFERENCES penggajian(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Bon lama (v1) yang sudah dipotong -> bon_bayar, lalu hapus kolom lama bon.penggajian_id
SET @ada = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='bon' AND COLUMN_NAME='penggajian_id');
SET @q = IF(@ada>0, 'INSERT INTO bon_bayar (bon_id, penggajian_id, jumlah, sisa)
  SELECT b.id, b.penggajian_id, b.jumlah, 0 FROM bon b
  WHERE b.penggajian_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM bon_bayar x WHERE x.bon_id=b.id)', 'DO 0');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @fk = (SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME='bon' AND COLUMN_NAME='penggajian_id' AND REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1);
SET @q = IF(@fk IS NOT NULL, CONCAT('ALTER TABLE bon DROP FOREIGN KEY `', @fk, '`'), 'DO 0');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @q = IF(@ada>0, 'ALTER TABLE bon DROP COLUMN penggajian_id', 'DO 0');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;
