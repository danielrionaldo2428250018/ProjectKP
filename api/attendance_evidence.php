<?php
require_once __DIR__.'/../config/auth.php';
require_once __DIR__.'/../config/evidence_storage.php';
$params=[(int)($_GET['id']??0)];$scope='';
if(!is_admin()){$scope=' AND o.user_id=?';$params[]=(int)$currentUser['id'];}
$photo=row('SELECT e.file_key,e.mime FROM attendance_evidence e JOIN attendance_outside o ON o.id=e.outside_id WHERE e.id=?'.$scope,$params);
if(!$photo || !preg_match('/^[a-f0-9]{64}\.jpg$/D',$photo['file_key'])){http_response_code(404);exit;}
$path=evidence_directory().DIRECTORY_SEPARATOR.$photo['file_key'];
if(!is_file($path) || is_link($path)){http_response_code(404);exit;}
header('Content-Type: image/jpeg');header('Content-Disposition: inline; filename="bukti.jpg"');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
session_write_close();readfile($path);
