<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/database.php';
if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Test database only.');
$host=$argv[1];$jar=__DIR__.'/../storage/features-'.bin2hex(random_bytes(4)).'.cookies';$passed=0;
function req($path,$post=null){global $host,$jar;$c=curl_init($host.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar,CURLOPT_TIMEOUT=>15,CURLOPT_PROXY=>'']);if($post!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);$r=curl_exec($c);if($r===false)throw new RuntimeException(curl_error($c));$n=curl_getinfo($c,CURLINFO_HEADER_SIZE);$s=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);return ['status'=>$s,'body'=>substr($r,$n)];}
function ok($v,$s){global $passed;if(!$v)throw new RuntimeException('FAIL '.$s);$passed++;echo "PASS $s\n";}
function token($html){preg_match('/name="csrf" value="([^"]+)"/',$html,$m);return $m[1]??'';}
function login($username){$t=token(req('/login')['body']);ok(req('/process/login_process',['csrf'=>$t,'username'=>$username,'password'=>getenv('TEST_PASSWORD')])['status']===303,'Login '.$username);return token(req('/dashboard')['body']);}
try{
 ok(req('/api/admin_chat.php',[])['status']===404,'Removed chat API inaccessible');
 $csrf=login('demo_admin');
 ok(!str_contains(req('/dashboard')['body'],'attendance_reminders'),'Reminder menu removed');
 ok(req('/attendance_reminders')['status']===404,'Removed reminder page inaccessible');
 ok(req('/process/reminder_process',['csrf'=>$csrf])['status']===404,'Removed reminder action inaccessible');
 foreach(['/pengaturan_absensi']as$p){$r=req($p);ok($r['status']===200&&!preg_match('/Warning:|Fatal error:|Layanan belum tersedia/',$r['body']),'Feature page '.$p);}
 ok(req('/statistik')['status']===404,'Removed statistics page inaccessible');
 ok(req('/admin_chat')['status']===404,'Removed admin chat page inaccessible');
 ok(req('/process/attendance_settings_process',[])['status']===419,'Settings CSRF required');
 ok(req('/absensi_luar_toko')['status']===403,'Super Admin cannot attend outside');
 $proof=row("SELECT o.id,o.user_id FROM attendance_outside o JOIN users u ON u.id=o.user_id WHERE u.username='feature_outside'");
 ok(req('/bukti_absensi?id='.$proof['id'])['status']===200,'Admin sees outside proof');
 req('/logout',['csrf'=>$csrf]);$csrf=login('feature_other');
 foreach(['/pengaturan_absensi']as$p)ok(req($p)['status']===403,'Employee forbidden '.$p);
 ok(req('/statistik')['status']===404,'Employee sees removed statistics as 404');
 ok(req('/admin_chat')['status']===404,'Employee sees removed admin chat as 404');
 ok(req('/api/admin_chat.php',['csrf'=>$csrf])['status']===404,'Removed chat API stays inaccessible');
 ok(req('/bukti_absensi?id='.$proof['id'])['status']===404,'Another employee cannot see proof');
 $eid=(int)row('SELECT id FROM attendance_evidence WHERE outside_id=? LIMIT 1',[(int)$proof['id']])['id'];
 ok(req('/api/attendance_evidence.php?id='.$eid)['status']===404,'Photo IDOR rejected');
 ok(req('/absensi_luar_toko')['status']===200,'Outside form renders for employee');
 ok(req('/process/absensi_luar_toko_process',[])['status']===419,'Outside CSRF required');
 req('/logout',['csrf'=>$csrf]);$csrf=login('feature_outside');
 ok(req('/bukti_absensi?id='.$proof['id'])['status']===200,'Owner sees proof');
 foreach(['/config/features.local.php','/database/features.sql','/scripts/migrate_features.php']as$p)ok(req($p)['status']===404,'Private file blocked '.$p);
 db('UPDATE users SET is_active=0 WHERE id=?',[(int)$proof['user_id']]);
 ok(req('/dashboard')['status']===303,'Existing session revoked for inactive user');
}finally{if(is_file($jar))unlink($jar);}
echo "$passed pengujian HTTP fitur lulus.\n";
