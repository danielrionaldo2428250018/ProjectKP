<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/turnstile.php';
$passed=0;
function ok($value,$label){global $passed;if(!$value)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";$passed++;}
foreach(['TURNSTILE_ENABLED'=>'1','TURNSTILE_HOSTNAME'=>'localdan.web.id','TURNSTILE_SITE_KEY'=>'fixture-public','TURNSTILE_SECRET_KEY'=>'fixture-private']as$k=>$v)putenv("$k=$v");
$context=str_repeat('a',64);
$valid=['success'=>true,'hostname'=>'localdan.web.id','action'=>'login','cdata'=>$context];
ok(turnstile_ready(),'Complete configuration ready');
ok(turnstile_response_valid($valid,'localdan.web.id',$context),'Valid provider result accepted');
foreach([
    ['success'=>false],['success'=>'true'],['hostname'=>'attacker.example'],
    ['hostname'=>['localdan.web.id']],['action'=>'signup'],['cdata'=>str_repeat('b',64)],['cdata'=>[]]
]as$change)ok(!turnstile_response_valid(array_replace($valid,$change),'localdan.web.id',$context),'Reject modified '.array_key_first($change));
ok(!turnstile_response_valid([],'localdan.web.id',$context),'Empty response rejected');
foreach([null,[],str_repeat('a',2049),'','  ']as$token)ok(!turnstile_verify($token),'Malformed token rejected before network');
putenv('TURNSTILE_SECRET_KEY=');ok(!turnstile_ready()&&!turnstile_verify('forged'),'Missing secret fails closed');
putenv('TURNSTILE_SECRET_KEY=1x0000000000000000000000000000000AA');ok(!turnstile_ready(),'Public dummy secret rejected');
putenv('TURNSTILE_SECRET_KEY=fixture-private');putenv('TURNSTILE_HOSTNAME=https://localdan.web.id/path');ok(!turnstile_ready(),'Hostname cannot contain URL or path');
putenv('TURNSTILE_ENABLED=0');ok(!turnstile_enabled(),'Explicitly disabled preserves existing login');
echo "$passed pengujian Turnstile lulus.\n";
