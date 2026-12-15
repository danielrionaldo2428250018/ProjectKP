<?php
// Deployment helper: fingerprint original columns without writing to the database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 4 || !in_array($argv[1], ['save', 'verify'], true)) {
    fwrite(STDERR, "Penggunaan: php production_data_check.php save|verify config.php baseline.json\n");
    exit(1);
}
try {
    $config = require $argv[2];
    if (($config['DB_NAME'] ?? '') !== 'absensi_toko') throw new RuntimeException('Database bukan absensi_toko.');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($config['DB_HOST'], $config['DB_USER'], $config['DB_PASSWORD'], $config['DB_NAME'], (int) $config['DB_PORT']);
    $db->set_charset('utf8mb4');
    $db->query("SET time_zone = '+00:00'");
    if ($db->query('SELECT DATABASE()')->fetch_row()[0] !== 'absensi_toko') throw new RuntimeException('Database aktual salah.');
    $saved = $argv[1] === 'verify' ? json_decode(file_get_contents($argv[3]), true, 512, JSON_THROW_ON_ERROR) : [];
    $result = [];
    $db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT);
    foreach (['users', 'absensi', 'hari_libur', 'devices', 'device_users', 'attendance_logs', 'audit_logs', 'attendance_outside', 'attendance_evidence', 'work_schedules', 'attendance_reminders'] as $table) {
        if($argv[1]==='verify' && !isset($saved[$table]))continue;
        if($argv[1]==='save' && !$db->query("SHOW TABLES LIKE '$table'")->num_rows)continue;
        $columns = $argv[1] === 'verify' ? ($saved[$table]['columns'] ?? []) : array_column($db->query("SHOW COLUMNS FROM `$table`")->fetch_all(MYSQLI_ASSOC), 'Field');
        if (!$columns) throw new RuntimeException('Baseline kolom tidak tersedia: ' . $table);
        $quoted = array_map(static function ($column) {
            if (!is_string($column) || !preg_match('/^[A-Za-z0-9_]+$/D', $column)) throw new RuntimeException('Nama kolom tidak valid.');
            return '`' . $column . '`';
        }, $columns);
        $rows = $db->query('SELECT ' . implode(',', $quoted) . " FROM `$table`");
        $hashes = [];
        while ($row = $rows->fetch_row()) $hashes[] = hash('sha256', serialize($row));
        sort($hashes, SORT_STRING);
        $result[$table] = ['columns' => $columns, 'count' => count($hashes), 'sha256' => hash('sha256', implode("\n", $hashes))];
        if ($argv[1] === 'verify' && $result[$table] !== $saved[$table]) throw new RuntimeException('Data asli berubah pada tabel ' . $table . '. Pemeliharaan harus tetap aktif.');
        echo '[OK] ' . $table . ': ' . count($hashes) . ' baris' . ($argv[1] === 'verify' ? ', semua nilai kolom asli sama.' : ', sidik data disimpan.') . PHP_EOL;
    }
    $db->commit();
    if ($argv[1] === 'save') {
        $handle = fopen($argv[3], 'x');
        if (!$handle) throw new RuntimeException('Baseline sudah ada atau tidak dapat dibuat.');
        try {
            $json = json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
            if (fwrite($handle, $json) !== strlen($json)) throw new RuntimeException('Baseline tidak tersimpan lengkap.');
        } finally { fclose($handle); }
        chmod($argv[3], 0600);
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Pemeriksaan data gagal: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
