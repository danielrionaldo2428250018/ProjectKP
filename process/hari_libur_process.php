<?php
require_once __DIR__.'/../config/auth.php';require_role(['ADMIN','SUPER_ADMIN']);require_post();
require_once __DIR__.'/../config/attendance_policy.php';
$super=$currentUser['role']==='SUPER_ADMIN';$ready=features_ready();
if((isset($_POST['payroll_paid'])||($_POST['action']??'')==='payroll')&&!$super){http_response_code(403);exit('Hanya Super Admin yang mengatur libur untuk estimasi gaji.');}
$conn->begin_transaction();
try{
 if(($_POST['action']??'')==='payroll'){
  require_features();$id=(int)($_POST['id']??0);$paid=(string)($_POST['payroll_paid']??'');
  $before=row('SELECT * FROM hari_libur WHERE id=? FOR UPDATE',[$id]);
  if(!$before||$before['status']!=='libur'||!in_array($paid,['0','1'],true))throw new InvalidArgumentException('Pilih hari libur yang terdaftar.');
  db('UPDATE hari_libur SET payroll_paid=?,payroll_approved_by=?,payroll_approved_at=? WHERE id=?',[(int)$paid,$paid==='1'?(int)$currentUser['id']:null,$paid==='1'?date('Y-m-d H:i:s'):null,$id]);
 }elseif(isset($_POST['hapus'])){
  $before=row('SELECT * FROM hari_libur WHERE id=? FOR UPDATE',[(int)$_POST['hapus']]);
  if(!$super&&!empty($before['payroll_paid']))throw new InvalidArgumentException('Libur untuk estimasi gaji hanya boleh diubah oleh Super Admin.');
  db('DELETE FROM hari_libur WHERE id=?',[(int)$_POST['hapus']]);
 }else{
  $date=(string)($_POST['tanggal']??'');$status=(string)($_POST['status']??'');$note=trim((string)($_POST['keterangan']??''));
  if(!valid_date($date)||!in_array($status,['libur','aktif'],true)||$note===''||mb_strlen($note)>255)throw new InvalidArgumentException('Isi tanggal, jenis hari, dan keterangan dengan benar.');
  $before=row('SELECT * FROM hari_libur WHERE tanggal=? FOR UPDATE',[$date]);
  if(!$super&&!empty($before['payroll_paid']))throw new InvalidArgumentException('Libur untuk estimasi gaji hanya boleh diubah oleh Super Admin.');
  db('INSERT INTO hari_libur(tanggal,status,keterangan) VALUES(?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),keterangan=VALUES(keterangan)',[$date,$status,$note]);
  if($ready&&$super){$paid=$status==='libur'&&($_POST['payroll_paid']??'0')==='1';db('UPDATE hari_libur SET payroll_paid=?,payroll_approved_by=?,payroll_approved_at=? WHERE tanggal=?',[$paid?1:0,$paid?(int)$currentUser['id']:null,$paid?date('Y-m-d H:i:s'):null,$date]);}
 }
 db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)',[(int)$currentUser['id'],'holiday_change',json_encode(['before'=>$before,'action'=>$_POST['action']??(isset($_POST['hapus'])?'delete':'save'),'paid'=>$_POST['payroll_paid']??null])]);
 $conn->commit();
}catch(Throwable $e){$conn->rollback();if($e instanceof InvalidArgumentException)fail_form($e->getMessage(),'hari_libur');throw $e;}
flash('Kalender kerja diperbarui.');redirect('hari_libur');
