<?php
if(PHP_SAPI!=='cli')exit;
$host=$argv[1];$jar=tempnam(sys_get_temp_dir(),'turnstile');$passed=0;
function ok($value,$label){global $passed;if(!$value)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";$passed++;}
function req($path,$post=null){global $host,$jar;$c=curl_init($host.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_PROXY=>'',CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar]);if($post!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);$r=curl_exec($c);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);return [$status,$r];}
try{
 [$status,$html]=req('/login');preg_match('/name="csrf" value="([^"]+)"/',$html,$m);$csrf=$m[1]??'';
 ok($status===200&&$csrf!=='','Login renders with Turnstile enabled');
 ok(str_contains($html,'id="login-turnstile"')&&str_contains($html,'disabled data-verification-submit'),'Widget and disabled submit present');
 ok(str_contains($html,"script-src 'self' https://challenges.cloudflare.com")&&str_contains($html,"frame-src 'self' https://challenges.cloudflare.com"),'CSP permits only required challenge origin');
 ok(!str_contains($html,'fixture-private'),'Secret not included in response');
 foreach([null,[],str_repeat('x',2049)]as$token){
  $post=['csrf'=>$csrf,'username'=>'demo_admin','password'=>(string)getenv('TEST_PASSWORD')];
  if($token!==null)$post['cf-turnstile-response']=$token;
  [$status]=req('/process/login_process',$post);
  ok($status===303&&str_contains(req('/login')[1],'Verifikasi keamanan belum berhasil'),'Direct POST without usable verification denied');
 }
 ok(req('/dashboard')[0]===303,'Rejected submissions cannot establish authenticated session');
 ok(req('/process/login_process',['username'=>'demo_admin','password'=>'anything'])[0]===419,'CSRF remains required');
 echo "$passed pengujian HTTP Turnstile lulus.\n";
}finally{unlink($jar);}
