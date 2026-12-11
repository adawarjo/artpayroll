<?php
/** Reset password memakai kode pemulihan (dibuat di Pengaturan). Kode sekali pakai. */
require 'config.php';
if (!empty($_SESSION['user'])) { header('Location: index.php'); exit; }

$error = $sukses = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $captchaOk = !empty($_SESSION['captcha']) && hash_equals($_SESSION['captcha'], strtoupper(trim($_POST['captcha'] ?? '')));
    unset($_SESSION['captcha']);
    $baru = $_POST['baru'] ?? '';
    if (!csrf_valid()) $error = 'Halaman sudah kedaluwarsa. Silakan coba lagi.';
    elseif (!$captchaOk) $error = 'Kode captcha salah.';
    elseif (strlen($baru) < 6) $error = 'Password baru minimal 6 karakter.';
    elseif ($baru === PASSWORD_BAWAAN) $error = 'Jangan pakai password bawaan ' . PASSWORD_BAWAAN . '.';
    elseif ($baru !== ($_POST['ulang'] ?? '')) $error = 'Ulangi password baru tidak sama.';
    else {
        $st = db()->prepare('SELECT id FROM users WHERE username=?');
        $st->execute([trim($_POST['username'] ?? '')]);
        $uid = (int)$st->fetchColumn();
        $kp = $uid ? kode_pulih($uid) : null;
        if (!$kp || !password_verify(normal_kode($_POST['kode'] ?? ''), $kp['h'])) {
            $error = 'Username atau kode pemulihan salah.';   // sengaja tidak dibedakan
        } else {
            db()->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($baru, PASSWORD_DEFAULT), $uid]);
            db()->prepare('DELETE FROM pengaturan WHERE kunci=?')->execute(["kode_pulih_$uid"]);   // sekali pakai
            try { db()->prepare('DELETE FROM user_tokens WHERE user_id=?')->execute([$uid]); } catch (PDOException $e) {}
            $sukses = 'Password berhasil diganti. Kode pemulihan sudah terpakai; buat kode baru di Pengaturan setelah login.';
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Lupa Password · <?= APP_NAME ?></title>
<?php require 'inc/pwa_head.php'; ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="bg-success bg-gradient d-flex align-items-center" style="min-height:100vh">
<div class="container" style="max-width:400px">
  <div class="card shadow border-0">
    <div class="card-body p-4">
      <div class="text-center mb-3">
        <i class="bi bi-shield-lock text-success" style="font-size:2.5rem"></i>
        <h5 class="fw-bold mb-0">Lupa Password</h5>
        <small class="text-muted">Pakai kode pemulihan yang dibuat di menu Pengaturan</small>
      </div>
      <?php if ($sukses): ?>
        <div class="alert alert-success small"><?= e($sukses) ?></div>
        <a href="login.php" class="btn btn-success w-100"><i class="bi bi-box-arrow-in-right"></i> Ke halaman login</a>
      <?php else: ?>
      <?php if ($error): ?><div class="alert alert-danger small py-2"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <div class="mb-2"><label class="form-label">Username</label><input name="username" value="<?= e($_POST['username'] ?? '') ?>" class="form-control" autocomplete="username" required autofocus></div>
        <div class="mb-2"><label class="form-label">Kode pemulihan</label><input name="kode" class="form-control font-monospace text-uppercase" placeholder="XXXX-XXXX-XXXX-XXXX" autocomplete="off" spellcheck="false" required></div>
        <div class="row g-2 mb-2">
          <div class="col"><label class="form-label">Password baru</label><input type="password" name="baru" class="form-control" minlength="6" autocomplete="new-password" required></div>
          <div class="col"><label class="form-label">Ulangi</label><input type="password" name="ulang" class="form-control" minlength="6" autocomplete="new-password" required></div>
        </div>
        <div class="mb-3">
          <label class="form-label">Kode captcha</label>
          <div class="d-flex gap-2 mb-2">
            <img src="captcha.php?<?= time() ?>" id="imgCaptcha" alt="Captcha" width="220" height="64" class="rounded border">
            <button type="button" class="btn btn-outline-secondary" title="Ganti kode" onclick="document.getElementById('imgCaptcha').src='captcha.php?'+Date.now()"><i class="bi bi-arrow-clockwise"></i></button>
          </div>
          <input name="captcha" class="form-control" maxlength="5" inputmode="numeric" pattern="[0-9]{5}" title="5 angka" autocomplete="off" placeholder="Ketik 5 angka di atas" required>
        </div>
        <button class="btn btn-success w-100"><i class="bi bi-check2"></i> Simpan password baru</button>
      </form>
      <div class="text-center mt-3 small"><a href="login.php">Kembali ke login</a></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<script src="assets/lihat_password.js"></script>
</body>
</html>
