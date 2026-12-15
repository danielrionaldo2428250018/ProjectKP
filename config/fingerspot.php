<?php
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/attendance_policy.php';
function normalize_scan(array $data): array {
    // PINs are strings: leading zeroes and up to 22 digits must survive.
    $pin = $data['pin'] ?? null;
    if ((!is_string($pin) && !is_int($pin)) || !preg_match('/^[0-9]{1,22}$/D', (string)$pin)) throw new InvalidArgumentException('PIN tidak valid.');
    $scan = $data['scan'] ?? '';
    if (!is_string($scan)) throw new InvalidArgumentException('Waktu scan tidak valid.');
    $date = false;
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
        $candidate = DateTimeImmutable::createFromFormat('!' . $format, $scan);
        if ($candidate && $candidate->format($format) === $scan) { $date = $candidate; break; }
    }
    if (!$date || $date->format('Y') < '2000' || $date > new DateTimeImmutable('+1 day')) throw new InvalidArgumentException('Waktu scan tidak valid atau jam mesin terlalu jauh di masa depan.');
    $verify = $data['verify'] ?? null;
    $status = $data['status_scan'] ?? null;
    if ((!is_string($verify) && !is_int($verify)) || !preg_match('/^[0-9]{1,2}$/D', (string)$verify)) throw new InvalidArgumentException('Metode verifikasi tidak valid.');
    if ((!is_string($status) && !is_int($status)) || !preg_match('/^[0-9]{1,2}$/D', (string)$status)) throw new InvalidArgumentException('Status scan tidak valid.');
    return ['pin'=>(string)$pin, 'scan'=>$date->format('Y-m-d H:i:s'), 'verify'=>(string)$verify, 'status_scan'=>(string)$status];
}
function scan_times(array $events, string $mode): array {
    if (!checkout_enabled()) {
        // With only one attendance action, every scan contributes to earliest arrival.
        $times = array_column($events, 'scanned_at');
        return [$times ? substr(min($times), 11) : null, null];
    }
    $in = []; $out = [];
    foreach ($events as $event) {
        if ($mode === 'first_last') { $in[] = $event['scanned_at']; $out[] = $event['scanned_at']; }
        else {
            if ($event['status_scan'] === '0') $in[] = $event['scanned_at'];
            if ($event['status_scan'] === '1') $out[] = $event['scanned_at'];
        }
    }
    $first = $in ? min($in) : null;
    $last = $out ? max($out) : null;
    if ($mode === 'first_last' && $first === $last) $last = null;
    return [$first ? substr($first, 11) : null, $last ? substr($last, 11) : null];
}
function apply_scan(array $log, array $device): bool {
    $mapping = row('SELECT user_id FROM device_users WHERE device_id=? AND pin=? FOR UPDATE', [(int)$device['id'], $log['pin']]);
    $mappedUser = $mapping ? row('SELECT * FROM users WHERE id=? FOR UPDATE', [(int)$mapping['user_id']]) : null;
    if (!$mappedUser) {
        db("UPDATE attendance_logs SET processing_note='PIN belum dipetakan' WHERE id=?", [(int)$log['id']]); return false;
    }
    if ($mappedUser['role'] === 'SUPER_ADMIN') {
        // Keep the raw scan for inspection, but never create attendance for this role.
        db("UPDATE attendance_logs SET processing_note='Super Admin tidak mengikuti absensi' WHERE id=?", [(int)$log['id']]); return false;
    }
    $uid = (int)$mapping['user_id'];
    $date = substr($log['scanned_at'], 0, 10);
    if (!attendance_eligible($mappedUser,$date)) {
        // A rejected scan must never become attendance after reactivation/replay.
        if(features_ready())db("UPDATE attendance_logs SET user_id=?,processed_at=NOW(),processing_state='REJECTED',processing_note='Akun nonaktif atau di luar masa kerja' WHERE id=?",[$uid,(int)$log['id']]);
        else db("UPDATE attendance_logs SET processing_note='Akun nonaktif atau di luar masa kerja' WHERE id=?",[(int)$log['id']]);
        return false;
    }
    $daily=row('SELECT * FROM absensi WHERE user_id=? AND tanggal=? FOR UPDATE',[$uid,$date]);
    if ($daily && ($daily['sumber']==='LUAR_TOKO' || ($daily['sumber_masuk']??null)==='LUAR_TOKO')) {
        db("UPDATE attendance_logs SET user_id=?,processed_at=NOW(),processing_state='CONFLICT',processing_note='Masuk luar toko sudah tercatat; scan tetap disimpan' WHERE id=?",[$uid,(int)$log['id']]);
        return false;
    }
    db('UPDATE attendance_logs SET user_id=?,processed_at=NOW(),processing_note=NULL WHERE id=?', [$uid, (int)$log['id']]);
    if (features_ready()) db("UPDATE attendance_logs SET processing_state='ACCEPTED' WHERE id=?",[(int)$log['id']]);
    $filter=features_ready()?" AND (l.processing_state IS NULL OR l.processing_state='ACCEPTED')":'';
    $events = rows('SELECT l.*,d.mode FROM attendance_logs l JOIN devices d ON d.id=l.device_id WHERE l.user_id=? AND l.scanned_at>=? AND l.scanned_at<? AND l.processed_at IS NOT NULL'.$filter.' ORDER BY l.scanned_at,l.id', [$uid, $date . ' 00:00:00', (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d H:i:s')]);
    $byMode = [];
    foreach ($events as $event) $byMode[$event['mode']][] = $event;
    $ins = []; $outs = [];
    foreach ($byMode as $mode => $items) { [$in,$out] = scan_times($items, $mode); if ($in) $ins[] = $in; if ($out) $outs[] = $out; }
    $in = $ins ? min($ins) : null; $out = $outs ? max($outs) : null;
    // A manual correction remains authoritative; machine timestamps still update.
    db("INSERT INTO absensi(user_id,tanggal,status,jam_masuk,jam_pulang,sumber) VALUES(?,?,'HADIR',?,?,'FINGERSPOT')
        ON DUPLICATE KEY UPDATE jam_masuk=VALUES(jam_masuk),jam_pulang=IF(?,VALUES(jam_pulang),jam_pulang)", [$uid,$date,$in,$out,checkout_enabled()?1:0]);
    if (features_ready()) {
        $winner=null;
        foreach ($events as $event) if ($in && substr($event['scanned_at'],11)===$in && (!checkout_enabled() || $event['mode']==='first_last' || $event['status_scan']==='0')) { $winner=$event; break; }
        db('UPDATE absensi SET sumber_masuk=?,masuk_log_id=?,recorded_at=COALESCE(recorded_at,NOW()) WHERE user_id=? AND tanggal=?',[$winner?scan_source($winner):null,$winner?(int)$winner['id']:null,$uid,$date]);
    }
    return true;
}
function ingest_scan(string $serialNumber, array $data): array {
    global $conn;
    $scan = normalize_scan($data);
    $device = row('SELECT * FROM devices WHERE serial_number=? AND active=1', [$serialNumber]);
    if (!$device) throw new InvalidArgumentException('Perangkat tidak terdaftar atau dinonaktifkan.');
    $hash = hash('sha256', implode('|', [$serialNumber,$scan['pin'],$scan['scan'],$scan['verify'],$data['sdk']['IOMode'] ?? $scan['status_scan'],$data['sdk']['WorkCode'] ?? '']));
    if(isset($data['cloud']))$hash=hash('sha256',implode('|',['cloud',$serialNumber,$scan['pin'],$scan['scan'],$scan['verify'],$data['cloud']['status_scan']]));
    $conn->begin_transaction();
    try {
        // Serialize events per device, including mapping/replay, to avoid races.
        $device=row('SELECT * FROM devices WHERE id=? FOR UPDATE', [(int)$device['id']]);
        if (!$device || !$device['active']) throw new InvalidArgumentException('Perangkat dinonaktifkan.');
        db("INSERT INTO attendance_logs(device_id,pin,scanned_at,verify_method,status_scan,event_hash,raw_payload) VALUES(?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)", [(int)$device['id'],$scan['pin'],$scan['scan'],$scan['verify'],$scan['status_scan'],$hash,json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        $log = row('SELECT * FROM attendance_logs WHERE event_hash=? FOR UPDATE', [$hash]);
        if (features_ready() && $log['integration']===null) {
            $log['integration']=isset($data['cloud'])?'CLOUD':(isset($data['sdk'])?'EASYLINK':null);
            db('UPDATE attendance_logs SET integration=? WHERE id=?',[$log['integration'],(int)$log['id']]);
        }
        $duplicate = $log['processed_at'] !== null;
        $processed = $duplicate ? ($log['processing_state']??'ACCEPTED')==='ACCEPTED' : apply_scan($log, $device);
        db('UPDATE devices SET last_received_at=NOW(),last_scan_at=IF(last_scan_at IS NULL OR last_scan_at<?,?,last_scan_at) WHERE id=?', [$scan['scan'],$scan['scan'],(int)$device['id']]);
        $conn->commit();
        return ['processed'=>$processed, 'duplicate'=>$duplicate, 'log_id'=>(int)$log['id']];
    } catch (Throwable $error) { $conn->rollback(); throw $error; }
}
