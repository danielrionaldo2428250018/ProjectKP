<?php
// Relasi tabel (foreign key) yang aman untuk database berisi data.
// Cek:  php scripts/migrate_relations.php
// Terapkan: php scripts/migrate_relations.php --apply
// Cetak SQL: php scripts/migrate_relations.php --print-sql
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$apply = in_array('--apply', $argv, true);
$print = in_array('--print-sql', $argv, true);

$relations = [
    ['name'=>'fk_absensi_user','table'=>'absensi','column'=>'user_id','ref'=>'users','ref_column'=>'id','on_update'=>'CASCADE','on_delete'=>'RESTRICT'],
    ['name'=>'fk_absensi_log','table'=>'absensi','column'=>'masuk_log_id','ref'=>'attendance_logs','ref_column'=>'id','on_update'=>'CASCADE','on_delete'=>'SET NULL'],
    ['name'=>'fk_device_users_device','table'=>'device_users','column'=>'device_id','ref'=>'devices','ref_column'=>'id','on_update'=>'CASCADE','on_delete'=>'RESTRICT'],
    ['name'=>'fk_device_users_user','table'=>'device_users','column'=>'user_id','ref'=>'users','ref_column'=>'id','on_update'=>'CASCADE','on_delete'=>'RESTRICT'],
    ['name'=>'fk_logs_device','table'=>'attendance_logs','column'=>'device_id','ref'=>'devices','ref_column'=>'id','on_update'=>'CASCADE','on_delete'=>'RESTRICT'],
    ['name'=>'fk_logs_user','table'=>'attendance_logs','column'=>'user_id','ref'=>'users','ref_column'=>'id','on_update'=>'CASCADE','on_delete'=>'SET NULL'],
    ['name'=>'fk_outside_attendance','table'=>'attendance_outside','column'=>'attendance_id','ref'=>'absensi','ref_column'=>'id','on_update'=>'CASCADE','on_delete'=>'CASCADE'],
    ['name'=>'fk_outside_user','table'=>'attendance_outside','column'=>'user_id','ref'=>'users','ref_column'=>'id','on_update'=>'CASCADE','on_delete'=>'RESTRICT'],
    ['name'=>'fk_evidence_outside','table'=>'attendance_evidence','column'=>'outside_id','ref'=>'attendance_outside','ref_column'=>'id','on_update'=>'CASCADE','on_delete'=>'CASCADE'],
];

function relation_sql(array $relation): string {
    return 'ALTER TABLE `'.$relation['table'].'` ADD CONSTRAINT `'.$relation['name'].'` FOREIGN KEY (`'.$relation['column'].'`)'
        .' REFERENCES `'.$relation['ref'].'` (`'.$relation['ref_column'].'`)'
        .' ON UPDATE '.$relation['on_update'].' ON DELETE '.$relation['on_delete'];
}

if ($print) {
    echo "-- Relasi tabel sistem Hadir (foreign key).\n";
    echo "-- Dihasilkan dari scripts/migrate_relations.php --print-sql.\n";
    echo "-- Gunakan scripts/migrate_relations.php --apply agar data yatim diperiksa lebih dahulu.\n\n";
    foreach ($relations as $relation) echo relation_sql($relation).";\n";
    exit(0);
}

require __DIR__.'/../config/database.php';

function table_exists(string $table): bool {
    return (bool) row('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
}
function column_exists(string $table,string $column): bool {
    return (bool) row('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$column]);
}
function relation_exists(string $table,string $name): bool {
    return (bool) row('SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME=? AND CONSTRAINT_TYPE=?',[$table,$name,'FOREIGN KEY']);
}
function orphan_count(array $relation): int {
    $sql='SELECT COUNT(*) n FROM `'.$relation['table'].'` t LEFT JOIN `'.$relation['ref'].'` p'
        .' ON p.`'.$relation['ref_column'].'`=t.`'.$relation['column'].'`'
        .' WHERE t.`'.$relation['column'].'` IS NOT NULL AND p.`'.$relation['ref_column'].'` IS NULL';
    return (int) (row($sql)['n'] ?? 0);
}

echo $apply ? "Menerapkan relasi tabel.\n\n" : "Mode pemeriksaan. Tidak ada data yang diubah.\nTambahkan --apply untuk menerapkan.\n\n";
$failed=0;$added=0;$existing=0;$ready=0;
foreach ($relations as $relation) {
    $label=$relation['table'].'.'.$relation['column'].' -> '.$relation['ref'].'.'.$relation['ref_column'];
    if (!table_exists($relation['table']) || !table_exists($relation['ref'])) {
        echo "[SKIP] $label (tabel belum tersedia)\n"; continue;
    }
    if (!column_exists($relation['table'],$relation['column']) || !column_exists($relation['ref'],$relation['ref_column'])) {
        echo "[SKIP] $label (kolom belum tersedia)\n"; continue;
    }
    if (relation_exists($relation['table'],$relation['name'])) {
        echo "[ADA]  $label ({$relation['name']})\n"; $existing++; continue;
    }
    $orphans=orphan_count($relation);
    if ($orphans>0) {
        echo "[GAGAL] $label â€” $orphans baris yatim. Rapikan data ini lalu jalankan ulang; tidak ada data yang dihapus.\n";
        $failed++; continue;
    }
    if (!$apply) {
        echo "[SIAP] $label ({$relation['name']})\n"; $ready++; continue;
    }
    $sql=relation_sql($relation);
    try {
        $conn->query($sql);
        echo "[TAMBAH] $label ({$relation['name']})\n"; $added++;
    } catch (Throwable $error) {
        echo "[GAGAL] $label â€” ".$error->getMessage()."\n"; $failed++;
    }
}
echo "\nRingkasan: $existing sudah ada, $added ditambahkan, $ready siap, $failed gagal.\n";
if (!$apply && $ready>0) echo "Jalankan ulang dengan --apply untuk menambahkan $ready relasi yang siap.\n";
exit($failed>0 ? 1 : 0);

