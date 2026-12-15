<?php
require_once __DIR__.'/../config/auth.php';require_role(['ADMIN','SUPER_ADMIN']);require_post();
$id=(int)($_POST['id']??0);$status=(string)($_POST['status']??'');$note=trim((string)($_POST['catatan']??''));
if(!in_array($status,['HADIR','IZIN','SAKIT','ALPA'],true)||$note===''||mb_strlen($note)>255)fail_form('Isi status dan alasan koreksi (maksimal 255 karakter).','edit_absensi?id='.$id);
$conn->begin_transaction();
try {
 $owner=row('SELECT user_id FROM absensi WHERE id=?',[$id]);
 if($owner)row('SELECT id FROM users WHERE id=? FOR UPDATE',[(int)$owner['user_id']]);
 $before=row('SELECT * FROM absensi WHERE id=? FOR UPDATE',[$id]);
 if(!$before){$conn->rollback();fail_form('Catatan tidak ditemukan.','riwayat');}
 db("UPDATE absensi SET status=?,catatan=?,sumber='MANUAL' WHERE id=?",[$status,$note,$id]);
 db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)',[(int)$_SESSION['id'],'attendance_correct',json_encode(['before'=>$before,'status'=>$status,'note'=>$note])]);
 $conn->commit();
}catch(Throwable $error){$conn->rollback();throw $error;}
flash('Koreksi disimpan; waktu scan asli tetap dipertahankan.');redirect('riwayat?dari='.$before['tanggal']);
