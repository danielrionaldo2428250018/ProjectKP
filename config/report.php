<?php
require_once __DIR__.'/auth.php';require_role(['ADMIN','SUPER_ADMIN']);
require_once __DIR__.'/hari.php';
require_once __DIR__.'/attendance_policy.php';
$bulan=(int)($_GET['bulan']??date('n'));$tahun=(int)($_GET['tahun']??date('Y'));
if($bulan<1||$bulan>12)$bulan=(int)date('n');if($tahun<2000||$tahun>2100)$tahun=(int)date('Y');
$start=sprintf('%04d-%02d-01',$tahun,$bulan);$end=(new DateTimeImmutable($start))->format('Y-m-t');
$monthNames=[1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$period=$monthNames[$bulan].' '.$tahun;
preload_holidays($start,$end);
$reportUsers=rows("SELECT id,nama,".(features_ready()?'is_active':'1 AS is_active')." FROM users WHERE role='KARYAWAN' ORDER BY nama");
$reportRows=rows("SELECT a.*,u.nama FROM absensi a JOIN users u ON u.id=a.user_id WHERE a.tanggal BETWEEN ? AND ? AND u.role='KARYAWAN' ORDER BY a.tanggal,u.nama",[$start,$end]);
$byUser=[];foreach($reportRows as $r)$byUser[$r['user_id']][$r['tanggal']]=$r;
