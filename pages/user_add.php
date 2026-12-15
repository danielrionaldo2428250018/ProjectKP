<?php
require_once __DIR__.'/../config/auth.php';require_role(['SUPER_ADMIN']);
$user=['id'=>0,'nama'=>'','username'=>'','role'=>'KARYAWAN'];
require __DIR__.'/user_form.php';
