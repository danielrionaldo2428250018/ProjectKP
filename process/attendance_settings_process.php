<?php
require_once __DIR__.'/../config/auth.php';require_role(['SUPER_ADMIN']);require_post();
require_once __DIR__.'/../config/attendance_policy.php';require_features();
$destination=($_POST['return_to']??'')==='users'?'users':'pengaturan_absensi';
try{
 $conn->begin_transaction();$action=(string)($_POST['action']??'');
 if($action==='person'){
    $id=(int)($_POST['id']??0);$active=(string)($_POST['is_active']??'');$required=(string)($_POST['attendance_required']??'');$start=(string)($_POST['employment_start']??'');$end=(string)($_POST['employment_end']??'');
    if(!in_array($active,['0','1'],true)||!in_array($required,['','0','1'],true)||($start!==''&&!valid_date($start))||($end!==''&&!valid_date($end))||($start!==''&&$end!==''&&$start>$end))throw new InvalidArgumentException('Periksa status dan tanggal masa kerja.');
    $before=row("SELECT id,is_active,attendance_required,employment_start,employment_end FROM users WHERE id=? AND role<>'SUPER_ADMIN' FOR UPDATE",[$id]);
    if(!$before)throw new InvalidArgumentException('Pengguna tidak ditemukan.');
    db('UPDATE users SET is_active=?,attendance_required=?,employment_start=?,employment_end=? WHERE id=?',[(int)$active,$required===''?null:(int)$required,$start?:null,$end?:null,$id]);
    $details=['before'=>$before,'after'=>['is_active'=>$active,'attendance_required'=>$required,'employment_start'=>$start,'employment_end'=>$end]];
 }elseif($action==='account_status'){
    $id=(int)($_POST['id']??0);$active=(string)($_POST['is_active']??'');
    if(!in_array($active,['0','1'],true))throw new InvalidArgumentException('Status akun tidak valid.');
    $before=row("SELECT id,is_active FROM users WHERE id=? AND role<>'SUPER_ADMIN' FOR UPDATE",[$id]);
    if(!$before)throw new InvalidArgumentException('Pengguna tidak ditemukan atau status Super Admin tidak dapat diubah.');
    db('UPDATE users SET is_active=? WHERE id=?',[(int)$active,$id]);
    $details=['action'=>$action,'before'=>$before,'after'=>['is_active'=>(int)$active]];
 }elseif(in_array($action,['schedule','schedule_update','schedule_delete'],true)){
    $before=null;
    if($action!=='schedule'){
        $before=row('SELECT * FROM work_schedules WHERE id=? FOR UPDATE',[(int)($_POST['id']??0)]);
        if(!$before)throw new InvalidArgumentException('Jadwal tidak ditemukan. Muat ulang halaman.');
    }
    if($action==='schedule_delete'){
        db('DELETE FROM work_schedules WHERE id=?',[(int)$before['id']]);
        $details=['action'=>$action,'before'=>$before];
    }else{
    $from=(string)($_POST['effective_from']??'');$time=(string)($_POST['starts_at']??'');$grace=filter_var($_POST['grace_minutes']??null,FILTER_VALIDATE_INT);
    if(!valid_date($from)||($action==='schedule'&&$from<date('Y-m-d'))||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$time)||$grace===false||$grace===null||$grace<0||$grace>120)throw new InvalidArgumentException('Periksa tanggal, jam masuk, dan toleransi 0–120 menit. Jadwal baru mulai hari ini atau setelahnya.');
    if($action==='schedule')db('INSERT INTO work_schedules(effective_from,starts_at,grace_minutes,created_by) VALUES(?,?,?,?)',[$from,$time.':00',$grace,(int)$currentUser['id']]);
    else db('UPDATE work_schedules SET effective_from=?,starts_at=?,grace_minutes=? WHERE id=?',[$from,$time.':00',$grace,(int)$before['id']]);
    $details=['action'=>$action,'before'=>$before,'after'=>['from'=>$from,'starts_at'=>$time,'grace'=>$grace]];
    }
 }else throw new InvalidArgumentException('Tindakan tidak dikenal.');
 db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)',[(int)$currentUser['id'],'attendance_settings',json_encode($details)]);$conn->commit();flash('Pengaturan kehadiran disimpan.');
}catch(Throwable $error){$conn->rollback();if($error instanceof InvalidArgumentException)fail_form($error->getMessage(),$destination);if($error instanceof mysqli_sql_exception&&$error->getCode()===1062)fail_form('Jadwal untuk tanggal tersebut sudah ada. Pilih tanggal lain atau edit jadwal tersebut.',$destination);throw $error;}
redirect($destination);
