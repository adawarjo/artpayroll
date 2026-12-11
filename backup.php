<?php
/** Unduh backup semua data sebagai JSON. Pemulihan lewat api.php (aksi backup_pulihkan). */
require 'config.php';
require_login();

$out = ['app' => 'gaji-art', 'versi' => 1, 'dibuat' => date('c'), 'oleh' => $_SESSION['user']['nama'], 'tabel' => []];
foreach (BACKUP_TABEL as $t) if (tabel_ada($t)) $out['tabel'][$t] = db()->query("SELECT * FROM `$t`")->fetchAll();

header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="backup-gaji-art-' . date('Y-m-d-His') . '.json"');
header('Cache-Control: no-store');
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
