// Tombol mata di kolom password: klik untuk menampilkan / menyembunyikan isinya.
// Dipasang otomatis di semua kolom password halaman; kolom yang dibuat belakangan (mis. di popup) panggil pasangLihatPassword(input).
function pasangLihatPassword(inp) {
  const fokus = document.activeElement === inp;   // memindah elemen membuang fokus (autofocus)
  const grup = document.createElement('div');
  grup.className = 'input-group';
  const btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'btn btn-outline-secondary';
  inp.before(grup);
  grup.append(inp, btn);
  if (fokus) inp.focus();

  const atur = lihat => {
    inp.type = lihat ? 'text' : 'password';
    btn.innerHTML = `<i class="bi bi-eye${lihat ? '-slash' : ''}"></i>`;
    btn.title = lihat ? 'Sembunyikan password' : 'Lihat password';
    btn.setAttribute('aria-label', btn.title);
  };
  atur(false);
  btn.addEventListener('click', () => atur(inp.type === 'password'));
  // sembunyikan lagi saat dikirim, supaya password manager browser tetap mengenali kolom password
  inp.form?.addEventListener('submit', () => atur(false));
}

document.querySelectorAll('input[type=password]').forEach(pasangLihatPassword);
