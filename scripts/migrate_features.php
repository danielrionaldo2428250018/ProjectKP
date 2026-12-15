<?php
// Additive only. Run after scripts/migrate.php, on a backed-up database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
function feature_column(string $table, string $name, string $definition): void {
    if (!row('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table,$name])) {
        db("ALTER TABLE $table ADD COLUMN $name $definition");
    }
}
foreach (['users','absensi','attendance_logs','devices'] as $table) {
    if (!row('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table])) throw new RuntimeException('Jalankan migrasi dasar dahulu.');
}
feature_column('users','is_active','TINYINT NOT NULL DEFAULT 1');
feature_column('users','attendance_required','TINYINT DEFAULT NULL');
feature_column('users','employment_start','DATE DEFAULT NULL');
feature_column('users','employment_end','DATE DEFAULT NULL');
feature_column('absensi','sumber_masuk','VARCHAR(20) DEFAULT NULL');
feature_column('absensi','masuk_log_id','BIGINT DEFAULT NULL');
feature_column('absensi','recorded_at','DATETIME DEFAULT NULL');
feature_column('attendance_logs','integration','VARCHAR(12) DEFAULT NULL');
feature_column('attendance_logs','processing_state',"VARCHAR(20) DEFAULT NULL");
feature_column('hari_libur','payroll_paid','TINYINT NOT NULL DEFAULT 0');
feature_column('hari_libur','payroll_approved_by','INT DEFAULT NULL');
feature_column('hari_libur','payroll_approved_at','DATETIME DEFAULT NULL');
foreach (explode(';', file_get_contents(__DIR__.'/../database/features.sql')) as $statement) {
    if (trim($statement)) $conn->query($statement);
}
foreach(['attendance_logs'=>['idx_logs_unprocessed','processed_at,user_id,scanned_at'],'login_attempts'=>['idx_attempts_window','window_start']] as$table=>[$name,$columns]){
    $indexes=rows('SELECT INDEX_NAME,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) cols FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? GROUP BY INDEX_NAME',[$table]);
    $exists=false;foreach($indexes as$index)if($index['cols']===$columns||str_starts_with($index['cols'],$columns.','))$exists=true;
    if(!$exists){
        foreach($indexes as$index)if($index['INDEX_NAME']===$name)throw new RuntimeException('Nama indeks sudah dipakai dengan kolom berbeda: '.$name);
        $conn->query("ALTER TABLE $table ADD INDEX $name ($columns)");
    }
}
echo "Migrasi fitur selesai. Nilai lama, hash scan, dan pemetaan PIN dipertahankan.\n";
