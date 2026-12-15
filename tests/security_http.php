<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/database.php';
if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Test database only.');
$host=$argv[1];$jar=__DIR__.'/../storage/security-'.bin2hex(random_bytes(6)).'.cookies';$passed=0;$files=[];$photos=[];
function ok($test,$label){global $passed;if(!$test)throw new RuntimeException('FAIL '.$label);$passed++;echo "PASS $label\n";}
function req($path,$post=null,$headers=[],$multipart=false){global $host,$jar;$c=curl_init($host.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_PROXY=>'',CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar,CURLOPT_HTTPHEADER=>$headers]);if($post!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$multipart?$post:http_build_query($post)]);$r=curl_exec($c);$s=curl_getinfo($c,CURLINFO_HTTP_CODE);$n=curl_getinfo($c,CURLINFO_HEADER_SIZE);curl_close($c);return ['status'=>$s,'headers'=>substr($r,0,$n),'body'=>substr($r,$n)];}
function token($body){preg_match('/name="csrf" value="([^"]+)"/',$body,$m);return $m[1]??'';}
function login($name,$pw){$t=token(req('/login')['body']);return req('/process/login_process',['csrf'=>$t,'username'=>$name,'password'=>$pw]);}
try{
 $r=req('/login');$t=token($r['body']);
 ok(str_contains($r['headers'],"script-src 'self'")&&str_contains($r['headers'],"frame-ancestors 'none'"),'CSP blocks inline scripts and framing');
 ok(str_contains($r['headers'],'geolocation=(self)')&&str_contains($r['headers'],'camera=(self)'),'Location and camera remain available on same origin');
 ok(!str_contains(strtolower($r['headers']),'x-powered-by:'),'PHP version header removed');
 ok(str_contains(strtolower($r['headers']),'httponly')&&str_contains(strtolower($r['headers']),'samesite=lax'),'Session cookie HttpOnly and SameSite');
 ok(str_contains(strtolower($r['headers']),'no-store'),'Private pages not cached');
 req('/process/login_process',['csrf'=>$t,'username'=>['bad'],'password'=>['bad']]);$r=req('/login');
 ok(!str_contains($r['body'],'Warning:')&&str_contains($r['body'],'Username atau password'),'Malformed login rejected cleanly');
 $asset='/assets/style.css?v='.substr(hash_file('sha256',__DIR__.'/../assets/style.css'),0,16);$r=req($asset);
 ok(str_contains($r['headers'],'max-age=31536000, immutable'),'Versioned stylesheet cached');
 preg_match('/ETag: ([^\r\n]+)/i',$r['headers'],$m);$r=req($asset,null,['If-None-Match: '.$m[1]]);
 ok($r['status']===304&&$r['body']==='','Unchanged asset returns 304 without body');
 ok(str_contains(req('/assets/style.css')['headers'],'max-age=0, must-revalidate'),'Unversioned asset must revalidate');
 foreach(['/config/local.php.bak','/storage/backup.sql','/.env','/assets/.htaccess']as$path)ok(req($path)['status']===404,'Private path denied '.$path);
 db("INSERT INTO users(nama,username,password,role) VALUES('Security fixture','security_fixture',?,'KARYAWAN')",[password_hash((string)getenv('TEST_PASSWORD'),PASSWORD_DEFAULT)]);$uid=$conn->insert_id;
 login('security_fixture',getenv('TEST_PASSWORD'));$t=token(req('/profile')['body']);
 $file=tempnam(sys_get_temp_dir(),'profile');$files[]=$file;$img=imagecreatetruecolor(1200,800);imagepng($img,$file);imagedestroy($img);file_put_contents($file,"<?php echo 'APPENDED_PAYLOAD'; ?>",FILE_APPEND);
 ok(req('/process/profil_update',['csrf'=>$t,'foto'=>new CURLFile($file,'image/png','image.png')],[],true)['status']===303,'Profile upload accepted');
 $name=row('SELECT foto FROM users WHERE id=?',[$uid])['foto'];$path=__DIR__.'/../uploads/profile/'.$name;$photos[]=$path;$info=getimagesize($path);
 ok($info[0]===512&&$info[1]===341&&$info['mime']==='image/jpeg','Profile resized to 512 px and re-encoded');
 ok(!str_contains(file_get_contents($path),'APPENDED_PAYLOAD'),'Appended executable content removed');
 $bad=tempnam(sys_get_temp_dir(),'profilebad');$files[]=$bad;file_put_contents($bad,'not an image');req('/process/profil_update',['csrf'=>$t,'foto'=>new CURLFile($bad,'image/jpeg','bad.jpg')],[],true);
 ok(row('SELECT foto FROM users WHERE id=?',[$uid])['foto']===$name,'Invalid upload preserves prior profile');
 for($i=0;$i<9;$i++)req('/process/profil_update',['csrf'=>$t,'foto'=>new CURLFile($bad,'image/jpeg','bad.jpg')],[],true);
 ok(str_contains(req('/profile')['body'],'Maksimal 10 unggahan'),'Repeated uploads capped per account');
 db('UPDATE users SET password=? WHERE id=?',[password_hash('ChangedPassword_2026',PASSWORD_DEFAULT),$uid]);
 ok(req('/dashboard')['status']===303,'Password reset revokes an existing session');
 // Failed attempts persist across freshly created browser sessions and username casing.
 for($i=0;$i<10;$i++){if(is_file($jar))unlink($jar);login($i%2?'SECURITY_FIXTURE':'security_fixture','wrong-password');}
 if(is_file($jar))unlink($jar);login('security_fixture','ChangedPassword_2026');
 ok(str_contains(req('/login')['body'],'Terlalu banyak percobaan'),'Account budget blocks correct login after ten failures across sessions');
 $key=hash('sha256','login-account|'.$uid);db('UPDATE login_attempts SET window_start=DATE_SUB(NOW(),INTERVAL 16 MINUTE) WHERE attempt_key=?',[$key]);
 login('security_fixture','ChangedPassword_2026');ok(req('/dashboard')['status']===200,'Account accessible when rate window expires');
 echo "$passed pengujian HTTP keamanan lulus.\n";
}finally{foreach(array_merge($files,$photos,[$jar])as$file)if(is_file($file))unlink($file);}
