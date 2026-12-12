<?php
/**
 * Upgrade database ke versi terbaru.
 * Aman dijalankan berkali-kali: hanya bagian yang belum ada yang ditambahkan.
 */
require 'config.php';
require_login();

$pdo = db();
$kolomAda = function (string $t, string $c) use ($pdo): bool {
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $st->execute([$t, $c]);
    return (bool)$st->fetchColumn();
};
$tabelAda = function (string $t) use ($pdo): bool {
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $st->execute([$t]);
    return (bool)$st->fetchColumn();
};

$log = [];
$jalan = function (string $judul, bool $sudah, callable $aksi) use (&$log) {
    if ($sudah) { $log[] = ['secondary', $judul, 'sudah ada']; return; }
    try { $aksi(); $log[] = ['success', $judul, 'ditambahkan']; }
    catch (Throwable $e) {
        error_log(sprintf('ArtPayroll database upgrade step failed: step=%s error=%s at %s:%d', $judul, $e->getMessage(), basename($e->getFile()), $e->getLine()));
        $log[] = ['danger', $judul, 'gagal; periksa log server'];
    }
};

if (csrf_valid()) {
    // Jam Jumat & Sabtu tidak perlu diisi di sini: tanpa baris di pengaturan otomatis 07:30–13:00 (lihat jam_hari())
    $pdo->exec("INSERT IGNORE INTO pengaturan (kunci, nilai) VALUES ('jatah_cuti','12'), ('upah_libur','0')");
    $log[] = ['success', 'Pengaturan jatah cuti & upah libur', 'dicek'];

    $enum = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='absensi' AND COLUMN_NAME='status'")->fetchColumn();
    $jalan("Status absensi 'cuti'", strpos((string)$enum, "'cuti'") !== false, fn() =>
        $pdo->exec("ALTER TABLE absensi MODIFY status ENUM('hadir','izin','sakit','alpa','cuti') NOT NULL DEFAULT 'hadir'"));

    $jalan('Kolom penggajian.cuti', $kolomAda('penggajian', 'cuti'), fn() =>
        $pdo->exec('ALTER TABLE penggajian ADD cuti INT NOT NULL DEFAULT 0 AFTER alpa'));
    $jalan('Kolom penggajian.masuk_libur', $kolomAda('penggajian', 'masuk_libur'), fn() =>
        $pdo->exec('ALTER TABLE penggajian ADD masuk_libur INT NOT NULL DEFAULT 0 AFTER cuti'));
    $jalan('Kolom penggajian.uang_libur', $kolomAda('penggajian', 'uang_libur'), fn() =>
        $pdo->exec('ALTER TABLE penggajian ADD uang_libur DECIMAL(12,0) NOT NULL DEFAULT 0 AFTER uang_lembur'));

    $jalan('Tabel hari_libur', $tabelAda('hari_libur'), fn() =>
        $pdo->exec('CREATE TABLE hari_libur (tanggal DATE PRIMARY KEY, keterangan VARCHAR(150) NOT NULL) ENGINE=InnoDB'));

    $jalan('Tabel user_tokens (simpan login)', $tabelAda('user_tokens'), fn() => $pdo->exec('CREATE TABLE user_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, selector CHAR(24) NOT NULL UNIQUE,
        validator_hash CHAR(64) NOT NULL, expires DATETIME NOT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB'));

    $jalan('Kolom bon.cicilan', $kolomAda('bon', 'cicilan'), fn() =>
        $pdo->exec('ALTER TABLE bon ADD cicilan DECIMAL(12,0) NOT NULL DEFAULT 0 AFTER jumlah'));
    $jalan('Tabel bon_bayar', $tabelAda('bon_bayar'), fn() => $pdo->exec('CREATE TABLE bon_bayar (
        id INT AUTO_INCREMENT PRIMARY KEY, bon_id INT NOT NULL, penggajian_id INT NOT NULL,
        jumlah DECIMAL(12,0) NOT NULL, sisa DECIMAL(12,0) NOT NULL,
        FOREIGN KEY (bon_id) REFERENCES bon(id) ON DELETE CASCADE,
        FOREIGN KEY (penggajian_id) REFERENCES penggajian(id) ON DELETE CASCADE) ENGINE=InnoDB'));

    $jalan('Tabel riwayat perubahan', $tabelAda('audit_log'), fn() => $pdo->exec('CREATE TABLE audit_log (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, actor_id INT NULL, actor_name VARCHAR(100) NOT NULL,
        action VARCHAR(64) NOT NULL, entity VARCHAR(40) NOT NULL, record_id VARCHAR(100) NOT NULL,
        operation ENUM(\'buat\',\'ubah\',\'hapus\') NOT NULL, old_data LONGTEXT NULL, new_data LONGTEXT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_audit_created (created_at), KEY idx_audit_entity (entity, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'));

    // Bon lama (v1) yang sudah dipotong -> pindahkan ke bon_bayar, lalu hapus kolom lama
    $jalan('Pindah data bon lama', !$kolomAda('bon', 'penggajian_id'), function () use ($pdo) {
        $pdo->exec('INSERT INTO bon_bayar (bon_id, penggajian_id, jumlah, sisa)
            SELECT b.id, b.penggajian_id, b.jumlah, 0 FROM bon b
            WHERE b.penggajian_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM bon_bayar x WHERE x.bon_id=b.id)');
        $fks = $pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='bon' AND COLUMN_NAME='penggajian_id' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($fks as $fk) $pdo->exec("ALTER TABLE bon DROP FOREIGN KEY `$fk`");
        $pdo->exec('ALTER TABLE bon DROP COLUMN penggajian_id');
    });

    unset($_SESSION['skema_ok']);
}
$sisa = cek_skema();
if (!$tabelAda('audit_log')) $sisa[] = 'tabel audit_log';

require 'inc/header.php';
?>
<div class="mx-auto" style="max-width:640px">
  <h4 class="mb-3"><i class="bi bi-database-gear"></i> Upgrade Database</h4>
  <?php if ($log): ?>
    <div class="card mb-3"><ul class="list-group list-group-flush">
      <?php foreach ($log as [$cls, $judul, $ket]): ?>
        <li class="list-group-item d-flex justify-content-between"><span><?= e($judul) ?></span><span class="badge text-bg-<?= $cls ?>"><?= e($ket) ?></span></li>
      <?php endforeach; ?>
    </ul></div>
  <?php endif; ?>

  <?php if (!$sisa): ?>
    <div class="alert alert-success"><i class="bi bi-check-circle"></i> Database sudah versi terbaru. Semua fitur siap dipakai.</div>
    <a href="gaji.php" class="btn btn-success"><i class="bi bi-wallet2"></i> Ke Penggajian</a>
    <a href="riwayat.php" class="btn btn-outline-success"><i class="bi bi-clock-history"></i> Riwayat Perubahan</a>
    <a href="rekap_biaya.php" class="btn btn-outline-success"><i class="bi bi-cash-stack"></i> Rekap Biaya Rumah Tangga</a>
  <?php else: ?>
    <div class="alert alert-warning">Bagian yang belum ada: <b><?= e(implode(', ', $sisa)) ?></b>.
      Klik tombol di bawah. Data lama tidak dihapus, dan proses ini aman diulang.</div>
    <form method="post" onsubmit="this.querySelector('button').disabled=true">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <button class="btn btn-primary"><i class="bi bi-arrow-up-circle"></i> Upgrade Sekarang</button>
    </form>
  <?php endif; ?>
</div>
<?php require 'inc/footer.php'; ?>
