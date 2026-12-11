<?php
require 'config.php';
require 'inc/header.php';

$tgl = $_GET['tgl'] ?? date('Y-m-d');
if (!DateTime::createFromFormat('Y-m-d', $tgl)) $tgl = date('Y-m-d');
$bulanAwal = date('Y-m-01', strtotime($tgl));
$bulanAkhir = date('Y-m-t', strtotime($bulanAwal));
$offsetHari = (int)date('w', strtotime($bulanAwal));
$jumlahHari = (int)date('t', strtotime($bulanAwal));
$st = db()->prepare("SELECT tanggal, COUNT(*) AS total,
    SUM(status='hadir') AS hadir, SUM(status='izin') AS izin, SUM(status='sakit') AS sakit,
    SUM(status='alpa') AS alpa, SUM(status='cuti') AS cuti
    FROM absensi WHERE tanggal BETWEEN ? AND ? GROUP BY tanggal");
$st->execute([$bulanAwal, $bulanAkhir]);
$ringkasanHari = $st->fetchAll(PDO::FETCH_UNIQUE);
$libur = libur($tgl);
[$defB, $defP] = jam_kerja($tgl);
$jatah = (int)setting('jatah_cuti', 12);
$tahun = (int)substr($tgl, 0, 4);

$st = db()->prepare('SELECT a.id, a.nama, ab.status, ab.jam_berangkat, ab.jam_pulang, ab.keterangan
    FROM art a LEFT JOIN absensi ab ON ab.art_id=a.id AND ab.tanggal=?
    WHERE a.aktif=1 AND (a.tanggal_masuk IS NULL OR a.tanggal_masuk<=?) ORDER BY a.nama');
$st->execute([$tgl, $tgl]);
$rows = $st->fetchAll();

// Di hari libur form disembunyikan, kecuali dibuka ("ada yang masuk") atau sudah ada data
$adaData = (bool)array_filter($rows, fn($r) => $r['status']);
$tampilForm = !$libur || isset($_GET['masuk']) || $adaData;

$sudahGaji = db()->prepare('SELECT COUNT(*) FROM penggajian WHERE tahun=? AND bulan=?');
$sudahGaji->execute([$tahun, (int)substr($tgl, 5, 2)]);
$prev = date('Y-m-d', strtotime("$tgl -1 day"));
$next = date('Y-m-d', strtotime("$tgl +1 day"));
$statuses = $libur ? ['hadir'] : ['hadir', 'izin', 'sakit', 'alpa', 'cuti'];

// Jumlah absensi per ART di bulan ini, untuk dialog "Kosongkan 1 Bulan"
$awalBln = substr($tgl, 0, 7) . '-01';
$st = db()->prepare('SELECT a.id, a.nama, COUNT(*) AS n,
        EXISTS(SELECT 1 FROM penggajian g WHERE g.art_id=a.id AND g.tahun=? AND g.bulan=?) AS sudah_gaji
    FROM absensi ab JOIN art a ON a.id=ab.art_id WHERE ab.tanggal BETWEEN ? AND ? GROUP BY a.id, a.nama ORDER BY a.nama');
$st->execute([$tahun, (int)substr($tgl, 5, 2), $awalBln, date('Y-m-t', strtotime($awalBln))]);
$isiBulan = $st->fetchAll();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h4 class="mb-0">Absensi Bulanan</h4>
  <form class="d-flex flex-wrap gap-1" method="get">
    <a href="?tgl=<?= $prev ?>" class="btn btn-outline-secondary"><i class="bi bi-chevron-left"></i></a>
    <input type="date" name="tgl" value="<?= $tgl ?>" class="form-control w-auto" onchange="this.form.submit()">
    <a href="?tgl=<?= $next ?>" class="btn btn-outline-secondary"><i class="bi bi-chevron-right"></i></a>
    <a href="?tgl=<?= date('Y-m-d') ?>" class="btn btn-outline-success">Hari ini</a>
    <button type="button" class="btn btn-success text-nowrap" onclick="bulanHadir()"><i class="bi bi-calendar-check"></i> 1 Bulan Hadir</button>
    <button type="button" class="btn btn-outline-danger text-nowrap" onclick="kosongkanBulan()"><i class="bi bi-calendar-x"></i> Kosongkan 1 Bulan</button>
  </form>
</div>

<style>
  .kalender-absensi { display:grid; grid-template-columns:repeat(7,minmax(0,1fr)); gap:.35rem; }
  .kalender-absensi .nama-hari { text-align:center; font-size:.8rem; font-weight:600; color:var(--bs-secondary-color); padding:.25rem 0; }
  .kalender-absensi .hari-kosong { min-height:4.5rem; }
  .kalender-absensi .hari-link { min-height:4.5rem; padding:.4rem; color:inherit; text-decoration:none; border:1px solid var(--bs-border-color); border-radius:.5rem; background:white; }
  .kalender-absensi .hari-link:hover { border-color:var(--bs-success); background:#f1f8f4; }
  .kalender-absensi .hari-link.terisi { background:#d1e7dd; border-color:#a3cfbb; }
  .kalender-absensi .hari-link.terisi:hover { background:#badbcc; }
  .kalender-absensi .hari-link.terpilih { border:2px solid var(--bs-success); background:#eaf5ee; }
  .kalender-absensi .hari-link.libur { background:#fff3f3; }
  .kalender-absensi .hari-link.libur .nomor-tanggal { color:var(--bs-danger); }
  .kalender-absensi .ringkas { font-size:.68rem; line-height:1.35; color:var(--bs-secondary-color); }
  @media(max-width:575.98px) { .kalender-absensi { gap:.2rem; } .kalender-absensi .hari-link { min-height:3.8rem; padding:.25rem; } .kalender-absensi .ringkas { font-size:.58rem; } }
</style>
<section class="card mb-3">
  <div class="card-header bg-white fw-semibold"><?= e(NAMA_BULAN[(int)date('n', strtotime($tgl))] . ' ' . date('Y', strtotime($tgl))) ?> <span class="text-muted fw-normal small">· Pilih tanggal untuk melihat dan mengubah absensi hari itu</span></div>
  <div class="card-body p-2 p-sm-3">
    <div class="kalender-absensi">
      <?php foreach (['Min','Sen','Sel','Rab','Kam','Jum','Sab'] as $namaHari): ?><div class="nama-hari"><?= $namaHari ?></div><?php endforeach; ?>
      <?php for ($i = 0; $i < $offsetHari; $i++): ?><div class="hari-kosong"></div><?php endfor; ?>
      <?php for ($d = 1; $d <= $jumlahHari; $d++):
          $hariTgl = sprintf('%s-%02d', substr($bulanAwal, 0, 7), $d);
          $ringkas = $ringkasanHari[$hariTgl] ?? null;
          $liburHari = libur($hariTgl);
          $kelas = ($hariTgl === $tgl ? ' terpilih' : '') . ($liburHari ? ' libur' : ''); ?>
        <a class="hari-link<?= $kelas ?><?= $ringkas ? ' terisi' : '' ?>" href="?tgl=<?= $hariTgl ?>" aria-label="<?= e(tgl_indo($hariTgl)) ?>, <?= (int)($ringkas['total'] ?? 0) ?> absensi">
          <div class="d-flex justify-content-between"><b class="nomor-tanggal"><?= $d ?></b><?php if ($liburHari): ?><i class="bi bi-moon-stars text-danger" title="<?= e($liburHari) ?>"></i><?php endif; ?></div>
          <?php if ($ringkas): ?><div class="ringkas"><?= (int)$ringkas['total'] ?> ART · H <?= (int)$ringkas['hadir'] ?><?php if ($ringkas['izin']): ?> I <?= (int)$ringkas['izin'] ?><?php endif; ?><?php if ($ringkas['sakit']): ?> S <?= (int)$ringkas['sakit'] ?><?php endif; ?><?php if ($ringkas['alpa']): ?> A <?= (int)$ringkas['alpa'] ?><?php endif; ?><?php if ($ringkas['cuti']): ?> C <?= (int)$ringkas['cuti'] ?><?php endif; ?></div>
          <?php else: ?><div class="ringkas text-warning-emphasis">Belum diisi</div><?php endif; ?>
        </a>
      <?php endfor; ?>
    </div>
  </div>
</section>

<h5 class="<?= $libur ? 'text-danger' : '' ?>"><?= hari($tgl) ?>, <?= tgl_indo($tgl) ?></h5>

<?php if ($libur): ?>
  <div class="alert alert-danger d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span><i class="bi bi-moon-stars"></i> Hari libur: <b><?= e($libur) ?></b>.
      <?= $tampilForm ? 'Catat hanya ART yang <b>tetap masuk</b>; dibayar upah masuk hari libur.' : 'Tidak perlu absensi.' ?></span>
    <?php if (!$tampilForm): ?>
      <a href="?tgl=<?= $tgl ?>&masuk=1" class="btn btn-sm btn-light"><i class="bi bi-person-workspace"></i> Ada ART yang masuk</a>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($tampilForm): ?>
  <?php if ($sudahGaji->fetchColumn()): ?>
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i> Gaji bulan ini sudah diproses untuk sebagian ART. Perubahan absensi tidak mengubah slip yang sudah dibayar (batalkan penggajian lalu proses ulang bila perlu).</div>
  <?php endif; ?>
  <div class="alert alert-light border small mb-3">
    Jam default <?= hari($tgl) ?>: berangkat <b><?= $defB ?></b>, pulang <b><?= $defP ?></b>. Kosongkan status untuk menghapus absensi ART tersebut.
    <?php if (!$libur): ?>Jatah cuti dibayar: <b><?= $jatah ?> hari/tahun</b>.<?php endif; ?>
  </div>

  <style>
    /* input-group Bootstrap memberi .form-control width:1%; min-width:0, di tabel sempit kolom jam menyusut sampai tak terbaca */
    #tAbsen .jam { min-width: 6.5rem; }
    #tAbsen .st { min-width: 7.5rem; }
    @media (max-width: 767.98px) {   /* HP: tiap ART jadi kartu, Berangkat & Pulang berdampingan */
      #tAbsen, #tAbsen tbody { display: block; }
      #tAbsen thead { display: none; }
      #tAbsen tr.absen-row { display: grid; grid-template-columns: 1fr 1fr; gap: .5rem .75rem; padding: .75rem 1rem; border-bottom: 1px solid var(--bs-border-color); }
      #tAbsen tr.absen-row > td { display: block; padding: 0; border: 0; min-width: 0; }
      #tAbsen tr.absen-row > td.penuh { grid-column: 1 / -1; }
      #tAbsen td[data-label]::before { content: attr(data-label); display: block; font-size: .75rem; color: var(--bs-secondary-color); margin-bottom: .15rem; }
      #tAbsen .jam { min-width: 0; }
    }
  </style>
  <form id="fAbsen" onsubmit="event.preventDefault(); submitForm(this,'absensi_save')">
    <input type="hidden" name="tanggal" value="<?= $tgl ?>">
    <div class="card">
      <div class="card-header bg-white d-flex flex-wrap gap-2 justify-content-between">
        <span class="fw-semibold"><i class="bi bi-people"></i> <?= count($rows) ?> ART</span>
        <?php if (!$libur): ?>
        <button type="button" class="btn btn-sm btn-outline-success" onclick="semuaHadir()"><i class="bi bi-check2-all"></i> Semua Hadir (jam default)</button>
        <?php endif; ?>
      </div>
      <div class="table-responsive">
        <table class="table mb-0" id="tAbsen">
          <thead class="table-light"><tr><th>Nama</th><th style="width:150px">Status</th><th style="width:190px">Berangkat</th><th style="width:190px">Pulang</th><th>Keterangan</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $r):
              $baru = !$r['status'];
              $status = $r['status'] ?? ($libur ? '' : 'hadir');
              $jb = $r['jam_berangkat'] ? substr($r['jam_berangkat'], 0, 5) : ($baru ? $defB : '');
              $jp = $r['jam_pulang'] ? substr($r['jam_pulang'], 0, 5) : ($baru ? $defP : '');
              $sisaCuti = $jatah - cuti_terpakai($r['id'], $tahun, $tgl);
              $n = "absen[{$r['id']}]"; ?>
            <tr class="absen-row">
              <td class="penuh"><b><?= e($r['nama']) ?></b>
                <?= $baru ? '<div class="small text-muted">belum tersimpan</div>' : '<div class="small text-success"><i class="bi bi-check-circle"></i> tersimpan</div>' ?>
                <?php if (!$libur): ?><div class="small text-muted">Sisa cuti <?= $tahun ?>: <?= max($sisaCuti, 0) ?> hari</div><?php endif; ?>
              </td>
              <td class="penuh" data-label="Status"><select name="<?= $n ?>[status]" class="form-select form-select-sm st">
                <option value="">— <?= $libur ? 'libur' : 'kosong' ?> —</option>
                <?php foreach ($statuses as $s): ?>
                  <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?> <?= $s === 'cuti' && $sisaCuti <= 0 && $status !== 'cuti' ? 'disabled' : '' ?>>
                    <?= $libur ? 'Masuk (hari libur)' : ucfirst($s) . ($s === 'cuti' && $sisaCuti <= 0 ? ' (habis)' : '') ?></option>
                <?php endforeach; ?>
              </select></td>
              <td data-label="Berangkat"><div class="input-group input-group-sm">
                <input type="time" name="<?= $n ?>[berangkat]" value="<?= $jb ?>" class="form-control jam jb">
                <button type="button" class="btn btn-outline-secondary" title="Isi jam sekarang" onclick="sekarang(this)"><i class="bi bi-clock"></i></button>
              </div></td>
              <td data-label="Pulang"><div class="input-group input-group-sm">
                <input type="time" name="<?= $n ?>[pulang]" value="<?= $jp ?>" class="form-control jam jp">
                <button type="button" class="btn btn-outline-secondary" title="Isi jam sekarang" onclick="sekarang(this)"><i class="bi bi-clock"></i></button>
              </div></td>
              <td class="penuh" data-label="Keterangan"><input name="<?= $n ?>[ket]" value="<?= e($r['keterangan']) ?>" class="form-control form-control-sm" placeholder="opsional"></td>
            </tr>
          <?php endforeach; if (!$rows): ?>
            <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada ART aktif. <a href="art.php">Tambah ART</a></td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
      <?php if ($rows): ?>
      <div class="card-footer bg-white text-end"><button class="btn btn-success"><i class="bi bi-save"></i> Simpan Absensi</button></div>
      <?php endif; ?>
    </div>
  </form>
<?php endif; ?>

<script>
const DEF_B = '<?= $defB ?>', DEF_P = '<?= $defP ?>';
function toggleJam(row) {
  const hadir = row.querySelector('.st').value === 'hadir';
  row.querySelectorAll('.jam, .input-group button').forEach(el => el.disabled = !hadir);
}
document.querySelectorAll('.absen-row').forEach(row => {
  toggleJam(row);
  row.querySelector('.st').addEventListener('change', () => toggleJam(row));
});
function sekarang(btn) {
  const d = new Date();
  btn.previousElementSibling.value = String(d.getHours()).padStart(2,'0') + ':' + String(d.getMinutes()).padStart(2,'0');
}
function semuaHadir() {
  document.querySelectorAll('.absen-row').forEach(row => {
    row.querySelector('.st').value = 'hadir';
    row.querySelector('.jb').value = DEF_B;
    row.querySelector('.jp').value = DEF_P;
    toggleJam(row);
  });
  toast('info', 'Semua diisi hadir. Klik Simpan.');
}
async function bulanHadir() {
  const c = await Swal.fire({
    icon: 'question', title: 'Hadir 1 bulan <?= NAMA_BULAN[(int)substr($tgl, 5, 2)] ?> <?= $tahun ?>?',
    html: 'Semua ART aktif diisi <b>hadir</b> dengan jam default sesuai harinya pada setiap hari kerja bulan ini yang <b>belum diisi</b>.<br><small class="text-muted">Hari libur, absensi yang sudah ada, dan ART yang gajinya sudah diproses tidak diubah.</small>',
    showCancelButton: true, confirmButtonText: 'Ya, isi hadir', cancelButtonText: 'Batal'
  });
  if (!c.isConfirmed) return;
  const r = await api('absensi_bulan_hadir', { tanggal: '<?= $tgl ?>' });
  if (r.ok) { await Swal.fire({ icon: 'success', title: 'Berhasil', text: r.msg }); location.reload(); }
  else Swal.fire({ icon: 'error', title: 'Gagal', text: r.msg });
}
const ISI_BULAN = <?= json_encode($isiBulan, JSON_HEX_TAG) ?>;
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
async function kosongkanBulan() {
  const BULAN = '<?= NAMA_BULAN[(int)substr($tgl, 5, 2)] ?> <?= $tahun ?>';
  const bisa = ISI_BULAN.filter(a => !+a.sudah_gaji), kunci = ISI_BULAN.filter(a => +a.sudah_gaji);
  if (!bisa.length) return Swal.fire({ icon: 'info', title: 'Tidak ada yang bisa dikosongkan',
    text: ISI_BULAN.length ? 'Gaji ' + BULAN + ' sudah diproses untuk semua ART. Batalkan penggajian dulu bila perlu.' : 'Belum ada absensi di ' + BULAN + '.' });
  const total = bisa.reduce((s, a) => s + +a.n, 0);
  const c = await Swal.fire({
    icon: 'warning', title: 'Kosongkan absensi ' + BULAN + '?',
    html: `<select id="kArt" class="form-select mb-2">
        <option value="0">Semua ART (${total} data)</option>
        ${bisa.map(a => `<option value="${a.id}">${esc(a.nama)} (${a.n} data)</option>`).join('')}
      </select>
      ${kunci.length ? `<div class="small text-muted mb-2">Tidak diubah karena gajinya sudah diproses: ${kunci.map(a => esc(a.nama)).join(', ')}</div>` : ''}
      <div class="alert alert-danger small py-2 mb-2">Semua status dan jam absensi di bulan ini akan <b>dihapus</b> dan tidak bisa dikembalikan.</div>
      <label for="kKonfirm" class="small">Ketik <b>KOSONGKAN</b> untuk konfirmasi</label>
      <input id="kKonfirm" class="form-control text-center text-uppercase" autocomplete="off" spellcheck="false">`,
    showCancelButton: true, confirmButtonText: '<i class="bi bi-trash"></i> Kosongkan', cancelButtonText: 'Batal',
    confirmButtonColor: '#d33', focusCancel: true,
    preConfirm: () => {
      const k = document.getElementById('kKonfirm').value.trim().toUpperCase();
      if (k !== 'KOSONGKAN') { Swal.showValidationMessage('Ketik KOSONGKAN untuk melanjutkan'); return false; }
      return { art_id: document.getElementById('kArt').value, konfirmasi: k };
    }
  });
  if (!c.isConfirmed) return;
  const r = await api('absensi_kosongkan_bulan', { tanggal: '<?= $tgl ?>', ...c.value });
  if (r.ok) { await Swal.fire({ icon: 'success', title: 'Berhasil', text: r.msg }); location.reload(); }
  else Swal.fire({ icon: 'error', title: 'Gagal', text: r.msg });
}
</script>
<?php require 'inc/footer.php'; ?>
