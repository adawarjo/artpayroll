// Helper AJAX + SweetAlert
const CSRF = document.querySelector('meta[name=csrf]')?.content;

async function api(action, data = {}) {
  const fd = data instanceof FormData ? data : new FormData();
  if (!(data instanceof FormData)) Object.entries(data).forEach(([k, v]) => fd.append(k, v));
  fd.append('action', action);
  fd.append('csrf', CSRF);
  let text = '';
  try {
    const res = await fetch('api.php', { method: 'POST', body: fd });
    text = await res.text();
  } catch (e) {
    return { ok: false, msg: 'Gagal terhubung ke server.' };
  }
  try {
    const r = JSON.parse(text);
    if (r.csrf) {   // token CSRF tidak cocok (sesi berganti, mis. login ulang otomatis): muat ulang supaya dapat token baru
      await Swal.fire({ icon: 'warning', title: 'Sesi berubah', text: r.msg, confirmButtonText: 'Muat ulang' });
      location.reload();
      return new Promise(() => {});   // hentikan pemanggil, halaman akan dimuat ulang
    }
    return r;
  } catch (e) {
    // Server mengirim error PHP (bukan JSON): tampilkan isinya supaya penyebabnya terlihat
    const pesan = text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 400);
    return { ok: false, msg: 'Server error: ' + (pesan || 'respons kosong') };
  }
}

function toast(icon, title) {
  Swal.fire({ toast: true, position: 'top-end', icon, title, timer: 2000, showConfirmButton: false });
}

/** Kirim form via AJAX, tampilkan SweetAlert, lalu reload */
async function submitForm(form, action) {
  const r = await api(action, new FormData(form));
  if (r.ok) {
    await Swal.fire({ icon: 'success', title: 'Berhasil', text: r.msg, timer: 1400, showConfirmButton: false });
    location.reload();
  } else {
    Swal.fire({ icon: 'error', title: 'Gagal', text: r.msg });
  }
  return r;
}

/** Konfirmasi hapus */
async function confirmAction(action, data, text = 'Data yang dihapus tidak bisa dikembalikan.', title = 'Hapus data ini?') {
  const c = await Swal.fire({
    icon: 'warning', title, text, showCancelButton: true,
    confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', confirmButtonColor: '#d33'
  });
  if (!c.isConfirmed) return;
  const r = await api(action, data);
  if (r.ok) { await Swal.fire({ icon: 'success', title: r.msg, timer: 1200, showConfirmButton: false }); location.reload(); }
  else Swal.fire({ icon: 'error', title: 'Gagal', text: r.msg });
}

/** Format input angka rupiah: 1500000 -> 1.500.000 */
document.addEventListener('input', e => {
  if (e.target.classList.contains('rupiah')) {
    const v = e.target.value.replace(/\D/g, '');
    e.target.value = v ? Number(v).toLocaleString('id-ID') : '';
  }
});

// Logout lewat form POST + token CSRF; konfirmasi dulu
document.querySelectorAll('.form-logout').forEach(f => f.addEventListener('submit', async ev => {
  ev.preventDefault();
  const c = await Swal.fire({ icon: 'question', title: 'Keluar dari aplikasi?', showCancelButton: true, confirmButtonText: 'Keluar', cancelButtonText: 'Batal' });
  if (c.isConfirmed) f.submit();
}));
