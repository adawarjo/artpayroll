<?php
require 'config.php';
require_login();
require 'inc/header.php';

$pdo = db();
$ada = (bool)$pdo->query("SHOW TABLES LIKE 'audit_log'")->fetchColumn();
if (!$ada): ?>
  <div class="alert alert-warning">Tabel riwayat belum tersedia. Jalankan upgrade database melalui <a href="upgrade.php">halaman Upgrade</a>.</div>
<?php require 'inc/footer.php'; exit; endif;

$entitas = trim($_GET['entitas'] ?? '');
$tanggal = trim($_GET['tanggal'] ?? '');
$operasi = trim($_GET['operasi'] ?? '');
$halaman = max(1, (int)($_GET['halaman'] ?? 1));
$perHalaman = 50;
$where = []; $args = [];
if (in_array($entitas, ['art','absensi','bon','bon_bayar','bonus','hari_libur','penggajian','pengaturan','akun'], true)) { $where[] = 'entity=?'; $args[] = $entitas; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) && checkdate((int)substr($tanggal,5,2), (int)substr($tanggal,8,2), (int)substr($tanggal,0,4))) { $where[] = 'DATE(created_at)=?'; $args[] = $tanggal; }
if (in_array($operasi, ['buat','ubah','hapus'], true)) { $where[] = 'operation=?'; $args[] = $operasi; }
$filter = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$st = $pdo->prepare('SELECT COUNT(*) FROM audit_log' . $filter); $st->execute($args); $jumlah = (int)$st->fetchColumn();
$halTotal = max(1, (int)ceil($jumlah / $perHalaman)); $halaman = min($halaman, $halTotal);
$st = $pdo->prepare('SELECT * FROM audit_log' . $filter . ' ORDER BY id DESC LIMIT ' . $perHalaman . ' OFFSET ' . (($halaman - 1) * $perHalaman));
$st->execute($args); $rows = $st->fetchAll();
$namaEntitas = ['art'=>'Data ART','absensi'=>'Absensi','bon'=>'Bon','bon_bayar'=>'Potongan bon','bonus'=>'Bonus','hari_libur'=>'Hari libur','penggajian'=>'Penggajian','pengaturan'=>'Pengaturan','akun'=>'Akun'];
$namaAksi = ['art_save'=>'Simpan ART','art_delete'=>'Hapus ART','art_aktif'=>'Status ART','absensi_save'=>'Simpan absensi','absensi_bulan_hadir'=>'Isi absensi sebulan','absensi_kosongkan_bulan'=>'Kosongkan absensi','bon_save'=>'Simpan bon','bon_delete'=>'Hapus bon','bonus_save'=>'Simpan bonus','bonus_delete'=>'Hapus bonus','libur_save'=>'Simpan hari libur','libur_import'=>'Impor hari libur','libur_delete'=>'Hapus hari libur','gaji_proses'=>'Proses gaji','gaji_batal'=>'Batalkan gaji','setting_save'=>'Simpan pengaturan','password_save'=>'Ganti password','kode_pulih_buat'=>'Buat kode pemulihan','backup_pulihkan'=>'Pulihkan backup'];
$labelOperasi = ['buat'=>'Dibuat','ubah'=>'Diubah','hapus'=>'Dihapus'];
$jsonRapi = fn($v) => $v === null ? '—' : (json_encode(json_decode($v, true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '—');
$tautanHal = function (int $h) use ($entitas, $tanggal, $operasi): string { return '?' . http_build_query(['entitas'=>$entitas, 'tanggal'=>$tanggal, 'operasi'=>$operasi, 'halaman'=>$h]); };
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div><h4 class="mb-0">Riwayat Perubahan</h4><small class="text-muted">Perubahan data bisnis yang dilakukan melalui aplikasi.</small></div>
  <a href="rekap_biaya.php" class="btn btn-outline-success"><i class="bi bi-cash-stack"></i> Rekap Biaya Rumah Tangga</a>
</div>
<form class="card card-body mb-3" method="get">
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-3"><label class="form-label">Tanggal</label><input type="date" name="tanggal" value="<?= e($tanggal) ?>" class="form-control"></div>
    <div class="col-6 col-md-3"><label class="form-label">Jenis data</label><select name="entitas" class="form-select"><option value="">Semua</option><?php foreach ($namaEntitas as $k=>$v): ?><option value="<?= e($k) ?>" <?= $entitas===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-3"><label class="form-label">Perubahan</label><select name="operasi" class="form-select"><option value="">Semua</option><?php foreach ($labelOperasi as $k=>$v): ?><option value="<?= e($k) ?>" <?= $operasi===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-3 d-flex gap-2"><button class="btn btn-success flex-fill"><i class="bi bi-search"></i> Filter</button><a href="riwayat.php" class="btn btn-outline-secondary">Reset</a></div>
  </div>
</form>
<div class="card">
  <div class="card-header bg-white small text-muted">Menampilkan <?= count($rows) ?> dari <?= $jumlah ?> perubahan</div>
  <div class="table-responsive"><table class="table table-hover mb-0 tabel-kartu">
    <thead class="table-light"><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Data</th><th>Perubahan</th><th>Rincian</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td data-label="Waktu" class="text-nowrap"><?= e(date('d/m/Y H:i:s', strtotime($r['created_at']))) ?></td>
        <td data-label="Pengguna"><?= e($r['actor_name']) ?></td>
        <td data-label="Aksi"><?= e($namaAksi[$r['action']] ?? $r['action']) ?></td>
        <td data-label="Data"><?= e($namaEntitas[$r['entity']] ?? $r['entity']) ?> <span class="text-muted">#<?= e($r['record_id']) ?></span></td>
        <td data-label="Perubahan"><span class="badge text-bg-<?= $r['operation']==='hapus'?'danger':($r['operation']==='buat'?'success':'primary') ?>"><?= e($labelOperasi[$r['operation']] ?? $r['operation']) ?></span></td>
        <td class="blok"><details><summary class="text-success">Lihat sebelum / sesudah</summary><div class="row g-2 mt-1">
          <div class="col-lg-6"><div class="small fw-semibold">Sebelum</div><pre class="small bg-light border rounded p-2 mb-0 text-wrap"><?= e($jsonRapi($r['old_data'])) ?></pre></div>
          <div class="col-lg-6"><div class="small fw-semibold">Sesudah</div><pre class="small bg-light border rounded p-2 mb-0 text-wrap"><?= e($jsonRapi($r['new_data'])) ?></pre></div>
        </div></details></td>
      </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">Belum ada perubahan yang cocok dengan filter.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?php if ($halTotal > 1): ?><div class="card-footer bg-white d-flex justify-content-between align-items-center"><span class="small text-muted">Halaman <?= $halaman ?> dari <?= $halTotal ?></span><div class="btn-group"><a class="btn btn-sm btn-outline-secondary <?= $halaman<=1?'disabled':'' ?>" href="<?= e($tautanHal(max(1,$halaman-1))) ?>">Sebelumnya</a><a class="btn btn-sm btn-outline-secondary <?= $halaman>=$halTotal?'disabled':'' ?>" href="<?= e($tautanHal(min($halTotal,$halaman+1))) ?>">Berikutnya</a></div></div><?php endif; ?>
</div>
<?php require 'inc/footer.php'; ?>
