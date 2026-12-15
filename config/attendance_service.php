<?php
require_once __DIR__.'/attendance_policy.php';
function save_outside_attendance(int $uid, string $request, array $data, array $photos, ?DateTimeImmutable $now=null): int {
    global $conn;
    require_features();
    $now??=new DateTimeImmutable(); $date=$now->format('Y-m-d');
    if (!preg_match('/^[a-f0-9]{64}$/D',$request)) throw new InvalidArgumentException('Permintaan tidak valid. Muat ulang formulir.');
    $lat=filter_var($data['latitude'] ?? null,FILTER_VALIDATE_FLOAT);
    $lon=filter_var($data['longitude'] ?? null,FILTER_VALIDATE_FLOAT);
    $acc=($data['accuracy'] ?? '')==='' ? null : filter_var($data['accuracy'],FILTER_VALIDATE_FLOAT);
    $description=trim((string)($data['description'] ?? ''));
    if ($lat===false || $lon===false || !is_finite($lat) || !is_finite($lon) || abs($lat)>90 || abs($lon)>180 || ($acc!==null && ($acc===false || !is_finite($acc) || $acc<0 || $acc>99999999))) throw new InvalidArgumentException('Lokasi GPS tidak valid. Ambil ulang lokasi.');
    if ($description==='' || mb_strlen($description)>2000 || count($photos)!==2 || !isset($photos['SELFIE'],$photos['WORK'])) throw new InvalidArgumentException('Foto diri, foto pekerjaan, dan keterangan maksimal 2000 karakter wajib diisi.');
    $conn->begin_transaction();
    try {
        // All entry paths take the user lock before modifying the daily attendance.
        $user=row('SELECT * FROM users WHERE id=? FOR UPDATE',[$uid]);
        if (!$user || !attendance_eligible($user,$date)) throw new InvalidArgumentException('Akun tidak memenuhi syarat absensi.');
        $existing=row('SELECT id,user_id FROM attendance_outside WHERE request_id=?',[$request]);
        if ($existing) { if ((int)$existing['user_id']!==$uid) throw new InvalidArgumentException('Permintaan tidak valid.'); $conn->commit(); return (int)$existing['id']; }
        if (!outside_window($now)) throw new InvalidArgumentException('Absensi luar toko tersedia pukul 07:55–08:55 WIB. Waktu mengikuti server.');
        if (row('SELECT id FROM absensi WHERE user_id=? AND tanggal=? FOR UPDATE',[$uid,$date])) throw new InvalidArgumentException('Absensi hari ini sudah tercatat. Hubungi admin jika memerlukan koreksi.');
        db("INSERT INTO absensi(user_id,tanggal,status,jam_masuk,sumber,sumber_masuk,recorded_at,catatan) VALUES(?,?,'HADIR',?,'LUAR_TOKO','LUAR_TOKO',?,?)",[$uid,$date,$now->format('H:i:s'),$now->format('Y-m-d H:i:s'),mb_substr($description,0,255)]);
        $aid=$conn->insert_id;
        db('INSERT INTO attendance_outside(attendance_id,user_id,attendance_date,request_id,latitude,longitude,accuracy_m,description,recorded_at) VALUES(?,?,?,?,?,?,?,?,?)',[$aid,$uid,$date,$request,$lat,$lon,$acc,$description,$now->format('Y-m-d H:i:s')]);
        $id=$conn->insert_id;
        foreach ($photos as $kind=>$photo) db('INSERT INTO attendance_evidence(outside_id,kind,file_key,mime,bytes,sha256) VALUES(?,?,?,?,?,?)',[$id,$kind,$photo['key'],$photo['mime'],$photo['bytes'],$photo['hash']]);
        db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)',[$uid,'outside_checkin',json_encode(['outside_id'=>$id,'attendance_id'=>$aid])]);
        $conn->commit(); return $id;
    } catch (Throwable $error) { $conn->rollback(); throw $error; }
}
