<?php
require_once __DIR__.'/database.php';
function features_ready(): bool {
    static $ready;
    if ($ready !== null) return $ready;
    $columns=row("SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='users' AND COLUMN_NAME IN ('is_active','attendance_required','employment_start','employment_end')) OR (TABLE_NAME='absensi' AND COLUMN_NAME IN ('sumber_masuk','masuk_log_id','recorded_at')) OR (TABLE_NAME='attendance_logs' AND COLUMN_NAME IN ('integration','processing_state')) OR (TABLE_NAME='hari_libur' AND COLUMN_NAME IN ('payroll_paid','payroll_approved_by','payroll_approved_at')))");
    $tables=row("SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('attendance_outside','attendance_evidence','work_schedules')");
    return $ready=(int)$columns['n']===12 && (int)$tables['n']===3;
}
function require_features(): void {
    if (!features_ready()) throw new RuntimeException('Migrasi fitur belum dijalankan. Jalankan scripts/migrate_features.php.');
}
function attendance_eligible(array $user, string $date): bool {
    return $user['role'] !== 'SUPER_ADMIN' && (int)($user['is_active'] ?? 1) === 1
        && (empty($user['employment_start']) || $date >= $user['employment_start'])
        && (empty($user['employment_end']) || $date <= $user['employment_end']);
}
function attendance_expected(array $user, string $date): bool {
    return attendance_eligible($user,$date)
        && (isset($user['attendance_required']) ? (bool)$user['attendance_required'] : $user['role']==='KARYAWAN');
}
function outside_window(DateTimeImmutable $now): bool {
    $time=$now->format('H:i:s');
    return $time >= '07:55:00' && $time < '08:56:00';
}
function attendance_source(array $row): string {
    return $row['sumber_masuk'] ?? ($row['sumber'] ?? 'MANUAL');
}
function schedule_for_date(string $date): ?array {
    static $cache=[];
    if(array_key_exists($date,$cache))return $cache[$date];
    if(!features_ready())return $cache[$date]=null;
    static $schedules=null;
    if($schedules===null)$schedules=rows('SELECT effective_from,starts_at,grace_minutes FROM work_schedules ORDER BY effective_from');
    $found=null;
    foreach($schedules as $schedule){
        if($schedule['effective_from']<=$date)$found=$schedule;
        else break;
    }
    return $cache[$date]=$found;
}
function late_status(string $date,?string $checkin,string $status='HADIR'): array {
    if(!in_array($status,['HADIR','H'],true))return ['minutes'=>null,'label'=>'—','class'=>'muted','title'=>'Status bukan Hadir.'];
    if($checkin===null||$checkin==='')return ['minutes'=>null,'label'=>'—','class'=>'muted','title'=>'Jam masuk belum tercatat.'];
    $schedule=schedule_for_date($date);
    if(!$schedule)return ['minutes'=>null,'label'=>'Belum diatur','class'=>'muted','title'=>'Jadwal masuk kerja belum ditetapkan.'];
    $limit=(new DateTimeImmutable($date.' '.$schedule['starts_at']))->modify('+'.(int)$schedule['grace_minutes'].' minutes');
    $arrival=new DateTimeImmutable($date.' '.$checkin);
    $minutes=max(0,(int)ceil(($arrival->getTimestamp()-$limit->getTimestamp())/60));
    if($minutes===0)return ['minutes'=>0,'label'=>'Tepat waktu','class'=>'ontime','title'=>'Batas masuk '.$limit->format('H:i').'.'];
    return ['minutes'=>$minutes,'label'=>'Terlambat '.$minutes.' mnt','class'=>'late','title'=>'Batas masuk '.$limit->format('H:i').', masuk '.$arrival->format('H:i').'.'];
}
function source_label(string $source): string {
    return ['RFID'=>'Kartu RFID','FINGERPRINT'=>'Sidik jari','LUAR_TOKO'=>'Luar toko','MANUAL'=>'Manual','FINGERSPOT'=>'Mesin (metode belum diketahui)','MESIN_LAIN'=>'Mesin · metode lain'][$source] ?? 'Metode belum diketahui';
}
function scan_source(array $log): string {
    $raw=json_decode($log['raw_payload'] ?? '{}',true);
    $integration=$log['integration'] ?? (isset($raw['cloud'])?'CLOUD':(isset($raw['sdk'])?'EASYLINK':null));
    if ($integration==='CLOUD') return ['1'=>'FINGERPRINT','3'=>'RFID'][(string)$log['verify_method']] ?? 'MESIN_LAIN';
    // SDK method codes vary by firmware; explicit configuration only, no guessing.
    $card=(string)setting('EASYLINK_CARD_CODE'); $finger=(string)setting('EASYLINK_FINGER_CODE');
    if ($integration==='EASYLINK' && $card!==$finger) {
        if ($card!=='' && $card===(string)$log['verify_method']) return 'RFID';
        if ($finger!=='' && $finger===(string)$log['verify_method']) return 'FINGERPRINT';
    }
    return 'FINGERSPOT';
}
