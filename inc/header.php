<?php
require_login();
$current = basename($_SERVER['PHP_SELF'], '.php');
if (!empty($_SESSION['wajib_ganti']) && $current !== 'pengaturan') { header('Location: pengaturan.php'); exit; }
$menu = [
    'index'      => ['bi-speedometer2', 'Dashboard'],
    'art'        => ['bi-people', 'Data ART'],
    'absensi'    => ['bi-calendar-check', 'Absensi'],
    'rekap'      => ['bi-calendar3', 'Rekap Absensi'],
    'rekap_gaji' => ['bi-file-earmark-bar-graph', 'Rekap Gaji'],
    'rekap_biaya' => ['bi-cash-stack', 'Rekap Biaya Rumah Tangga'],
    'riwayat'    => ['bi-clock-history', 'Riwayat Perubahan'],
    'bon'        => ['bi-cash-coin', 'Bon / Kasbon'],
    'bonus'      => ['bi-gift', 'Bonus'],
    'gaji'       => ['bi-wallet2', 'Penggajian'],
    'libur'      => ['bi-calendar-x', 'Hari Libur'],
    'pengaturan' => ['bi-gear', 'Pengaturan'],
];
// Menu yang digabung jadi dropdown, tampil di posisi menu pertamanya
$grupMenu = ['rekap' => ['bi-clipboard-data', 'Rekap', ['rekap', 'rekap_gaji', 'rekap_biaya', 'riwayat']]];
$diGrup = array_merge(...array_column($grupMenu, 2));
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= csrf_token() ?>">
<title><?= e($menu[$current][1] ?? '') ?> · <?= APP_NAME ?></title>
<?php require __DIR__ . '/pwa_head.php'; ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
<style>
  body { background:#f4f6f9; }
  .navbar-brand { font-weight:700; }
  .navbar .nav-link { white-space:nowrap; }
  .dropdown-item.active, .dropdown-item:active { background:#198754; }
  @media (min-width:1200px) and (max-width:1399px) { .navbar .nav-link { padding-left:.4rem !important; padding-right:.4rem !important; font-size:.92rem; } }
  .card { border:0; box-shadow:0 1px 3px rgba(0,0,0,.08); }
  .stat .icon { font-size:2rem; opacity:.85; }
  .table td, .table th { vertical-align: middle; }
  .row-minggu { background:#fff1f1 !important; }
  /* Kolom pertama tetap terlihat saat tabel lebar digeser ke samping */
  .kolom-tetap > :not(caption) > tr > :first-child { position:sticky; left:0; z-index:1; box-shadow:inset -1px 0 0 var(--bs-border-color); }
  @media (max-width: 767.98px) {
    /* .tabel-kartu: di HP tiap baris tabel jadi kartu. td.judul = judul kartu, td[data-label] = "label .... nilai",
       td.blok = label di atas isi, td.aksi = tombol di kanan bawah */
    .tabel-kartu, .tabel-kartu > tbody, .tabel-kartu > tfoot { display:block; }
    .tabel-kartu > thead { display:none; }
    .tabel-kartu > tbody > tr { display:flex; flex-direction:column; gap:.2rem; padding:.7rem 1rem; border-bottom:1px solid var(--bs-border-color); }
    .tabel-kartu > tbody > tr > td { display:block; border:0; padding:0; }
    .tabel-kartu > tbody > tr > td.judul { order:-1; font-weight:600; }
    .tabel-kartu > tbody > tr > td[data-label]:not(.blok) { display:flex; justify-content:space-between; align-items:baseline; gap:1rem; text-align:right !important; }
    .tabel-kartu > tbody > tr > td[data-label]::before { content:attr(data-label); color:var(--bs-secondary-color); font-size:.8rem; font-weight:400; text-align:left; flex-shrink:0; }
    .tabel-kartu > tbody > tr > td.blok::before { display:block; margin-bottom:.15rem; }
    .tabel-kartu > tbody > tr > td.aksi { text-align:right !important; padding-top:.35rem; }
    .tabel-kartu > tbody > tr > td:empty { display:none; }
    .tabel-kartu > tfoot > tr { display:flex; justify-content:space-between; gap:1rem; padding:.6rem 1rem; }
    .tabel-kartu > tfoot > tr > * { border:0; padding:0; }
    .tabel-kartu > tfoot > tr > :empty { display:none; }
    /* .tabel-rapat: tabel data yang tetap tabel di HP, dibuat lebih rapat */
    .tabel-rapat { font-size:.8rem; }
    .tabel-rapat > :not(caption) > * > * { padding:.3rem .25rem; }
  }
  @media print { .no-print { display:none !important; } body { background:#fff; } .card{box-shadow:none;} }
</style>
</head>
<body>
<nav class="navbar navbar-expand-xl navbar-dark bg-success no-print">
  <div class="container-fluid">
    <a class="navbar-brand" href="index.php"><i class="bi bi-house-heart"></i> <?= APP_NAME ?></a>
    <!-- Di HP tampil di samping tombol menu; di PC paling kanan (order-xl-last) -->
    <button type="button" class="btn btn-sm btn-light btn-install d-none ms-auto me-2 ms-xl-2 me-xl-0 order-xl-last" title="Pasang Gaji ART sebagai aplikasi"><i class="bi bi-download"></i> Install</button>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <?php foreach ($menu as $file => [$icon, $label]):
            if ($g = $grupMenu[$file] ?? null): [$gIcon, $gLabel, $isi] = $g; ?>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle <?= in_array($current, $isi, true) ? 'active fw-semibold' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi <?= $gIcon ?>"></i> <?= $gLabel ?></a>
            <ul class="dropdown-menu">
              <?php foreach ($isi as $f): ?>
                <li><a class="dropdown-item <?= $current === $f ? 'active' : '' ?>" href="<?= $f ?>.php"><i class="bi <?= $menu[$f][0] ?>"></i> <?= $menu[$f][1] ?></a></li>
              <?php endforeach; ?>
            </ul>
          </li>
          <?php continue; endif; if (in_array($file, $diGrup, true)) continue; ?>
          <li class="nav-item"><a class="nav-link <?= $current === $file ? 'active fw-semibold' : '' ?>" href="<?= $file ?>.php"><i class="bi <?= $icon ?>"></i> <?= $label ?></a></li>
        <?php endforeach; ?>
      </ul>
      <span class="navbar-text me-3 small"><i class="bi bi-person-circle"></i> <?= e($_SESSION['user']['nama']) ?></span>
      <form method="post" action="logout.php" class="d-inline form-logout">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <button class="btn btn-sm btn-outline-light"><i class="bi bi-box-arrow-right"></i> Keluar</button>
      </form>
    </div>
  </div>
</nav>
<main class="container-fluid py-4">
<?php if (!empty($_SESSION['wajib_ganti'])): ?>
  <div class="alert alert-warning">
    <b><i class="bi bi-shield-exclamation"></i> Anda masih memakai password bawaan <code><?= PASSWORD_BAWAAN ?></code>.</b>
    Password ini tertulis di file instalasi, jadi siapa pun bisa menebaknya. Ganti dulu di kartu <b>Ganti Password</b>; menu lain terbuka setelah itu.
  </div>
<?php endif; ?>
<?php if ($current !== 'upgrade' && ($kurang = cek_skema())): ?>
  <div class="alert alert-danger">
    <b><i class="bi bi-database-exclamation"></i> Database belum di-upgrade.</b>
    Fitur penggajian, bon cicilan, cuti, hari libur, dan simpan login tidak akan berjalan.
    <a href="upgrade.php" class="btn btn-sm btn-light ms-1"><i class="bi bi-arrow-up-circle"></i> Upgrade database sekarang</a>
    <div class="small mt-1">Yang kurang: <?= e(implode(', ', $kurang)) ?></div>
  </div>
<?php endif; ?>
