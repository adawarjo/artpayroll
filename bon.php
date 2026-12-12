<?php
require 'config.php';
require 'inc/header.php';

$arts = db()->query('SELECT id, nama FROM art WHERE aktif=1 ORDER BY nama')->fetchAll();
$fArt = (int)($_GET['art'] ?? 0);
$fStatus = $_GET['status'] ?? 'berjalan';

$sql = 'SELECT x.*, x.jumlah - x.terbayar AS sisa FROM (
          SELECT b.*, a.nama,
            (SELECT COALESCE(SUM(bb.jumlah),0) FROM bon_bayar bb WHERE bb.bon_id=b.id) AS terbayar,
            (SELECT COUNT(*) FROM bon_bayar bb WHERE bb.bon_id=b.id) AS kali
          FROM bon b JOIN art a ON a.id=b.art_id' . ($fArt ? ' WHERE b.art_id=?' : '') . '
        ) x' . ($fStatus === 'berjalan' ? ' WHERE x.jumlah - x.terbayar > 0' : ($fStatus === 'lunas' ? ' WHERE x.jumlah - x.terbayar <= 0' : '')) .
       ' ORDER BY x.tanggal DESC, x.id DESC';
$st = db()->prepare($sql);
$st->execute($fArt ? [$fArt] : []);
$rows = $st->fetchAll();
$totSisa = array_sum(array_column($rows, 'sisa'));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h4 class="mb-0">Bon / Kasbon</h4>
  <button class="btn btn-danger" onclick="openForm()"><i class="bi bi-plus-lg"></i> Catat Bon</button>
</div>
<div class="alert alert-light border small">
  <i class="bi bi-info-circle"></i> Bon bisa <b>langsung dipotong penuh</b> atau <b>dicicil per bulan</b>.
  Potongan otomatis masuk saat gaji diproses, sampai bon lunas.
</div>

<form class="row g-2 mb-3" method="get">
  <div class="col-7 col-sm-auto"><select name="art" class="form-select" onchange="this.form.submit()">
    <option value="0">Semua ART</option>
    <?php foreach ($arts as $a): ?><option value="<?= $a['id'] ?>" <?= $fArt == $a['id'] ? 'selected' : '' ?>><?= e($a['nama']) ?></option><?php endforeach; ?>
  </select></div>
  <div class="col-5 col-sm-auto"><select name="status" class="form-select" onchange="this.form.submit()">
    <option value="berjalan" <?= $fStatus === 'berjalan' ? 'selected' : '' ?>>Belum lunas</option>
    <option value="lunas" <?= $fStatus === 'lunas' ? 'selected' : '' ?>>Lunas</option>
    <option value="semua" <?= $fStatus === 'semua' ? 'selected' : '' ?>>Semua</option>
  </select></div>
</form>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0 tabel-kartu">
      <thead class="table-light"><tr><th>Tanggal</th><th>Nama</th><th>Keterangan</th><th class="text-end">Jumlah</th><th>Potongan</th><th style="min-width:160px">Terbayar</th><th class="text-end">Sisa</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          $pct = $r['jumlah'] > 0 ? round($r['terbayar'] / $r['jumlah'] * 100) : 0;
          $lunas = $r['sisa'] <= 0; ?>
        <tr>
          <td data-label="Tanggal" class="text-nowrap"><?= tgl_indo($r['tanggal']) ?></td>
          <td class="judul"><?= e($r['nama']) ?></td>
          <td data-label="Keterangan"><?= e($r['keterangan']) ?></td>
          <td data-label="Jumlah" class="text-end fw-semibold text-nowrap"><?= rupiah($r['jumlah']) ?></td>
          <td data-label="Potongan" class="small"><?= $r['cicilan'] > 0 ? '<span>Cicil ' . rupiah($r['cicilan']) . '/bln <span class="text-muted d-md-block">± ' . ceil($r['jumlah'] / $r['cicilan']) . ' bulan</span></span>' : 'Langsung penuh' ?></td>
          <td data-label="Terbayar" class="blok">
            <div class="progress" style="height:6px"><div class="progress-bar <?= $lunas ? 'bg-success' : 'bg-danger' ?>" style="width:<?= $pct ?>%"></div></div>
            <div class="small text-muted"><?= rupiah($r['terbayar']) ?> · <?= $r['kali'] ?>x potong</div>
          </td>
          <td data-label="Sisa" class="text-end text-nowrap"><?= $lunas ? '<span class="badge bg-success">Lunas</span>' : '<b class="text-danger">' . rupiah($r['sisa']) . '</b>' ?></td>
          <td class="aksi text-end text-nowrap">
            <?php if ($r['kali']): ?>
              <button class="btn btn-sm btn-outline-secondary" title="Riwayat potongan" onclick='riwayat(<?= $r['id'] ?>, <?= json_encode($r['nama'] . ' – ' . rupiah($r['jumlah']), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-clock-history"></i></button>
            <?php endif; ?>
            <?php if (!$lunas): ?>
              <button class="btn btn-sm btn-outline-primary" onclick='openForm(<?= json_encode($r, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
            <?php endif; ?>
            <?php if (!$r['kali']): ?>
              <button class="btn btn-sm btn-outline-danger" onclick="confirmAction('bon_delete',{id:<?= $r['id'] ?>})"><i class="bi bi-trash"></i></button>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; if (!$rows): ?>
        <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada data bon.</td></tr>
      <?php endif; ?>
      </tbody>
      <?php if ($rows): ?><tfoot class="table-light"><tr><th colspan="6" class="text-end">Total sisa bon</th><th class="text-end text-danger text-nowrap"><?= rupiah($totSisa) ?></th><th></th></tr></tfoot><?php endif; ?>
    </table>
  </div>
</div>

<div class="modal fade" id="mForm" tabindex="-1">
  <div class="modal-dialog"><form class="modal-content" id="fBon" onsubmit="event.preventDefault(); submitForm(this,'bon_save')">
    <div class="modal-header"><h5 class="modal-title" id="mTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <input type="hidden" name="id">
      <div id="lockInfo" class="alert alert-warning small d-none">Bon ini sudah mulai dipotong. Hanya besar cicilan & keterangan yang bisa diubah.</div>
      <div class="mb-2"><label class="form-label">ART *</label>
        <select name="art_id" class="form-select lockable" required><option value="">— pilih —</option>
        <?php foreach ($arts as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['nama']) ?></option><?php endforeach; ?></select></div>
      <div class="row g-2 mb-2">
        <div class="col"><label class="form-label">Tanggal *</label><input type="date" name="tanggal" class="form-control lockable" required></div>
        <div class="col"><label class="form-label">Jumlah bon (Rp) *</label><input name="jumlah" class="form-control rupiah lockable" inputmode="numeric" required></div>
      </div>
      <div class="form-check form-switch mb-2">
        <input class="form-check-input" type="checkbox" name="dicicil" id="dicicil" onchange="toggleCicil()">
        <label class="form-check-label" for="dicicil">Dicicil per bulan</label>
      </div>
      <div id="boxCicil" class="mb-2 d-none">
        <label class="form-label">Potongan per bulan (Rp)</label>
        <input name="cicilan" class="form-control rupiah" inputmode="numeric" oninput="estimasi()">
        <div class="form-text" id="estimasi"></div>
      </div>
      <div class="mb-2"><label class="form-label">Keterangan</label><input name="keterangan" class="form-control" placeholder="mis. pinjam untuk biaya sekolah anak"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-danger"><i class="bi bi-save"></i> Simpan</button></div>
  </form></div>
</div>

<script>
const fBon = document.getElementById('fBon');
const num = v => Number(String(v).replace(/\D/g, '')) || 0;
const fmt = v => Number(v).toLocaleString('id-ID');

function toggleCicil() {
  document.getElementById('boxCicil').classList.toggle('d-none', !fBon.dicicil.checked);
  estimasi();
}
function estimasi() {
  const j = num(fBon.jumlah.value), c = num(fBon.cicilan.value);
  document.getElementById('estimasi').textContent = j && c ? `Lunas dalam ± ${Math.ceil(j / c)} kali potong gaji.` : '';
}
fBon.jumlah.addEventListener('input', estimasi);

function openForm(d = null) {
  fBon.reset();
  fBon.elements['id'].value = d?.id ?? '';
  fBon.tanggal.value = d?.tanggal ?? new Date().toLocaleDateString('sv-SE');
  document.getElementById('mTitle').textContent = d ? 'Edit Bon' : 'Catat Bon';
  const locked = d && Number(d.kali) > 0;
  document.getElementById('lockInfo').classList.toggle('d-none', !locked);
  fBon.querySelectorAll('.lockable').forEach(el => el.disabled = locked);
  if (d) {
    fBon.art_id.value = d.art_id;
    fBon.jumlah.value = fmt(d.jumlah);
    fBon.keterangan.value = d.keterangan ?? '';
    fBon.dicicil.checked = Number(d.cicilan) > 0;
    fBon.cicilan.value = Number(d.cicilan) > 0 ? fmt(d.cicilan) : '';
  }
  toggleCicil();
  bootstrap.Modal.getOrCreateInstance('#mForm').show();
}

async function riwayat(id, judul) {
  const r = await api('bon_riwayat', { id });
  const rows = r.rows.map(x => `<tr><td class="text-start">${x.periode}</td><td class="text-end">${x.jumlah}</td><td class="text-end">${x.sisa}</td></tr>`).join('');
  Swal.fire({
    title: 'Riwayat potongan',
    html: `<div class="small text-muted mb-2">${judul.replace(/</g, '&lt;')}</div>
      <table class="table table-sm small"><thead><tr><th class="text-start">Gaji</th><th class="text-end">Dipotong</th><th class="text-end">Sisa</th></tr></thead>${rows}</table>`
  });
}
</script>
<?php require 'inc/footer.php'; ?>
