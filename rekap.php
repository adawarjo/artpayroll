<?php
require 'config.php';
require_login();

$y = (int)($_GET['tahun'] ?? date('Y'));
$m = (int)($_GET['bulan'] ?? date('n'));
$arts = db()->query('SELECT * FROM art ORDER BY aktif DESC, nama')->fetchAll();
$artId = (int)($_GET['art'] ?? ($arts[0]['id'] ?? 0));
$art = current(array_filter($arts, fn($a) => $a['id'] == $artId)) ?: null;

$data = [];
if ($art) {
    $st = db()->prepare('SELECT * FROM absensi WHERE art_id=? AND YEAR(tanggal)=? AND MONTH(tanggal)=?');
    $st->execute([$artId, $y, $m]);
    foreach ($st->fetchAll() as $r) $data[$r['tanggal']] = $r;
}
$tol = (int)setting('toleransi_telat', 0);
$badge = BADGE_STATUS;
$sum = ['hadir'=>0,'izin'=>0,'sakit'=>0,'alpa'=>0,'cuti'=>0,'kosong'=>0,'telat'=>0,'lembur'=>0,'libur'=>0];
$fmt = fn($mnt) => $mnt ? intdiv($mnt, 60) . 'j ' . ($mnt % 60) . 'm' : '-';
$jam = fn($r, $k) => $r && $r[$k] ? substr($r[$k], 0, 5) : '-';
// Nama hari: lengkap di layar lebar, 3 huruf di HP
$hariSingkat = fn($tgl) => '<span class="d-none d-sm-inline">' . hari($tgl) . '</span><span class="d-sm-none">' . substr(hari($tgl), 0, 3) . '</span>';

// Rincian per hari (dipakai tabel & ekspor Excel)
$hari = [];
for ($d = 1, $n = (int)date('t', mktime(0, 0, 0, $m, 1, $y)); $d <= $n; $d++) {
    $tgl = sprintf('%04d-%02d-%02d', $y, $m, $d);
    $r = $data[$tgl] ?? null;
    $lib = libur($tgl);
    $telat = $lembur = 0;
    if ($lib) {
        if ($r && $r['status'] === 'hadir') $sum['libur']++;
    } else {
        if ($r && $r['status'] === 'hadir') {
            [$jb, $jp] = array_map('menit', jam_kerja($tgl));
            if ($r['jam_berangkat'] && menit($r['jam_berangkat']) > $jb + $tol) $telat = menit($r['jam_berangkat']) - $jb;
            if ($r['jam_pulang'] && menit($r['jam_pulang']) > $jp) $lembur = menit($r['jam_pulang']) - $jp;
        }
        $r ? $sum[$r['status']]++ : $sum['kosong']++;
        $sum['telat'] += $telat; $sum['lembur'] += $lembur;
    }
    $hari[] = compact('d', 'tgl', 'r', 'lib', 'telat', 'lembur');
}
$sisaCuti = $art ? max((int)setting('jatah_cuti', 12) - cuti_terpakai($artId, $y), 0) : 0;

if ($art && isset($_GET['xlsx'])) {
    require 'inc/xlsx.php';
    $s = [['Tanggal', 'Hari', 'Status', 'Berangkat', 'Pulang', 'Telat (menit)', 'Lembur (menit)', 'Keterangan']];
    foreach ($hari as ['tgl' => $tgl, 'r' => $r, 'lib' => $lib, 'telat' => $telat, 'lembur' => $lembur]) {
        $masukLibur = $lib && $r && $r['status'] === 'hadir';
        $status = $masukLibur ? 'Masuk libur' : ($lib ? 'Libur' : ($r ? ucfirst($r['status']) : ''));
        $ket = implode(' · ', array_filter([$lib && $lib !== 'Minggu' ? $lib : '', $r['keterangan'] ?? '']));
        $s[] = [date('d/m/Y', strtotime($tgl)), hari($tgl), $status,
            $lib && !$masukLibur ? '' : ($jam($r, 'jam_berangkat') === '-' ? '' : $jam($r, 'jam_berangkat')),
            $lib && !$masukLibur ? '' : ($jam($r, 'jam_pulang') === '-' ? '' : $jam($r, 'jam_pulang')),
            $telat ?: null, $lembur ?: null, $ket];
    }
    $s[] = [];
    foreach ([['Hari kerja', hari_kerja($y, $m)], ['Hadir', $sum['hadir']], ['Izin', $sum['izin']], ['Sakit', $sum['sakit']], ['Alpa', $sum['alpa']],
              ['Cuti', $sum['cuti']], ["Sisa cuti $y", $sisaCuti], ['Masuk hari libur', $sum['libur']], ['Belum diisi', $sum['kosong']],
              ['Total telat (menit)', $sum['telat']], ['Total lembur (menit)', $sum['lembur']]] as [$label, $v]) $s[] = ['_tebal' => true, $label, (int)$v];
    xlsx_unduh('rekap-absensi-' . preg_replace('/\W+/', '-', strtolower($art['nama'])) . sprintf('-%04d-%02d.xlsx', $y, $m),
        [NAMA_BULAN[$m] . " $y" => $s]);
}
require 'inc/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
  <h4 class="mb-0">Rekap Absensi Bulanan</h4>
  <form class="d-flex flex-wrap gap-1" method="get">
    <select name="art" class="form-select w-auto"><?php foreach ($arts as $a): ?><option value="<?= $a['id'] ?>" <?= $a['id'] == $artId ? 'selected' : '' ?>><?= e($a['nama']) ?></option><?php endforeach; ?></select>
    <select name="bulan" class="form-select w-auto"><?php foreach (NAMA_BULAN as $i => $b): ?><option value="<?= $i ?>" <?= $i == $m ? 'selected' : '' ?>><?= $b ?></option><?php endforeach; ?></select>
    <input type="number" name="tahun" value="<?= $y ?>" class="form-control" style="width:100px">
    <button class="btn btn-success"><i class="bi bi-search"></i></button>
    <button type="button" class="btn btn-outline-secondary" title="Cetak" onclick="print()"><i class="bi bi-printer"></i></button>
    <?php if ($art): ?><a href="?art=<?= $artId ?>&bulan=<?= $m ?>&tahun=<?= $y ?>&xlsx=1" class="btn btn-outline-success" title="Unduh Excel"><i class="bi bi-file-earmark-excel"></i> Excel</a><?php endif; ?>
  </form>
</div>

<?php if (!$art): ?>
  <div class="alert alert-info">Belum ada data ART.</div>
<?php else: ?>
<div class="card">
  <div class="card-header bg-white"><b><?= e($art['nama']) ?></b> — <?= NAMA_BULAN[$m] ?> <?= $y ?></div>
  <div class="table-responsive">
    <table class="table table-sm mb-0 tabel-rapat kolom-tetap">
      <thead class="table-light"><tr><th>Tanggal</th><th>Hari</th><th>Status</th><th>Berangkat</th><th>Pulang</th><th>Telat</th><th>Lembur</th><th>Ket.</th></tr></thead>
      <tbody>
      <?php foreach ($hari as ['d' => $d, 'tgl' => $tgl, 'r' => $r, 'lib' => $lib, 'telat' => $telat, 'lembur' => $lembur]):
          if ($lib):
              if ($r && $r['status'] === 'hadir'): ?>
                <tr class="row-minggu"><td><?= $d ?></td><td class="text-danger"><?= $hariSingkat($tgl) ?></td>
                  <td><span class="badge bg-primary">Masuk libur</span></td>
                  <td><?= $jam($r, 'jam_berangkat') ?></td><td><?= $jam($r, 'jam_pulang') ?></td>
                  <td>-</td><td>-</td><td class="small text-danger"><?= e($lib) ?><?= $r['keterangan'] ? ' · ' . e($r['keterangan']) : '' ?></td></tr>
              <?php else: ?>
                <tr class="row-minggu"><td><?= $d ?></td><td class="text-danger"><?= $hariSingkat($tgl) ?></td><td colspan="6" class="text-danger small">Libur<?= $lib !== 'Minggu' ? ': ' . e($lib) : '' ?></td></tr>
          <?php endif; continue; endif; ?>
          <tr>
            <td><?= $d ?></td><td><?= $hariSingkat($tgl) ?></td>
            <td><?= $r ? '<span class="badge bg-' . $badge[$r['status']] . '">' . ucfirst($r['status']) . '</span>' : '<span class="text-muted small">-</span>' ?></td>
            <td><?= $jam($r, 'jam_berangkat') ?></td>
            <td><?= $jam($r, 'jam_pulang') ?></td>
            <td class="text-nowrap <?= $telat ? 'text-danger' : '' ?>"><?= $fmt($telat) ?></td>
            <td class="text-nowrap <?= $lembur ? 'text-primary' : '' ?>"><?= $fmt($lembur) ?></td>
            <td class="small"><?= e($r['keterangan'] ?? '') ?></td>
          </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex flex-wrap gap-3 small">
    <span>Hari kerja: <b><?= hari_kerja($y, $m) ?></b></span>
    <span class="text-success">Hadir: <b><?= $sum['hadir'] ?></b></span>
    <span class="text-info">Izin: <b><?= $sum['izin'] ?></b></span>
    <span class="text-warning">Sakit: <b><?= $sum['sakit'] ?></b></span>
    <span class="text-danger">Alpa: <b><?= $sum['alpa'] ?></b></span>
    <span class="text-primary">Cuti: <b><?= $sum['cuti'] ?></b> (sisa <?= $y ?>: <?= $sisaCuti ?>)</span>
    <span class="text-primary">Masuk hari libur: <b><?= $sum['libur'] ?></b></span>
    <span class="text-muted">Belum diisi: <b><?= $sum['kosong'] ?></b></span>
    <span>Total telat: <b><?= $fmt($sum['telat']) ?></b></span>
    <span>Total lembur: <b><?= $fmt($sum['lembur']) ?></b></span>
  </div>
</div>
<?php endif; ?>
<?php require 'inc/footer.php'; ?>
