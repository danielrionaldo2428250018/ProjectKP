<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config/app.php';
$secret=(string)setting('FINGERSPOT_WEBHOOK_SECRET');
$public=rtrim((string)setting('APP_PUBLIC_URL'),'/');$parts=parse_url($public);
if(!cloud_enabled()||!preg_match('/^[a-f0-9]{64}$/D',$secret))throw new RuntimeException('Aktifkan mode cloud dan isi rahasia webhook 64 karakter hex terlebih dahulu.');
if(!$parts||($parts['scheme']??'')!=='https'||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment']))throw new RuntimeException('APP_PUBLIC_URL harus berupa URL HTTPS website tanpa query atau fragmen.');
echo $public.'/api/fingerspot_cloud/'.$secret.PHP_EOL;
