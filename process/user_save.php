<?php
require_once __DIR__.'/../config/auth.php';require_role(['SUPER_ADMIN']);require_post();
$editing=$editing??false;$id=(int)($_POST['id']??0);
$name=trim((string)($_POST['nama']??''));$username=trim((string)($_POST['username']??''));$password=(string)($_POST['password']??'');$role=(string)($_POST['role']??'');
$back=$editing?'user_edit?id='.$id:'user_add';
if($name===''||mb_strlen($name)>120||!preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$username)||!in_array($role,['KARYAWAN','ADMIN','SUPER_ADMIN'],true))fail_form('Periksa nama, username, dan peran.',$back);
if((!$editing||$password!=='')&&(strlen($password)<12||strlen($password)>72))fail_form('Password harus 12–72 byte.',$back);
if($editing&&$id===(int)$_SESSION['id']&&$role!=='SUPER_ADMIN')fail_form('Peran akun Anda sendiri harus tetap SUPER ADMIN.',$back);
try {
 if($editing){
    $target=row('SELECT id,role FROM users WHERE id=?',[$id]);
    if(!$target)fail_form('Pengguna tidak ditemukan.','users');
    if($target['role']==='SUPER_ADMIN'&&$role!=='SUPER_ADMIN')fail_form('Peran Super Admin tidak dapat diturunkan; akun Super Admin tidak dapat dihapus.','user_edit?id='.$id);
    if($password!=='')db('UPDATE users SET nama=?,username=?,role=?,password=? WHERE id=?',[$name,$username,$role,password_hash($password,PASSWORD_DEFAULT),$id]);
    else db('UPDATE users SET nama=?,username=?,role=? WHERE id=?',[$name,$username,$role,$id]);
 }else db('INSERT INTO users(nama,username,password,role) VALUES(?,?,?,?)',[$name,$username,password_hash($password,PASSWORD_DEFAULT),$role]);
}catch(mysqli_sql_exception $error){if($error->getCode()===1062)fail_form('Username sudah digunakan.',$back);throw $error;}
db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)',[(int)$_SESSION['id'],$editing?'user_update':'user_create',json_encode(['user_id'=>$editing?$id:$conn->insert_id,'username'=>$username,'role'=>$role])]);
flash('Pengguna berhasil disimpan.');redirect('users');
