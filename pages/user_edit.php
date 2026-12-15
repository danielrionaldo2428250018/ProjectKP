<?php
require_once __DIR__.'/../config/auth.php';require_role(['SUPER_ADMIN']);
$user=row('SELECT id,nama,username,role FROM users WHERE id=?',[(int)($_GET['id']??0)]);
if(!$user){http_response_code(404);exit('Pengguna tidak ditemukan.');}
require __DIR__.'/user_form.php';
