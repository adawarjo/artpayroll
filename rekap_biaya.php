<?php
require 'config.php';
require_login();

$y = (int)($_GET['tahun'] ?? date('Y'));
if ($y < 2000 || $y > 2100) $y = (int)date('Y');
$pdo = db();
$rangeAwal = sprintf('%04d-01-01', $y); $rangeAkhir = sprintf('%04d-01-01', $y + 1);
$st = $pdo->prepare('SELECT MONTH(tanggal_bayar) AS bulan, COUNT(*) AS slip, SUM(gaji_pokok) AS gaji_pokok, SUM(uang_lembur) AS uang_lembur,
    SUM(uang_libur) AS uang_libur, SUM(total_bonus) AS bonus, SUM(potongan_absen) AS potongan_absen,
    SUM(potongan_telat) AS potongan_telat, SUM(total_bon) AS potongan_bon, SUM(gaji_bersih) AS gaji_dibayar
    FROM penggajian WHERE tanggal_bayar>=? AND tanggal_bayar<? GROUP BY MONTH(tanggal_bayar) ORDER BY MONTH(tanggal_bayar)');
$st->execute([$rangeAwal, $rangeAkhir]); $gajiBulan = [];
foreach ($st->fetchAll() as $r) $gajiBulan[(int)$r['bulan']] = $r;
$st = $pdo->prepare('SELECT MONTH(tanggal) AS bulan, SUM(jumlah) AS bon_dicairkan FROM bon WHERE YEAR(tanggal)=? GROUP BY MONTH(tanggal)');
$st->execute([$y]); $bonBulan = [];
foreach ($st->fetchAll() as $r) $bonBulan[(int)$r['bulan']] = (float)$r['bon_dicairkan'];

$bulan = []; $totalGaji = 0; $totalBon = 0; $totalSlip = 0;
for ($m=1; $m<=12; $m++) {
    $g = $gajiBulan[$m] ?? [];
    $dibayar = (float)($g['gaji_dibayar'] ?? 0); $bon = (float)($bonBulan[$m] ?? 0);
    $bulan[$m] = ['slip'=>(int)($g['slip'] ?? 0), 'gaji'=>$dibayar, 'bon'=>$bon, 'kas_keluar'=>$dibayar+$bon];
    $totalGaji += $dibayar; $totalBon += $bon; $totalSlip += $bulan[$m]['slip'];
}
$st = $pdo->prepare('SELECT a.id, a.nama, COALESCE(SUM(p.gaji_pokok),0) AS gaji_pokok,
    COALESCE(SUM(p.uang_lembur),0) AS uang_lembur, COALESCE(SUM(p.uang_libur),0) AS uang_libur,
    COALESCE(SUM(p.total_bonus),0) AS bonus, COALESCE(SUM(p.potongan_absen),0) AS potongan_absen,
    COALESCE(SUM(p.potongan_telat),0) AS potongan_telat, COALESCE(SUM(p.total_bon),0) AS potongan_bon,
    COALESCE(SUM(p.gaji_bersih),0) AS gaji_dibayar,
    (SELECT COALESCE(SUM(b.jumlah),0) FROM bon b WHERE b.art_id=a.id AND YEAR(b.tanggal)=?) AS bon_dicairkan
    FROM art a LEFT JOIN penggajian p ON p.art_id=a.id AND p.tanggal_bayar>=? AND p.tanggal_bayar<?
    GROUP BY a.id, a.nama ORDER BY a.nama');
$st->execute([$y, $rangeAwal, $rangeAkhir]); $rincian = $st->fetchAll();
$rincian = array_values(array_filter($rincian, fn($r) => (float)$r['gaji_dibayar'] != 0 || (float)$r['bon_dicairkan'] != 0));
$rupiahAngka = fn($n) => number_format((float)$n, 0, ',', '.');
$labelBulanKas = function (int $m) use ($y): string {
    $bulanGaji = $m === 1 ? 12 : $m - 1;
    $tahunGaji = $m === 1 ? $y - 1 : $y;
    $periode = NAMA_BULAN[$bulanGaji] . ($m === 1 ? ' ' . $tahunGaji : '');
    return NAMA_BULAN[$m] . ' (Gaji bulan ' . $periode . ')';
};

if (isset($_GET['xlsx'])) {
    require 'inc/xlsx.php';
    $s1 = [['Bulan','Jumlah slip gaji','Gaji bersih dibayar','Bon dicairkan','Total kas keluar']];
    foreach ($bulan as $m=>$r) $s1[] = [$labelBulanKas($m), $r['slip'], $r['gaji'], $r['bon'], $r['kas_keluar']];
    $s1[] = ['_tebal'=>true,'Total tahunan',$totalSlip,$totalGaji,$totalBon,$totalGaji+$totalBon];
    $s2 = [['Nama ART','Gaji pokok','Lembur','Upah hari libur','Bonus','Potongan absensi','Potongan telat','Potongan bon','Gaji bersih dibayar','Bon dicairkan','Total kas keluar']];
    foreach ($rincian as $r) $s2[] = [$r['nama'], (float)$r['gaji_pokok'], (float)$r['uang_lembur'], (float)$r['uang_libur'], (float)$r['bonus'],
        (float)$r['potongan_absen'], (float)$r['potongan_telat'], (float)$r['potongan_bon'], (float)$r['gaji_dibayar'], (float)$r['bon_dicairkan'], (float)$r['gaji_dibayar']+(float)$r['bon_dicairkan']];
    xlsx_unduh("rekap-biaya-rumah-tangga-$y.xlsx", ['Per bulan'=>$s1, 'Per ART'=>$s2]);
}
require 'inc/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
  <div><h4 class="mb-0">Rekap Biaya Rumah Tangga</h4><small class="text-muted">Ringkasan arus kas untuk gaji ART dan bon yang dicairkan.</small></div>
  <div class="d-flex flex-wrap gap-2"><a href="riwayat.php" class="btn btn-outline-secondary"><i class="bi bi-clock-history"></i> Riwayat Perubahan</a><form class="d-flex gap-2" method="get"><input type="number" name="tahun" min="2000" max="2100" value="<?= $y ?>" class="form-control" style="width:110px"><button class="btn btn-success">Tampilkan</button><a href="?tahun=<?= $y ?>&xlsx=1" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel"></i> Excel</a><button type="button" onclick="window.print()" class="btn btn-outline-secondary"><i class="bi bi-printer"></i></button></form></div>
</div>
<h5 class="d-none d-print-block">Rekap Biaya Rumah Tangga <?= $y ?></h5>
<div class="alert alert-light border small">Label bulan mengikuti waktu pembayaran. Contoh: <b>Oktober (Gaji bulan September)</b> berarti gaji periode September dibayar pada Oktober. Bon dicatat berdasarkan tanggal pencairannya. Bon dipotong dari gaji dihitung sebagai kas keluar saat bon diberikan, bukan dihitung ulang sebagai gaji.</div>
<div class="row g-3 mb-3">
  <?php foreach ([['Gaji bersih dibayar', $totalGaji, 'bi-wallet2','success'],['Bon dicairkan', $totalBon, 'bi-cash-coin','warning'],['Total kas keluar', $totalGaji+$totalBon, 'bi-graph-up-arrow','primary'],['Slip diproses', $totalSlip, 'bi-receipt','info']] as [$label,$nilai,$icon,$warna]): ?>
  <div class="col-6 col-xl-3"><div class="card h-100"><div class="card-body d-flex justify-content-between align-items-center"><div><div class="small text-muted"><?= e($label) ?> <?= $y ?></div><div class="fs-5 fw-bold"><?= $label==='Slip diproses' ? (int)$nilai : rupiah($nilai) ?></div></div><i class="bi <?= e($icon) ?> fs-3 text-<?= e($warna) ?>"></i></div></div></div>
  <?php endforeach; ?>
</div>
<div class="card mb-3"><div class="card-header bg-white fw-semibold">Biaya per bulan <span class="small text-muted fw-normal">(Rp)</span></div><div class="table-responsive"><table class="table table-hover mb-0 tabel-kartu"><thead class="table-light"><tr><th>Bulan pembayaran</th><th class="text-end">Slip</th><th class="text-end">Gaji bersih dibayar</th><th class="text-end">Bon dicairkan</th><th class="text-end">Total kas keluar</th></tr></thead><tbody>
<?php foreach ($bulan as $m=>$r): ?><tr><td class="judul"><?= e($labelBulanKas($m)) ?></td><td data-label="Slip" class="text-end"><?= $r['slip'] ?: '—' ?></td><td data-label="Gaji dibayar" class="text-end"><?= $r['gaji'] ? $rupiahAngka($r['gaji']) : '—' ?></td><td data-label="Bon dicairkan" class="text-end"><?= $r['bon'] ? $rupiahAngka($r['bon']) : '—' ?></td><td data-label="Total kas keluar" class="text-end fw-semibold"><?= $r['kas_keluar'] ? $rupiahAngka($r['kas_keluar']) : '—' ?></td></tr><?php endforeach; ?></tbody><tfoot class="table-light fw-bold"><tr><td>Total</td><td class="text-end"><?= $totalSlip ?></td><td class="text-end"><?= $rupiahAngka($totalGaji) ?></td><td class="text-end"><?= $rupiahAngka($totalBon) ?></td><td class="text-end"><?= $rupiahAngka($totalGaji+$totalBon) ?></td></tr></tfoot></table></div></div>
<div class="card"><div class="card-header bg-white fw-semibold">Rincian per ART <?= $y ?> <span class="small text-muted fw-normal">(Rp)</span></div><div class="table-responsive"><table class="table table-hover mb-0 tabel-kartu"><thead class="table-light"><tr><th>Nama ART</th><th class="text-end">Gaji pokok</th><th class="text-end">Lembur &amp; libur</th><th class="text-end">Bonus</th><th class="text-end">Potongan</th><th class="text-end">Gaji dibayar</th><th class="text-end">Bon dicairkan</th><th class="text-end">Kas keluar</th></tr></thead><tbody>
<?php foreach ($rincian as $r): $tambah=(float)$r['uang_lembur']+(float)$r['uang_libur']; $pot=(float)$r['potongan_absen']+(float)$r['potongan_telat']+(float)$r['potongan_bon']; ?><tr><td class="judul"><?= e($r['nama']) ?></td><td data-label="Gaji pokok" class="text-end"><?= $rupiahAngka($r['gaji_pokok']) ?></td><td data-label="Lembur & libur" class="text-end"><?= $rupiahAngka($tambah) ?></td><td data-label="Bonus" class="text-end"><?= $rupiahAngka($r['bonus']) ?></td><td data-label="Potongan" class="text-end text-danger">-<?= $rupiahAngka($pot) ?></td><td data-label="Gaji dibayar" class="text-end fw-semibold"><?= $rupiahAngka($r['gaji_dibayar']) ?></td><td data-label="Bon dicairkan" class="text-end"><?= $rupiahAngka($r['bon_dicairkan']) ?></td><td data-label="Kas keluar" class="text-end fw-bold"><?= $rupiahAngka((float)$r['gaji_dibayar']+(float)$r['bon_dicairkan']) ?></td></tr><?php endforeach; if (!$rincian): ?><tr><td colspan="8" class="text-center text-muted py-4">Belum ada pembayaran gaji atau bon pada tahun ini.</td></tr><?php endif; ?></tbody></table></div></div>
<?php require 'inc/footer.php'; ?>
