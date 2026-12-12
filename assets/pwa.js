// PWA: daftarkan service worker + tombol "Install" (.btn-install, tersembunyi sampai bisa dipakai)
(() => {
  const tema = document.createElement('link');
  tema.rel = 'stylesheet';
  tema.href = 'assets/app.css';
  document.head.appendChild(tema);

  const formLogin = document.getElementById('fLogin');
  if (formLogin) {
    const fieldUser = formLogin.querySelector('[name="username"]');
    const fieldPass = formLogin.querySelector('[name="password"]');
    if (fieldUser && fieldPass && !formLogin.dataset.fieldsScoped) {
      fieldUser.name = 'gajiart_username';
      fieldPass.name = 'gajiart_password';
      fieldUser.autocomplete = 'section-gajiart username';
      fieldPass.autocomplete = 'section-gajiart current-password';
      Object.defineProperty(formLogin, 'username', { configurable:true, value:fieldUser });
      Object.defineProperty(formLogin, 'password', { configurable:true, value:fieldPass });
      formLogin.addEventListener('formdata', event => {
        event.formData.set('username', fieldUser.value);
        event.formData.set('password', fieldPass.value);
      });
      formLogin.dataset.fieldsScoped = '1';
    }
  }

  const footer = document.querySelector('footer.no-print');
  if (footer && !footer.dataset.appVersion) {
    const versi = document.createElement('span');
    versi.className = 'ms-1';
    versi.textContent = '· Versi 2.0';
    footer.appendChild(versi);
    footer.dataset.appVersion = '2.0';
  }

  // Kelompokkan navigasi agar tautan tetap mudah ditemukan di desktop maupun Android.
  const nav = document.querySelector('.navbar-nav');
  if (nav) {
    const tautan = Array.from(nav.querySelectorAll('a[href]'));
    const ambil = file => tautan.find(a => a.getAttribute('href') === `${file}.php`);
    const dashboard = ambil('index');
    const item = file => {
      const a = ambil(file);
      if (!a) return null;
      const clone = a.cloneNode(true);
      clone.className = 'dropdown-item' + (a.classList.contains('active') ? ' active' : '');
      return clone;
    };
    const group = (label, icon, files) => {
      const links = files.map(item).filter(Boolean);
      if (!links.length) return null;
      const li = document.createElement('li'); li.className = 'nav-item dropdown';
      const toggle = document.createElement('a');
      toggle.className = 'nav-link dropdown-toggle' + (links.some(a => a.classList.contains('active')) ? ' active fw-semibold' : '');
      toggle.href = '#'; toggle.setAttribute('role', 'button'); toggle.setAttribute('data-bs-toggle', 'dropdown'); toggle.setAttribute('aria-expanded', 'false');
      toggle.innerHTML = `<i class="bi ${icon}"></i> ${label}`;
      const menu = document.createElement('ul'); menu.className = 'dropdown-menu';
      links.forEach(a => { const row = document.createElement('li'); row.appendChild(a); menu.appendChild(row); });
      li.append(toggle, menu);
      return li;
    };
    const dashboardItem = dashboard?.closest('li')?.cloneNode(true);
    if (dashboardItem) {
      const a = dashboardItem.querySelector('a');
      a.className = 'nav-link' + (dashboard.classList.contains('active') ? ' active fw-semibold' : '');
    }
    nav.replaceChildren(...[
      dashboardItem,
      group('Data', 'bi-grid', ['art', 'absensi']),
      group('Rekap', 'bi-clipboard-data', ['rekap', 'rekap_gaji', 'rekap_biaya', 'riwayat']),
      group('Keuangan', 'bi-wallet2', ['bon', 'bonus', 'gaji']),
      group('Pengaturan', 'bi-sliders', ['libur', 'pengaturan'])
    ].filter(Boolean));
  }

  if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw-v6.js').catch(() => {});   // server-first; cache hanya cadangan offline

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
