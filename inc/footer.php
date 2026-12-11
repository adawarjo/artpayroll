</main>
<footer class="text-center text-muted small pb-3 no-print">&copy; <?= date('Y') ?> <?= e(setting('nama_rumah')) ?> · <?= APP_NAME ?></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="assets/app.js"></script>
<script src="assets/pwa.js"></script>
<script src="assets/lihat_password.js"></script>
<?php if (!empty($_SESSION['flash'])): ?>
<script>Swal.fire({icon:'success', title:<?= json_encode($_SESSION['flash']) ?>, timer:1800, showConfirmButton:false});</script>
<?php unset($_SESSION['flash']); endif; ?>
</body>
</html>
