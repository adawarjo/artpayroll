<?php
require 'config.php';
require 'inc/header.php';

$y = (int)($_GET['tahun'] ?? date('Y'));
$st = db()->prepare('SELECT * FROM hari_libur WHERE YEAR(tanggal)=? ORDER BY tanggal');
$st->execute([$y]);
$rows = $st->fetchAll();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h4 class="mb-0">Hari Libur Nasional</h4>
  <div class="d-flex flex-wrap gap-1">
    <a href="?tahun=<?= $y - 1 ?>" class="btn btn-outline-secondary"><i class="bi bi-chevron-left"></i></a>
    <span class="btn btn-light fw-semibold"><?= $y ?></span>
    <a href="?tahun=<?= $y + 1 ?>" class="btn btn-outline-secondary"><i class="bi bi-chevron-right"></i></a>
    <button class="btn btn-success ms-2" onclick="isiOtomatis()"><i class="bi bi-cloud-download"></i> Isi otomatis</button>
    <button class="btn btn-outline-success" onclick="tambah()"><i class="bi bi-plus-lg"></i> Tambah</button>
  </div>
</div>
<?php if (!$rows): ?>
  <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="bi bi-exclamation-triangle"></i> Belum ada hari libur nasional <?= $y ?>. Tanpa ini tanggal merah dihitung sebagai hari kerja.</span>
    <button class="btn btn-sm btn-warning" onclick="isiOtomatis()"><i class="bi bi-cloud-download"></i> Isi otomatis <?= $y ?></button>
  </div>
<?php endif; ?>
<div class="alert alert-light border small">
  <i class="bi bi-info-circle"></i> Hari <b>Minggu sudah otomatis libur</b>. Masukkan tanggal merah dan cuti bersama di sini.
  Hari libur tidak dihitung sebagai hari kerja, jadi tidak memotong gaji. ART yang tetap masuk dibayar <b>upah masuk hari libur</b> (atur di Pengaturan).
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light"><tr><th>Tanggal</th><th>Hari</th><th>Keterangan</th><th class="text-end">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= tgl_indo($r['tanggal']) ?></td>
          <td><?= hari($r['tanggal']) ?></td>
          <td><?= e($r['keterangan']) ?></td>
          <td class="text-end"><button class="btn btn-sm btn-outline-danger" onclick="confirmAction('libur_delete',{tanggal:'<?= $r['tanggal'] ?>'})"><i class="bi bi-trash"></i></button></td>
        </tr>
      <?php endforeach; if (!$rows): ?>
        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada hari libur untuk <?= $y ?>.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
async function tambah() {
  const r = await Swal.fire({
    title: 'Tambah hari libur',
    html: `<div class="text-start">
      <label class="form-label small">Tanggal</label><input type="date" id="lTgl" class="form-control mb-2" value="<?= $y ?>-01-01">
      <label class="form-label small">Keterangan</label><input id="lKet" class="form-control" placeholder="mis. Hari Raya Idul Fitri / Cuti bersama"></div>`,
    showCancelButton: true, confirmButtonText: 'Simpan', cancelButtonText: 'Batal', confirmButtonColor: '#198754',
    preConfirm: () => {
      const tanggal = document.getElementById('lTgl').value, keterangan = document.getElementById('lKet').value.trim();
      if (!tanggal || !keterangan) { Swal.showValidationMessage('Tanggal dan keterangan wajib diisi'); return false; }
      return { tanggal, keterangan };
    }
  });
  if (!r.isConfirmed) return;
  const res = await api('libur_save', r.value);
  if (res.ok) { toast('success', res.msg); setTimeout(() => location.reload(), 700); }
  else Swal.fire({ icon: 'error', title: 'Gagal', text: res.msg });
}

const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
async function isiOtomatis() {
  Swal.fire({ title: 'Mengambil hari libur <?= $y ?>…', allowOutsideClick: false, showConfirmButton: false });
  Swal.showLoading();   // langsung, bukan lewat didOpen: kalau jawaban cepat, loader tidak "terbawa" ke dialog berikutnya
  const r = await api('libur_online', { tahun: <?= $y ?> });
  if (!r.ok) return Swal.fire({ icon: 'error', title: 'Gagal', text: r.msg });
  if (!r.rows.some(d => !d.minggu && !d.ada)) return Swal.fire({ icon: 'info', title: 'Sudah lengkap', text: 'Semua hari libur <?= $y ?> sudah tercatat.' });
  const baris = r.rows.map((d, i) => {
    const kunci = d.minggu || d.ada;
    return `<tr class="${kunci ? 'text-muted' : ''}">
      <td><input type="checkbox" class="form-check-input pilih" data-i="${i}" ${kunci ? 'disabled' : 'checked'}></td>
      <td class="text-nowrap">${esc(d.tgl)}<div class="small text-muted">${d.hari}</div></td>
      <td>${esc(d.nama)}
        ${d.cuti ? '<span class="badge text-bg-warning">cuti bersama</span>' : ''}
        ${d.minggu ? '<span class="badge text-bg-light border">Minggu, sudah libur</span>' : d.ada ? '<span class="badge text-bg-light border">sudah ada</span>' : ''}
        ${d.absen && !kunci ? `<div class="text-danger">Sudah ada ${d.absen} absensi di tanggal ini; ART yang hadir akan dihitung masuk hari libur.</div>` : ''}</td></tr>`;
  }).join('');
  const c = await Swal.fire({
    title: 'Hari libur <?= $y ?>', width: 640,
    html: `<div class="small text-start mb-2">Sumber: kalender Google "Hari Libur di Indonesia". Hilangkan centang tanggal yang tidak
        dijadikan libur, mis. <b>cuti bersama</b> bila ART tetap bekerja.</div>
      <div style="max-height:55vh;overflow:auto"><table class="table table-sm small text-start mb-0">${baris}</table></div>`,
    showCancelButton: true, confirmButtonText: 'Simpan yang dicentang', cancelButtonText: 'Batal', confirmButtonColor: '#198754',
    preConfirm: () => {
      const pilih = [...document.querySelectorAll('.pilih:checked')].map(el => r.rows[el.dataset.i]);
      if (!pilih.length) { Swal.showValidationMessage('Belum ada tanggal yang dicentang'); return false; }
      return pilih;
    }
  });
  if (!c.isConfirmed) return;
  const fd = new FormData();
  fd.append('tahun', <?= $y ?>);
  c.value.forEach(d => fd.append(`libur[${d.tanggal}]`, d.nama));
  const s = await api('libur_import', fd);
  if (s.ok) { await Swal.fire({ icon: 'success', title: 'Berhasil', text: s.msg, timer: 1600, showConfirmButton: false }); location.href = '?tahun=<?= $y ?>'; }
  else Swal.fire({ icon: 'error', title: 'Gagal', text: s.msg });
}
<?php if (isset($_GET['isi'])): ?>window.addEventListener('load', isiOtomatis);   // dibuka dari pengingat Dashboard<?php endif; ?>
</script>
<?php require 'inc/footer.php'; ?>
