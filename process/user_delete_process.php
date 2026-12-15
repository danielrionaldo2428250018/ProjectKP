<?php
require_once __DIR__.'/../config/auth.php';require_role(['SUPER_ADMIN']);require_post();
require_once __DIR__.'/../config/attendance_policy.php';
$id=(int)($_POST['id']??0);
if($id===(int)$_SESSION['id'])fail_form('Akun sendiri tidak dapat dihapus.','users');
$conn->begin_transaction();
try{
 $target=row('SELECT id,nama,role FROM users WHERE id=? FOR UPDATE',[$id]);
 if(!$target){$conn->rollback();fail_form('Pengguna tidak ditemukan.','users');}
 if($target['role']==='SUPER_ADMIN'){$conn->rollback();fail_form('Akun Super Admin tidak dapat dihapus.','users');}
 if(row("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attendance_reminders'") && row('SELECT id FROM attendance_reminders WHERE user_id=? LIMIT 1',[$id])){$conn->rollback();fail_form('Pengguna memiliki riwayat pengingat. Nonaktifkan akun melalui Aturan kehadiran.','users');}
 if(row('SELECT id FROM absensi WHERE user_id=? LIMIT 1',[$id])||row('SELECT id FROM device_users WHERE user_id=? LIMIT 1',[$id])||row('SELECT id FROM attendance_logs WHERE user_id=? LIMIT 1',[$id])){$conn->rollback();fail_form('Pengguna memiliki riwayat atau pemetaan kartu. Akun dipertahankan untuk menjaga data.','users');}
 db('DELETE FROM users WHERE id=?',[$id]);
 db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)',[(int)$_SESSION['id'],'user_delete',json_encode($target)]);
 $conn->commit();
}catch(Throwable $error){$conn->rollback();throw $error;}
flash('Pengguna dihapus.');redirect('users');
