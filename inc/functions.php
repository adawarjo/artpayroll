<?php
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rupiah($n): string { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }

function settings(): array {
    static $s = null;
    if ($s === null) {
        $s = db()->query('SELECT kunci, nilai FROM pengaturan')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $s;
}
function setting(string $k, $default = '') { return settings()[$k] ?? $default; }

function require_login(): void {
    if (empty($_SESSION['user'])) { header('Location: login.php'); exit; }
}

/** Password akun bawaan di database.sql: login dengan ini wajib ganti password dulu ($_SESSION['wajib_ganti']) */
const PASSWORD_BAWAAN = 'admin123';

// ---------- Simpan login (cookie "ingat saya") ----------
const INGAT_COOKIE = 'gaji_ingat';
const INGAT_HARI   = 30;

function set_cookie_ingat(string $nilai, int $expires): void {
    setcookie(INGAT_COOKIE, $nilai, [
        'expires' => $expires, 'path' => rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/',
        'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
}

/** Buat token simpan login: cookie berisi selector:validator, database hanya menyimpan hash validator */
function ingat_login(int $userId): void {
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + INGAT_HARI * 86400;
    try {
        db()->prepare('DELETE FROM user_tokens WHERE expires < ?')->execute([date('Y-m-d H:i:s')]);
        db()->prepare('INSERT INTO user_tokens (user_id, selector, validator_hash, expires) VALUES (?,?,?,?)')
            ->execute([$userId, $selector, hash('sha256', $validator), date('Y-m-d H:i:s', $expires)]);
    } catch (PDOException $e) { return; }   // tabel belum ada (database belum di-upgrade): login tetap jalan
    set_cookie_ingat("$selector:$validator", $expires);
}

/** Login otomatis dari cookie simpan login bila sesi sudah habis */
function login_dari_cookie(): void {
    if (!empty($_SESSION['user']) || empty($_COOKIE[INGAT_COOKIE])) return;
    [$selector, $validator] = explode(':', (string)$_COOKIE[INGAT_COOKIE], 2) + ['', ''];
    try {
        $st = db()->prepare('SELECT t.validator_hash, t.expires, u.id, u.nama FROM user_tokens t JOIN users u ON u.id=t.user_id WHERE t.selector=?');
        $st->execute([$selector]);
        $r = $st->fetch();
    } catch (PDOException $e) { $r = null; }
    if (!$r || strtotime($r['expires']) < time() || !hash_equals($r['validator_hash'], hash('sha256', $validator))) {
        set_cookie_ingat('', 1);
        return;
    }
    session_regenerate_id(true);
    unset($_SESSION['csrf']);   // token baru setelah login
    $_SESSION['user'] = ['id' => $r['id'], 'nama' => $r['nama']];
}

/** Hapus token simpan login. $semuaKecualiIni: hapus token user di perangkat lain (setelah ganti password) */
function lupakan_login(?int $semuaKecualiIni = null): void {
    $selector = explode(':', (string)($_COOKIE[INGAT_COOKIE] ?? ''))[0];
    try {
        if ($semuaKecualiIni) db()->prepare('DELETE FROM user_tokens WHERE user_id=? AND selector<>?')->execute([$semuaKecualiIni, $selector]);
        elseif ($selector !== '') db()->prepare('DELETE FROM user_tokens WHERE selector=?')->execute([$selector]);
    } catch (PDOException $e) {}
    if (!$semuaKecualiIni) set_cookie_ingat('', 1);
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

/** Request POST sah: berasal dari situs ini (Origin / Sec-Fetch-Site) dan membawa token CSRF sesi */
function csrf_valid(): bool {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return false;
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') return false;
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        $host = preg_replace('#^[a-z]+://#i', '', $origin);   // Origin "null" (iframe sandbox dll.) ikut ditolak
        if (!in_array($host, [$_SERVER['HTTP_HOST'] ?? '', $_SERVER['HTTP_X_FORWARDED_HOST'] ?? ''], true)) return false;
    }
    return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
}

const NAMA_BULAN = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
const BADGE_STATUS = ['hadir'=>'success','izin'=>'info','sakit'=>'warning','alpa'=>'danger','cuti'=>'primary'];
const NAMA_HARI  = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];

function hari(string $tgl): string { return NAMA_HARI[(int)date('w', strtotime($tgl))]; }
function tgl_indo(string $tgl): string {
    $t = strtotime($tgl);
    return date('j', $t) . ' ' . NAMA_BULAN[(int)date('n', $t)] . ' ' . date('Y', $t);
}
function is_minggu(string $tgl): bool { return date('w', strtotime($tgl)) === '0'; }

/** Jam kerja [berangkat, pulang] per kelompok hari: 'biasa' (Senin–Kamis), 'jumat', 'sabtu'.
 *  Jumat / Sabtu yang belum disimpan terpisah memakai kunci lama gabungan Jumat & Sabtu (_jumsab). */
function jam_hari(string $hari): array {
    if ($hari === 'biasa') return [setting('jam_berangkat') ?: '06:30', setting('jam_pulang') ?: '17:00'];
    return [setting("jam_berangkat_$hari") ?: setting('jam_berangkat_jumsab') ?: '07:30',
            setting("jam_pulang_$hari") ?: setting('jam_pulang_jumsab') ?: '13:00'];
}

/** Jam kerja [berangkat, pulang] untuk tanggal tertentu */
function jam_kerja(string $tgl): array {
    return jam_hari(['5' => 'jumat', '6' => 'sabtu'][date('w', strtotime($tgl))] ?? 'biasa');
}

/** Daftar hari libur nasional dalam satu bulan: ['Y-m-d' => keterangan] */
function libur_bulan(int $y, int $m): array {
    static $cache = [];
    $k = "$y-$m";
    if (!isset($cache[$k])) {
        $st = db()->prepare('SELECT tanggal, keterangan FROM hari_libur WHERE YEAR(tanggal)=? AND MONTH(tanggal)=?');
        $st->execute([$y, $m]);
        $cache[$k] = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $cache[$k];
}

/** Nama libur bila tanggal adalah Minggu / libur nasional, selain itu null */
function libur(string $tgl): ?string {
    if (is_minggu($tgl)) return 'Minggu';
    $t = strtotime($tgl);
    return libur_bulan((int)date('Y', $t), (int)date('n', $t))[$tgl] ?? null;
}

// ---------- Hari libur otomatis dari kalender Google "Hari Libur di Indonesia" ----------
const LIBUR_ICS = 'https://calendar.google.com/calendar/ical/id.indonesian%23holiday%40group.v.calendar.google.com/public/basic.ics';

/** Hari libur nasional + cuti bersama satu tahun dari internet: ['Y-m-d' => nama]. Null bila gagal diambil. */
function libur_online(int $tahun): ?array {
    if (function_exists('curl_init')) {
        $ch = curl_init(LIBUR_ICS);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => true]);
        $ics = curl_exec($ch);
    } else {
        $ics = @file_get_contents(LIBUR_ICS, false, stream_context_create(['http' => ['timeout' => 20]]));
    }
    if (!$ics || !str_contains($ics, 'BEGIN:VCALENDAR')) return null;
    $ics = preg_replace("/\r?\n[ \t]/", '', $ics);   // gabungkan baris lanjutan (line folding iCalendar)
    preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $ev);
    $hasil = [];
    foreach ($ev[1] as $e) {
        if (!preg_match('/^DTSTART;VALUE=DATE:(\d{8})/m', $e, $mulai)) continue;
        preg_match('/^DESCRIPTION:(.*)$/m', $e, $desk);
        if (!preg_match('/hari libur nasional|public holiday/i', $desk[1] ?? '')) continue;   // "Perayaan" (mis. Hari Kartini) bukan libur
        preg_match('/^SUMMARY:(.*)$/m', $e, $s);
        $nama = trim(strtr($s[1] ?? '', ['\\,' => ',', '\\;' => ';', '\\n' => ' ', '\\\\' => '\\']));
        $ts = fn($ymd) => mktime(0, 0, 0, (int)substr($ymd, 4, 2), (int)substr($ymd, 6, 2), (int)substr($ymd, 0, 4));
        $akhir = preg_match('/^DTEND;VALUE=DATE:(\d{8})/m', $e, $m) ? $ts($m[1]) : $ts($mulai[1]) + 86400;
        for ($t = $ts($mulai[1]); $t < $akhir; $t += 86400) {   // acara beberapa hari = tiap tanggalnya
            if ((int)date('Y', $t) !== $tahun) continue;
            $tgl = date('Y-m-d', $t);
            $hasil[$tgl] = isset($hasil[$tgl]) && !str_contains($hasil[$tgl], $nama) ? "$hasil[$tgl] / $nama" : $nama;
        }
    }
    ksort($hasil);
    return $hasil;
}

/** Jumlah hari kerja (Senin–Sabtu, dikurangi libur nasional) dalam satu bulan */
function hari_kerja(int $y, int $m): int {
    $n = (int)date('t', mktime(0, 0, 0, $m, 1, $y));
    $c = 0;
    for ($d = 1; $d <= $n; $d++) if (!libur(sprintf('%04d-%02d-%02d', $y, $m, $d))) $c++;
    return $c;
}

/** Jumlah hari cuti yang sudah dipakai dalam satu tahun */
function cuti_terpakai(int $artId, int $tahun, ?string $kecualiTgl = null): int {
    $sql = "SELECT COUNT(*) FROM absensi WHERE art_id=? AND status='cuti' AND YEAR(tanggal)=?";
    $args = [$artId, $tahun];
    if ($kecualiTgl) { $sql .= ' AND tanggal<>?'; $args[] = $kecualiTgl; }
    $st = db()->prepare($sql);
    $st->execute($args);
    return (int)$st->fetchColumn();
}

/** Bon yang masih punya sisa, dengan kolom tambahan: terbayar, sisa */
function bon_berjalan(int $artId, ?string $sampai = null): array {
    $sql = 'SELECT x.*, x.jumlah - x.terbayar AS sisa FROM (
              SELECT b.*, (SELECT COALESCE(SUM(bb.jumlah),0) FROM bon_bayar bb WHERE bb.bon_id=b.id) AS terbayar
              FROM bon b WHERE b.art_id=?' . ($sampai ? ' AND b.tanggal<=?' : '') . '
            ) x WHERE x.jumlah - x.terbayar > 0 ORDER BY x.tanggal, x.id';
    $st = db()->prepare($sql);
    $st->execute($sampai ? [$artId, $sampai] : [$artId]);
    return $st->fetchAll();
}

function menit(string $jam): int { [$h, $i] = explode(':', $jam); return (int)$h * 60 + (int)$i; }

/** Hitung rincian gaji satu ART untuk periode bulan tertentu */
function hitung_gaji(array $art, int $y, int $m): array {
    $awal  = sprintf('%04d-%02d-01', $y, $m);
    $akhir = date('Y-m-t', strtotime($awal));

    $q = db()->prepare('SELECT * FROM absensi WHERE art_id=? AND tanggal BETWEEN ? AND ?');
    $q->execute([$art['id'], $awal, $akhir]);

    $cnt = ['hadir'=>0, 'izin'=>0, 'sakit'=>0, 'alpa'=>0, 'cuti'=>0];
    $telat = 0; $lembur = 0; $masukLibur = 0;
    $tol = (int)setting('toleransi_telat', 0);

    foreach ($q->fetchAll() as $a) {
        if (libur($a['tanggal'])) {                       // masuk di hari Minggu / libur nasional
            if ($a['status'] === 'hadir') $masukLibur++;
            continue;
        }
        $cnt[$a['status']]++;
        if ($a['status'] !== 'hadir') continue;
        [$jb, $jp] = array_map('menit', jam_kerja($a['tanggal']));
        if ($a['jam_berangkat'] && menit($a['jam_berangkat']) > $jb + $tol) $telat += menit($a['jam_berangkat']) - $jb;
        if ($a['jam_pulang'] && menit($a['jam_pulang']) > $jp) $lembur += menit($a['jam_pulang']) - $jp;
    }

    $hk = hari_kerja($y, $m);
    $potAbsen = 0;
    if ($art['tipe_gaji'] === 'harian') {
        $upahHarian = (float)$art['gaji_pokok'];
        $gajiPokok = ($cnt['hadir'] + $cnt['cuti']) * $upahHarian;      // cuti tetap dibayar
    } else {
        $gajiPokok = (float)$art['gaji_pokok'];
        $upahHarian = $gajiPokok / max($hk, 1);
        $tidakHadir = $cnt['alpa'] + $cnt['izin'] + (setting('sakit_dibayar', '1') == '1' ? 0 : $cnt['sakit']);
        $potAbsen = round($tidakHadir * $upahHarian);
    }
    $potTelat = $telat * (float)setting('potongan_telat_menit', 0);
    $uangLembur = round($lembur / 60 * (float)setting('tarif_lembur_jam', 0));
    $tarifLibur = (float)setting('upah_libur', 0) ?: $upahHarian;
    $uangLibur = round($masukLibur * $tarifLibur);

    // Bon: potong cicilan (atau sisa penuh bila tanpa cicilan)
    $bon = [];
    foreach (bon_berjalan($art['id'], $akhir) as $b) {
        $b['potong'] = $b['cicilan'] > 0 ? min($b['cicilan'], $b['sisa']) : $b['sisa'];
        $b['sisa_setelah'] = $b['sisa'] - $b['potong'];
        $bon[] = $b;
    }
    $qs = db()->prepare('SELECT * FROM bonus WHERE art_id=? AND penggajian_id IS NULL AND tanggal<=? ORDER BY tanggal');
    $qs->execute([$art['id'], $akhir]); $bonus = $qs->fetchAll();

    $totalBon = array_sum(array_column($bon, 'potong'));
    $totalBonus = array_sum(array_column($bonus, 'jumlah'));

    return [
        'hari_kerja' => $hk] + $cnt + [
        'masuk_libur' => $masukLibur, 'uang_libur' => $uangLibur,
        'menit_telat' => $telat, 'menit_lembur' => $lembur,
        'gaji_pokok' => $gajiPokok, 'potongan_absen' => $potAbsen,
        'potongan_telat' => $potTelat, 'uang_lembur' => $uangLembur,
        'total_bonus' => $totalBonus, 'total_bon' => $totalBon,
        'bon' => $bon, 'bonus' => $bonus,
        'gaji_bersih' => $gajiPokok - $potAbsen - $potTelat + $uangLembur + $uangLibur + $totalBonus - $totalBon,
    ];
}

// ---------- Backup ----------
/** Tabel yang dibackup, urut aman untuk foreign key (induk dulu). user_tokens sengaja tidak ikut. */
const BACKUP_TABEL = ['users', 'pengaturan', 'art', 'hari_libur', 'penggajian', 'absensi', 'bon', 'bon_bayar', 'bonus'];
const BACKUP_WAJIB = ['users', 'pengaturan', 'art', 'penggajian', 'absensi', 'bon', 'bonus'];

function tabel_ada(string $t): bool {
    $st = db()->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $st->execute([$t]);
    return (bool)$st->fetchColumn();
}

// ---------- Kode pemulihan password (disimpan sebagai hash di tabel pengaturan) ----------
function kode_pulih(int $userId): ?array {
    $st = db()->prepare('SELECT nilai FROM pengaturan WHERE kunci=?');   // baca langsung, bukan cache settings()
    $st->execute(["kode_pulih_$userId"]);
    $v = json_decode((string)$st->fetchColumn(), true);
    return is_array($v) && !empty($v['h']) ? $v : null;   // ['h' => hash, 't' => tanggal dibuat]
}
function normal_kode(string $kode): string { return preg_replace('/[^A-Z0-9]/', '', strtoupper($kode)); }

/** Data satu slip gaji: penggajian + nama ART, bon yang dipotong, bonus yang dibayarkan */
function slip_data(int $id): ?array {
    $st = db()->prepare('SELECT p.*, a.nama, a.tipe_gaji, a.no_hp FROM penggajian p JOIN art a ON a.id=p.art_id WHERE p.id=?');
    $st->execute([$id]);
    if (!$p = $st->fetch()) return null;
    $bon = db()->prepare('SELECT b.tanggal, b.keterangan, b.cicilan, b.jumlah AS total, bb.jumlah, bb.sisa FROM bon_bayar bb JOIN bon b ON b.id=bb.bon_id WHERE bb.penggajian_id=? ORDER BY b.tanggal');
    $bon->execute([$id]);
    $bns = db()->prepare('SELECT * FROM bonus WHERE penggajian_id=? ORDER BY tanggal');
    $bns->execute([$id]);
    return ['p' => $p, 'bon' => $bon->fetchAll(), 'bonus' => $bns->fetchAll()];
}

/** Nomor HP Indonesia -> format wa.me (08xx / +628xx / 8xx -> 628xx). Kosong bila tidak valid. */
function nomor_wa(?string $hp): string {
    $n = preg_replace('/\D/', '', (string)$hp);
    if (str_starts_with($n, '0')) $n = '62' . substr($n, 1);
    elseif (str_starts_with($n, '8')) $n = '62' . $n;
    return strlen($n) >= 10 ? $n : '';
}

/** Link WhatsApp berisi ringkasan slip gaji (tanpa nomor = pilih kontak sendiri di WhatsApp) */
function wa_slip_url(array $d): string {
    ['p' => $p, 'bon' => $bon, 'bonus' => $bns] = $d;
    $baris = ['*SLIP GAJI*', setting('nama_rumah'), 'Periode ' . NAMA_BULAN[$p['bulan']] . ' ' . $p['tahun'], '', 'Nama: ' . $p['nama'],
        "Kehadiran: hadir {$p['hadir']} dari {$p['hari_kerja']} hari kerja" . ($p['cuti'] ? ", cuti {$p['cuti']}" : '') . ($p['izin'] ? ", izin {$p['izin']}" : '')
            . ($p['sakit'] ? ", sakit {$p['sakit']}" : '') . ($p['alpa'] ? ", alpa {$p['alpa']}" : ''), '',
        'Gaji pokok: ' . rupiah($p['gaji_pokok'])];
    if ($p['uang_lembur'] > 0) $baris[] = 'Lembur (' . round($p['menit_lembur'] / 60, 1) . ' jam): ' . rupiah($p['uang_lembur']);
    if ($p['uang_libur'] > 0) $baris[] = "Masuk hari libur ({$p['masuk_libur']} hari): " . rupiah($p['uang_libur']);
    foreach ($bns as $b) $baris[] = 'Bonus' . ($b['keterangan'] ? " {$b['keterangan']}" : '') . ': ' . rupiah($b['jumlah']);
    if ($p['potongan_absen'] > 0) $baris[] = 'Potongan tidak hadir: -' . rupiah($p['potongan_absen']);
    if ($p['potongan_telat'] > 0) $baris[] = "Potongan telat ({$p['menit_telat']} menit): -" . rupiah($p['potongan_telat']);
    foreach ($bon as $b) $baris[] = ($b['cicilan'] > 0 ? 'Cicilan bon' : 'Bon') . ($b['keterangan'] ? " {$b['keterangan']}" : '') . ': -' . rupiah($b['jumlah'])
        . ($b['sisa'] > 0 ? ' (sisa ' . rupiah($b['sisa']) . ')' : ' (lunas)');
    array_push($baris, '', '*Gaji diterima: ' . rupiah($p['gaji_bersih']) . '*', 'Dibayar: ' . tgl_indo($p['tanggal_bayar']));
    if ($p['catatan']) $baris[] = 'Catatan: ' . $p['catatan'];
    return 'https://wa.me/' . nomor_wa($p['no_hp']) . '?text=' . rawurlencode(implode("\n", $baris));
}

function json_out(bool $ok, string $msg, array $extra = []): void {
    header('Content-Type: application/json');
    echo json_encode(['ok' => $ok, 'msg' => $msg] + $extra);
    exit;
}

/** Cek apakah struktur database sudah versi terbaru. Mengembalikan daftar yang kurang. */
function cek_skema(): array {
    if (!empty($_SESSION['skema_ok'])) return [];
    $perlu = [
        ['bon_bayar', null], ['hari_libur', null], ['user_tokens', null],
        ['bon', 'cicilan'], ['penggajian', 'cuti'], ['penggajian', 'masuk_libur'], ['penggajian', 'uang_libur'],
    ];
    $kurang = [];
    $st = db()->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND (? IS NULL OR COLUMN_NAME=?)');
    foreach ($perlu as [$t, $c]) {
        $st->execute([$t, $c, $c]);
        if (!$st->fetchColumn()) $kurang[] = $c ? "$t.$c" : "tabel $t";
    }
    $enum = db()->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='absensi' AND COLUMN_NAME='status'")->fetchColumn();
    if ($enum && strpos($enum, "'cuti'") === false) $kurang[] = "status absensi 'cuti'";
    if (!$kurang) $_SESSION['skema_ok'] = 1;
    return $kurang;
}
