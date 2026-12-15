<?php
require_once __DIR__ . '/../config/app.php';
require_post();
if(!is_string($_POST['username']??null)||!is_string($_POST['password']??null))fail_form('Username atau password tidak sesuai.','login');
$username=trim($_POST['username']);$password=$_POST['password'];
if($username===''||mb_strlen($username)>80||$password===''||strlen($password)>1024)fail_form('Username atau password tidak sesuai.','login');
require_once __DIR__ . '/../config/rate_limit.php';
// REMOTE_ADDR only: forwarded client headers are not trusted without a verified proxy configuration.
$ipKey=hash('sha256','login-ip|'.($_SERVER['REMOTE_ADDR']??''));
if(!consume_request_limits([$ipKey=>[100,900]]))fail_form('Terlalu banyak percobaan. Coba lagi dalam 15 menit.','login');
require_once __DIR__.'/../config/turnstile.php';
if(turnstile_enabled() && !turnstile_verify($_POST['cf-turnstile-response']??null)) {
    fail_form('Verifikasi keamanan belum berhasil. Muat ulang halaman dan coba lagi. Jika berulang, hubungi administrator.','login');
}
$user = row('SELECT * FROM users WHERE username=?', [$username]);
// Use canonical DB identity so case/collation variants cannot bypass the account budget.
$key=hash('sha256','login-account|'.($user?(string)$user['id']:mb_strtolower($username)));
if(!consume_request_limits([$key=>[10,900]]))fail_form('Terlalu banyak percobaan. Coba lagi dalam 15 menit.','login');
$valid=password_verify($password,$user['password']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
if (!$user || (int)($user['is_active']??1)!==1 || !$valid) {
    fail_form('Username atau password tidak sesuai.', 'login');
}
db('DELETE FROM login_attempts WHERE attempt_key=?', [$key]);
session_regenerate_id(true);
$_SESSION = ['id'=>(int)$user['id'],'username'=>$user['username'],'role'=>$user['role'],'csrf'=>bin2hex(random_bytes(32)),'authenticated_at'=>time(),'last_activity'=>time(),'credential_stamp'=>hash('sha256',$user['password'])];
redirect('dashboard');
