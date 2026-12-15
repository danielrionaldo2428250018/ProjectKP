<?php
if(PHP_SAPI!=='cli'||!str_ends_with((string)getenv('DB_NAME'),'_test'))exit(1);
$passed=0;$dir=getenv('EVIDENCE_STORAGE_PATH');$files=[];
function upload($path,$mime,$name){$c=curl_init('http://127.0.0.1:18102/');curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>['photo'=>new CURLFile($path,$mime,$name)],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_PROXY=>'']);$body=curl_exec($c);$code=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);return [$code,json_decode($body,true)];}
function ok($v,$s){global $passed;if(!$v)throw new RuntimeException('FAIL '.$s);$passed++;echo "PASS $s\n";}
try{
 $input=$dir.'/input.png';$files[]=$input;$im=imagecreatetruecolor(12,12);imagepng($im,$input);imagedestroy($im);file_put_contents($input,'<?php echo "unexpected"; ?>',FILE_APPEND);
 [$code,$r]=upload($input,'image/png','../../evil.php');ok($code===200,'Image accepted independent of hostile filename');$files[]=$r['path'];
 ok(preg_match('/^[a-f0-9]{64}\.jpg$/D',$r['key'])===1,'Random server filename');
 ok((new finfo(FILEINFO_MIME_TYPE))->file($r['path'])==='image/jpeg'&&!str_contains(file_get_contents($r['path']),'<?php'),'JPEG rewrite removes appended executable');
 $fake=$dir.'/fake.jpg';$files[]=$fake;file_put_contents($fake,'<?php echo 1;');ok(upload($fake,'image/jpeg','photo.jpg')[0]===422,'Fake image MIME rejected');
 file_put_contents($fake,str_repeat('x',5*1024*1024+1));ok(upload($fake,'image/jpeg','big.jpg')[0]===422,'Oversized upload rejected');
 $im=imagecreatetruecolor(6001,2);imagepng($im,$input);imagedestroy($im);ok(upload($input,'image/png','wide.png')[0]===422,'Excess dimensions rejected');
}finally{foreach($files as$file)if(is_file($file))unlink($file);}
echo "$passed pengujian upload lulus.\n";
