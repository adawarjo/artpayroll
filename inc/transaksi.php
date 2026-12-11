<?php
/** Halaman bersama untuk Bon & Bonus. Variabel: $tbl ('bon'|'bonus'), $judul, $warna, $info */
require 'inc/header.php';

$arts = db()->query('SELECT id, nama FROM art WHERE aktif=1 ORDER BY nama')->fetchAll();
$fArt = (int)($_GET['art'] ?? 0);
$fStatus = $_GET['status'] ?? 'belum';

$sql = "SELECT t.*, a.nama, p.bulan, p.tahun FROM $tbl t JOIN art a ON a.id=t.art_id LEFT JOIN penggajian p ON p.id=t.penggajian_id WHERE 1";
$args = [];
if ($fArt) { $sql .= ' AND t.art_id=?'; $args[] = $fArt; }
if ($fStatus === 'belum') $sql .= ' AND t.penggajian_id IS NULL';
if ($fStatus === 'selesai') $sql .= ' AND t.penggajian_id IS NOT NULL';
$st = db()->prepare($sql . ' ORDER BY t.tanggal DESC, t.id DESC');
$st->execute($args);
$rows = $st->fetchAll();
$total = array_sum(array_column($rows, 'jumlah'));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h4 class="mb-0"><?= $judul ?></h4>
  <button class="btn btn-<?= $warna ?>" onclick="openForm()"><i class="bi bi-plus-lg"></i> Catat <?= $judul ?></button>
</div>
<div class="alert alert-light border small"><?= $info ?></div>

<form class="row g-2 mb-3" method="get">
  <div class="col-7 col-sm-auto"><select name="art" class="form-select" onchange="this.form.submit()">
    <option value="0">Semua ART</option>
    <?php foreach ($arts as $a): ?><option value="<?= $a['id'] ?>" <?= $fArt == $a['id'] ? 'selected' : '' ?>><?= e($a['nama']) ?></option><?php endforeach; ?>
  </select></div>
  <div class="col-5 col-sm-auto"><select name="status" class="form-select" onchange="this.form.submit()">
    <option value="belum" <?= $fStatus === 'belum' ? 'selected' : '' ?>>Belum diproses gaji</option>
    <option value="selesai" <?= $fStatus === 'selesai' ? 'selected' : '' ?>>Sudah diproses</option>
    <option value="semua" <?= $fStatus === 'semua' ? 'selected' : '' ?>>Semua</option>
  </select></div>
</form>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0 tabel-kartu">
      <thead class="table-light"><tr><th>Tanggal</th><th>Nama</th><th>Keterangan</th><th class="text-end">Jumlah</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td data-label="Tanggal" class="text-nowrap"><?= tgl_indo($r['tanggal']) ?></td>
          <td class="judul"><?= e($r['nama']) ?></td>
          <td data-label="Keterangan"><?= e($r['keterangan']) ?></td>
          <td data-label="Jumlah" class="text-end fw-semibold text-nowrap"><?= rupiah($r['jumlah']) ?></td>
          <td data-label="Status"><?= $r['penggajian_id'] ? '<span class="badge bg-success">Gaji ' . NAMA_BULAN[$r['bulan']] . ' ' . $r['tahun'] . '</span>' : '<span class="badge bg-secondary">Belum</span>' ?></td>
          <td class="aksi text-end text-nowrap">
            <?php if (!$r['penggajian_id']): ?>
            <button class="btn btn-sm btn-outline-primary" onclick='openForm(<?= json_encode($r, JSON_HEX_APOS) ?>)'><i class="bi bi-pencil"></i></button>
            <button class="btn btn-sm btn-outline-danger" onclick="confirmAction('<?= $tbl ?>_delete',{id:<?= $r['id'] ?>})"><i class="bi bi-trash"></i></button>
            <?php else: ?><i class="bi bi-lock text-muted" title="Terkunci, sudah masuk penggajian"></i><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; if (!$rows): ?>
        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada data.</td></tr>
      <?php endif; ?>
      </tbody>
      <?php if ($rows): ?><tfoot class="table-light"><tr><th colspan="3" class="text-end">Total</th><th class="text-end text-nowrap"><?= rupiah($total) ?></th><th colspan="2"></th></tr></tfoot><?php endif; ?>
    </table>
  </div>
</div>

<div class="modal fade" id="mForm" tabindex="-1">
  <div class="modal-dialog"><form class="modal-content" id="fTrx" onsubmit="event.preventDefault(); submitForm(this,'<?= $tbl ?>_save')">
    <div class="modal-header"><h5 class="modal-title" id="mTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <input type="hidden" name="id">
      <div class="mb-2"><label class="form-label">ART *</label>
        <select name="art_id" class="form-select" required><option value="">— pilih —</option>
        <?php foreach ($arts as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['nama']) ?></option><?php endforeach; ?></select></div>
      <div class="row g-2 mb-2">
        <div class="col"><label class="form-label">Tanggal *</label><input type="date" name="tanggal" class="form-control" required></div>
        <div class="col"><label class="form-label">Jumlah (Rp) *</label><input name="jumlah" class="form-control rupiah" inputmode="numeric" required></div>
      </div>
      <div class="mb-2"><label class="form-label">Keterangan</label><input name="keterangan" class="form-control" placeholder="<?= $tbl === 'bon' ? 'mis. pinjam untuk biaya sekolah anak' : 'mis. THR, bonus lebaran, uang lelah' ?>"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-<?= $warna ?>"><i class="bi bi-save"></i> Simpan</button></div>
  </form></div>
</div>

<script>
function openForm(d = null) {
  const f = document.getElementById('fTrx');
  f.reset();
  f.elements['id'].value = d?.id ?? '';
  f.tanggal.value = d?.tanggal ?? new Date().toLocaleDateString('sv-SE');
  document.getElementById('mTitle').textContent = (d ? 'Edit ' : 'Catat ') + '<?= $judul ?>';
  if (d) {
    f.art_id.value = d.art_id;
    f.jumlah.value = Number(d.jumlah).toLocaleString('id-ID');
    f.keterangan.value = d.keterangan ?? '';
  }
  bootstrap.Modal.getOrCreateInstance('#mForm').show();
}
</script>
<?php require 'inc/footer.php'; ?>
