<?php
require_once __DIR__.'/../config/auth.php';require_role(['ADMIN','SUPER_ADMIN']);require_post();
$_POST['user_id']=$_SESSION['id'];$_POST['tanggal']=date('Y-m-d');
require __DIR__.'/absensi_process.php';
