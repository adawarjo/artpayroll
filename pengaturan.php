<?php
require 'config.php';
require 'inc/header.php';
$s = settings();
?>
<h4 class="mb-3">Pengaturan</h4>
<div class="row g-3">
  <div class="col-lg-7">
    <form class="card" onsubmit="event.preventDefault(); submitForm(this,'setting_save')">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-sliders"></i> Aturan Kerja & Gaji</div>
      <div class="card-body">
        <div class="mb-3"><label class="form-label">Nama rumah / keluarga (tampil di slip)</label><input name="nama_rumah" value="<?= e($s['nama_rumah']) ?>" class="form-control"></div>
        <div class="row g-2 mb-2">
          <div class="col"><label class="form-label">Berangkat Senin–Kamis</label><input type="time" name="jam_berangkat" value="<?= e($s['jam_berangkat']) ?>" class="form-control" required></div>
          <div class="col"><label class="form-label">Pulang Senin–Kamis</label><input type="time" name="jam_pulang" value="<?= e($s['jam_pulang']) ?>" class="form-control" required></div>
        </div>
        <?php [$bJumat, $pJumat] = jam_hari('jumat'); [$bSabtu, $pSabtu] = jam_hari('sabtu'); ?>
        <div class="row g-2 mb-2">
          <div class="col"><label class="form-label">Berangkat Jumat</label><input type="time" name="jam_berangkat_jumat" value="<?= e($bJumat) ?>" class="form-control" required></div>
          <div class="col"><label class="form-label">Pulang Jumat</label><input type="time" name="jam_pulang_jumat" value="<?= e($pJumat) ?>" class="form-control" required></div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col"><label class="form-label">Berangkat Sabtu</label><input type="time" name="jam_berangkat_sabtu" value="<?= e($bSabtu) ?>" class="form-control" required></div>
          <div class="col"><label class="form-label">Pulang Sabtu</label><input type="time" name="jam_pulang_sabtu" value="<?= e($pSabtu) ?>" class="form-control" required></div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-md-4"><label class="form-label">Toleransi telat (menit)</label><input name="toleransi_telat" value="<?= e($s['toleransi_telat']) ?>" class="form-control" inputmode="numeric"></div>
          <div class="col-md-4"><label class="form-label">Potongan telat / menit</label><input name="potongan_telat_menit" value="<?= number_format((float)$s['potongan_telat_menit'], 0, ',', '.') ?>" class="form-control rupiah" inputmode="numeric"></div>
          <div class="col-md-4"><label class="form-label">Uang lembur / jam</label><input name="tarif_lembur_jam" value="<?= number_format((float)$s['tarif_lembur_jam'], 0, ',', '.') ?>" class="form-control rupiah" inputmode="numeric"></div>
        </div>
        <div class="form-text mb-3">Isi 0 jika tidak ingin memotong keterlambatan atau membayar lembur. Lembur dihitung dari jam pulang yang melewati jam pulang default.</div>
        <div class="row g-2 mb-1">
          <div class="col-md-6"><label class="form-label">Jatah cuti dibayar (hari/tahun)</label><input name="jatah_cuti" value="<?= e($s['jatah_cuti'] ?? 12) ?>" class="form-control" inputmode="numeric"></div>
          <div class="col-md-6"><label class="form-label">Upah masuk hari libur / hari</label><input name="upah_libur" value="<?= number_format((float)($s['upah_libur'] ?? 0), 0, ',', '.') ?>" class="form-control rupiah" inputmode="numeric"></div>
        </div>
        <div class="form-text mb-3">Upah hari libur 0 = otomatis 1× upah harian (gaji bulanan ÷ hari kerja, atau tarif harian). Berlaku untuk Minggu & libur nasional.</div>
        <div class="form-check form-switch mb-2">
          <input class="form-check-input" type="checkbox" name="sakit_dibayar" id="sakit" <?= $s['sakit_dibayar'] == '1' ? 'checked' : '' ?>>
          <label class="form-check-label" for="sakit">Hari sakit tetap dibayar (ART gaji bulanan)</label>
        </div>
        <div class="alert alert-light border small mb-0"><i class="bi bi-calendar-x"></i> Hari <b>Minggu selalu libur</b>. Tanggal merah diatur di menu <a href="libur.php">Hari Libur</a>.</div>
      </div>
      <div class="card-footer bg-white text-end"><button class="btn btn-success"><i class="bi bi-save"></i> Simpan</button></div>
    </form>
  </div>
  <div class="col-lg-5">
    <form class="card" onsubmit="event.preventDefault(); gantiPass(this)">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-key"></i> Ganti Password</div>
      <div class="card-body">
        <div class="mb-2"><label class="form-label">Password lama</label><input type="password" name="lama" class="form-control" required></div>
        <div class="mb-2"><label class="form-label">Password baru</label><input type="password" name="baru" class="form-control" minlength="6" required></div>
        <div class="mb-2"><label class="form-label">Ulangi password baru</label><input type="password" name="ulang" class="form-control" required></div>
      </div>
      <div class="card-footer bg-white text-end"><button class="btn btn-primary">Ganti Password</button></div>
    </form>

    <div class="card mt-3">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-shield-lock"></i> Kode Pemulihan Password</div>
      <div class="card-body small">
        <p class="mb-2">Dipakai di halaman login (<b>Lupa password?</b>) untuk membuat password baru. Sekali pakai.</p>
        <?php if ($kp = kode_pulih((int)$_SESSION['user']['id'])): ?>
          <div class="text-success mb-2"><i class="bi bi-check-circle"></i> Sudah dibuat <?= tgl_indo($kp['t']) ?>. Membuat kode baru membatalkan kode lama.</div>
        <?php else: ?>
          <div class="text-danger mb-2"><i class="bi bi-exclamation-triangle"></i> Belum ada. Tanpa kode ini, password yang lupa hanya bisa direset lewat database.</div>
        <?php endif; ?>
        <button class="btn btn-sm btn-outline-primary" onclick="buatKode()"><i class="bi bi-key"></i> <?= $kp ? 'Buat kode baru' : 'Buat kode pemulihan' ?></button>
      </div>
    </div>

    <div class="card mt-3">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-database-down"></i> Backup &amp; Pulihkan Data</div>
      <div class="card-body small">
        <p class="mb-2">Unduh backup secara berkala (mis. tiap selesai penggajian) dan simpan di tempat lain: Google Drive, flashdisk, atau kirim ke WhatsApp sendiri.</p>
        <a href="backup.php" class="btn btn-sm btn-success mb-3"><i class="bi bi-download"></i> Unduh backup</a>
        <label class="form-label d-block mb-1">Pulihkan dari file backup (.json)</label>
        <div class="input-group input-group-sm">
          <input type="file" id="fileBackup" accept=".json,application/json" class="form-control">
          <button class="btn btn-outline-danger" onclick="pulihkan()"><i class="bi bi-upload"></i> Pulihkan</button>
        </div>
        <div class="form-text">Semua data saat ini diganti isi backup. Sebelum memulihkan, backup data saat ini otomatis diunduh dulu.</div>
      </div>
    </div>
  </div>
</div>
<script>
function gantiPass(f) {
  if (f.baru.value !== f.ulang.value) return Swal.fire({ icon: 'warning', title: 'Password baru tidak sama' });
  submitForm(f, 'password_save');
}

async function buatKode() {
  // Kolom password dibuat sendiri (bukan input bawaan Swal) supaya bisa diberi tombol mata
  const c = await Swal.fire({
    title: 'Buat kode pemulihan',
    html: `<div class="text-start"><label class="form-label" for="pwKode">Masukkan password Anda saat ini</label>
      <input type="password" id="pwKode" class="form-control" autocomplete="current-password"></div>`,
    showCancelButton: true, confirmButtonText: 'Buat kode', cancelButtonText: 'Batal',
    didOpen: () => {
      const inp = document.getElementById('pwKode');
      window.pasangLihatPassword?.(inp);   // ?. : JS lama dari cache PWA belum punya fungsi ini
      inp.addEventListener('keydown', e => { if (e.key === 'Enter') Swal.clickConfirm(); });
      inp.focus();
    },
    preConfirm: () => document.getElementById('pwKode').value || Swal.showValidationMessage('Password wajib diisi')
  });
  if (!c.isConfirmed) return;
  const r = await api('kode_pulih_buat', { password: c.value });
  if (!r.ok) return Swal.fire({ icon: 'error', title: 'Gagal', text: r.msg });
  await Swal.fire({
    icon: 'success', title: 'Simpan kode ini',
    html: `<div class="fs-4 fw-bold font-monospace user-select-all my-2">${r.kode}</div>
      <div class="small text-muted">Kode <b>hanya ditampilkan sekali</b>. Catat di kertas atau simpan di tempat aman (bukan di laptop ini saja).</div>`,
    showCancelButton: true, confirmButtonText: '<i class="bi bi-clipboard"></i> Salin & tutup', cancelButtonText: 'Tutup',
    preConfirm: () => navigator.clipboard?.writeText(r.kode).catch(() => {})
  });
  location.reload();
}

async function pulihkan() {
  const file = document.getElementById('fileBackup').files[0];
  if (!file) return Swal.fire({ icon: 'info', title: 'Pilih file backup (.json) dulu' });
  let b;
  try { b = JSON.parse(await file.text()); } catch (e) { b = null; }
  if (!b || b.app !== 'gaji-art' || !b.tabel) return Swal.fire({ icon: 'error', title: 'Bukan file backup Gaji ART' });
  const jml = t => (b.tabel[t] || []).length;
  const c = await Swal.fire({
    icon: 'warning', title: 'Pulihkan data dari backup?',
    html: `<div class="small text-start mb-2">Backup dibuat <b>${new Date(b.dibuat).toLocaleString('id-ID')}</b>
        berisi ${jml('art')} ART, ${jml('absensi')} absensi, ${jml('penggajian')} slip gaji, ${jml('bon')} bon, ${jml('bonus')} bonus.</div>
      <div class="alert alert-danger small py-2 mb-2 text-start"><b>Semua data saat ini diganti</b> isi backup. Username &amp; password juga ikut
        backup, jadi Anda harus login ulang. Backup data saat ini diunduh otomatis dulu.</div>
      <label for="kPulih" class="small">Ketik <b>PULIHKAN</b> untuk konfirmasi</label>
      <input id="kPulih" class="form-control text-center text-uppercase" autocomplete="off" spellcheck="false">`,
    showCancelButton: true, confirmButtonText: 'Pulihkan', cancelButtonText: 'Batal', confirmButtonColor: '#d33', focusCancel: true,
    preConfirm: () => {
      const k = document.getElementById('kPulih').value.trim().toUpperCase();
      if (k !== 'PULIHKAN') { Swal.showValidationMessage('Ketik PULIHKAN untuk melanjutkan'); return false; }
      return k;
    }
  });
  if (!c.isConfirmed) return;
  // Jaring pengaman: unduh backup data saat ini sebelum ditimpa
  const a = Object.assign(document.createElement('a'), { href: 'backup.php', download: '' });
  document.body.appendChild(a); a.click(); a.remove();
  Swal.fire({ title: 'Memulihkan…', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
  await new Promise(res => setTimeout(res, 1200));
  const fd = new FormData();
  fd.append('file', file);
  fd.append('konfirmasi', c.value);
  const r = await api('backup_pulihkan', fd);
  if (!r.ok) return Swal.fire({ icon: 'error', title: 'Gagal', text: r.msg });
  await Swal.fire({ icon: 'success', title: 'Berhasil', text: r.msg });
  location.href = 'login.php';
}
</script>
<?php require 'inc/footer.php'; ?>
