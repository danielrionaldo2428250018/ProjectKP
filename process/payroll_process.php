<?php
require_once __DIR__.'/../config/auth.php';require_role(['ADMIN']);require_post();
require_once __DIR__.'/../config/payroll.php';
if(($_POST['action']??'')==='clear'){unset($_SESSION['payroll_estimate']);redirect('kalkulator_gaji');}
unset($_SESSION['payroll_estimate']);
try{
    $day=filter_var($_POST['payday']??null,FILTER_VALIDATE_INT);$month=filter_var($_POST['paymonth']??null,FILTER_VALIDATE_INT);$salary=$_POST['salary']??null;
    if(!is_string($salary)||$day===false||$month===false)throw new InvalidArgumentException('Isi nominal, tanggal, dan bulan gajian dengan benar.');
    $_SESSION['payroll_estimate']=payroll_estimate((int)$currentUser['id'],$salary,$day,$month);
}catch(InvalidArgumentException $e){fail_form($e->getMessage(),'kalkulator_gaji');}
redirect('kalkulator_gaji');
