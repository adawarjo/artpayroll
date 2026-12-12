<?php
ini_set('display_errors', '0');   // jangan sampai warning PHP merusak respons JSON
require 'config.php';

if (empty($_SESSION['user'])) json_out(false, 'Sesi habis, silakan login ulang.');
if (!csrf_valid()) json_out(false, 'Token keamanan tidak cocok (sesi berganti). Muat ulang halaman lalu ulangi.', ['csrf' => true]);

$pdo = db();
require_once __DIR__ . '/inc/audit.php';
audit_mulai($pdo, (string)($_POST['action'] ?? ''), $_SESSION['user']);
$p = fn($k, $d = '') => trim($_POST[$k] ?? $d);
$angka = fn($k) => (float)preg_replace('/\D/', '', $_POST[$k] ?? '0');
$validTgl = fn($t) => (bool)DateTime::createFromFormat('Y-m-d', $t);

try {
    switch ($_POST['action'] ?? '') {

    // ---------------- DATA ART ----------------
    case 'art_save':
        if ($p('nama') === '') json_out(false, 'Nama wajib diisi.');
        if (!in_array($p('tipe_gaji'), ['harian', 'bulanan'])) json_out(false, 'Tipe gaji tidak valid.');
        $data = [$p('nama'), $p('no_hp'), $p('alamat'), $p('tipe_gaji'), $angka('gaji_pokok'), $p('tanggal_masuk') ?: null, isset($_POST['aktif']) ? 1 : 0];
        if ($id = (int)$p('id')) {
            $pdo->prepare('UPDATE art SET nama=?, no_hp=?, alamat=?, tipe_gaji=?, gaji_pokok=?, tanggal_masuk=?, aktif=? WHERE id=?')->execute([...$data, $id]);
            json_out(true, 'Data ART diperbarui.');
        }
        $pdo->prepare('INSERT INTO art (nama, no_hp, alamat, tipe_gaji, gaji_pokok, tanggal_masuk, aktif) VALUES (?,?,?,?,?,?,?)')->execute($data);
        json_out(true, 'ART baru ditambahkan.');

    case 'art_delete':
        $st = $pdo->prepare('SELECT COUNT(*) FROM penggajian WHERE art_id=?'); $st->execute([(int)$p('id')]);
        if ($n = $st->fetchColumn()) json_out(false, "ART ini sudah punya $n riwayat gaji, jadi tidak bisa dihapus (riwayat & slip ikut hilang). Nonaktifkan saja.");
        $pdo->prepare('DELETE FROM art WHERE id=?')->execute([(int)$p('id')]);
        json_out(true, 'Data ART dihapus.');

    case 'art_aktif':   // nonaktifkan / aktifkan lagi tanpa menghapus riwayat
        $aktif = (int)$p('aktif') ? 1 : 0;
        $pdo->prepare('UPDATE art SET aktif=? WHERE id=?')->execute([$aktif, (int)$p('id')]);
        json_out(true, $aktif ? 'ART diaktifkan kembali.' : 'ART dinonaktifkan. Riwayat gaji tetap tersimpan.');

    // ---------------- ABSENSI ----------------
    case 'absensi_save':
        $tgl = $p('tanggal');
        if (!$validTgl($tgl)) json_out(false, 'Tanggal tidak valid.');
        $libur = libur($tgl);
        $rows = $_POST['absen'] ?? [];
        $jatah = (int)setting('jatah_cuti', 12);
        $ins = $pdo->prepare('INSERT INTO absensi (art_id, tanggal, status, jam_berangkat, jam_pulang, keterangan) VALUES (?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE status=VALUES(status), jam_berangkat=VALUES(jam_berangkat), jam_pulang=VALUES(jam_pulang), keterangan=VALUES(keterangan)');
        $del = $pdo->prepare('DELETE FROM absensi WHERE art_id=? AND tanggal=?');
        $pdo->beginTransaction();
        $n = 0;
        foreach ($rows as $artId => $r) {
            $status = $r['status'] ?? '';
            if ($status === '') { $del->execute([(int)$artId, $tgl]); continue; }   // kosong = hapus
            if (!in_array($status, $libur ? ['hadir'] : ['hadir', 'izin', 'sakit', 'alpa', 'cuti'])) continue;
            if ($status === 'cuti' && cuti_terpakai((int)$artId, (int)substr($tgl, 0, 4), $tgl) >= $jatah) {
                $pdo->rollBack();
                $nm = $pdo->prepare('SELECT nama FROM art WHERE id=?'); $nm->execute([(int)$artId]);
                json_out(false, 'Jatah cuti ' . $nm->fetchColumn() . " tahun ini ($jatah hari) sudah habis.");
            }
            $jb = $status === 'hadir' && !empty($r['berangkat']) ? $r['berangkat'] : null;
            $jp = $status === 'hadir' && !empty($r['pulang']) ? $r['pulang'] : null;
            if ($jb && $jp && $jp <= $jb) { $pdo->rollBack(); json_out(false, 'Jam pulang harus setelah jam berangkat.'); }
            $ins->execute([(int)$artId, $tgl, $status, $jb, $jp, trim($r['ket'] ?? '')]);
            $n++;
        }
        $pdo->commit();
        if ($libur && !$n) json_out(true, "Absensi " . tgl_indo($tgl) . " disimpan: tidak ada ART yang masuk (libur).");
        json_out(true, "Absensi " . tgl_indo($tgl) . " tersimpan ($n ART)" . ($libur ? ' — dihitung masuk hari libur.' : '.'));

    case 'absensi_bulan_hadir':   // isi hadir (jam default) di semua hari kerja sebulan yang masih kosong
        $tgl = $p('tanggal');
        if (!$validTgl($tgl)) json_out(false, 'Tanggal tidak valid.');
        $y = (int)substr($tgl, 0, 4); $m = (int)substr($tgl, 5, 2);
        $awal = sprintf('%04d-%02d-01', $y, $m);
        $akhir = date('Y-m-t', strtotime($awal));
        $st = $pdo->prepare('SELECT a.id, a.tanggal_masuk, EXISTS(SELECT 1 FROM penggajian g WHERE g.art_id=a.id AND g.tahun=? AND g.bulan=?) AS sudah_gaji
            FROM art a WHERE a.aktif=1 AND (a.tanggal_masuk IS NULL OR a.tanggal_masuk<=?)');
        $st->execute([$y, $m, $akhir]);
        $arts = $st->fetchAll();
        $lewat = count(array_filter($arts, fn($a) => $a['sudah_gaji']));
        $arts = array_filter($arts, fn($a) => !$a['sudah_gaji']);   // gaji sudah diproses: jangan diubah
        if (!$arts) json_out(false, $lewat ? 'Gaji bulan ini sudah diproses untuk semua ART.' : 'Tidak ada ART aktif.');
        $ins = $pdo->prepare("INSERT IGNORE INTO absensi (art_id, tanggal, status, jam_berangkat, jam_pulang, keterangan) VALUES (?,?,'hadir',?,?,'')");
        $pdo->beginTransaction();
        $n = 0;
        for ($d = $awal; $d <= $akhir; $d = date('Y-m-d', strtotime("$d +1 day"))) {
            if (libur($d)) continue;
            [$jb, $jp] = jam_kerja($d);
            foreach ($arts as $a) {
                if ($a['tanggal_masuk'] && $d < $a['tanggal_masuk']) continue;
                $ins->execute([$a['id'], $d, $jb, $jp]);   // sudah ada absensi = dilewati (uq_absen)
                $n += $ins->rowCount();
            }
        }
        $pdo->commit();
        json_out(true, 'Hadir ' . NAMA_BULAN[$m] . " $y: $n data baru diisi" . ($lewat ? " ($lewat ART dilewati karena gajinya sudah diproses)." : '.'));

    case 'absensi_kosongkan_bulan':   // hapus semua absensi sebulan (semua ART / satu ART), kecuali yang gajinya sudah diproses
        $tgl = $p('tanggal');
        if (!$validTgl($tgl)) json_out(false, 'Tanggal tidak valid.');
        if (strtoupper($p('konfirmasi')) !== 'KOSONGKAN') json_out(false, 'Konfirmasi tidak sesuai. Ketik KOSONGKAN.');
        $y = (int)substr($tgl, 0, 4); $m = (int)substr($tgl, 5, 2);
        $awal = sprintf('%04d-%02d-01', $y, $m);
        $akhir = date('Y-m-t', strtotime($awal));
        $artId = (int)$p('art_id');
        $filter = 'tanggal BETWEEN ? AND ?' . ($artId ? ' AND art_id=?' : '');
        $args = $artId ? [$awal, $akhir, $artId] : [$awal, $akhir];
        $st = $pdo->prepare("DELETE FROM absensi WHERE $filter AND art_id NOT IN (SELECT art_id FROM penggajian WHERE tahun=? AND bulan=?)");
        $st->execute([...$args, $y, $m]);
        $n = $st->rowCount();
        $sisa = $pdo->prepare("SELECT COUNT(*) FROM absensi WHERE $filter");   // yang tersisa = milik ART yang gajinya sudah diproses
        $sisa->execute($args);
        $sisa = (int)$sisa->fetchColumn();
        if (!$n) json_out(false, $sisa ? 'Gaji bulan ini sudah diproses, absensinya tidak bisa dikosongkan. Batalkan penggajian dulu.' : 'Tidak ada absensi di bulan ini.');
        json_out(true, 'Absensi ' . NAMA_BULAN[$m] . " $y dikosongkan: $n data dihapus" . ($sisa ? " ($sisa data milik ART yang gajinya sudah diproses tidak diubah)." : '.'));

    // ---------------- BON (bisa dicicil) ----------------
    case 'bon_save':
        $id = (int)$p('id');
        $cicilan = isset($_POST['dicicil']) ? $angka('cicilan') : 0;
        if ($id) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM bon_bayar WHERE bon_id=?'); $st->execute([$id]);
            if ($st->fetchColumn()) {   // sudah ada potongan: hanya cicilan & keterangan yang bisa diubah
                $pdo->prepare('UPDATE bon SET cicilan=?, keterangan=? WHERE id=?')->execute([$cicilan, $p('keterangan'), $id]);
                json_out(true, 'Cicilan & keterangan bon diperbarui.');
            }
        }
        if (!(int)$p('art_id')) json_out(false, 'Pilih ART.');
        if (!$validTgl($p('tanggal'))) json_out(false, 'Tanggal tidak valid.');
        if ($angka('jumlah') <= 0) json_out(false, 'Jumlah bon harus lebih dari 0.');
        if (isset($_POST['dicicil']) && $cicilan <= 0) json_out(false, 'Isi besar cicilan per bulan.');
        if ($cicilan >= $angka('jumlah')) $cicilan = 0;   // cicilan >= jumlah = langsung lunas
        $data = [(int)$p('art_id'), $p('tanggal'), $angka('jumlah'), $cicilan, $p('keterangan')];
        if ($id) {
            $pdo->prepare('UPDATE bon SET art_id=?, tanggal=?, jumlah=?, cicilan=?, keterangan=? WHERE id=?')->execute([...$data, $id]);
            json_out(true, 'Bon diperbarui.');
        }
        $pdo->prepare('INSERT INTO bon (art_id, tanggal, jumlah, cicilan, keterangan) VALUES (?,?,?,?,?)')->execute($data);
        json_out(true, 'Bon dicatat.');

    case 'bon_delete':
        $st = $pdo->prepare('DELETE FROM bon WHERE id=? AND NOT EXISTS (SELECT 1 FROM bon_bayar WHERE bon_id=?)');
        $st->execute([(int)$p('id'), (int)$p('id')]);
        if (!$st->rowCount()) json_out(false, 'Bon sudah mulai dipotong gaji, tidak bisa dihapus.');
        json_out(true, 'Bon dihapus.');

    case 'bon_riwayat':
        $st = $pdo->prepare('SELECT bb.jumlah, bb.sisa, p.bulan, p.tahun, p.tanggal_bayar FROM bon_bayar bb
            JOIN penggajian p ON p.id=bb.penggajian_id WHERE bb.bon_id=? ORDER BY p.tahun, p.bulan');
        $st->execute([(int)$p('id')]);
        $rows = array_map(fn($r) => ['periode' => NAMA_BULAN[$r['bulan']] . ' ' . $r['tahun'], 'jumlah' => rupiah($r['jumlah']), 'sisa' => rupiah($r['sisa'])], $st->fetchAll());
        json_out(true, '', ['rows' => $rows]);

    // ---------------- BONUS ----------------
    case 'bonus_save':
        if (!(int)$p('art_id')) json_out(false, 'Pilih ART.');
        if (!$validTgl($p('tanggal'))) json_out(false, 'Tanggal tidak valid.');
        if ($angka('jumlah') <= 0) json_out(false, 'Jumlah harus lebih dari 0.');
        $data = [(int)$p('art_id'), $p('tanggal'), $angka('jumlah'), $p('keterangan')];
        if ($id = (int)$p('id')) {
            $st = $pdo->prepare('UPDATE bonus SET art_id=?, tanggal=?, jumlah=?, keterangan=? WHERE id=? AND penggajian_id IS NULL');
            $st->execute([...$data, $id]);
            if (!$st->rowCount()) json_out(false, 'Bonus sudah masuk penggajian, tidak bisa diubah.');
            json_out(true, 'Bonus diperbarui.');
        }
        $pdo->prepare('INSERT INTO bonus (art_id, tanggal, jumlah, keterangan) VALUES (?,?,?,?)')->execute($data);
        json_out(true, 'Bonus dicatat.');

    case 'bonus_delete':
        $st = $pdo->prepare('DELETE FROM bonus WHERE id=? AND penggajian_id IS NULL');
        $st->execute([(int)$p('id')]);
        if (!$st->rowCount()) json_out(false, 'Bonus sudah masuk penggajian, batalkan penggajian dulu.');
        json_out(true, 'Bonus dihapus.');

    // ---------------- HARI LIBUR ----------------
    case 'libur_save':
        if (!$validTgl($p('tanggal'))) json_out(false, 'Tanggal tidak valid.');
        if ($p('keterangan') === '') json_out(false, 'Isi nama hari libur.');
        if (is_minggu($p('tanggal'))) json_out(false, 'Tanggal tersebut hari Minggu, sudah otomatis libur.');
        $pdo->prepare('REPLACE INTO hari_libur (tanggal, keterangan) VALUES (?,?)')->execute([$p('tanggal'), $p('keterangan')]);
        json_out(true, 'Hari libur disimpan.');

    case 'libur_online':   // pratinjau hari libur satu tahun dari internet (belum disimpan)
        $y = (int)$p('tahun');
        if ($y < 2000 || $y > 2100) json_out(false, 'Tahun tidak valid.');
        $daftar = libur_online($y);
        if ($daftar === null) json_out(false, 'Gagal mengambil data dari internet. Periksa koneksi internet lalu coba lagi.');
        if (!$daftar) json_out(false, "Data hari libur $y belum tersedia. Biasanya diumumkan pemerintah sekitar September tahun sebelumnya.");
        $st = $pdo->prepare('SELECT tanggal, keterangan FROM hari_libur WHERE YEAR(tanggal)=?'); $st->execute([$y]);
        $ada = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        $st = $pdo->prepare('SELECT tanggal, COUNT(*) FROM absensi WHERE YEAR(tanggal)=? GROUP BY tanggal'); $st->execute([$y]);
        $absen = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        $rows = [];
        foreach ($daftar as $tgl => $nama) $rows[] = ['tanggal' => $tgl, 'tgl' => tgl_indo($tgl), 'hari' => hari($tgl), 'nama' => $nama,
            'minggu' => is_minggu($tgl), 'ada' => isset($ada[$tgl]), 'absen' => (int)($absen[$tgl] ?? 0), 'cuti' => stripos($nama, 'cuti bersama') !== false];
        json_out(true, '', ['rows' => $rows]);

    case 'libur_import':   // simpan tanggal yang dicentang; yang sudah ada tidak ditimpa
        $y = (int)$p('tahun');
        $pilih = $_POST['libur'] ?? [];
        if (!is_array($pilih) || !$pilih) json_out(false, 'Tidak ada tanggal yang dipilih.');
        $ins = $pdo->prepare('INSERT IGNORE INTO hari_libur (tanggal, keterangan) VALUES (?,?)');
        $n = 0;
        foreach ($pilih as $tgl => $ket) {
            $ket = mb_substr(trim((string)$ket), 0, 150);
            if (!$validTgl($tgl) || (int)substr($tgl, 0, 4) !== $y || is_minggu($tgl) || $ket === '') continue;
            $ins->execute([$tgl, $ket]);
            $n += $ins->rowCount();
        }
        json_out(true, "$n hari libur $y ditambahkan.");

    case 'libur_delete':
        $pdo->prepare('DELETE FROM hari_libur WHERE tanggal=?')->execute([$p('tanggal')]);
        json_out(true, 'Hari libur dihapus.');

    // ---------------- PENGGAJIAN ----------------
    case 'gaji_proses':
        $y = (int)$p('tahun'); $m = (int)$p('bulan');
        $st = $pdo->prepare('SELECT * FROM art WHERE id=?'); $st->execute([(int)$p('art_id')]);
        if (!$art = $st->fetch()) json_out(false, 'ART tidak ditemukan.');
        $g = hitung_gaji($art, $y, $m);
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO penggajian (art_id, tahun, bulan, hari_kerja, hadir, izin, sakit, alpa, cuti, masuk_libur, menit_telat, menit_lembur,
            gaji_pokok, potongan_absen, potongan_telat, uang_lembur, uang_libur, total_bonus, total_bon, gaji_bersih, tanggal_bayar, catatan)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
            $art['id'], $y, $m, $g['hari_kerja'], $g['hadir'], $g['izin'], $g['sakit'], $g['alpa'], $g['cuti'], $g['masuk_libur'], $g['menit_telat'], $g['menit_lembur'],
            $g['gaji_pokok'], $g['potongan_absen'], $g['potongan_telat'], $g['uang_lembur'], $g['uang_libur'], $g['total_bonus'], $g['total_bon'], $g['gaji_bersih'],
            $validTgl($p('tanggal_bayar')) ? $p('tanggal_bayar') : date('Y-m-d'), $p('catatan')]);
        $gid = $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO bon_bayar (bon_id, penggajian_id, jumlah, sisa) VALUES (?,?,?,?)');
        foreach ($g['bon'] as $b) $ins->execute([$b['id'], $gid, $b['potong'], $b['sisa_setelah']]);
        $ids = array_column($g['bonus'], 'id');
        if ($ids) $pdo->prepare('UPDATE bonus SET penggajian_id=? WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')')->execute([$gid]);
        $pdo->commit();
        json_out(true, "Gaji {$art['nama']} dibayar: " . rupiah($g['gaji_bersih']), ['id' => $gid]);

    case 'gaji_batal':
        $st = $pdo->prepare('SELECT * FROM penggajian WHERE id=?'); $st->execute([(int)$p('id')]);
        if (!$pg = $st->fetch()) json_out(false, 'Data penggajian tidak ditemukan.');
        $st = $pdo->prepare('SELECT COUNT(*) FROM penggajian WHERE art_id=? AND (tahun*12+bulan) > ?');
        $st->execute([$pg['art_id'], $pg['tahun'] * 12 + $pg['bulan']]);
        if ($st->fetchColumn()) json_out(false, 'Ada penggajian bulan sesudahnya. Batalkan dari bulan terakhir dulu.');
        $pdo->prepare('DELETE FROM penggajian WHERE id=?')->execute([$pg['id']]);   // potongan bon terhapus, bonus kembali "belum"
        json_out(true, 'Penggajian dibatalkan. Potongan bon & bonus dikembalikan.');

    // ---------------- PENGATURAN ----------------
    case 'setting_save':
        $keys = ['nama_rumah', 'jam_berangkat', 'jam_pulang', 'jam_berangkat_jumat', 'jam_pulang_jumat', 'jam_berangkat_sabtu', 'jam_pulang_sabtu',
                 'toleransi_telat', 'potongan_telat_menit', 'tarif_lembur_jam', 'jatah_cuti', 'upah_libur'];
        $st = $pdo->prepare('REPLACE INTO pengaturan (kunci, nilai) VALUES (?,?)');
        foreach ($keys as $k) {
            $v = in_array($k, ['potongan_telat_menit', 'tarif_lembur_jam', 'toleransi_telat', 'jatah_cuti', 'upah_libur']) ? (string)$angka($k) : $p($k);
            $st->execute([$k, $v]);
        }
        $st->execute(['sakit_dibayar', isset($_POST['sakit_dibayar']) ? '1' : '0']);
        $pdo->exec("DELETE FROM pengaturan WHERE kunci IN ('jam_berangkat_jumsab', 'jam_pulang_jumsab')");   // kunci lama gabungan, sudah diganti Jumat & Sabtu
        json_out(true, 'Pengaturan disimpan.');

    case 'password_save':
        if (strlen($p('baru')) < 6) json_out(false, 'Password baru minimal 6 karakter.');
        if ($p('baru') === PASSWORD_BAWAAN) json_out(false, 'Jangan pakai password bawaan ' . PASSWORD_BAWAAN . '.');
        $st = $pdo->prepare('SELECT password FROM users WHERE id=?'); $st->execute([$_SESSION['user']['id']]);
        if (!password_verify($p('lama'), $st->fetchColumn())) json_out(false, 'Password lama salah.');
        $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($p('baru'), PASSWORD_DEFAULT), $_SESSION['user']['id']]);
        $GLOBALS['artpayroll_audit']['account_event'] = 'password diperbarui';
        lupakan_login((int)$_SESSION['user']['id']);   // simpan login di perangkat lain tidak berlaku lagi
        unset($_SESSION['wajib_ganti']);
        json_out(true, 'Password berhasil diganti.');

    // ---------------- BACKUP ----------------
    case 'backup_pulihkan':   // ganti SEMUA data dengan isi file backup JSON (hanya tabel & kolom yang dikenal)
        if (strtoupper($p('konfirmasi')) !== 'PULIHKAN') json_out(false, 'Konfirmasi tidak sesuai. Ketik PULIHKAN.');
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) json_out(false, 'File backup gagal diunggah.');
        $b = json_decode((string)file_get_contents($f['tmp_name']), true);
        if (!is_array($b) || ($b['app'] ?? '') !== 'gaji-art' || !is_array($b['tabel'] ?? null)) json_out(false, 'File ini bukan backup Gaji ART.');
        foreach (BACKUP_WAJIB as $t) if (!is_array($b['tabel'][$t] ?? null)) json_out(false, "File backup tidak lengkap (tabel $t tidak ada).");
        if (!$b['tabel']['users']) json_out(false, 'Backup tidak berisi pengguna. Dibatalkan supaya Anda tidak terkunci.');

        $tabel = array_filter(BACKUP_TABEL, 'tabel_ada');
        $pdo->beginTransaction();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach (array_reverse($tabel) as $t) $pdo->exec("DELETE FROM `$t`");
            if (tabel_ada('user_tokens')) $pdo->exec('DELETE FROM user_tokens');   // simpan login lama tidak berlaku lagi
            $n = 0;
            foreach ($tabel as $t) {
                $kolom = array_flip(array_column($pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(), 'Field'));
                foreach ($b['tabel'][$t] ?? [] as $row) {
                    $row = array_intersect_key((array)$row, $kolom);   // kolom tak dikenal diabaikan
                    if (!$row) continue;
                    $pdo->prepare("INSERT INTO `$t` (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')
                        ->execute(array_values($row));
                    $n++;
                }
            }
            $pdo->commit();
        } finally {
            if ($pdo->inTransaction()) $pdo->rollBack();   // gagal di tengah: semua dibatalkan, data lama utuh
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
        unset($_SESSION['skema_ok']);
        session_destroy();   // username & password ikut dipulihkan dari backup: wajib login ulang
        $tgl = strtotime($b['dibuat'] ?? '') ?: null;
        json_out(true, 'Data dipulihkan dari backup' . ($tgl ? ' ' . tgl_indo(date('Y-m-d', $tgl)) . date(' H:i', $tgl) : '') . " ($n baris). Silakan login ulang.");

    // ---------------- KODE PEMULIHAN PASSWORD ----------------
    case 'kode_pulih_buat':
        $uid = (int)$_SESSION['user']['id'];
        $st = $pdo->prepare('SELECT password FROM users WHERE id=?'); $st->execute([$uid]);
        if (!password_verify($p('password'), (string)$st->fetchColumn())) json_out(false, 'Password salah.');
        $huruf = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        for ($kode = '', $i = 0; $i < 16; $i++) $kode .= $huruf[random_int(0, strlen($huruf) - 1)];
        $pdo->prepare('REPLACE INTO pengaturan (kunci, nilai) VALUES (?,?)')
            ->execute(["kode_pulih_$uid", json_encode(['h' => password_hash($kode, PASSWORD_DEFAULT), 't' => date('Y-m-d')])]);
        $GLOBALS['artpayroll_audit']['account_event'] = 'kode pemulihan dibuat';
        json_out(true, 'Kode pemulihan dibuat.', ['kode' => implode('-', str_split($kode, 4))]);

    default:
        json_out(false, 'Aksi tidak dikenal.');
    }
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($ex->getCode() == 23000 && ($_POST['action'] ?? '') === 'gaji_proses') json_out(false, 'Gaji periode ini sudah diproses.');
    error_log(sprintf('ArtPayroll database error: action=%s user_id=%s error=%s at %s:%d', (string)($_POST['action'] ?? 'unknown'), (string)($_SESSION['user']['id'] ?? 'unknown'), $ex->getMessage(), basename($ex->getFile()), $ex->getLine()));
    json_out(false, 'Terjadi kesalahan database. Silakan coba lagi atau hubungi administrator.');
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log(sprintf('ArtPayroll application error: action=%s user_id=%s error=%s at %s:%d', (string)($_POST['action'] ?? 'unknown'), (string)($_SESSION['user']['id'] ?? 'unknown'), $ex->getMessage(), basename($ex->getFile()), $ex->getLine()));
    json_out(false, 'Terjadi kesalahan aplikasi. Silakan coba lagi atau hubungi administrator.');
}
