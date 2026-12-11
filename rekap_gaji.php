<?php
require 'config.php';
require_login();

$y = (int)($_GET['tahun'] ?? date('Y'));
$artId = (int)($_GET['art'] ?? 0);   // 0 = semua ART
$arts = db()->query('SELECT id, nama, aktif, tanggal_masuk FROM art ORDER BY aktif DESC, nama')->fetchAll();

$st = db()->prepare('SELECT p.*, a.nama FROM penggajian p JOIN art a ON a.id=p.art_id WHERE p.tahun=?' . ($artId ? ' AND p.art_id=?' : '') . ' ORDER BY p.bulan, a.nama');
$st->execute($artId ? [$y, $artId] : [$y]);
$rows = $st->fetchAll();

$bayar = [];   // [art_id][bulan] => penggajian
foreach ($rows as $r) $bayar[$r['art_id']][$r['bulan']] = $r;
$daftar = array_filter($arts, fn($a) => $artId ? $a['id'] == $artId : ($a['aktif'] || isset($bayar[$a['id']])));

// Bulan yang seharusnya sudah/sedang digaji: tahun lalu = 12, tahun ini = s/d bulan berjalan
$bulanJalan = $y < (int)date('Y') ? 12 : ($y == (int)date('Y') ? (int)date('n') : 0);
$harusDigaji = fn($a, $m) => $a['aktif'] && $m <= $bulanJalan && (!$a['tanggal_masuk'] || $a['tanggal_masuk'] <= date('Y-m-t', mktime(0, 0, 0, $m, 1, $y)));

$kolom = ['gaji_pokok', 'potongan_absen', 'potongan_telat', 'uang_lembur', 'uang_libur', 'total_bonus', 'total_bon', 'gaji_bersih'];
$total = array_fill_keys($kolom, 0);
foreach ($rows as $r) foreach ($kolom as $k) $total[$k] += $r[$k];
$perBulan = [];   // hanya bulan yang ada pembayarannya
foreach ($rows as $r) $perBulan[$r['bulan']] = ($perBulan[$r['bulan']] ?? 0) + $r['gaji_bersih'];
$belum = 0;
foreach ($daftar as $a) for ($m = 1; $m <= 12; $m++) if (!isset($bayar[$a['id']][$m]) && $harusDigaji($a, $m)) $belum++;

$angka = fn($n) => number_format((float)$n, 0, ',', '.');

if (isset($_GET['xlsx'])) {   // ekspor Excel: sheet per bulan + rincian
    require 'inc/xlsx.php';
    $bln = array_map(fn($m) => substr(NAMA_BULAN[$m], 0, 3), range(1, 12));
    $s1 = [['Nama', ...$bln, 'Total']];
    foreach ($daftar as $a) {
        $baris = [$a['nama']]; $sub = 0;
        for ($m = 1; $m <= 12; $m++) {
            $p = $bayar[$a['id']][$m] ?? null;
            $baris[] = $p ? (float)$p['gaji_bersih'] : ($harusDigaji($a, $m) ? 'belum' : null);
            $sub += $p ? $p['gaji_bersih'] : 0;
        }
        $s1[] = [...$baris, (float)$sub];
    }
    $s1[] = ['_tebal' => true, 'Total', ...array_map(fn($m) => isset($perBulan[$m]) ? (float)$perBulan[$m] : null, range(1, 12)), (float)$total['gaji_bersih']];
    $s2 = [['Periode', 'Nama', 'Hadir', 'Hari kerja', 'Gaji pokok', 'Potongan absen', 'Potongan telat', 'Uang lembur', 'Upah hari libur', 'Bonus', 'Potongan bon', 'Gaji bersih', 'Tanggal bayar', 'Catatan']];
    foreach ($rows as $r) $s2[] = [NAMA_BULAN[$r['bulan']] . ' ' . $r['tahun'], $r['nama'], (int)$r['hadir'], (int)$r['hari_kerja'],
        ...array_map(fn($k) => (float)$r[$k], $kolom), date('d/m/Y', strtotime($r['tanggal_bayar'])), (string)$r['catatan']];
    $s2[] = ['_tebal' => true, 'Total', '', null, null, ...array_map(fn($k) => (float)$total[$k], $kolom)];
    xlsx_unduh("rekap-gaji-$y" . ($artId ? '-' . preg_replace('/\W+/', '-', strtolower(current($daftar)['nama'] ?? '')) : '') . '.xlsx',
        ['Gaji per bulan' => $s1, 'Rincian pembayaran' => $s2]);
}
require 'inc/header.php';
?>
<style>@media print { @page { size: landscape; } .table { font-size:.75rem; } }</style>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
  <h4 class="mb-0">Rekap Gaji</h4>
  <form class="d-flex flex-wrap gap-1" method="get">
    <select name="art" class="form-select w-auto">
      <option value="0">Semua ART</option>
      <?php foreach ($arts as $a): ?><option value="<?= $a['id'] ?>" <?= $a['id'] == $artId ? 'selected' : '' ?>><?= e($a['nama']) ?><?= $a['aktif'] ? '' : ' (nonaktif)' ?></option><?php endforeach; ?>
    </select>
    <input type="number" name="tahun" value="<?= $y ?>" class="form-control" style="width:100px">
    <button class="btn btn-success"><i class="bi bi-search"></i></button>
    <button type="button" class="btn btn-outline-secondary" title="Cetak" onclick="window.print()"><i class="bi bi-printer"></i></button>
    <a href="?tahun=<?= $y ?>&art=<?= $artId ?>&xlsx=1" class="btn btn-outline-success" title="Unduh Excel"><i class="bi bi-file-earmark-excel"></i> Excel</a>
  </form>
</div>
<h5 class="d-none d-print-block">Rekap Gaji <?= $y ?><?= $artId ? ' — ' . e(current($daftar)['nama'] ?? '') : '' ?></h5>

<div class="row g-3 mb-3">
  <?php foreach ([
      ['Total gaji dibayar', rupiah($total['gaji_bersih']), 'bi-wallet2', 'success'],
      ['Slip gaji', count($rows) . ' slip', 'bi-receipt', 'primary'],
      ['Bonus diberikan', rupiah($total['total_bonus']), 'bi-gift', 'info'],
      ['Bon dipotong', rupiah($total['total_bon']), 'bi-cash-coin', 'danger'],
  ] as [$label, $nilai, $icon, $warna]): ?>
    <div class="col-6 col-lg-3"><div class="card stat h-100"><div class="card-body d-flex justify-content-between align-items-center">
      <div><div class="small text-muted"><?= $label ?> <?= $y ?></div><div class="fs-5 fw-bold"><?= $nilai ?></div></div>
      <i class="bi <?= $icon ?> icon text-<?= $warna ?> d-none d-sm-block"></i>
    </div></div></div>
  <?php endforeach; ?>
</div>

<?php if ($belum): ?>
  <div class="alert alert-warning small no-print"><i class="bi bi-exclamation-triangle"></i> Ada <b><?= $belum ?></b> gaji bulanan yang belum dibayar di tahun <?= $y ?> (tanda <span class="badge text-bg-warning">belum</span> di tabel, klik untuk ke Penggajian).</div>
<?php endif; ?>

<?php if (!$daftar): ?>
  <div class="alert alert-info">Belum ada data ART.</div>
<?php else: ?>
<div class="card mb-3">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-table"></i> Gaji bersih per bulan <span class="text-muted fw-normal small">(Rp)</span></div>
  <div class="table-responsive">
    <table class="table table-sm table-hover mb-0 small text-nowrap kolom-tetap">
      <thead class="table-light"><tr><th>Nama</th>
        <?php for ($m = 1; $m <= 12; $m++): ?><th class="text-end"><?= substr(NAMA_BULAN[$m], 0, 3) ?></th><?php endfor; ?>
        <th class="text-end">Total</th></tr></thead>
      <tbody>
      <?php foreach ($daftar as $a): $sub = 0; ?>
        <tr><td class="fw-semibold"><?= e($a['nama']) ?></td>
        <?php for ($m = 1; $m <= 12; $m++): $p = $bayar[$a['id']][$m] ?? null; ?>
          <td class="text-end">
            <?php if ($p): $sub += $p['gaji_bersih']; ?>
              <a href="slip.php?id=<?= $p['id'] ?>" target="_blank" class="text-decoration-none <?= $p['gaji_bersih'] < 0 ? 'text-danger' : 'text-body' ?>" title="Slip <?= NAMA_BULAN[$m] ?>, dibayar <?= tgl_indo($p['tanggal_bayar']) ?>"><?= $angka($p['gaji_bersih']) ?></a>
            <?php elseif ($harusDigaji($a, $m)): ?>
              <a href="gaji.php?bulan=<?= $m ?>&tahun=<?= $y ?>" class="badge text-bg-warning text-decoration-none">belum</a>
            <?php else: ?><span class="text-muted">–</span><?php endif; ?>
          </td>
        <?php endfor; ?>
          <td class="text-end fw-bold"><?= $angka($sub) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot class="table-light fw-bold"><tr><td>Total</td>
        <?php for ($m = 1; $m <= 12; $m++): ?><td class="text-end <?= ($perBulan[$m] ?? 0) < 0 ? 'text-danger' : '' ?>"><?= isset($perBulan[$m]) ? $angka($perBulan[$m]) : '–' ?></td><?php endfor; ?>
        <td class="text-end"><?= $angka($total['gaji_bersih']) ?></td></tr></tfoot>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-list-ul"></i> Rincian pembayaran <span class="text-muted fw-normal small">(Rp)</span></div>
  <div class="table-responsive">
    <table class="table table-sm table-hover mb-0 small text-nowrap kolom-tetap">
      <thead class="table-light"><tr>
        <th>Periode</th><th>Nama</th><th class="text-center">Hadir</th><th class="text-end">Gaji pokok</th><th class="text-end">Potongan absen/telat</th>
        <th class="text-end">Lembur &amp; libur</th><th class="text-end">Bonus</th><th class="text-end">Bon</th><th class="text-end">Gaji bersih</th><th>Dibayar</th><th class="no-print"></th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $pot = $r['potongan_absen'] + $r['potongan_telat']; $tambah = $r['uang_lembur'] + $r['uang_libur']; ?>
        <tr>
          <td><?= NAMA_BULAN[$r['bulan']] ?></td>
          <td><?= e($r['nama']) ?></td>
          <td class="text-center"><?= $r['hadir'] ?>/<?= $r['hari_kerja'] ?></td>
          <td class="text-end"><?= $angka($r['gaji_pokok']) ?></td>
          <td class="text-end text-danger"><?= $pot ? '-' . $angka($pot) : '–' ?></td>
          <td class="text-end text-primary"><?= $tambah ? $angka($tambah) : '–' ?></td>
          <td class="text-end text-success"><?= $r['total_bonus'] > 0 ? $angka($r['total_bonus']) : '–' ?></td>
          <td class="text-end text-danger"><?= $r['total_bon'] > 0 ? '-' . $angka($r['total_bon']) : '–' ?></td>
          <td class="text-end fw-bold <?= $r['gaji_bersih'] < 0 ? 'text-danger' : '' ?>"><?= $angka($r['gaji_bersih']) ?></td>
          <td><?= date('d/m/Y', strtotime($r['tanggal_bayar'])) ?></td>
          <td class="no-print"><a href="slip.php?id=<?= $r['id'] ?>" target="_blank" class="btn btn-sm btn-outline-success py-0" title="Slip gaji"><i class="bi bi-printer"></i></a></td>
        </tr>
      <?php endforeach; if (!$rows): ?>
        <tr><td colspan="11" class="text-center text-muted py-4">Belum ada gaji yang dibayar di tahun <?= $y ?>.</td></tr>
      <?php endif; ?>
      </tbody>
      <?php if ($rows): ?>
      <tfoot class="table-light fw-bold"><tr>
        <td colspan="3">Total</td>
        <td class="text-end"><?= $angka($total['gaji_pokok']) ?></td>
        <td class="text-end text-danger">-<?= $angka($total['potongan_absen'] + $total['potongan_telat']) ?></td>
        <td class="text-end text-primary"><?= $angka($total['uang_lembur'] + $total['uang_libur']) ?></td>
        <td class="text-end text-success"><?= $angka($total['total_bonus']) ?></td>
        <td class="text-end text-danger">-<?= $angka($total['total_bon']) ?></td>
        <td class="text-end"><?= $angka($total['gaji_bersih']) ?></td>
        <td colspan="2"></td>
      </tr></tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>
<?php endif; ?>
<?php require 'inc/footer.php'; ?>
