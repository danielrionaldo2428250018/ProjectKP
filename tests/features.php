<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/attendance_service.php';
require __DIR__.'/../config/fingerspot.php';
require __DIR__.'/../config/reminders.php';
require __DIR__.'/../config/chatbot.php';
if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Test database only.');
$passed=0;
function ok($condition,$label){global $passed;if(!$condition)throw new RuntimeException('FAIL '.$label);$passed++;echo "PASS $label\n";}
function rejects($fn,$label){try{$fn();}catch(InvalidArgumentException $e){ok(true,$label);return;}ok(false,$label);}
function person($name,$role='KARYAWAN') {global $conn;db('INSERT INTO users(nama,username,password,role) VALUES(?,?,?,?)',[$name,$name,password_hash((string)getenv('TEST_PASSWORD'),PASSWORD_DEFAULT),$role]);return $conn->insert_id;}
function photos(){return ['SELFIE'=>['key'=>bin2hex(random_bytes(32)).'.jpg','mime'=>'image/jpeg','bytes'=>100,'hash'=>str_repeat('a',64)],'WORK'=>['key'=>bin2hex(random_bytes(32)).'.jpg','mime'=>'image/jpeg','bytes'=>100,'hash'=>str_repeat('b',64)]];}
$date=date('Y-m-d');$morning=new DateTimeImmutable($date.' 08:00:00');$noon=new DateTimeImmutable($date.' 10:00:00');
$race=person('feature_concurrent');$workers=[];
for($i=0;$i<2;$i++){$process=proc_open([PHP_BINARY,__DIR__.'/outside_worker.php',(string)$race],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$workers[]=[$process,$pipes];}
$results=[];foreach($workers as[$process,$pipes]){$results[]=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($process)!==0)throw new RuntimeException($errors);}
sort($results);ok($results===['CREATED','REJECTED'],'Concurrent submissions serialize per employee');
ok((int)row('SELECT COUNT(*) n FROM absensi WHERE user_id=?',[$race])['n']===1,'Concurrent submissions create only one daily attendance');
db("INSERT INTO hari_libur(tanggal,status,keterangan) VALUES(?,'kerja','Fixture') ON DUPLICATE KEY UPDATE status='kerja'",[$date]);
$uid=person('feature_outside');$other=person('feature_other');$inactive=person('feature_inactive');db('UPDATE users SET is_active=0 WHERE id=?',[$inactive]);$super=person('feature_super','SUPER_ADMIN');
$data=['latitude'=>'-6.2','longitude'=>'106.8','accuracy'=>'12.5','description'=>'Pekerjaan di lokasi pelanggan'];$key=bin2hex(random_bytes(32));
foreach(['07:54:59'=>false,'07:55:00'=>true,'08:55:59'=>true,'08:56:00'=>false]as$t=>$expected)ok(outside_window(new DateTimeImmutable($date.' '.$t))===$expected,'Window '.$t);
rejects(fn()=>save_outside_attendance($uid,$key,$data,photos(),$morning->setTime(9,0)),'Server time rejects late submission');
rejects(fn()=>save_outside_attendance($inactive,$key,$data,photos(),$morning),'Inactive rejected');
rejects(fn()=>save_outside_attendance($super,$key,$data,photos(),$morning),'Super Admin excluded');
rejects(fn()=>save_outside_attendance($uid,$key,array_replace($data,['latitude'=>91]),photos(),$morning),'Invalid GPS rejected');
rejects(fn()=>save_outside_attendance($uid,$key,$data,[], $morning),'Both photos mandatory');
$id=save_outside_attendance($uid,$key,$data,photos(),$morning);
ok($id>0 && (int)row('SELECT COUNT(*) n FROM attendance_evidence WHERE outside_id=?',[$id])['n']===2,'Outside and two evidence records committed');
ok(save_outside_attendance($uid,$key,$data,photos(),$morning)===$id,'Retry returns existing proof');
rejects(fn()=>save_outside_attendance($uid,bin2hex(random_bytes(32)),$data,photos(),$morning),'Second daily outside entry rejected');
rejects(fn()=>save_outside_attendance($other,$key,$data,photos(),$morning),'Request belongs to original user');
db("INSERT INTO devices(serial_number,nama,mode) VALUES('FEATURE-DEVICE','Fixture','first_last')");$did=$conn->insert_id;
db('INSERT INTO device_users(device_id,pin,user_id) VALUES(?,?,?)',[$did,'00003',$uid]);
$scan=['pin'=>'00003','scan'=>$date.' 08:15:00','verify'=>'3','status_scan'=>'0','cloud'=>['status_scan'=>'0']];
$before=row('SELECT * FROM absensi WHERE user_id=?',[$uid]);$r=ingest_scan('FEATURE-DEVICE',$scan);
ok(!$r['processed'] && row('SELECT processing_state FROM attendance_logs WHERE id=?',[$r['log_id']])['processing_state']==='CONFLICT','Machine after outside retained as conflict');
ok(row('SELECT * FROM absensi WHERE user_id=?',[$uid])===$before,'Machine leaves outside unchanged');
$r=ingest_scan('FEATURE-DEVICE',$scan);ok($r['duplicate']&&!$r['processed'],'Conflicting retry is idempotent');
db("UPDATE absensi SET sumber='MANUAL',status='IZIN' WHERE user_id=?",[$uid]);$before=row('SELECT * FROM absensi WHERE user_id=?',[$uid]);$scan['scan']=$date.' 08:20:00';ingest_scan('FEATURE-DEVICE',$scan);
ok(row('SELECT * FROM absensi WHERE user_id=?',[$uid])===$before,'Outside protection survives manual correction');
db('INSERT INTO device_users(device_id,pin,user_id) VALUES(?,?,?)',[$did,'00004',$other]);$scan['pin']='00004';$scan['scan']=$date.' 08:10:00';ingest_scan('FEATURE-DEVICE',$scan);
ok(row('SELECT sumber_masuk FROM absensi WHERE user_id=?',[$other])['sumber_masuk']==='RFID','Cloud card source recorded');
rejects(fn()=>save_outside_attendance($other,bin2hex(random_bytes(32)),$data,photos(),$morning),'Outside after RFID blocked');
ok(scan_source(['integration'=>'CLOUD','verify_method'=>'1'])==='FINGERPRINT','Fingerprint classified');
ok(scan_source(['verify_method'=>'2'])==='FINGERSPOT','Unknown method not guessed');
$snap=attendance_snapshot($date,$date,null,$noon);ok(!$snap['lateness_configured']&&$snap['late']===0,'Lateness remains off without schedule');
$retired=collect_reminders(true,$noon);
ok(!$retired['eligible'] && $retired['candidates']===0,'Retired collector performs no action without reminder table');
ok(!row("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attendance_reminders'"),'New installations omit reminder table');
db('INSERT INTO work_schedules(effective_from,starts_at,grace_minutes,created_by) VALUES(?,?,?,?)',[$date,'08:00:00',5,$super]);
$snap=attendance_snapshot($date,$date,null,$noon);$details=array_column($snap['details'],null,'user_id');ok($details[$other]['late_minutes']===5,'Explicit schedule computes lateness in PHP');
db('DELETE FROM work_schedules');
rejects(fn()=>chat_intent('hapus semua absensi'),'Chat write request rejected');
$reader='r_'.bin2hex(random_bytes(5));$pw=bin2hex(random_bytes(20));$database=(string)setting('DB_NAME');
try{
 $conn->query("CREATE USER '$reader'@'127.0.0.1' IDENTIFIED BY '$pw'");foreach(['users'=>'id,nama,role,is_active,attendance_required,employment_start,employment_end','absensi'=>'id,user_id,tanggal,status,jam_masuk,sumber,sumber_masuk','hari_libur'=>'tanggal,status','work_schedules'=>'effective_from,starts_at,grace_minutes','attendance_logs'=>'id,processed_at,scanned_at']as$table=>$columns)$conn->query("GRANT SELECT ($columns) ON `$database`.$table TO '$reader'@'127.0.0.1'");
 putenv('REPORT_DB_USER='.$reader);putenv('REPORT_DB_PASSWORD='.$pw);putenv('GEMINI_ENABLED=0');
 $answer=chat_answer('Siapa yang menggunakan RFID?',$date,$date);ok(in_array($other,array_column($answer['people'],'user_id'),true),'Read-only chatbot answers fixed query');
 $conn->query("GRANT SELECT (user_id) ON `$database`.attendance_logs TO '$reader'@'127.0.0.1'");
 $single=chat_answer('Siapa yang menggunakan RFID?',$date,$date,$other);
 ok($single['scope']['user_id']===$other&&array_unique(array_column($single['people'],'user_id'))===[$other],'Employee filter scopes records and label');
 $one=chat_answer('ringkasan',$date,$date,$uid);
 ok(str_contains($one['answer'],'0 hari hadir, 1 izin/sakit')&&$one['scope']['user_id']===$uid,'One employee counts exclude other employees');
 rejects(fn()=>chat_answer('ringkasan',$date,$date,$super),'Super admin cannot be selected as employee');
 rejects(fn()=>chat_answer('ringkasan',$date,$date,2147483647),'Unknown employee never falls back to team');
 $scopeSnap=attendance_snapshot($date,$date,null,$noon,$other);
 $payload=chat_ai_statistics($scopeSnap,true);
 ok($payload['scope']==='employee'&&$payload['present']===1&&!isset($payload['details'],$payload['days'])&&!str_contains(json_encode($payload),'feature_other'),'AI payload contains only scoped anonymous statistics');
 $inactiveAnswer=chat_answer('ringkasan',$date,$date,$inactive);
 ok(str_contains($inactiveAnswer['scope']['label'],'nonaktif'),'Inactive employee explicitly labeled');
 $beforePending=attendance_snapshot($date,$date,null,$noon,$other)['pending_scans'];
 $hashes=[];
 foreach([$other,$uid,null]as$scanUser){$hash=bin2hex(random_bytes(32));$hashes[]=$hash;db('INSERT INTO attendance_logs(device_id,pin,user_id,scanned_at,verify_method,status_scan,event_hash,raw_payload) VALUES(?,?,?,?,?,?,?,?)',[$did,'scope-test',$scanUser,$date.' 08:00:00','3','0',$hash,'{}']);}
 $scopedPending=attendance_snapshot($date,$date,null,$noon,$other);
 ok($scopedPending['pending_scans']===$beforePending+1,'Pending scans exclude other users and unknown owners');
 foreach($hashes as$hash)db('DELETE FROM attendance_logs WHERE event_hash=?',[$hash]);
 putenv('GEMINI_ENABLED=1');putenv('GEMINI_API_KEY=');$fallback=chat_answer('ringkasan',$date,$date);ok($fallback['ai']===null&&$fallback['notice']!==null&&$fallback['answer']!=='','AI failure preserves deterministic answer');putenv('GEMINI_ENABLED=0');
 $read=chat_reader_connection();try{$read->query("UPDATE users SET nama='tamper' WHERE id=$uid");ok(false,'Read-only account rejects write');}catch(mysqli_sql_exception $e){ok(true,'Read-only account rejects write');}finally{$read->rollback();$read->close();}
}finally{$conn->query("DROP USER IF EXISTS '$reader'@'127.0.0.1'");}
echo "$passed pengujian fitur lulus.\n";
