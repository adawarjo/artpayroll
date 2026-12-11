<?php
require 'config.php';
require 'inc/header.php';

$pdo   = db();
$today = date('Y-m-d');
$y = (int)date('Y'); $m = (int)date('n');
$liburHariIni = libur($today);
$jamPulangHariIni = jam_kerja($today)[1];

$arts = $pdo->query('SELECT * FROM art WHERE aktif=1 ORDER BY nama')->fetchAll();
$jmlArt = count($arts);

// ---------- Absensi hari ini ----------
$st = $pdo->prepare('SELECT a.id, a.nama, ab.status, ab.jam_berangkat, ab.jam_pulang FROM art a
    LEFT JOIN absensi ab ON ab.art_id=a.id AND ab.tanggal=? WHERE a.aktif=1 ORDER BY a.nama');
$st->execute([$today]);
$hariIni = $st->fetchAll();
$hadirHariIni = count(array_filter($hariIni, fn($r) => $r['status'] === 'hadir'));
$belumPulang  = count(array_filter($hariIni, fn($r) => $r['status'] === 'hadir' && !$r['jam_pulang']));

// ---------- Gaji bulan ini (dibayar + estimasi) ----------
$st = $pdo->prepare('SELECT * FROM penggajian WHERE tahun=? AND bulan=?');
$st->execute([$y, $m]);
$dibayar = array_column($st->fetchAll(), null, 'art_id');
$statusGaji = []; $estimasi = 0; $sudahBayar = 0;
foreach ($arts as $a) {
    $done = $dibayar[$a['id']] ?? null;
    $g = $done ?: hitung_gaji($a, $y, $m);
    $statusGaji[] = ['art' => $a, 'g' => $g, 'done' => $done];
    $estimasi += $g['gaji_bersih'];
    if ($done) $sudahBayar += $done['gaji_bersih'];
}

// ---------- Bon & bonus ----------
$bonPerArt = [];
foreach ($arts as $a) {
    $list = bon_berjalan($a['id']);
    if ($list) $bonPerArt[] = ['nama' => $a['nama'], 'jumlah' => array_sum(array_column($list, 'jumlah')),
        'sisa' => array_sum(array_column($list, 'sisa')), 'cicilan' => array_sum(array_column($list, 'cicilan')), 'n' => count($list)];
}
$totalSisaBon = array_sum(array_column($bonPerArt, 'sisa'));
$bonusOpen = $pdo->query('SELECT COALESCE(SUM(jumlah),0) FROM bonus WHERE penggajian_id IS NULL')->fetchColumn();

// ---------- Grafik: gaji dibayar 12 bulan terakhir ----------
$labelsGaji = []; $dataGaji = [];
$st = $pdo->query('SELECT tahun, bulan, SUM(gaji_bersih) total FROM penggajian GROUP BY tahun, bulan');
$map = [];
foreach ($st as $r) $map[$r['tahun'] * 12 + $r['bulan']] = (float)$r['total'];
for ($i = 11; $i >= 0; $i--) {
    $t = strtotime(date('Y-m-01') . " -$i month");
    $labelsGaji[] = substr(NAMA_BULAN[(int)date('n', $t)], 0, 3) . ' ' . date('y', $t);
    $dataGaji[] = $map[(int)date('Y', $t) * 12 + (int)date('n', $t)] ?? 0;
}

// ---------- Grafik: kehadiran bulan ini per ART ----------
$st = $pdo->prepare('SELECT art_id, tanggal, status FROM absensi WHERE YEAR(tanggal)=? AND MONTH(tanggal)=?');
$st->execute([$y, $m]);
$absenBulan = $st->fetchAll();
$statusList = ['hadir', 'cuti', 'izin', 'sakit', 'alpa'];
$rekap = [];
$terisi = [];
foreach ($absenBulan as $r) {
    $terisi[$r['art_id']][$r['tanggal']] = true;
    if (libur($r['tanggal'])) continue;
    $rekap[$r['art_id']][$r['status']] = ($rekap[$r['art_id']][$r['status']] ?? 0) + 1;
}
$chartHadir = [];
foreach ($statusList as $s) $chartHadir[$s] = array_map(fn($a) => $rekap[$a['id']][$s] ?? 0, $arts);

// ---------- Pengingat: hari kerja bulan ini yang absensinya belum lengkap ----------
$hariBolong = [];
for ($d = 1; $d < (int)date('j'); $d++) {           // sampai kemarin
    $tgl = sprintf('%04d-%02d-%02d', $y, $m, $d);
    if (libur($tgl)) continue;
    $kurang = array_filter($arts, fn($a) => (!$a['tanggal_masuk'] || $a['tanggal_masuk'] <= $tgl) && empty($terisi[$a['id']][$tgl]));
    if ($kurang) $hariBolong[] = $tgl;
}
// Gaji bulan lalu yang belum dibayar
$py = $m === 1 ? $y - 1 : $y; $pm = $m === 1 ? 12 : $m - 1;
$st = $pdo->prepare('SELECT COUNT(*) FROM art a WHERE a.aktif=1 AND (a.tanggal_masuk IS NULL OR a.tanggal_masuk<=?)
    AND NOT EXISTS (SELECT 1 FROM penggajian p WHERE p.art_id=a.id AND p.tahun=? AND p.bulan=?)');
$st->execute([date('Y-m-t', mktime(0, 0, 0, $pm, 1, $py)), $py, $pm]);
$belumGajiLalu = (int)$st->fetchColumn();

// Hari libur mendatang (30 hari)
$st = $pdo->prepare('SELECT * FROM hari_libur WHERE tanggal BETWEEN ? AND ? ORDER BY tanggal LIMIT 5');
$st->execute([$today, date('Y-m-d', strtotime('+30 days'))]);
$liburNanti = $st->fetchAll();

// Sisa cuti per ART
$jatah = (int)setting('jatah_cuti', 12);
$tanpaKodePulih = !kode_pulih((int)$_SESSION['user']['id']);
// Tahun yang belum punya hari libur nasional (tahun ini; mulai November juga tahun depan)
$liburKosong = array_values(array_filter($m >= 11 ? [$y, $y + 1] : [$y], fn($t) => !$pdo->query('SELECT COUNT(*) FROM hari_libur WHERE YEAR(tanggal)=' . (int)$t)->fetchColumn()));
?>
<style>
  .kpi .label { font-size:.8rem; color:#6c757d; }
  .kpi .value { font-size:1.35rem; white-space:nowrap; font-weight:700; line-height:1.2; }
  .kpi .sub { font-size:.75rem; color:#6c757d; }
  .kpi .icon { width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:1.3rem; }
  .chart-box { position:relative; height:260px; }
  @media (max-width: 575.98px) {   /* HP: 2 kartu ringkasan per baris */
    .kpi .card-body { padding:.75rem; }
    .kpi .icon { display:none !important; }
    .kpi .value { font-size:1.05rem; }
    .chart-box { height:220px; }
  }
  .legend-dot { display:inline-block; width:10px; height:10px; border-radius:3px; margin-right:4px; vertical-align:middle; }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h4 class="mb-0">Dashboard</h4>
    <small class="text-muted"><?= hari($today) ?>, <?= tgl_indo($today) ?></small>
  </div>
  <div class="d-flex gap-2">
    <?php if (!$liburHariIni): ?>
      <a href="absensi.php" class="btn btn-success"><i class="bi bi-calendar-plus"></i> Isi Absensi</a>
    <?php endif; ?>
    <a href="gaji.php" class="btn btn-outline-success"><i class="bi bi-wallet2"></i> Penggajian</a>
  </div>
</div>

<?php if ($liburHariIni): ?>
  <div class="alert alert-danger py-2"><i class="bi bi-moon-stars"></i> Hari ini libur: <b><?= e($liburHariIni) ?></b>.
    <a href="absensi.php?masuk=1" class="alert-link">Catat ART yang tetap masuk</a></div>
<?php endif; ?>

<?php if ($hariBolong || $belumGajiLalu || $tanpaKodePulih || $liburKosong ||($belumPulang && !$liburHariIni && date('H:i') >= $jamPulangHariIni)): ?>
<div class="card mb-3 border-warning border-start border-4">
  <div class="card-body py-2 small">
    <div class="fw-semibold mb-1"><i class="bi bi-bell text-warning"></i> Pengingat</div>
    <?php if ($hariBolong): ?>
      <div><i class="bi bi-dot"></i>Absensi belum lengkap di <b><?= count($hariBolong) ?> hari kerja</b> bulan ini:
        <?php foreach (array_slice($hariBolong, -5) as $t): ?><a href="absensi.php?tgl=<?= $t ?>" class="badge text-bg-light text-decoration-none"><?= date('j', strtotime($t)) ?> <?= substr(hari($t), 0, 3) ?></a> <?php endforeach; ?>
        <?= count($hariBolong) > 5 ? '…' : '' ?></div>
    <?php endif; ?>
    <?php if ($belumGajiLalu): ?>
      <div><i class="bi bi-dot"></i>Gaji <b><?= NAMA_BULAN[$pm] ?> <?= $py ?></b> belum dibayar untuk <?= $belumGajiLalu ?> ART. <a href="gaji.php?bulan=<?= $pm ?>&tahun=<?= $py ?>">Proses sekarang</a></div>
    <?php endif; ?>
    <?php if ($belumPulang && !$liburHariIni && date('H:i') >= $jamPulangHariIni): ?>
      <div><i class="bi bi-dot"></i><?= $belumPulang ?> ART belum diisi jam pulang hari ini. <a href="absensi.php">Isi sekarang</a></div>
    <?php endif; ?>
    <?php foreach ($liburKosong as $t): ?>
      <div><i class="bi bi-dot"></i>Hari libur nasional <b><?= $t ?></b> belum diisi, jadi tanggal merah masih dihitung hari kerja. <a href="libur.php?tahun=<?= $t ?>&isi=1">Isi otomatis</a></div>
    <?php endforeach; ?>
    <?php if ($tanpaKodePulih): ?>
      <div><i class="bi bi-dot"></i>Belum ada kode pemulihan password, padahal itu satu-satunya cara reset kalau lupa password. <a href="pengaturan.php">Buat di Pengaturan</a></div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<!-- KPI -->
<div class="row g-3 mb-3">
  <?php foreach ([
      ['Hadir hari ini', $liburHariIni ? 'Libur' : "$hadirHariIni / $jmlArt", $liburHariIni ? e($liburHariIni) : "$jmlArt ART aktif", 'bi-person-check', 'success'],
      ['Estimasi gaji ' . NAMA_BULAN[$m], rupiah($estimasi), 'Sudah dibayar ' . rupiah($sudahBayar), 'bi-wallet2', 'primary'],
      ['Sisa bon', rupiah($totalSisaBon), count($bonPerArt) . ' ART masih punya bon', 'bi-cash-coin', 'danger'],
      ['Bonus belum dibayar', rupiah($bonusOpen), 'masuk gaji berikutnya', 'bi-gift', 'warning'],
  ] as [$label, $val, $sub, $icon, $color]): ?>
  <div class="col-6 col-xl-3">
    <div class="card kpi h-100"><div class="card-body d-flex gap-3 align-items-center">
      <div class="icon bg-<?= $color ?>-subtle text-<?= $color ?>"><i class="bi <?= $icon ?>"></i></div>
      <div class="min-w-0">
        <div class="label"><?= $label ?></div>
        <div class="value"><?= $val ?></div>
        <div class="sub"><?= $sub ?></div>
      </div>
    </div></div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Grafik -->
<div class="row g-3 mb-3">
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-bar-chart"></i> Total gaji dibayar, 12 bulan terakhir</div>
      <div class="card-body">
        <?php if (array_sum($dataGaji) > 0): ?>
          <div class="chart-box"><canvas id="chGaji" aria-label="Grafik total gaji dibayar per bulan" role="img"></canvas></div>
        <?php else: ?>
          <div class="text-center text-muted py-5">Belum ada gaji yang dibayar.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-calendar-check"></i> Kehadiran <?= NAMA_BULAN[$m] ?> (hari)</div>
      <div class="card-body">
        <?php if ($absenBulan && $arts): ?>
          <div class="chart-box" style="height:<?= max(140, 60 + 44 * $jmlArt) ?>px"><canvas id="chHadir" aria-label="Grafik kehadiran per ART bulan ini" role="img"></canvas></div>
          <div class="small text-muted mt-2">Hari kerja bulan ini: <?= hari_kerja($y, $m) ?> · <a href="rekap.php">Lihat rekap detail</a></div>
        <?php else: ?>
          <div class="text-center text-muted py-5">Belum ada absensi bulan ini.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mb-3">
  <!-- Status gaji -->
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header bg-white fw-semibold d-flex justify-content-between">
        <span><i class="bi bi-wallet2"></i> Gaji <?= NAMA_BULAN[$m] ?> <?= $y ?></span>
        <a href="gaji.php" class="small">Detail</a>
      </div>
      <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle tabel-kartu">
          <thead class="table-light"><tr><th>Nama</th><th class="text-center">Hadir</th><th class="text-end">Bon</th><th class="text-end">Gaji bersih</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($statusGaji as ['art' => $a, 'g' => $g, 'done' => $done]): ?>
            <tr>
              <td class="judul"><?= e($a['nama']) ?><div class="small text-muted fw-normal"><?= ucfirst($a['tipe_gaji']) ?></div></td>
              <td data-label="Hadir" class="text-center"><?= $g['hadir'] ?>/<?= $g['hari_kerja'] ?></td>
              <td data-label="Bon" class="text-end text-nowrap <?= $g['total_bon'] ? 'text-danger' : 'text-muted' ?>"><?= $g['total_bon'] ? '-' . rupiah($g['total_bon']) : '-' ?></td>
              <td data-label="Gaji bersih" class="text-end fw-semibold text-nowrap"><?= rupiah($g['gaji_bersih']) ?></td>
              <td data-label="Status"><?= $done ? '<span class="badge bg-success"><i class="bi bi-check2"></i> Dibayar</span>' : '<span class="badge text-bg-light border">Estimasi</span>' ?></td>
            </tr>
          <?php endforeach; if (!$statusGaji): ?>
            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada ART. <a href="art.php">Tambah ART</a></td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Bon berjalan -->
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header bg-white fw-semibold d-flex justify-content-between">
        <span><i class="bi bi-cash-coin"></i> Bon berjalan</span>
        <a href="bon.php" class="small">Kelola</a>
      </div>
      <div class="card-body">
        <?php foreach ($bonPerArt as $b): $pct = round(($b['jumlah'] - $b['sisa']) / $b['jumlah'] * 100); ?>
          <div class="mb-3">
            <div class="d-flex justify-content-between small">
              <b><?= e($b['nama']) ?></b>
              <span>sisa <b class="text-danger"><?= rupiah($b['sisa']) ?></b> dari <?= rupiah($b['jumlah']) ?></span>
            </div>
            <div class="progress my-1" style="height:6px" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100">
              <div class="progress-bar bg-success" style="width:<?= $pct ?>%"></div>
            </div>
            <div class="small text-muted"><?= $pct ?>% terbayar · <?= $b['n'] ?> bon<?= $b['cicilan'] > 0 ? ' · ± ' . ceil($b['sisa'] / $b['cicilan']) . ' bulan lagi' : '' ?></div>
          </div>
        <?php endforeach; if (!$bonPerArt): ?>
          <div class="text-center text-muted py-4"><i class="bi bi-emoji-smile"></i> Tidak ada bon berjalan.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="row g-3">
  <!-- Absensi hari ini -->
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header bg-white fw-semibold d-flex justify-content-between">
        <span><i class="bi bi-clock-history"></i> Absensi hari ini</span>
        <?php if (!$liburHariIni): ?><a href="absensi.php" class="small">Isi / ubah</a><?php endif; ?>
      </div>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead class="table-light"><tr><th>Nama</th><th>Status</th><th>Berangkat</th><th>Pulang</th></tr></thead>
          <tbody>
          <?php foreach ($hariIni as $r): ?>
            <tr>
              <td><?= e($r['nama']) ?></td>
              <td><?= $r['status'] ? '<span class="badge bg-' . BADGE_STATUS[$r['status']] . '">' . ($liburHariIni ? 'Masuk libur' : ucfirst($r['status'])) . '</span>' : '<span class="text-muted small">' . ($liburHariIni ? 'Libur' : 'Belum diisi') . '</span>' ?></td>
              <td><?= $r['jam_berangkat'] ? substr($r['jam_berangkat'], 0, 5) : '-' ?></td>
              <td><?= $r['jam_pulang'] ? substr($r['jam_pulang'], 0, 5) : '-' ?></td>
            </tr>
          <?php endforeach; if (!$hariIni): ?>
            <tr><td colspan="4" class="text-center text-muted py-4">Belum ada ART. <a href="art.php">Tambah ART</a></td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Libur & cuti -->
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-calendar-x"></i> Libur & cuti</div>
      <div class="card-body small">
        <div class="fw-semibold mb-1">Libur nasional 30 hari ke depan</div>
        <?php foreach ($liburNanti as $l): ?>
          <div class="d-flex justify-content-between border-bottom py-1"><span><?= e($l['keterangan']) ?></span><span class="text-danger text-nowrap"><?= substr(hari($l['tanggal']), 0, 3) ?>, <?= tgl_indo($l['tanggal']) ?></span></div>
        <?php endforeach; if (!$liburNanti): ?>
          <div class="text-muted mb-2">Tidak ada. <a href="libur.php">Atur hari libur</a></div>
        <?php endif; ?>
        <div class="fw-semibold mt-3 mb-1">Sisa cuti <?= $y ?> (jatah <?= $jatah ?> hari)</div>
        <?php foreach ($arts as $a): $sisa = max($jatah - cuti_terpakai($a['id'], $y), 0); ?>
          <div class="d-flex justify-content-between align-items-center py-1">
            <span><?= e($a['nama']) ?></span>
            <span class="badge <?= $sisa == 0 ? 'text-bg-danger' : 'text-bg-light border' ?>"><?= $sisa ?> hari</span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.js"></script>
<script>
const rp = v => 'Rp ' + Number(v).toLocaleString('id-ID');
const rpSingkat = v => v >= 1e6 ? (v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt' : v >= 1e3 ? (v / 1e3) + ' rb' : v;
Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
Chart.defaults.color = '#52514e';
const GRID = '#e9e8e4';

// Total gaji per bulan (satu seri)
const elGaji = document.getElementById('chGaji');
if (elGaji) new Chart(elGaji, {
  type: 'bar',
  data: { labels: <?= json_encode($labelsGaji) ?>, datasets: [{ label: 'Total gaji', data: <?= json_encode($dataGaji) ?>,
    backgroundColor: '#2a78d6', borderRadius: { topLeft: 4, topRight: 4 }, borderSkipped: 'bottom', maxBarThickness: 28 }] },
  options: {
    maintainAspectRatio: false,
    plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => rp(c.parsed.y) } } },
    scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: GRID }, border: { display: false }, ticks: { callback: rpSingkat, maxTicksLimit: 5 } } }
  }
});

// Kehadiran per ART (stacked)
const elHadir = document.getElementById('chHadir');
if (elHadir) {
  const warna = { hadir: '#2a78d6', cuti: '#eb6834', izin: '#1baf7a', sakit: '#eda100', alpa: '#e87ba4' };
  const data = <?= json_encode($chartHadir) ?>;
  new Chart(elHadir, {
    type: 'bar',
    data: { labels: <?= json_encode(array_column($arts, 'nama')) ?>,
      datasets: Object.keys(data).map(s => ({ label: s[0].toUpperCase() + s.slice(1), data: data[s], backgroundColor: warna[s],
        borderColor: '#ffffff', borderWidth: 2, borderSkipped: false, borderRadius: 4, maxBarThickness: 26 })) },
    options: {
      indexAxis: 'y', maintainAspectRatio: false,
      plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10, useBorderRadius: true, borderRadius: 3 } },
                 tooltip: { callbacks: { label: c => `${c.dataset.label}: ${c.parsed.x} hari` } } },
      scales: { x: { stacked: true, beginAtZero: true, grid: { color: GRID }, border: { display: false }, ticks: { precision: 0 } },
                y: { stacked: true, grid: { display: false } } }
    }
  });
}
</script>
<?php require 'inc/footer.php'; ?>
