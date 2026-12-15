<?php
require_once __DIR__.'/../config/auth.php';require_role(['SUPER_ADMIN']);require_post();
$id=(int)($_POST['id']??0);
$conn->begin_transaction();
try{
 $owner=row('SELECT user_id FROM absensi WHERE id=?',[$id]);
 if($owner)row('SELECT id FROM users WHERE id=? FOR UPDATE',[(int)$owner['user_id']]);
 $a=row('SELECT * FROM absensi WHERE id=? FOR UPDATE',[$id]);
 if(!$a||$a['sumber']!=='MANUAL'||$a['jam_masuk']||$a['jam_pulang']||row('SELECT id FROM attendance_logs WHERE user_id=? AND scanned_at>=? AND scanned_at<? LIMIT 1',[(int)$a['user_id'],$a['tanggal'].' 00:00:00',(new DateTimeImmutable($a['tanggal']))->modify('+1 day')->format('Y-m-d 00:00:00')])){$conn->rollback();fail_form('Hanya catatan manual tanpa log mesin yang dapat dihapus. Gunakan Koreksi untuk data mesin.','riwayat');}
 db('DELETE FROM absensi WHERE id=?',[$id]);
 db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)',[(int)$_SESSION['id'],'attendance_delete',json_encode($a)]);
 $conn->commit();
}catch(Throwable $error){$conn->rollback();throw $error;}
flash('Catatan manual dihapus.');redirect('riwayat?dari='.$a['tanggal']);
