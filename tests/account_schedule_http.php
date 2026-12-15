<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/fingerspot.php';
require __DIR__.'/../config/attendance_service.php';
require __DIR__.'/../config/attendance_queries.php';
if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Test database only.');
$host=$argv[1];$passed=0;$jars=[];
function ok($value,$label){global $passed;if(!$value)throw new RuntimeException('FAIL '.$label);$passed++;echo "PASS $label\n";}
function requestAs($actor,$path,$post=null){
    global $host,$jars;
    $jar=$jars[$actor]??=__DIR__.'/../storage/account-'.bin2hex(random_bytes(6)).'.cookies';
    $c=curl_init($host.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar,CURLOPT_TIMEOUT=>15,CURLOPT_PROXY=>'']);
    if($post!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);
    $body=curl_exec($c);if($body===false)throw new RuntimeException(curl_error($c));$status=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);
    return ['status'=>$status,'body'=>$body];
}
function csrf($body){preg_match('/name="csrf" value="([^"]+)"/',$body,$m);return $m[1]??'';}
function loginAs($actor,$username){$t=csrf(requestAs($actor,'/login')['body']);return requestAs($actor,'/process/login_process',['csrf'=>$t,'username'=>$username,'password'=>getenv('TEST_PASSWORD')]);}
function section($body,$id){$s=explode('id="'.$id.'"',$body,2)[1]??'';return explode('<div class="panel" id=',$s,2)[0];}
function settings($fields){$t=csrf(requestAs('super','/pengaturan_absensi')['body']);return requestAs('super','/process/attendance_settings_process',['csrf'=>$t]+$fields);}
try{
    $today=date('Y-m-d');$yesterday=date('Y-m-d',strtotime('-1 day'));$future=date('Y-m-d',strtotime('+2 days'));
    $hash=password_hash((string)getenv('TEST_PASSWORD'),PASSWORD_DEFAULT);
    db("INSERT INTO users(nama,username,password,role) VALUES('Status Fixture','status_fixture',?,'KARYAWAN')",[$hash]);$uid=$conn->insert_id;
    db("INSERT INTO users(nama,username,password,role) VALUES('Status Operator','status_operator',?,'ADMIN')",[$hash]);
    db("INSERT INTO devices(serial_number,nama,mode) VALUES('STATUS-TEST','Status Test','status')");$did=$conn->insert_id;
    db('INSERT INTO device_users(device_id,pin,user_id) VALUES(?,?,?)',[$did,'2468',$uid]);
    for($i=0;$i<28;$i++)db("INSERT INTO absensi(user_id,tanggal,status,jam_masuk,sumber) VALUES(?,?,'HADIR','08:30:00','MANUAL')",[$uid,date('Y-m-d',strtotime('-'.$i.' days'))]);
    $history=rows('SELECT * FROM absensi WHERE user_id=? ORDER BY id',[$uid]);$mapping=rows('SELECT * FROM device_users WHERE user_id=?',[$uid]);
    ok(loginAs('super','demo_admin')['status']===303,'Super Admin login');
    ok(loginAs('employee','status_fixture')['status']===303,'Employee initially logs in');
    $token=csrf(requestAs('employee','/dashboard')['body']);
    ok(requestAs('employee','/process/attendance_settings_process',['csrf'=>$token,'action'=>'account_status','id'=>$uid,'is_active'=>'0'])['status']===403,'Employee cannot change account status');
    ok(loginAs('operator','status_operator')['status']===303,'Operator login');
    $opToken=csrf(requestAs('operator','/dashboard')['body']);
    ok(requestAs('operator','/process/attendance_settings_process',['csrf'=>$opToken,'action'=>'schedule_delete','id'=>1])['status']===403,'Operator cannot delete schedules');
    ok(requestAs('super','/process/attendance_settings_process',['action'=>'account_status','id'=>$uid,'is_active'=>'0'])['status']===419,'Account status requires CSRF');
    $adminId=(int)row("SELECT id FROM users WHERE username='demo_admin'")['id'];
    settings(['action'=>'account_status','id'=>$adminId,'is_active'=>'0']);
    ok((int)row('SELECT is_active FROM users WHERE id=?',[$adminId])['is_active']===1,'Super Admin cannot be deactivated');
    settings(['action'=>'account_status','id'=>$uid,'is_active'=>'2']);
    ok((int)row('SELECT is_active FROM users WHERE id=?',[$uid])['is_active']===1,'Invalid status rejected');
    ok(settings(['action'=>'account_status','id'=>$uid,'is_active'=>'0','return_to'=>'users'])['status']===303,'Deactivate via management action');
    ok((int)row('SELECT is_active FROM users WHERE id=?',[$uid])['is_active']===0,'Account disabled in database');
    ok(requestAs('employee','/dashboard')['status']===303,'Existing employee session loses access');
    loginAs('employee','status_fixture');
    ok(str_contains(requestAs('employee','/login')['body'],'Username atau password tidak sesuai'),'Disabled employee cannot log in');
    $manualToken=csrf(requestAs('super','/absensi')['body']);
    ok(!str_contains(requestAs('super','/absensi')['body'],'Status Fixture'),'Inactive user absent from manual selector');
    $deviceHtml=requestAs('super','/devices')['body'];
    ok(!preg_match('/<option[^>]*>Status Fixture<\/option>/',$deviceHtml),'Inactive user absent from card mapping selector');
    requestAs('super','/process/absensi_process',['csrf'=>$manualToken,'user_id'=>$uid,'tanggal'=>$future,'status'=>'HADIR']);
    ok(!row('SELECT id FROM absensi WHERE user_id=? AND tanggal=?',[$uid,$future]),'Forged manual entry for inactive user blocked');
    $scan=['pin'=>'2468','scan'=>$today.' 07:59:00','verify'=>'3','status_scan'=>'0','cloud'=>['status_scan'=>'0']];
    $r=ingest_scan('STATUS-TEST',$scan);$log=row('SELECT * FROM attendance_logs WHERE id=?',[$r['log_id']]);
    ok(!$r['processed']&&$log['processing_state']==='REJECTED'&&$log['processed_at']!==null,'Inactive card scan finalized as rejected');
    $photos=['SELFIE'=>['key'=>'unused'],'WORK'=>['key'=>'unused']];
    try{save_outside_attendance($uid,bin2hex(random_bytes(32)),['latitude'=>-6.2,'longitude'=>106.8,'description'=>'test'],$photos,new DateTimeImmutable($today.' 08:00:00'));ok(false,'Inactive outside attendance blocked');}catch(InvalidArgumentException $e){ok(str_contains($e->getMessage(),'Akun'),'Inactive outside attendance blocked');}
    ok(rows('SELECT * FROM absensi WHERE user_id=? ORDER BY id',[$uid])===$history,'Disabling preserves all historical attendance');
    ok(rows('SELECT * FROM device_users WHERE user_id=?',[$uid])===$mapping&&row('SELECT password FROM users WHERE id=?',[$uid])['password']===$hash,'Disabling preserves mapping and password');
    $from=date('Y-m-d',strtotime('-27 days'));$path='/riwayat?dari='.$from.'&sampai='.$today;
    $body=requestAs('super',$path)['body'];
    ok(!str_contains(section($body,'riwayat-aktif'),'Status Fixture')&&str_contains(section($body,'riwayat-nonaktif'),'Status Fixture'),'History splits active and inactive accounts');
    ok(str_contains(section($body,'riwayat-nonaktif'),'page_inactive=2'),'Inactive table has its own next page');
    $body=requestAs('super',$path.'&page_inactive=2')['body'];
    ok(str_contains(section($body,'riwayat-nonaktif'),'halaman 2 /')&&str_contains(section($body,'riwayat-aktif'),'halaman 1 /'),'Pagination independent between groups');
    $body=requestAs('super','/rekap')['body'];
    ok(!str_contains(section($body,'rekap-aktif'),'Status Fixture')&&str_contains(section($body,'rekap-nonaktif'),'Status Fixture'),'Monthly recap splits active and inactive');
    $body=requestAs('super','/dashboard')['body'];
    ok(str_contains(section($body,'dashboard-nonaktif'),'Status Fixture'),'Dashboard preserves inactive attendance in separate table');
    ok(str_contains(requestAs('super','/export_excel')['body'],'Status Fixture'),'Export retains inactive history');
    settings(['action'=>'account_status','id'=>$uid,'is_active'=>'1']);
    ok(loginAs('employee','status_fixture')['status']===303&&requestAs('employee','/dashboard')['status']===200,'Reactivation restores login using same password');
    $r=ingest_scan('STATUS-TEST',$scan);
    ok($r['duplicate']&&!$r['processed']&&rows('SELECT * FROM absensi WHERE user_id=? ORDER BY id',[$uid])===$history,'Rejected scan cannot replay after reactivation');
    $scan['scan']=$today.' 08:15:00';$r=ingest_scan('STATUS-TEST',$scan);
    ok($r['processed'],'New scan accepted after reactivation');
    $body=requestAs('super','/rekap')['body'];
    ok(str_contains(section($body,'rekap-aktif'),'Status Fixture')&&!str_contains(section($body,'rekap-nonaktif'),'Status Fixture'),'Reactivated account returns to active table');
    db('DELETE FROM work_schedules');
    settings(['action'=>'schedule','effective_from'=>$today,'starts_at'=>'08:00','grace_minutes'=>'5']);
    $schedule=row('SELECT * FROM work_schedules WHERE effective_from=?',[$today]);
    ok($schedule&&$schedule['starts_at']==='08:00:00','Schedule creation remains supported');
    $snapshot=attendance_snapshot($today,$today,null,new DateTimeImmutable($today.' 12:00:00'),$uid);
    ok($snapshot['details'][0]['late_minutes']===10,'Schedule applies to lateness');
    $body=requestAs('super','/pengaturan_absensi?edit_schedule='.$schedule['id'])['body'];
    ok(str_contains($body,'value="schedule_update"')&&str_contains($body,'value="08:00"'),'Edit form populated with existing schedule');
    $beforeAttendance=rows('SELECT * FROM absensi WHERE user_id=? ORDER BY id',[$uid]);
    settings(['action'=>'schedule_update','id'=>$schedule['id'],'effective_from'=>$today,'starts_at'=>'08:20','grace_minutes'=>'0']);
    ok(row('SELECT starts_at FROM work_schedules WHERE id=?',[(int)$schedule['id']])['starts_at']==='08:20:00','Schedule edited');
    ok(attendance_snapshot($today,$today,null,new DateTimeImmutable($today.' 12:00:00'),$uid)['details'][0]['late_minutes']===0,'Edited schedule recalculates lateness');
    settings(['action'=>'schedule','effective_from'=>$future,'starts_at'=>'09:00','grace_minutes'=>'0']);
    settings(['action'=>'schedule_update','id'=>$schedule['id'],'effective_from'=>$future,'starts_at'=>'09:30','grace_minutes'=>'0']);
    ok(row('SELECT effective_from FROM work_schedules WHERE id=?',[(int)$schedule['id']])['effective_from']===$today,'Duplicate effective date rejected without overwriting');
    settings(['action'=>'schedule_update','id'=>$schedule['id'],'effective_from'=>$today,'starts_at'=>'25:00','grace_minutes'=>'-1']);
    ok(row('SELECT starts_at FROM work_schedules WHERE id=?',[(int)$schedule['id']])['starts_at']==='08:20:00','Invalid schedule update rejected');
    settings(['action'=>'schedule_update','id'=>$schedule['id'],'effective_from'=>$yesterday,'starts_at'=>'08:20','grace_minutes'=>'0']);
    ok(row('SELECT effective_from FROM work_schedules WHERE id=?',[(int)$schedule['id']])['effective_from']===$yesterday,'Existing schedule can correct a past effective date');
    db('INSERT INTO work_schedules(effective_from,starts_at,grace_minutes,created_by) VALUES(?,?,?,?)',[date('Y-m-d',strtotime('-2 days')),'08:05:00',0,$adminId]);$earlierId=$conn->insert_id;
    settings(['action'=>'schedule_delete','id'=>$schedule['id']]);
    ok(!row('SELECT id FROM work_schedules WHERE id=?',[(int)$schedule['id']]),'Schedule deletion works');
    ok(attendance_snapshot($today,$today,null,new DateTimeImmutable($today.' 12:00:00'),$uid)['details'][0]['late_minutes']===10,'Deleting a schedule falls back to the preceding schedule');
    settings(['action'=>'schedule_delete','id'=>$earlierId]);
    ok(!attendance_snapshot($today,$today,null,new DateTimeImmutable($today.' 12:00:00'),$uid)['lateness_configured'],'No applicable schedule disables lateness');
    settings(['action'=>'schedule_delete','id'=>$schedule['id']]);
    ok(str_contains(requestAs('super','/pengaturan_absensi')['body'],'Jadwal tidak ditemukan'),'Repeated deletion handled without server error');
    ok(rows('SELECT * FROM absensi WHERE user_id=? ORDER BY id',[$uid])===$beforeAttendance,'Schedule edits and deletion preserve attendance records');
    $audit=rows("SELECT details FROM audit_logs WHERE action='attendance_settings'");
    ok((bool)array_filter($audit,fn($a)=>str_contains($a['details'],'schedule_delete')&&str_contains($a['details'],'08:20:00')),'Audit retains deleted schedule details');
    ok((bool)array_filter($audit,fn($a)=>str_contains($a['details'],'account_status')),'Account status changes audited');
}finally{foreach($jars as $jar)if(is_file($jar))unlink($jar);}
echo "$passed pengujian status akun dan jadwal lulus.\n";
