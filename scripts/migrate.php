<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/database.php';
$sql = file_get_contents(__DIR__ . '/../database/schema.sql');
foreach (explode(';', $sql) as $statement) if (trim($statement)) $conn->query($statement);
function add_column(string $table, string $column, string $definition): void {
    if (!row('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table, $column])) db("ALTER TABLE $table ADD COLUMN $column $definition");
}
add_column('users', 'foto', 'VARCHAR(255) DEFAULT NULL');
add_column('absensi', 'jam_masuk', 'TIME DEFAULT NULL');
add_column('absensi', 'jam_pulang', 'TIME DEFAULT NULL');
add_column('absensi', 'sumber', "VARCHAR(20) NOT NULL DEFAULT 'MANUAL'");
add_column('absensi', 'catatan', 'VARCHAR(255) DEFAULT NULL');
// Keep every original column/value. Copy legacy notes only into an empty new field.
if (row("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='absensi' AND COLUMN_NAME='keterangan'")) {
    db('UPDATE absensi SET catatan=keterangan WHERE catatan IS NULL AND keterangan IS NOT NULL');
}
add_column('hari_libur', 'status', "VARCHAR(10) NOT NULL DEFAULT 'libur'");
// Extend legacy ALPHA/kerja enums without replacing any original values.
foreach (['absensi'=>'ALPA', 'hari_libur'=>'aktif'] as $enumTable=>$option) {
$statusMeta = row("SELECT DATA_TYPE,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='status'", [$enumTable]);
if ($statusMeta && $statusMeta['DATA_TYPE'] === 'enum' && !str_contains($statusMeta['COLUMN_TYPE'], "'$option'")) {
    $type = substr($statusMeta['COLUMN_TYPE'], 0, -1) . ",'$option')";
    $nullable = $statusMeta['IS_NULLABLE'] === 'YES' ? 'NULL' : 'NOT NULL';
    // MariaDB reports enum defaults as quoted SQL literals, MySQL as raw strings.
    $default = '';
    if ($statusMeta['COLUMN_DEFAULT'] === 'NULL' && $statusMeta['IS_NULLABLE'] === 'YES') {
        $default = ' DEFAULT NULL';
    } elseif ($statusMeta['COLUMN_DEFAULT'] !== null) {
        $value = $statusMeta['COLUMN_DEFAULT'];
        if (str_starts_with($value, "'") && str_ends_with($value, "'")) $value = substr($value, 1, -1);
        $default = " DEFAULT '" . $conn->real_escape_string($value) . "'";
    }
    db("ALTER TABLE $enumTable MODIFY COLUMN status $type $nullable$default");
}
}
add_column('devices', 'last_sync_at', 'DATETIME DEFAULT NULL');
add_column('devices', 'last_sync_attempt', 'DATETIME DEFAULT NULL');
add_column('devices', 'last_sync_error', 'VARCHAR(255) DEFAULT NULL');
// Older installations often have narrower VARCHARs; only widen, never truncate.
foreach ([['users','nama',120],['users','username',80],['users','password',255],['users','foto',255],['hari_libur','keterangan',255]] as [$table,$column,$length]) {
    $meta = row('SELECT DATA_TYPE,CHARACTER_MAXIMUM_LENGTH,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table,$column]);
    if ($meta && in_array($meta['DATA_TYPE'], ['varchar','char'], true) && (int)$meta['CHARACTER_MAXIMUM_LENGTH'] < $length) {
        $nullable = $meta['IS_NULLABLE'] === 'YES' ? 'NULL' : 'NOT NULL';
        db("ALTER TABLE $table MODIFY COLUMN $column VARCHAR($length) $nullable");
    }
}
foreach (['users','absensi','hari_libur'] as $table) {
    $meta = row('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
    if (strtoupper($meta['ENGINE']) !== 'INNODB') db("ALTER TABLE $table ENGINE=InnoDB");
}
foreach ([
    ['absensi', 'uq_absensi_user_date', 'user_id,tanggal'],
    ['users', 'uq_users_username', 'username'],
    ['hari_libur', 'uq_holiday_date', 'tanggal']
] as [$table, $index, $columns]) {
    $existing = rows("SHOW INDEX FROM $table");
    $groups = [];
    foreach ($existing as $item) if (!$item['Non_unique']) $groups[$item['Key_name']][(int)$item['Seq_in_index']] = $item['Column_name'];
    $found = false;
    foreach ($groups as $group) { ksort($group); if (implode(',', $group) === $columns) $found = true; }
    if (!$found) {
        if (row("SELECT $columns,COUNT(*) AS n FROM $table GROUP BY $columns HAVING COUNT(*)>1 LIMIT 1")) throw new RuntimeException("Duplikat pada $table ($columns). Cadangkan dan rapikan data tersebut lalu jalankan migrasi lagi; tidak ada data dihapus otomatis.");
        db("ALTER TABLE $table ADD UNIQUE KEY $index ($columns)");
    }
}
echo "Migrasi selesai. Data lama dipertahankan.\n";
