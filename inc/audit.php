<?php
/** Snapshot perubahan API dan simpan ke audit_log saat respons API selesai. */
function audit_daftar(PDO $pdo, array $tables): array {
    $primary = ['art'=>'id', 'absensi'=>'id', 'bon'=>'id', 'bon_bayar'=>'id', 'bonus'=>'id',
        'hari_libur'=>'tanggal', 'penggajian'=>'id', 'pengaturan'=>'kunci'];
    $rows = [];
    foreach ($primary as $table => $pk) {
        if (!in_array($table, $tables, true)) continue;
        try {
            $sql = "SELECT * FROM `$table`" . ($table === 'pengaturan' ? " WHERE kunci NOT LIKE 'kode_pulih_%'" : '');
            foreach ($pdo->query($sql)->fetchAll() as $row) $rows[$table][(string)$row[$pk]] = $row;
        } catch (PDOException $e) {
            $rows[$table] = [];
        }
    }
    return $rows;
}

function audit_mulai(PDO $pdo, string $action, array $user): void {
    $monitor = [
        'art_save'=>['art'], 'art_delete'=>['art','absensi','bon','bon_bayar','bonus','penggajian'], 'art_aktif'=>['art'],
        'absensi_save'=>['absensi'], 'absensi_bulan_hadir'=>['absensi'], 'absensi_kosongkan_bulan'=>['absensi'],
        'bon_save'=>['bon'], 'bon_delete'=>['bon','bon_bayar'], 'bonus_save'=>['bonus'], 'bonus_delete'=>['bonus'],
        'libur_save'=>['hari_libur'], 'libur_import'=>['hari_libur'], 'libur_delete'=>['hari_libur'],
        'gaji_proses'=>['penggajian','bon_bayar','bonus'], 'gaji_batal'=>['penggajian','bon_bayar','bonus'],
        'setting_save'=>['pengaturan'], 'password_save'=>[], 'kode_pulih_buat'=>[],
        'backup_pulihkan'=>['art','absensi','bon','bon_bayar','bonus','hari_libur','penggajian','pengaturan'],
    ];
    if (!array_key_exists($action, $monitor)) return;
    try {
        $ada = $pdo->query("SHOW TABLES LIKE 'audit_log'")->fetchColumn();
        if (!$ada) return;
        $GLOBALS['artpayroll_audit'] = [
            'pdo' => $pdo,
            'tables' => $monitor[$action],
            'before' => audit_daftar($pdo, $monitor[$action]),
            'action' => $action,
            'actor_id' => (int)($user['id'] ?? 0),
            'actor_name' => (string)($user['nama'] ?? 'Pengguna'),
        ];
        register_shutdown_function('audit_simpan');
    } catch (Throwable $e) {
        error_log('ArtPayroll audit snapshot failed: ' . $e->getMessage());
    }
}

function audit_simpan(): void {
    $ctx = $GLOBALS['artpayroll_audit'] ?? null;
    if (!$ctx) return;
    unset($GLOBALS['artpayroll_audit']);
    try {
        $after = audit_daftar($ctx['pdo'], $ctx['tables']);
        $primary = ['art'=>'id', 'absensi'=>'id', 'bon'=>'id', 'bon_bayar'=>'id', 'bonus'=>'id',
            'hari_libur'=>'tanggal', 'penggajian'=>'id', 'pengaturan'=>'kunci'];
        $ins = $ctx['pdo']->prepare('INSERT INTO audit_log (actor_id, actor_name, action, entity, record_id, operation, old_data, new_data) VALUES (?,?,?,?,?,?,?,?)');
        $encode = fn($data) => $data === null ? null : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        foreach ($primary as $table => $pk) {
            if (!in_array($table, $ctx['tables'], true)) continue;
            $oldRows = $ctx['before'][$table] ?? [];
            $newRows = $after[$table] ?? [];
            foreach (array_unique(array_merge(array_keys($oldRows), array_keys($newRows))) as $key) {
                $old = $oldRows[$key] ?? null; $new = $newRows[$key] ?? null;
                if ($old === $new) continue;
                $operation = $old === null ? 'buat' : ($new === null ? 'hapus' : 'ubah');
                $ins->execute([$ctx['actor_id'] ?: null, $ctx['actor_name'], $ctx['action'], $table, (string)$key, $operation, $encode($old), $encode($new)]);
            }
        }
        if (!empty($ctx['account_event'])) {
            $ins->execute([$ctx['actor_id'] ?: null, $ctx['actor_name'], $ctx['action'], 'akun', (string)$ctx['actor_id'], 'ubah', null,
                json_encode(['status' => $ctx['account_event']], JSON_UNESCAPED_UNICODE)]);
        }
    } catch (Throwable $e) {
        error_log('ArtPayroll audit log write failed: ' . $e->getMessage());
    }
}
