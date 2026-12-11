<?php
require 'config.php';
if (!empty($_SESSION['user'])) { header('Location: index.php'); exit; }   // sudah login / simpan login masih berlaku

$error = '';
$ajax = isset($_POST['ajax']);   // dikirim lewat fetch supaya password baru disimpan browser setelah login berhasil
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = csrf_valid();
    $captchaOk = !empty($_SESSION['captcha']) && hash_equals($_SESSION['captcha'], strtoupper(trim($_POST['captcha'] ?? '')));
    unset($_SESSION['captcha']);   // sekali pakai: setiap percobaan harus captcha baru
    if (!$csrfOk) {
        if ($ajax) json_out(false, 'Halaman login sudah kedaluwarsa. Halaman akan dimuat ulang.', ['csrf' => true]);
        $error = 'Halaman login sudah kedaluwarsa. Silakan coba lagi.';
    } elseif (!$captchaOk) {
        $error = 'Kode captcha salah. Silakan ketik ulang angka pada gambar.';
    } else {
        $st = db()->prepare('SELECT * FROM users WHERE username=?');
        $st->execute([trim($_POST['username'] ?? '')]);
        $u = $st->fetch();
        if ($u && password_verify($_POST['password'] ?? '', $u['password'])) {
            session_regenerate_id(true);
            unset($_SESSION['csrf']);   // token baru setelah login
            $_SESSION['user'] = ['id' => $u['id'], 'nama' => $u['nama']];
            $_SESSION['flash'] = 'Selamat datang, ' . $u['nama'];
            // Password bawaan (tertulis di database.sql & README): wajib diganti dulu, dan tidak boleh disimpan 1 bulan
            $bawaan = ($_POST['password'] ?? '') === PASSWORD_BAWAAN;
            if ($bawaan) $_SESSION['wajib_ganti'] = true;
            elseif (isset($_POST['ingat'])) ingat_login((int)$u['id']);
            $tujuan = $bawaan ? 'pengaturan.php' : 'index.php';
            if ($ajax) json_out(true, '', ['redirect' => $tujuan]);
            header("Location: $tujuan"); exit;
        }
        $error = 'Username atau password salah.';
    }
    if ($ajax) json_out(false, $error);
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login · <?= APP_NAME ?></title>
<?php require 'inc/pwa_head.php'; ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="bg-success bg-gradient d-flex align-items-center" style="min-height:100vh">
<div class="container" style="max-width:380px">
  <div class="card shadow border-0">
    <div class="card-body p-4">
      <div class="text-center mb-3">
        <i class="bi bi-house-heart text-success" style="font-size:3rem"></i>
        <h4 class="fw-bold mb-0"><?= APP_NAME ?></h4>
        <small class="text-muted">Penggajian Asisten Rumah Tangga</small>
      </div>
      <form method="post" id="fLogin">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <div class="mb-3"><label class="form-label">Username</label><input name="username" value="<?= e($_POST['username'] ?? '') ?>" class="form-control" autocomplete="username" required <?= $error ? '' : 'autofocus' ?>></div>
        <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" autocomplete="current-password" required <?= $error ? 'autofocus' : '' ?>></div>
        <div class="mb-3">
          <label class="form-label">Kode captcha</label>
          <div class="d-flex gap-2 mb-2">
            <img src="captcha.php?<?= time() ?>" id="imgCaptcha" alt="Captcha" width="220" height="64" class="rounded border">
            <button type="button" class="btn btn-outline-secondary" title="Ganti kode" onclick="gantiCaptcha()"><i class="bi bi-arrow-clockwise"></i></button>
          </div>
          <input name="captcha" class="form-control" maxlength="5" inputmode="numeric" pattern="[0-9]{5}" title="5 angka" autocomplete="off" placeholder="Ketik 5 angka di atas" required>
        </div>
        <div class="form-check mb-1">
          <input class="form-check-input" type="checkbox" id="simpanAkun">
          <label class="form-check-label" for="simpanAkun">Simpan username &amp; password</label>
        </div>
        <div class="form-check mb-3">
          <input class="form-check-input" type="checkbox" name="ingat" id="ingat" <?= isset($_POST['ingat']) ? 'checked' : '' ?>>
          <label class="form-check-label" for="ingat">Simpan login 1 bulan</label>
        </div>
        <button class="btn btn-success w-100" id="btnMasuk"><i class="bi bi-box-arrow-in-right"></i> Masuk</button>
      </form>
      <div class="text-center mt-3 small"><a href="lupa_password.php">Lupa password?</a></div>
      <button type="button" class="btn btn-outline-success btn-sm w-100 mt-3 btn-install d-none"><i class="bi bi-download"></i> Install aplikasi di perangkat ini</button>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="assets/pwa.js"></script>
<script src="assets/lihat_password.js"></script>
<script>
function gantiCaptcha() { document.getElementById('imgCaptcha').src = 'captcha.php?' + Date.now(); }

// Simpan username & password: username di localStorage, password HANYA di password manager browser
// (Credential Management API; tidak pernah disimpan sebagai teks biasa oleh aplikasi).
const f = document.getElementById('fLogin'), simpan = document.getElementById('simpanAkun'), KEY = 'gaji_username';
let tersimpan = null;
try { tersimpan = localStorage.getItem(KEY); } catch (e) {}
if (tersimpan) {
  simpan.checked = true;
  if (!f.username.value) { f.username.value = tersimpan; f.password.focus(); }
  if (window.PasswordCredential) navigator.credentials.get({ password: true, mediation: 'optional' }).then(c => {
    if (c && c.password) { f.username.value = c.id; f.password.value = c.password; f.captcha.focus(); }
  }).catch(() => {});
}

f.addEventListener('submit', async ev => {
  ev.preventDefault();
  const btn = document.getElementById('btnMasuk');
  btn.disabled = true;
  const fd = new FormData(f);
  fd.append('ajax', '1');
  let r;
  try { r = await (await fetch('login.php', { method: 'POST', body: fd })).json(); }
  catch (e) { r = { ok: false, msg: 'Gagal terhubung ke server.' }; }
  if (r.csrf) {   // sesi login kedaluwarsa: token & captcha harus diambil ulang
    await Swal.fire({ icon: 'warning', title: 'Sesi berubah', text: r.msg });
    return location.reload();
  }
  if (!r.ok) {
    btn.disabled = false;
    gantiCaptcha(); f.captcha.value = '';   // captcha sekali pakai
    await Swal.fire({ icon: 'error', title: 'Login gagal', text: r.msg });
    return (r.msg.includes('captcha') ? f.captcha : f.password).focus();
  }
  try { simpan.checked ? localStorage.setItem(KEY, f.username.value) : localStorage.removeItem(KEY); } catch (e) {}
  if (simpan.checked && window.PasswordCredential) {
    try { await navigator.credentials.store(new PasswordCredential({ id: f.username.value, password: f.password.value, name: f.username.value })); } catch (e) {}
  }
  location.href = r.redirect;
});
</script>
<?php if ($error): ?><script>Swal.fire({icon:'error', title:'Login gagal', text:<?= json_encode($error) ?>});</script><?php endif; ?>
</body>
</html>
