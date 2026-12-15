<?php
require_once __DIR__.'/../config/report.php';
// A real UTF-8 CSV, rather than HTML mislabeled as .xls.
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="absensi_'.$tahun.'_'.sprintf('%02d',$bulan).'.csv"');
$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
function csv_safe($value): string { $s=(string)($value??'');return preg_match('/^[\s]*[=+@-]/u',$s)?"'".$s:$s; }
$headers=['Nama','Hari','Tanggal','Status','Jam masuk'];
if(checkout_enabled())$headers[]='Jam pulang';
$headers[]='Terlambat (menit)';
fputcsv($out,array_merge($headers,['Sumber','Keterangan','Hari libur']),';', '"', '');
foreach($reportRows as $r){
 $late=late_status($r['tanggal'],$r['jam_masuk'],$r['status']);
 $values=[$r['nama'],day_name($r['tanggal']),$r['tanggal'],labelStatus($r['status']),$r['jam_masuk']];
 if(checkout_enabled())$values[]=$r['jam_pulang'];
 $values[]=$late['minutes']===null?'':(string)$late['minutes'];
 fputcsv($out,array_map('csv_safe',array_merge($values,[source_label(attendance_source($r)),$r['catatan'],isHariLibur($conn,$r['tanggal'])?'Ya':'Tidak'])),';','"','');
}
fclose($out);
