<?php
require 'config.php';
require 'inc/header.php';

$y = (int)($_GET['tahun'] ?? date('Y'));
$m = (int)($_GET['bulan'] ?? date('n'));
$akhir = date('Y-m-t', mktime(0, 0, 0, $m, 1, $y));

$st = db()->prepare('SELECT * FROM penggajian WHERE tahun=? AND bulan=?');
$st->execute([$y, $m]);
$sudah = array_column($st->fetchAll(), null, 'art_id');

$st = db()->prepare('SELECT * FROM art WHERE (aktif=1 AND (tanggal_masuk IS NULL OR tanggal_masuk<=?)) OR id IN (SELECT art_id FROM penggajian WHERE tahun=? AND bulan=?) ORDER BY nama');
$st->execute([$akhir, $y, $m]);
$arts = $st->fetchAll();

// Daftar periode yang masih memiliki gaji belum dibayar, diurutkan dari periode terlama.
$aktif = db()->query('SELECT id, tanggal_masuk FROM art WHERE aktif=1')->fetchAll();
$dibayar = db()->query('SELECT art_id, tahun, bulan FROM penggajian')->fetchAll();
$dibayarSet = [];
foreach ($dibayar as $d) $dibayarSet[$d['art_id'] . '-' . $d['tahun'] . '-' . $d['bulan']] = true;
$periodeBelumBayar = [];
if ($aktif) {
    $mulai = null;
    foreach ($aktif as $a) {
        $awalArt = $a['tanggal_masuk'] ?: date('Y-m-01');
        $awalArt = substr($awalArt, 0, 7) . '-01';
        if ($mulai === null || $awalArt < $mulai) $mulai = $awalArt;
    }
    $periode = new DateTimeImmutable($mulai);
    $periodeAkhir = new DateTimeImmutable(date('Y-m-01'));
    while ($periode <= $periodeAkhir) {
        $py = (int)$periode->format('Y'); $pm = (int)$periode->format('n');
        $akhirPeriode = $periode->format('Y-m-t');
        $belum = 0;
        foreach ($aktif as $a) {
            if ($a['tanggal_masuk'] && $a['tanggal_masuk'] > $akhirPeriode) continue;
            if (empty($dibayarSet[$a['id'] . '-' . $py . '-' . $pm])) $belum++;
        }
        if ($belum) $periodeBelumBayar[] = ['tahun' => $py, 'bulan' => $pm, 'jumlah' => $belum];
        $periode = $periode->modify('+1 month');
    }
}

$totalBayar = 0;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h4 class="mb-0">Penggajian</h4>
  <form class="d-flex gap-1" method="get">
    <select name="bulan" class="form-select w-auto"><?php foreach (NAMA_BULAN as $i => $b): ?><option value="<?= $i ?>" <?= $i == $m ? 'selected' : '' ?>><?= $b ?></option><?php endforeach; ?></select>
    <input type="number" name="tahun" value="<?= $y ?>" class="form-control" style="width:100px">
    <button class="btn btn-success"><i class="bi bi-search"></i> Tampilkan</button>
  </form>
</div>

<div class="card mb-3">
  <div class="card-header bg-white fw-semibold">Bulan yang belum dibayar <span class="text-muted fw-normal small">· urutan terlama ke terbaru</span></div>
  <div class="card-body d-flex flex-wrap gap-2">
    <?php if ($periodeBelumBayar): foreach ($periodeBelumBayar as $p): ?>
      <a class="btn btn-sm <?= $p['tahun'] === $y && $p['bulan'] === $m ? 'btn-warning' : 'btn-outline-warning' ?>" href="?bulan=<?= $p['bulan'] ?>&tahun=<?= $p['tahun'] ?>">
        <?= e(NAMA_BULAN[$p['bulan']] . ' ' . $p['tahun']) ?> <span class="badge text-bg-light"><?= $p['jumlah'] ?> belum</span>
      </a>
    <?php endforeach; else: ?>
      <span class="text-success small"><i class="bi bi-check-circle"></i> Semua periode sampai bulan ini sudah dibayar.</span>
    <?php endif; ?>
  </div>
</div>

<div class="alert alert-light border small">
  Periode <b><?= NAMA_BULAN[$m] ?> <?= $y ?></b> · Hari kerja: <b><?= hari_kerja($y, $m) ?> hari</b>
  (Senin–Sabtu<?= ($nl = count(libur_bulan($y, $m))) ? ", dikurangi $nl hari libur nasional" : '' ?>).
  Klik <b>Bayar</b> untuk mengunci gaji, memotong bon, dan menambahkan bonus.
</div>

<div class="row g-3">
<?php foreach ($arts as $art):
    $done = $sudah[$art['id']] ?? null;
    $g = $done ?: hitung_gaji($art, $y, $m);
    $totalBayar += $g['gaji_bersih'];
    $baris = [
        ['Gaji pokok' . ($art['tipe_gaji'] === 'harian' ? " (" . ($g['hadir'] + $g['cuti']) . " hari × " . rupiah($art['gaji_pokok']) . ')' : ''), $g['gaji_pokok'], ''],
        ["Potongan tidak hadir", -$g['potongan_absen'], 'text-danger'],
        ["Potongan telat ({$g['menit_telat']} menit)", -$g['potongan_telat'], 'text-danger'],
        ["Uang lembur (" . round($g['menit_lembur'] / 60, 1) . " jam)", $g['uang_lembur'], 'text-primary'],
        ["Masuk hari libur ({$g['masuk_libur']} hari)", $g['uang_libur'], 'text-primary'],
        ["Bonus", $g['total_bonus'], 'text-success'],
        ["Potongan bon / cicilan", -$g['total_bon'], 'text-danger'],
    ];
    $swal = [
        'id' => $art['id'], 'nama' => $art['nama'],
        // array_values: indeks harus urut supaya json_encode menghasilkan array (bukan objek) untuk .map() di JS
        'rincian' => array_values(array_map(fn($b) => [$b[0], rupiah($b[1])], array_filter($baris, fn($b) => $b[1] != 0))),
        'bersih' => rupiah($g['gaji_bersih']), 'minus' => $g['gaji_bersih'] < 0,
    ];
?>
  <div class="col-md-6 col-xl-4">
    <div class="card h-100 <?= $done ? 'border-start border-4 border-success' : '' ?>">
      <div class="card-body">
        <div class="d-flex justify-content-between">
          <div><h5 class="mb-0"><?= e($art['nama']) ?></h5><small class="text-muted">Gaji <?= $art['tipe_gaji'] ?></small></div>
          <?= $done ? '<span class="badge bg-success align-self-start">Dibayar ' . tgl_indo($done['tanggal_bayar']) . '</span>' : '<span class="badge bg-secondary align-self-start">Belum dibayar</span>' ?>
        </div>
        <div class="d-flex flex-wrap gap-1 my-2 small">
          <span class="badge text-bg-light">Hadir <?= $g['hadir'] ?>/<?= $g['hari_kerja'] ?></span>
          <span class="badge text-bg-light">Izin <?= $g['izin'] ?></span>
          <span class="badge text-bg-light">Sakit <?= $g['sakit'] ?></span>
          <span class="badge text-bg-light">Alpa <?= $g['alpa'] ?></span>
          <span class="badge text-bg-light">Cuti <?= $g['cuti'] ?></span>
          <?php if ($g['masuk_libur']): ?><span class="badge text-bg-primary">Masuk libur <?= $g['masuk_libur'] ?></span><?php endif; ?>
        </div>
        <table class="table table-sm small mb-2">
          <?php foreach ($baris as [$label, $val, $cls]): if ($val == 0 && $label !== $baris[0][0]) continue; ?>
            <tr><td><?= e($label) ?></td><td class="text-end <?= $cls ?>"><?= rupiah($val) ?></td></tr>
          <?php endforeach; ?>
          <tr class="fw-bold"><td>Gaji bersih</td><td class="text-end <?= $g['gaji_bersih'] < 0 ? 'text-danger' : '' ?>"><?= rupiah($g['gaji_bersih']) ?></td></tr>
        </table>
        <?php if (!$done && $g['bon']): ?>
          <div class="small text-muted mb-2"><?php foreach ($g['bon'] as $b): ?>
            <div><i class="bi bi-dot"></i>Bon <?= e($b['keterangan'] ?: tgl_indo($b['tanggal'])) ?>: potong <?= rupiah($b['potong']) ?>, sisa <?= rupiah($b['sisa_setelah']) ?></div>
          <?php endforeach; ?></div>
        <?php endif; ?>
        <div class="d-flex gap-2">
          <?php if ($done): ?>
            <a href="slip.php?id=<?= $done['id'] ?>" target="_blank" class="btn btn-sm btn-outline-success flex-fill"><i class="bi bi-printer"></i> Slip Gaji</a>
            <a href="<?= e(wa_slip_url(slip_data((int)$done['id']))) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success" title="Kirim slip lewat WhatsApp"><i class="bi bi-whatsapp"></i></a>
            <button class="btn btn-sm btn-outline-danger" onclick="confirmAction('gaji_batal',{id:<?= $done['id'] ?>},'Bon & bonus terkait akan kembali berstatus belum diproses.','Batalkan penggajian?')"><i class="bi bi-arrow-counterclockwise"></i> Batal</button>
          <?php else: ?>
            <button class="btn btn-sm btn-success flex-fill" onclick='bayar(<?= json_encode($swal, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><i class="bi bi-cash-stack"></i> Bayar</button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
<?php endforeach; if (!$arts): ?>
  <div class="col-12"><div class="alert alert-info">Belum ada ART aktif.</div></div>
<?php endif; ?>
</div>

<?php if ($arts): ?>
<div class="card mt-3"><div class="card-body d-flex flex-wrap justify-content-between gap-2 fw-bold fs-5">
  <span>Total gaji <?= NAMA_BULAN[$m] ?> <?= $y ?></span><span class="text-nowrap"><?= rupiah($totalBayar) ?></span>
</div></div>
<?php endif; ?>

<script>
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
async function bayar(d) {
  const rows = d.rincian.map(r => `<tr><td class="text-start">${esc(r[0])}</td><td class="text-end">${r[1]}</td></tr>`).join('');
  const res = await Swal.fire({
    title: 'Bayar gaji ' + esc(d.nama) + '?',
    html: `<table class="table table-sm small">${rows}<tr class="fw-bold"><td class="text-start">Gaji bersih</td><td class="text-end">${d.bersih}</td></tr></table>
      ${d.minus ? '<div class="alert alert-warning small py-2">Bon melebihi gaji, hasilnya minus.</div>' : ''}
      <div class="text-start"><label class="form-label small">Tanggal bayar</label>
      <input type="date" id="tglBayar" class="form-control mb-2" value="${new Date().toLocaleDateString('sv-SE')}">
      <label class="form-label small">Catatan</label><input id="catatan" class="form-control" placeholder="opsional"></div>`,
    showCancelButton: true, confirmButtonText: 'Ya, bayar', cancelButtonText: 'Batal', confirmButtonColor: '#198754',
    preConfirm: () => ({ tanggal_bayar: document.getElementById('tglBayar').value, catatan: document.getElementById('catatan').value })
  });
  if (!res.isConfirmed) return;
  const r = await api('gaji_proses', { art_id: d.id, tahun: <?= $y ?>, bulan: <?= $m ?>, ...res.value });
  if (!r.ok) return Swal.fire({ icon: 'error', title: 'Gagal', text: r.msg });
  const s = await Swal.fire({ icon: 'success', title: 'Berhasil', text: r.msg, showCancelButton: true, confirmButtonText: '<i class="bi bi-printer"></i> Cetak Slip', cancelButtonText: 'Tutup' });
  if (s.isConfirmed) window.open('slip.php?id=' + r.id, '_blank');
  location.reload();
}
</script>
<?php require 'inc/footer.php'; ?>
