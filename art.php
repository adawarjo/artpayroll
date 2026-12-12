<?php
require 'config.php';
require 'inc/header.php';
$rows = db()->query('SELECT a.*, (SELECT COUNT(*) FROM penggajian p WHERE p.art_id=a.id) AS n_gaji FROM art a ORDER BY a.aktif DESC, a.nama')->fetchAll();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h4 class="mb-0">Data Asisten Rumah Tangga</h4>
  <button class="btn btn-success" onclick="openForm()"><i class="bi bi-plus-lg"></i> Tambah ART</button>
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0 tabel-kartu">
      <thead class="table-light"><tr><th>Nama</th><th>No. HP</th><th>Tipe Gaji</th><th class="text-end">Gaji Pokok</th><th>Tgl Masuk</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="judul"><b><?= e($r['nama']) ?></b><div class="small text-muted fw-normal"><?= e($r['alamat']) ?></div></td>
          <td data-label="No. HP"><?= e($r['no_hp']) ?></td>
          <td data-label="Tipe gaji"><span class="badge bg-secondary"><?= ucfirst($r['tipe_gaji']) ?></span></td>
          <td data-label="Gaji pokok" class="text-end text-nowrap"><span><?= rupiah($r['gaji_pokok']) ?><small class="text-muted"><?= $r['tipe_gaji'] === 'harian' ? '/hari' : '/bulan' ?></small></span></td>
          <td data-label="Tanggal masuk"><?= $r['tanggal_masuk'] ? tgl_indo($r['tanggal_masuk']) : '-' ?></td>
          <td data-label="Status"><?= $r['aktif'] ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-light text-dark">Nonaktif</span>' ?></td>
          <td class="aksi text-end text-nowrap">
            <button class="btn btn-sm btn-outline-primary" onclick='openForm(<?= json_encode($r, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
            <?php if ($r['n_gaji']): // punya riwayat gaji: hanya bisa dinonaktifkan ?>
              <?php if ($r['aktif']): ?>
                <button class="btn btn-sm btn-outline-secondary" title="Nonaktifkan" onclick="confirmAction('art_aktif',{id:<?= $r['id'] ?>,aktif:0},'ART tidak muncul lagi di absensi & penggajian. Riwayat <?= $r['n_gaji'] ?> slip gaji tetap tersimpan.','Nonaktifkan ART ini?')"><i class="bi bi-archive"></i></button>
              <?php else: ?>
                <button class="btn btn-sm btn-outline-success" title="Aktifkan lagi" onclick="confirmAction('art_aktif',{id:<?= $r['id'] ?>,aktif:1},'ART akan muncul lagi di absensi & penggajian.','Aktifkan ART ini?')"><i class="bi bi-arrow-counterclockwise"></i></button>
              <?php endif; ?>
            <?php else: ?>
              <button class="btn btn-sm btn-outline-danger" title="Hapus" onclick="confirmAction('art_delete',{id:<?= $r['id'] ?>},'Semua absensi, bon & bonus ART ini ikut terhapus.')"><i class="bi bi-trash"></i></button>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; if (!$rows): ?>
        <tr><td colspan="7" class="text-center text-muted py-4">Belum ada data ART.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="mForm" tabindex="-1">
  <div class="modal-dialog"><form class="modal-content" id="fArt" onsubmit="event.preventDefault(); submitForm(this,'art_save')">
    <div class="modal-header"><h5 class="modal-title" id="mTitle">Tambah ART</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <input type="hidden" name="id">
      <div class="mb-2"><label class="form-label">Nama *</label><input name="nama" class="form-control" required></div>
      <div class="row g-2 mb-2">
        <div class="col"><label class="form-label">No. HP</label><input name="no_hp" class="form-control"></div>
        <div class="col"><label class="form-label">Tanggal Masuk</label><input type="date" name="tanggal_masuk" class="form-control"></div>
      </div>
      <div class="mb-2"><label class="form-label">Alamat</label><input name="alamat" class="form-control"></div>
      <div class="row g-2 mb-2">
        <div class="col"><label class="form-label">Tipe Gaji</label>
          <select name="tipe_gaji" class="form-select"><option value="bulanan">Bulanan</option><option value="harian">Harian</option></select></div>
        <div class="col"><label class="form-label">Gaji Pokok (Rp)</label><input name="gaji_pokok" class="form-control rupiah" inputmode="numeric" required></div>
      </div>
      <div class="form-text mb-2">Bulanan: gaji tetap, dipotong per hari alpa/izin. Harian: dikali jumlah hari hadir.</div>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="aktif" id="aktif" checked><label class="form-check-label" for="aktif">Aktif</label></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-success"><i class="bi bi-save"></i> Simpan</button></div>
  </form></div>
</div>

<script>
function openForm(d = null) {
  const f = document.getElementById('fArt');
  f.reset();
  f.elements['id'].value = d?.id ?? '';
  document.getElementById('mTitle').textContent = d ? 'Edit ART' : 'Tambah ART';
  if (d) {
    ['nama','no_hp','alamat','tipe_gaji','tanggal_masuk'].forEach(k => f[k].value = d[k] ?? '');
    f.gaji_pokok.value = Number(d.gaji_pokok).toLocaleString('id-ID');
    f.aktif.checked = d.aktif == 1;
  }
  bootstrap.Modal.getOrCreateInstance('#mForm').show();
}
</script>
<?php require 'inc/footer.php'; ?>
