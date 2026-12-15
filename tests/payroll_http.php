<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/database.php';
if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Test database only.');
$host=$argv[1];$jar=__DIR__.'/../storage/payroll-'.bin2hex(random_bytes(4)).'.cookies';$passed=0;
function req($path,$post=null){global $host,$jar;$c=curl_init($host.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar,CURLOPT_TIMEOUT=>15,CURLOPT_PROXY=>'']);if($post!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);$r=curl_exec($c);if($r===false)throw new RuntimeException(curl_error($c));$n=curl_getinfo($c,CURLINFO_HEADER_SIZE);$s=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);if($path==='/asisten_saya'&&$post!==null&&$s===303)return req($path);return ['status'=>$s,'body'=>substr($r,$n)];}
function ok($v,$s){global $passed;if(!$v)throw new RuntimeException('FAIL '.$s);$passed++;echo "PASS $s\n";}
function token($html){preg_match('/name="csrf" value="([^"]+)"/',$html,$m);return $m[1]??'';}
function login($username){$t=token(req('/login')['body']);ok(req('/process/login_process',['csrf'=>$t,'username'=>$username,'password'=>getenv('TEST_PASSWORD')])['status']===303,'Login '.$username);return token(req('/dashboard')['body']);}
function counts(){return [row('SELECT COUNT(*) n FROM absensi')['n'],row('SELECT COUNT(*) n FROM audit_logs')['n']];}
try{
 ok(req('/kalkulator_gaji')['status']===303,'Calculator requires login');
 $csrf=login('andi_demo');ok(req('/kalkulator_gaji')['status']===200,'Calculator form renders');
 ok(req('/asisten_saya',['question'=>'absensi'])['status']===419,'Personal assistant CSRF enforced');
 $answer=req('/asisten_saya',['csrf'=>$csrf,'question'=>'Jam berapa saya masuk hari ini?','user_id'=>999999,'from'=>date('Y-m-d'),'to'=>date('Y-m-d')]);
 ok($answer['status']===200&&str_contains($answer['body'],'JAWABAN UNTUK Andi Pratama'),'Assistant uses authenticated identity');
 ok(!str_contains($answer['body'],'JAWABAN UNTUK Budi'),'Injected user ID ignored');
 $escaped=req('/asisten_saya',['csrf'=>$csrf,'question'=>'<script>alert(1)</script> absensi hari ini']);
 ok(!str_contains($escaped['body'],'<script>alert(1)</script>')&&str_contains($escaped['body'],'&lt;script&gt;'),'Question HTML escaped');
 ok(str_contains(req('/asisten_saya',['csrf'=>$csrf,'question'=>['absensi']])['body'],'Formulir tidak valid'),'Array question rejected');
 ok(str_contains(req('/asisten_saya',['csrf'=>$csrf,'question'=>'absensi','from'=>'2030-02-31','to'=>date('Y-m-d')])['body'],'Tanggal harus valid'),'Invalid report period explained');
 ok(req('/process/payroll_process',[])['status']===419,'Calculator CSRF enforced');
 ok(req('/process/payroll_process')['status']===405,'Calculator requires POST');
 $noResult=req('/asisten_saya',['csrf'=>$csrf,'question'=>'Berapa estimasi gaji saya?']);ok(str_contains($noResult['body'],'isi nominal serta tanggal gajian terlebih dahulu'),'Assistant requests missing inputs');
 $dailyAmount='Rp'.number_format(intdiv(3000000,(int)date('t')),0,',','.');$before=counts();$request=['csrf'=>$csrf,'salary'=>'3000000','payday'=>date('j'),'paymonth'=>date('n'),'user_id'=>999999,'today'=>'2099-12-31','year'=>2099];
 ok(req('/process/payroll_process',$request)['status']===303,'Payroll calculated via backend');
 $body=req('/kalkulator_gaji')['body'];ok(str_contains($body,$dailyAmount),'Only own current day counted with correct calendar rate');
 ok(!str_contains($body,'2099'),'Client supplied date and year ignored');
 ok(counts()===$before,'Calculator does not write attendance or audit log');
 ok(str_contains(req('/asisten_saya',['csrf'=>$csrf,'question'=>'Berapa estimasi gaji saya?'])['body'],$dailyAmount),'Assistant explains saved backend amount');
 req('/process/payroll_process',array_replace($request,['payday'=>31,'paymonth'=>2]));ok(str_contains(req('/kalkulator_gaji')['body'],'Tanggal gajian tidak valid'),'Invalid date explained');
 ok(str_contains(req('/asisten_saya',['csrf'=>$csrf,'question'=>'gaji'])['body'],'isi nominal serta tanggal gajian terlebih dahulu'),'Invalid request discards stale result');
 req('/process/payroll_process',$request);req('/process/payroll_process',['csrf'=>$csrf,'action'=>'clear']);ok(!str_contains(req('/kalkulator_gaji')['body'],$dailyAmount),'Employee can clear session estimate');
 req('/process/payroll_process',$request);req('/logout',['csrf'=>$csrf]);$csrf=login('budi_demo');ok(str_contains(req('/asisten_saya',['csrf'=>$csrf,'question'=>'gaji'])['body'],'isi nominal serta tanggal gajian terlebih dahulu'),'New login cannot see previous salary');
 req('/logout',['csrf'=>$csrf]);$csrf=login('demo_admin');
 ok(req('/kalkulator_gaji')['status']===403,'Super Admin excluded from personal calculator');
 $date='2038-05-05';req('/process/hari_libur_process',['csrf'=>$csrf,'tanggal'=>$date,'status'=>'libur','keterangan'=>'Payroll fixture','payroll_paid'=>'1']);
 $holiday=row('SELECT * FROM hari_libur WHERE tanggal=?',[$date]);ok((int)$holiday['payroll_paid']===1&&!empty($holiday['payroll_approved_by']),'Super Admin approves paid holiday');
 $holidayBefore=$holiday;
 req('/logout',['csrf'=>$csrf]);$csrf=login('operator_demo');
 ok(req('/process/hari_libur_process',['csrf'=>$csrf,'action'=>'payroll','id'=>$holiday['id'],'payroll_paid'=>'0'])['status']===403,'Ordinary admin cannot revoke approval');
 req('/process/hari_libur_process',['csrf'=>$csrf,'hapus'=>$holiday['id']]);ok(row('SELECT * FROM hari_libur WHERE id=?',[(int)$holiday['id']])===$holidayBefore,'Ordinary admin cannot delete paid holiday');
 req('/process/hari_libur_process',['csrf'=>$csrf,'tanggal'=>$date,'status'=>'aktif','keterangan'=>'Changed']);ok(row('SELECT * FROM hari_libur WHERE id=?',[(int)$holiday['id']])===$holidayBefore,'Ordinary admin cannot change approved date');
 db('DELETE FROM hari_libur WHERE id=?',[(int)$holiday['id']]);
}finally{if(is_file($jar))unlink($jar);}
echo "$passed pengujian HTTP kalkulator lulus.\n";
