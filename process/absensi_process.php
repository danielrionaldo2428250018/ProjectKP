<?php
require_once __DIR__.'/../config/auth.php';require_role(['ADMIN','SUPER_ADMIN']);require_post();
require_once __DIR__.'/../config/attendance_policy.php';
$uid=(int)($_POST['user_id']??0);$date=(string)($_POST['tanggal']??'');$status=(string)($_POST['status']??'');$note=trim((string)($_POST['catatan']??''));
if(!valid_date($date)||!in_array($status,['HADIR','IZIN','SAKIT','ALPA'],true)||mb_strlen($note)>255)fail_form('Periksa tanggal, status, dan keterangan.','absensi');
$conn->begin_transaction();
try{
    $user=row('SELECT * FROM users WHERE id=? FOR UPDATE',[$uid]);
    if(!$user||!attendance_eligible($user,$date))throw new InvalidArgumentException('Pilih pengguna aktif yang mengikuti absensi, bukan Super Admin.');
    db("INSERT INTO absensi(user_id,tanggal,status,catatan,sumber) VALUES(?,?,?,?,'MANUAL')",[$uid,$date,$status,$note]);
    $attendanceId=$conn->insert_id;
    if(features_ready())db("UPDATE absensi SET sumber_masuk='MANUAL',recorded_at=NOW() WHERE id=?",[$attendanceId]);
    db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)',[(int)$_SESSION['id'],'attendance_create',json_encode(['user_id'=>$uid,'date'=>$date,'status'=>$status])]);
    $conn->commit();
}catch(Throwable $error){$conn->rollback();if($error instanceof InvalidArgumentException)fail_form($error->getMessage(),'absensi');if($error instanceof mysqli_sql_exception&&$error->getCode()===1062)fail_form('Absensi sudah ada. Gunakan Koreksi di riwayat.','riwayat?dari='.$date);throw $error;}
flash('Absensi berhasil disimpan.');redirect('riwayat?dari='.$date);
