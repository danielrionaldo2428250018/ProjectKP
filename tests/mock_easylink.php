<?php
// Test-only HTTP fixture, run separately on loopback with php -S.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
header('Content-Type: application/json');
if($_SERVER['REQUEST_METHOD']!=='POST'||($_POST['sn']??'')!=='DEMO-LAN-001'){http_response_code(400);echo '{"Result":false}';exit;}
if($path==='/dev/info'){echo json_encode(['Result'=>true,'DEVINFO'=>['User'=>'4','Presensi'=>'6']]);exit;}
if($path==='/scanlog/all/paging'){
 $data=[];
 foreach([['0001','07:53:00',0],['0001','17:04:00',1],['0002','08:01:00',0],['0003','07:58:00',0],['0003','16:56:00',1],['0099','08:07:00',0]] as [$pin,$time,$io])$data[]=['SN'=>'DEMO-LAN-001','PIN'=>$pin,'ScanDate'=>date('Y-m-d').' '.$time,'VerifyMode'=>2,'IOMode'=>$io,'WorkCode'=>0];
 echo json_encode(['Result'=>true,'Data'=>$data]);exit;
}
http_response_code(404);echo '{"Result":false}';
