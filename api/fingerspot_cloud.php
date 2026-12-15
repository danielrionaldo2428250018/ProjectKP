<?php
define('WEBHOOK_REQUEST',true);
require_once __DIR__.'/../config/app.php';
header('Content-Type: application/json; charset=utf-8');
function cloud_respond(int $status,array $body):never{http_response_code($status);echo json_encode($body);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');cloud_respond(405,['success'=>false]);}
$secret=(string)setting('FINGERSPOT_WEBHOOK_SECRET');
if(!cloud_enabled()||!preg_match('/^[a-f0-9]{64}$/D',$secret))cloud_respond(503,['success'=>false,'message'=>'Webhook cloud belum diaktifkan.']);
// The portal configures a URL, not custom headers. Treat this random URL suffix as a bearer secret.
$path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)?:'';
$provided=preg_match('~/api/fingerspot_cloud/([a-f0-9]{64})/?$~D',$path,$match)?$match[1]:'';
if(!hash_equals($secret,$provided))cloud_respond(401,['success'=>false]);
$body=file_get_contents('php://input',false,null,0,1048577);
if($body===false)cloud_respond(400,['success'=>false]);
if(strlen($body)>1048576)cloud_respond(413,['success'=>false]);
try{$payload=json_decode($body,true,32,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);}catch(JsonException $error){cloud_respond(400,['success'=>false]);}
if(!is_array($payload)||!is_string($payload['type']??null))cloud_respond(422,['success'=>false]);
require_once __DIR__.'/../config/cloud.php';
try{$result=import_cloud_attlog($payload);}
catch(DomainException $error){cloud_respond(403,['success'=>false]);}
catch(InvalidArgumentException $error){cloud_respond(422,['success'=>false,'message'=>$error->getMessage()]);}
cloud_respond(200,['success'=>true]+$result);
