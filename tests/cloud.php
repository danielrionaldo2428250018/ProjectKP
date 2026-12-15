<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../config/cloud.php';
if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Use a test database only.');
$host='http://127.0.0.1:8087/mitramasmotor/absensi';$secret=str_repeat('a',64);$passed=0;
function cloud_check(bool $ok,string $message):void{global $passed;if(!$ok)throw new RuntimeException('FAIL: '.$message);$passed++;echo 'PASS: '.$message.PHP_EOL;}
function send_cloud(?string $body,string $suffix=''):array{
 global $host,$secret;
 $url=$host.'/api/fingerspot_cloud/'.($suffix?:$secret);
 $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>['Content-Type: application/json']]);
 if($body!==null)curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body]);
 $response=curl_exec($ch);if($response===false)throw new RuntimeException('Test server unavailable.');
 $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);return [$status,json_decode($response,true)];
}
$suffix=bin2hex(random_bytes(5));$cloud='CLOUDTEST-'.$suffix;
db("INSERT INTO users(nama,username,password,role) VALUES(?,?,?,'KARYAWAN')",['Cloud Test','cloud_'.$suffix,password_hash('TestOnly_123456',PASSWORD_DEFAULT)]);$uid=$conn->insert_id;
db("INSERT INTO devices(serial_number,nama,mode) VALUES(?,?,'first_last')",[$cloud,'Cloud test']);$did=$conn->insert_id;
db("INSERT INTO device_users(device_id,pin,user_id) VALUES(?,'000123',?)",[$did,$uid]);
$event=['type'=>'attlog','cloud_id'=>$cloud,'data'=>['pin'=>'000123','scan'=>'2026-08-21 08:01','verify'=>'3','status_scan'=>'0']];
try{
 cloud_check(send_cloud(null)[0]===405,'Webhook memerlukan POST');
 cloud_check(send_cloud(json_encode($event),str_repeat('b',64))[0]===401,'URL rahasia yang salah ditolak');
 cloud_check(send_cloud('{')[0]===400,'JSON rusak ditolak');
 cloud_check(send_cloud(str_repeat('x',1048577))[0]===413,'Ukuran body dibatasi');
 cloud_check(send_cloud(json_encode(['type'=>'get_userinfo','cloud_id'=>$cloud,'data'=>[]]))[0]===422,'Callback selain absensi tidak diimpor');
 $unknown=$event;$unknown['cloud_id']='UNKNOWN';cloud_check(send_cloud(json_encode($unknown))[0]===403,'Cloud ID tidak dikenal ditolak');
 $bad=$event;$bad['data']['scan']='2026-02-30 08:00';cloud_check(send_cloud(json_encode($bad))[0]===422,'Tanggal tidak valid ditolak');
 [$code,$body]=send_cloud(json_encode($event));cloud_check($code===200&&$body['processed']===true,'Format attlog resmi diterima pada subfolder website');
 $a=row('SELECT * FROM absensi WHERE user_id=?',[$uid]);cloud_check($a['jam_masuk']==='08:01:00'&&$a['jam_pulang']===null,'Cloud mencatat Masuk tanpa Pulang');
 $log=row('SELECT * FROM attendance_logs WHERE device_id=?',[$did]);cloud_check($log['pin']==='000123'&&$log['verify_method']==='3','PIN nol awal dan kode kartu cloud tetap utuh');
 [$code,$body]=send_cloud(json_encode($event));cloud_check($code===200&&$body['duplicate']===true,'Retry webhook tidak menggandakan data');
 $earlier=$event;$earlier['data']['scan']='2026-08-21 07:55';send_cloud(json_encode($earlier));
 $later=$event;$later['data']['scan']='2026-08-21 17:00';$later['data']['status_scan']='1';send_cloud(json_encode($later));
 $a=row('SELECT * FROM absensi WHERE user_id=?',[$uid]);cloud_check($a['jam_masuk']==='07:55:00'&&$a['jam_pulang']===null,'Kiriman tidak berurutan tetap hanya mencatat Masuk paling awal');
 $pending=$event;$pending['data']['pin']='9999999999999999999999';[$code,$body]=send_cloud(json_encode($pending));
 cloud_check($code===200&&!$body['processed'],'PIN belum dipetakan disimpan untuk proses ulang');
 db('UPDATE devices SET active=0 WHERE id=?',[$did]);cloud_check(send_cloud(json_encode($event))[0]===403,'Perangkat nonaktif menolak webhook');db('UPDATE devices SET active=1 WHERE id=?',[$did]);
 $extra=$event;$extra['data']['scan']='2026-08-21 10:00';$extra['data']['password']='not-for-storage';$extra['data']['template']='not-for-storage';send_cloud(json_encode($extra));
 cloud_check(!str_contains(row('SELECT raw_payload FROM attendance_logs WHERE device_id=? ORDER BY id DESC LIMIT 1',[$did])['raw_payload'],'not-for-storage'),'Field biometrik/password tidak disimpan oleh webhook absensi');
 cloud_check((int)row('SELECT COUNT(*) n FROM absensi WHERE user_id=?',[$uid])['n']===1,'Satu catatan harian untuk semua scan cloud');
 echo "$passed pengujian cloud lulus.\n";
}finally{
 db('DELETE FROM attendance_logs WHERE device_id=?',[$did]);db('DELETE FROM device_users WHERE device_id=?',[$did]);db('DELETE FROM absensi WHERE user_id=?',[$uid]);db('DELETE FROM devices WHERE id=?',[$did]);db('DELETE FROM users WHERE id=?',[$uid]);
}
