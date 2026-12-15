<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/rate_limit.php';require __DIR__.'/../config/session_security.php';require __DIR__.'/../config/hari.php';
if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Test database only.');
$passed=0;
function ok($test,$label){global $passed;if(!$test)throw new RuntimeException('FAIL '.$label);$passed++;echo "PASS $label\n";}
$hash=password_hash('session-test',PASSWORD_DEFAULT);$now=100000;
$s=['authenticated_at'=>$now-100,'last_activity'=>$now-20,'credential_stamp'=>hash('sha256',$hash)];
ok(session_access_valid($s,$hash,$now),'Current session accepted');
ok(!session_access_valid(array_replace($s,['last_activity'=>$now-1800]),$hash,$now),'Idle session expires after 30 minutes');
ok(!session_access_valid(array_replace($s,['authenticated_at'=>$now-28800]),$hash,$now),'Session expires after eight hours despite activity');
ok(!session_access_valid($s,password_hash('new-password',PASSWORD_DEFAULT),$now),'Password change invalidates old session');
ok(!session_access_valid([],$hash,$now),'Legacy session must sign in again');
ok(!session_access_valid(array_replace($s,['last_activity'=>$now+1]),$hash,$now),'Future session timestamp rejected');
$key=hash('sha256','test-atomic-'.random_bytes(12));$processes=[];
for($i=0;$i<10;$i++){
 $code='require "config/rate_limit.php"; if(!str_ends_with((string)setting("DB_NAME"),"_test"))exit(2); echo consume_request_limits(["'.$key.'"=>[6,60]]) ? "yes" : "no";';
 $p=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));$processes[]=[$p,$pipes];
}
$accepted=0;foreach($processes as[$p,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException($err);if($out==='yes')$accepted++;}
ok($accepted===6,'Atomic limiter admits exactly six of ten concurrent workers');
db('UPDATE login_attempts SET window_start=DATE_SUB(NOW(),INTERVAL 61 SECOND) WHERE attempt_key=?',[$key]);
ok(consume_request_limits([$key=>[6,60]]),'Limiter window resets without extending a lockout');db('DELETE FROM login_attempts WHERE attempt_key=?',[$key]);
$key1=hash('sha256','ai-minute|987654');$key2=hash('sha256','ai-hour|987654');
for($i=0;$i<6;$i++)ok(ai_request_allowed(987654),'AI budget request '.($i+1));
$_SESSION=[];ok(!ai_request_allowed(987654),'Fresh PHP session cannot bypass account AI limit');
db('DELETE FROM login_attempts WHERE attempt_key IN (?,?)',[$key1,$key2]);
$original=rows('SELECT * FROM hari_libur ORDER BY id');
db("INSERT INTO hari_libur(tanggal,status,keterangan) VALUES('2036-01-02','libur','Calendar benchmark')");
function query_count():int{global $conn;return (int)$conn->query("SHOW SESSION STATUS LIKE 'Com_stmt_execute'")->fetch_assoc()['Value'];}
$before=query_count();$expected=[];
for($d=1;$d<=31;$d++){$date=sprintf('2036-01-%02d',$d);$expected[$date]=isHariLibur(null,$date);}
$baseline=query_count()-$before;
$cache=&holiday_cache();$cache=[];$before=query_count();preload_holidays('2036-01-01','2036-01-31');$actual=[];
for($u=0;$u<100;$u++)foreach($expected as$date=>$unused)$actual[$date]=isHariLibur(null,$date);
$optimized=query_count()-$before;
ok($baseline===31&&$optimized===1,'Calendar benchmark: 31 queries -> 1, even across 100 employees');
ok($actual===$expected,'Batched calendar preserves Sunday and explicit holiday rules');
db("DELETE FROM hari_libur WHERE tanggal='2036-01-02'");ok(rows('SELECT * FROM hari_libur ORDER BY id')===$original,'Calendar benchmark preserves existing data');
ok((bool)row("SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attendance_logs' AND COLUMN_NAME='processed_at' AND SEQ_IN_INDEX=1"),'Pending scans have a leading processed_at index');
echo "$passed pengujian keamanan dan performa lulus.\n";
