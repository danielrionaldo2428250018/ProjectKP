<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config/database.php';
if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Hanya database _test.');
$host=rtrim($argv[1]??'http://127.0.0.1:8085','/');
$jar=__DIR__.'/../storage/http-test-'.bin2hex(random_bytes(4)).'.cookies';$passed=0;
function req(string $path,?array $post=null,array $headers=[],?string $raw=null):array {
 global $host,$jar;
 $c=curl_init($host.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_COOKIEJAR=>$jar,CURLOPT_COOKIEFILE=>$jar,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>30,CURLOPT_HTTPHEADER=>$headers]);
 if($post!==null||$raw!==null){curl_setopt($c,CURLOPT_POST,true);curl_setopt($c,CURLOPT_POSTFIELDS,$raw??http_build_query($post));}
 $response=curl_exec($c);if($response===false)throw new RuntimeException(curl_error($c));$length=curl_getinfo($c,CURLINFO_HEADER_SIZE);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);
 return ['status'=>$status,'headers'=>substr($response,0,$length),'body'=>substr($response,$length)];
}
function ok(bool $condition,string $label):void {global $passed;if(!$condition)throw new RuntimeException('FAIL: '.$label);$passed++;echo 'PASS: '.$label.PHP_EOL;}
function token(string $body):string{if(!preg_match('/name="csrf" value="([^"]+)"/',$body,$m))throw new RuntimeException('CSRF field missing');return html_entity_decode($m[1]);}
function login_as(string $name):string{
 $r=req('/login');$t=token($r['body']);$r=req('/process/login_process',['csrf'=>$t,'username'=>$name,'password'=>(string)getenv('TEST_PASSWORD')]);ok($r['status']===303,'Login '.$name);
 return token(req('/dashboard')['body']);
}
$suffix=bin2hex(random_bytes(3));$username='http_'.$suffix;$newUserId=null;$testDeviceId=null;$excludedUserId=null;$holiday='2040-01-02';
$demoDevice=row("SELECT id,active FROM devices WHERE serial_number='DEMO-LAN-001'");
try{
 if(!$demoDevice)throw new RuntimeException('Jalankan seed_demo.php pada database pengujian terlebih dahulu.');
 db('UPDATE devices SET active=1 WHERE id=?',[(int)$demoDevice['id']]);
 ok(req('/dashboard')['status']===303,'Pengunjung wajib login');
 ok(req('/process/login_process')['status']===405,'Login memerlukan POST');
 ok(req('/process/login_process',[])['status']===419,'POST tanpa CSRF ditolak');
 $csrf=login_as('demo_admin');
 foreach(['/dashboard','/riwayat','/absensi','/rekap','/devices','/users','/hari_libur','/profile','/user_add'] as $path){
  $r=req($path);ok($r['status']===200 && substr_count(strtolower($r['body']),'<!doctype html>')===1 && !preg_match('/Warning:|Fatal error:/',$r['body']),'Halaman normal '.$path);
 }
 $excludedName='ExcludedSuper_'.$suffix;
 db("INSERT INTO users(nama,username,password,role) VALUES(?,?,?,'SUPER_ADMIN')",[$excludedName,'excluded_'.$suffix,password_hash('FixturePassword_123',PASSWORD_DEFAULT)]);$excludedUserId=$conn->insert_id;
 ok(!str_contains(req('/absensi')['body'],$excludedName),'Super Admin tidak ada pada pilihan peserta absensi');
 ok(!str_contains(req('/devices')['body'],$excludedName),'Super Admin tidak ada pada pilihan pemetaan kartu');
 req('/process/absensi_process',['csrf'=>$csrf,'user_id'=>$excludedUserId,'tanggal'=>'2039-12-29','status'=>'HADIR']);
 ok(!row('SELECT id FROM absensi WHERE user_id=?',[$excludedUserId]),'POST langsung tidak dapat membuat absensi Super Admin');
 $excludedPin='888'.hexdec($suffix);
 req('/process/device_process',['csrf'=>$csrf,'action'=>'map','device_id'=>$demoDevice['id'],'user_id'=>$excludedUserId,'pin'=>$excludedPin]);
 ok(!row('SELECT id FROM device_users WHERE device_id=? AND pin=?',[(int)$demoDevice['id'],$excludedPin]),'POST langsung tidak dapat memetakan kartu Super Admin');
 db("INSERT INTO absensi(user_id,tanggal,status,catatan,sumber) VALUES(?,'2039-12-29','IZIN','Riwayat asli','MANUAL')",[$excludedUserId]);
 $excludedBefore=row('SELECT * FROM absensi WHERE user_id=?',[$excludedUserId]);
 $excludedHistory=req('/riwayat?dari=2039-12-29&sampai=2039-12-29')['body'];
 ok(!str_contains($excludedHistory,$excludedName)&&str_contains($excludedHistory,'0 catatan'),'Riwayat dan jumlah catatan mengecualikan Super Admin');
 ok(row('SELECT * FROM absensi WHERE user_id=?',[$excludedUserId])===$excludedBefore,'Riwayat lama Super Admin tetap utuh di database');
 ok(req('/config/local.example.php')['status']===404,'Konfigurasi tidak bisa diunduh');
 ok(str_contains(req('/dashboard')['body'],'<th>Jam pulang</th>')===checkout_enabled(),'Kolom Pulang dashboard mengikuti pengaturan');
 ok(str_contains(req('/riwayat')['body'],'<th>Pulang</th>')===checkout_enabled(),'Kolom Pulang riwayat mengikuti pengaturan');
 ok(str_contains(req('/devices')['body'],'<select name="mode"')===checkout_enabled(),'Pilihan perhitungan Pulang disembunyikan ketika hanya Masuk aktif');
 ok(req('/tests/run.php')['status']===404,'Script tes tidak bisa dipanggil web');
 ok(req('/process/user_delete_process?id=1')['status']===405,'Penghapusan via GET ditolak');
 ok(req('/logout')['status']===405,'Logout memerlukan POST');
 $device=(int)row("SELECT id FROM devices WHERE serial_number='DEMO-LAN-001'")['id'];
 $r=req('/process/device_process',['csrf'=>$csrf,'action'=>'check','id'=>$device]);ok($r['status']===303,'Tes koneksi EasyLink melalui UI');
 $r=req('/devices');ok(str_contains($r['body'],'berhasil membaca informasi mesin'),'Pesan tes koneksi benar');
 $r=req('/process/device_process',['csrf'=>$csrf,'action'=>'sync','id'=>$device]);ok($r['status']===303,'Sinkronisasi melalui UI');
 ok(str_contains(req('/devices')['body'],'duplikat'),'Sinkronisasi ulang mengenali duplikat');
 $r=req('/process/user_add_process',['csrf'=>$csrf,'nama'=>"=QA '<script>alert(1)</script>",'username'=>$username,'password'=>'PasswordTest_12345','role'=>'KARYAWAN']);ok($r['status']===303,'Tambah pengguna');
 $newUserId=(int)row('SELECT id FROM users WHERE username=?',[$username])['id'];
 $testSerial='HTTP-'.$suffix;
 req('/process/device_process',['csrf'=>$csrf,'action'=>'add','nama'=>'Mesin uji HTTP','serial_number'=>$testSerial,'mode'=>'first_last']);
 $testDeviceId=(int)row('SELECT id FROM devices WHERE serial_number=?',[$testSerial])['id'];ok($testDeviceId>0,'Tambah mesin melalui formulir');
 $localHeaders=['Content-Type: application/json','X-Ingest-Token: TestIngestToken_OnlyLocal_1234567890'];
 $unmapped=['SN'=>$testSerial,'PIN'=>'000009','ScanDate'=>'2026-08-18 08:00:00','VerifyMode'=>2,'IOMode'=>0,'WorkCode'=>0];
 $r=req('/api/fingerspot',[],$localHeaders,json_encode(['serial_number'=>$testSerial,'data'=>[$unmapped]]));ok($r['status']===200&&json_decode($r['body'],true)['pending']===1,'API menyimpan PIN belum dipetakan');
 req('/process/device_process',['csrf'=>$csrf,'action'=>'map','device_id'=>$testDeviceId,'user_id'=>$newUserId,'pin'=>'000009','card_number'=>'12345']);
 ok((bool)row('SELECT id FROM device_users WHERE device_id=? AND pin=?',[$testDeviceId,'000009']),'Pemetaan PIN melalui formulir');
 req('/process/device_process',['csrf'=>$csrf,'action'=>'replay']);
 ok((bool)row('SELECT id FROM attendance_logs WHERE device_id=? AND processed_at IS NOT NULL',[$testDeviceId]),'Proses ulang antrean melalui formulir');
 $otherId=(int)row("SELECT id FROM users WHERE username='andi_demo'")['id'];
 req('/process/device_process',['csrf'=>$csrf,'action'=>'map','device_id'=>$testDeviceId,'user_id'=>$otherId,'pin'=>'000009']);
 ok((int)row('SELECT user_id FROM device_users WHERE device_id=? AND pin=?',[$testDeviceId,'000009'])['user_id']===$newUserId,'PIN tidak dapat dialihkan ke pengguna lain');
 $machineAttendance=row('SELECT id FROM absensi WHERE user_id=? AND tanggal=?',[$newUserId,'2026-08-18']);
 req('/process/absensi_delete_process',['csrf'=>$csrf,'id'=>$machineAttendance['id']]);
 ok((bool)row('SELECT id FROM absensi WHERE id=?',[(int)$machineAttendance['id']]),'Catatan mesin terlindungi dari penghapusan');
 db('DELETE FROM attendance_logs WHERE device_id=?',[$testDeviceId]);db('DELETE FROM device_users WHERE device_id=?',[$testDeviceId]);db('DELETE FROM absensi WHERE id=?',[(int)$machineAttendance['id']]);db('DELETE FROM devices WHERE id=?',[$testDeviceId]);$testDeviceId=null;
 $r=req('/users?search='.urlencode($username));ok(!str_contains($r['body'],"<script>alert(1)</script>")&&str_contains($r['body'],'&lt;script&gt;'),'Nama di-escape untuk mencegah XSS');
 $r=req('/process/user_add_process',['csrf'=>$csrf,'nama'=>'Dup','username'=>$username,'password'=>'PasswordTest_12345','role'=>'KARYAWAN']);ok($r['status']===303&&(int)row('SELECT COUNT(*) n FROM users WHERE username=?',[$username])['n']===1,'Username duplikat ditangani');
 $r=req('/process/absensi_process',['csrf'=>$csrf,'user_id'=>$newUserId,'tanggal'=>date('Y-m-d'),'status'=>'HADIR','catatan'=>'Tes HTTP']);ok($r['status']===303,'Input manual tersimpan');
 $a=row('SELECT * FROM absensi WHERE user_id=?',[$newUserId]);ok((bool)$a,'Catatan manual ada di database');
 req('/process/absensi_process',['csrf'=>$csrf,'user_id'=>$newUserId,'tanggal'=>date('Y-m-d'),'status'=>'ALPA']);ok((int)row('SELECT COUNT(*) n FROM absensi WHERE user_id=?',[$newUserId])['n']===1,'Input manual duplikat tidak menggandakan data');
 $r=req('/process/edit_absensi_process',['csrf'=>$csrf,'id'=>$a['id'],'status'=>'SAKIT','catatan'=>'Perbaikan tes']);ok($r['status']===303&&row('SELECT status FROM absensi WHERE id=?',[(int)$a['id']])['status']==='SAKIT','Koreksi status tersimpan');
 $r=req('/process/user_delete_process',['csrf'=>$csrf,'id'=>$newUserId]);ok($r['status']===303&&(bool)row('SELECT id FROM users WHERE id=?',[$newUserId]),'Akun berisi riwayat terlindungi dari penghapusan');
 $r=req('/export_excel');ok($r['status']===200&&str_contains($r['headers'],'text/csv')&&str_starts_with($r['body'],"\xEF\xBB\xBF"),'CSV UTF-8 valid');
 ok(str_contains($r['body'],"'=QA"),'Formula injection pada CSV dicegah');
 $r=req('/export_pdf');ok($r['status']===200&&str_starts_with($r['body'],'%PDF-'),'PDF berhasil dibuat');
 file_put_contents(__DIR__.'/../storage/report-test.pdf',$r['body']);
 req('/process/hari_libur_process',['csrf'=>$csrf,'tanggal'=>$holiday,'status'=>'aktif','keterangan'=>"Hari kerja ' khusus"]);
 ok(row('SELECT status FROM hari_libur WHERE tanggal=?',[$holiday])['status']==='aktif','Keterangan hari khusus dengan kutip aman');
 req('/process/absensi_delete_process',['csrf'=>$csrf,'id'=>$a['id']]);ok(!row('SELECT id FROM absensi WHERE id=?',[(int)$a['id']]),'Hapus catatan manual');
 req('/process/user_delete_process',['csrf'=>$csrf,'id'=>$newUserId]);ok(!row('SELECT id FROM users WHERE id=?',[$newUserId]),'Hapus akun tanpa riwayat');$newUserId=null;
 req('/logout',['csrf'=>$csrf]);$csrf=login_as('andi_demo');
 foreach(['/users','/user_add','/devices','/rekap','/hari_libur','/absensi','/export_pdf','/export_excel','/edit_absensi?id=1'] as $path)ok(req($path)['status']===403,'Karyawan dilarang mengakses '.$path);
 foreach(['/process/user_edit_process','/process/absensi_process','/process/device_process','/process/absensi_delete_process','/process/edit_absensi_process','/process/hari_libur_process'] as $path)ok(req($path,['csrf'=>$csrf,'id'=>1])['status']===403,'Karyawan tidak dapat memutasi '.$path);
 $r=req('/riwayat');ok(str_contains($r['body'],'Andi Pratama')&&!str_contains($r['body'],'Budi Santoso'),'Karyawan hanya melihat riwayat sendiri');
 ok(req('/api/fingerspot',[],['Content-Type: application/json'],'{}')['status']===401,'API lokal memerlukan token');
 $headers=['Content-Type: application/json','X-Ingest-Token: TestIngestToken_OnlyLocal_1234567890'];
 ok(req('/api/fingerspot',[],$headers,'{')['status']===400,'JSON rusak ditolak');
 ok(req('/api/fingerspot',[],$headers,json_encode(['serial_number'=>'UNKNOWN','data'=>[]]))['status']===403,'SN tidak dikenal ditolak API');
 $event=['SN'=>'DEMO-LAN-001','PIN'=>'0001','ScanDate'=>date('Y-m-d').' 07:53:00','VerifyMode'=>2,'IOMode'=>0,'WorkCode'=>0];
 $r=req('/api/fingerspot',[],$headers,json_encode(['serial_number'=>'DEMO-LAN-001','data'=>[$event]]));$payload=json_decode($r['body'],true);
 ok($r['status']===200&&$payload['duplicate']===1,'API lokal menerima data EasyLink secara idempoten');
 req('/logout',['csrf'=>$csrf]);
 echo "\n$passed pengujian HTTP lulus.\n";
}finally{
 if($excludedUserId){db('DELETE FROM absensi WHERE user_id=?',[$excludedUserId]);db('DELETE FROM device_users WHERE user_id=?',[$excludedUserId]);db('DELETE FROM users WHERE id=?',[$excludedUserId]);}
 if($demoDevice)db('UPDATE devices SET active=? WHERE id=?',[(int)$demoDevice['active'],(int)$demoDevice['id']]);
 if($testDeviceId){db('DELETE FROM attendance_logs WHERE device_id=?',[$testDeviceId]);db('DELETE FROM device_users WHERE device_id=?',[$testDeviceId]);db('DELETE FROM devices WHERE id=?',[$testDeviceId]);}
 if($newUserId){db('DELETE FROM absensi WHERE user_id=?',[$newUserId]);db('DELETE FROM users WHERE id=?',[$newUserId]);}
 db('DELETE FROM hari_libur WHERE tanggal=?',[$holiday]);
 if(is_file($jar))unlink($jar);
}
