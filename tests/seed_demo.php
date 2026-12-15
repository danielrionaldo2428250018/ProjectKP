<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config/database.php';
if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Hanya untuk database _test.');
$password=(string)getenv('TEST_PASSWORD');if(strlen($password)<12)throw new RuntimeException('Set TEST_PASSWORD minimal 12 karakter.');
foreach([['Admin Demo','demo_admin','SUPER_ADMIN'],['Andi Pratama','andi_demo','KARYAWAN'],['Budi Santoso','budi_demo','KARYAWAN'],['Citra Lestari','citra_demo','KARYAWAN'],['Dewi Permata','dewi_demo','KARYAWAN'],['Admin Operasional','operator_demo','ADMIN']] as [$name,$username,$role]){
 db('INSERT INTO users(nama,username,password,role) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE nama=VALUES(nama)',[$name,$username,password_hash($password,PASSWORD_DEFAULT),$role]);
}
db("INSERT INTO devices(serial_number,nama,mode) VALUES('DEMO-LAN-001','Mesin contoh · pintu masuk','first_last') ON DUPLICATE KEY UPDATE nama=VALUES(nama)");
$did=(int)row("SELECT id FROM devices WHERE serial_number='DEMO-LAN-001'")['id'];
foreach(['0001'=>'andi_demo','0002'=>'budi_demo','0003'=>'citra_demo'] as $pin=>$username){
 $uid=(int)row('SELECT id FROM users WHERE username=?',[$username])['id'];
 db('INSERT INTO device_users(device_id,pin,user_id,card_number) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)',[$did,(string)$pin,$uid,'RFID-'.$pin]);
}
$uid=(int)row("SELECT id FROM users WHERE username='dewi_demo'")['id'];
db("INSERT INTO absensi(user_id,tanggal,status,catatan) VALUES(?,?,'IZIN','Contoh: keperluan keluarga') ON DUPLICATE KEY UPDATE status=VALUES(status)",[$uid,date('Y-m-d')]);
echo "Data contoh dibuat pada database pengujian.\n";
