<?php
// Optional authenticated receiver for a local sender; not a cloud webhook.
define('WEBHOOK_REQUEST',true);
require_once __DIR__.'/../config/app.php';
header('Content-Type: application/json; charset=utf-8');
function respond(int $code,array $data): void{http_response_code($code);echo json_encode($data);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');respond(405,['success'=>false]);}
$secret=(string)setting('LAN_INGEST_TOKEN');
if(strlen($secret)<32)respond(503,['success'=>false,'message'=>'Penerima lokal belum diaktifkan. Gunakan sinkronisasi EasyLink.']);
$provided=$_SERVER['HTTP_X_INGEST_TOKEN']??'';
if(!is_string($provided)||!hash_equals($secret,$provided))respond(401,['success'=>false]);
$raw=file_get_contents('php://input',false,null,0,1048577);
if(strlen($raw)>1048576)respond(413,['success'=>false]);
try{$payload=json_decode($raw,true,32,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);}catch(JsonException $error){respond(400,['success'=>false]);}
if(!is_array($payload)||!is_string($payload['serial_number']??null)||!is_array($payload['data']??null)||!array_is_list($payload['data'])||count($payload['data'])>1000)respond(422,['success'=>false,'message'=>'Diperlukan serial_number dan daftar data EasyLink (maksimal 1000).']);
require_once __DIR__.'/../config/easylink.php';
if(!row('SELECT id FROM devices WHERE serial_number=? AND active=1',[$payload['serial_number']]))respond(403,['success'=>false]);
try{$stats=import_easylink($payload['serial_number'],$payload['data']);}catch(InvalidArgumentException $error){respond(422,['success'=>false,'message'=>$error->getMessage()]);}
respond(200,['success'=>true]+$stats);
