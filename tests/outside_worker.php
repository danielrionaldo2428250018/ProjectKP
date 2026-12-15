<?php
if(PHP_SAPI!=='cli'||!str_ends_with((string)getenv('DB_NAME'),'_test'))exit(1);
require __DIR__.'/../config/attendance_service.php';
$photos=[];foreach(['SELFIE','WORK']as$k)$photos[$k]=['key'=>bin2hex(random_bytes(32)).'.jpg','mime'=>'image/jpeg','bytes'=>100,'hash'=>str_repeat('a',64)];
try{save_outside_attendance((int)$argv[1],bin2hex(random_bytes(32)),['latitude'=>'-6.2','longitude'=>'106.8','description'=>'Concurrent fixture'],$photos,new DateTimeImmutable(date('Y-m-d').' 08:00:00'));echo 'CREATED';}
catch(InvalidArgumentException $e){echo 'REJECTED';}
