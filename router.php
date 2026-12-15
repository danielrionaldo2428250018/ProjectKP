<?php
// Development only: php -S 127.0.0.1:8080 router.php
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$prefix = rtrim((string) (getenv('APP_BASE_PATH') ?: ''), '/');
if ($prefix && str_starts_with($path, $prefix . '/')) $path = substr($path, strlen($prefix));
if (preg_match('~(?:^|/)(?:\.|config|database|scripts|tests|storage|router\.php|README\.md|test_db\.php|reset_password\.php)~i', $path) || str_contains($path, '..')) { http_response_code(404); exit('Tidak ditemukan'); }
if (preg_match('~^/(assets/[^/]+\.(?:css|js|svg)|uploads/profile/[a-zA-Z0-9_.-]+\.(?:png|jpg|jpeg))$~', $path)) {
    $file = __DIR__ . $path;
    if (!is_file($file)) { http_response_code(404); exit; }
    $ext = pathinfo($file, PATHINFO_EXTENSION);
    header('Content-Type: ' . (['css'=>'text/css','js'=>'text/javascript','svg'=>'image/svg+xml','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg'][$ext]));
    header('X-Content-Type-Options: nosniff');
    if(str_starts_with($path,'/assets/')){
        $hash=hash_file('sha256',$file);$etag='"'.$hash.'"';
        $version=$_GET['v']??null;
        header('Cache-Control: '.(is_string($version)&&hash_equals(substr($hash,0,16),$version)?'public, max-age=31536000, immutable':'public, max-age=0, must-revalidate'));
        header('ETag: '.$etag);
        if(in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)&&trim($_SERVER['HTTP_IF_NONE_MATCH']??'')===$etag){http_response_code(304);exit;}
    }else header('Cache-Control: private, no-store');
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD')readfile($file);exit;
}
$route = trim(preg_replace('~\.php$~', '', $path), '/');
if(preg_match('~^api/fingerspot_cloud/[a-f0-9]{64}/?$~D',$route))$route='api/fingerspot_cloud';
$route = ['export'=>'export_excel','export-pdf'=>'export_pdf','export-xlsx'=>'export_xlsx'][$route] ?? $route;
$file = $route === '' ? 'index.php' : (str_starts_with($route, 'process/') || str_starts_with($route, 'api/') || str_starts_with($route, 'pages/') ? $route . '.php' : 'pages/' . $route . '.php');
if (!preg_match('~^(?:(?:pages|process|api)/)?[a-zA-Z0-9_-]+\.php$~', $file) || !is_file(__DIR__ . '/' . $file) || in_array(basename($file), ['layout_top.php','layout_bottom.php'], true)) { http_response_code(404); exit('Halaman tidak ditemukan.'); }
$_SERVER['SCRIPT_NAME'] = $prefix . '/' . $file;
require __DIR__ . '/' . $file;
