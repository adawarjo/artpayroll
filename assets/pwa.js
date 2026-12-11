// PWA: daftarkan service worker + tombol "Install" (.btn-install, tersembunyi sampai bisa dipakai)
(() => {
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(() => {});   // hanya jalan di HTTPS / localhost

  const tombol = document.querySelectorAll('.btn-install');
  const sudahApp = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  if (!tombol.length || sudahApp) return;   // sedang dibuka sebagai aplikasi: tidak perlu tombol

  const tampil = ya => tombol.forEach(b => b.classList.toggle('d-none', !ya));
  const iOS = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  let tunda = null;   // event beforeinstallprompt yang ditahan sampai tombol diklik

  // Chrome / Edge / Android: browser memberi tahu aplikasi bisa di-install
  window.addEventListener('beforeinstallprompt', e => { e.preventDefault(); tunda = e; tampil(true); });
  window.addEventListener('appinstalled', () => {
    tunda = null; tampil(false);
    if (window.Swal) Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Aplikasi terpasang', timer: 2500, showConfirmButton: false });
  });
  // Safari iOS tidak punya dialog install: tombol menampilkan petunjuk "Tambah ke Layar Utama"
  if (iOS) tampil(true);

  tombol.forEach(b => b.addEventListener('click', async () => {
    if (tunda) {
      tunda.prompt();
      const { outcome } = await tunda.userChoice;
      tunda = null;   // prompt hanya bisa dipakai sekali
      if (outcome === 'accepted') tampil(false);
      return;
    }
    const html = iOS
      ? 'Di Safari, ketuk tombol <b>Bagikan</b> <i class="bi bi-box-arrow-up"></i> lalu pilih <b>Tambah ke Layar Utama</b>.'
      : 'Buka menu browser <b>⋮</b> lalu pilih <b>Install aplikasi</b> atau <b>Tambahkan ke layar utama</b>.';
    if (window.Swal) Swal.fire({ icon: 'info', title: 'Install Gaji ART', html });
    else alert(html.replace(/<[^>]+>/g, ''));
  }));
})();
