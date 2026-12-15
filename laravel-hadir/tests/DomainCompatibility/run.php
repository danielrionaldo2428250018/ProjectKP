<?php
require __DIR__.'/../domain_bootstrap.php';
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}

if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Pengujian hanya boleh menggunakan database berakhiran _test.');
$previousCheckout=getenv('ATTENDANCE_CHECKOUT_ENABLED');
test_env('ATTENDANCE_CHECKOUT_ENABLED=1');
$passed=0;
function check(bool $condition,string $message):void { global $passed;if(!$condition)throw new RuntimeException('FAIL: '.$message);$passed++;echo "PASS: $message\n"; }
function rejects(callable $fn,string $message):void{try{$fn();}catch(InvalidArgumentException $e){check(true,$message);return;}check(false,$message);}
$suffix=bin2hex(random_bytes(4));$serial='TEST-'.$suffix;
db("INSERT INTO users(nama,username,password,role) VALUES(?,?,?,'KARYAWAN')",['Tes Integrasi','test_'.$suffix,password_hash('TestPassword_123',PASSWORD_DEFAULT)]);$uid=$conn->insert_id;
db("INSERT INTO devices(serial_number,nama,mode) VALUES(?,?,'status')",[$serial,'Mesin tes']);$did=$conn->insert_id;
db('INSERT INTO device_users(device_id,pin,user_id) VALUES(?,?,?)',[$did,'000123',$uid]);
$raw=fn($time,$io=0,$pin='000123')=>['SN'=>$serial,'PIN'=>$pin,'ScanDate'=>'2026-08-14 '.$time,'VerifyMode'=>2,'IOMode'=>$io,'WorkCode'=>0];
try {
 $scan=easylink_scan($serial,$raw('08:10:00'));
 check($scan['pin']==='000123','PIN dengan nol di depan tetap utuh');
 check($scan['verify']==='2','Kode metode asli SDK dipertahankan');
 $r=import_easylink($serial,[$raw('08:10:00')]);check($r['processed']===1,'Scan masuk diproses');
 $r=import_easylink($serial,[$raw('08:10:00')]);check($r['duplicate']===1,'Pengiriman ulang idempoten');
 check((int)row('SELECT COUNT(*) n FROM attendance_logs WHERE device_id=?',[$did])['n']===1,'Duplikat tidak menambah log');
 import_easylink($serial,[$raw('17:00:00',1),$raw('07:50:00'),$raw('16:00:00',1)]);
 $a=row('SELECT * FROM absensi WHERE user_id=?',[$uid]);
 check($a['jam_masuk']==='07:50:00'&&$a['jam_pulang']==='17:00:00','Kiriman tidak berurutan menghasilkan waktu paling awal/akhir');
 import_easylink($serial,[$raw('12:00:00',2)]);
 $a=row('SELECT * FROM absensi WHERE user_id=?',[$uid]);check($a['jam_pulang']==='17:00:00','Scan istirahat tidak menimpa jam pulang');
 db("UPDATE absensi SET status='IZIN',sumber='MANUAL',catatan='Koreksi tes' WHERE user_id=?",[$uid]);
 import_easylink($serial,[$raw('17:30:00',1)]);
 $a=row('SELECT * FROM absensi WHERE user_id=?',[$uid]);check($a['status']==='IZIN'&&$a['jam_pulang']==='17:30:00','Koreksi manual tetap terjaga saat scan baru masuk');
 $r=import_easylink($serial,[$raw('09:00:00',0,'9999999999999999999999')]);check($r['pending']===1,'PIN 22 digit belum dikenal disimpan sebagai antrean');
 db('INSERT INTO device_users(device_id,pin,user_id) VALUES(?,?,?)',[$did,'9999999999999999999999',$uid]);
 $r=import_easylink($serial,[$raw('09:00:00',0,'9999999999999999999999')]);check($r['processed']===1,'Scan tertunda dapat diproses setelah pemetaan');
 check((int)row('SELECT COUNT(*) n FROM absensi WHERE user_id=?',[$uid])['n']===1,'Satu catatan per pengguna per tanggal');
 rejects(fn()=>normalize_scan(['pin'=>'1','scan'=>'2026-02-30 08:00:00','verify'=>'2','status_scan'=>'0']),'Tanggal mustahil ditolak');
 rejects(fn()=>normalize_scan(['pin'=>'1','scan'=>'2026-08-14 25:00:00','verify'=>'2','status_scan'=>'0']),'Jam mustahil ditolak');
 rejects(fn()=>normalize_scan(['pin'=>'1','scan'=>'2099-01-01 08:00:00','verify'=>'2','status_scan'=>'0']),'Jam mesin terlalu jauh di masa depan ditolak');
 rejects(fn()=>easylink_scan('WRONG',$raw('08:00:00')),'Serial number tidak cocok ditolak');
 rejects(fn()=>easylink_scan($serial,array_replace($raw('08:00:00'),['IOMode'=>[]])),'IOMode berbentuk objek/array ditolak');
 rejects(fn()=>easylink_scan($serial,array_replace($raw('08:00:00'),['WorkCode'=>[]])),'WorkCode berbentuk objek/array ditolak');
 rejects(fn()=>normalize_scan(['pin'=>'abc','scan'=>'2026-08-14 08:00:00','verify'=>'2','status_scan'=>'0']),'PIN nonnumerik ditolak');
 rejects(fn()=>ingest_scan('UNKNOWN',$scan),'Perangkat tidak dikenal ditolak');
 db('UPDATE devices SET active=0 WHERE id=?',[$did]);rejects(fn()=>ingest_scan($serial,$scan),'Perangkat nonaktif ditolak');db('UPDATE devices SET active=1 WHERE id=?',[$did]);
 check(scan_times([['scanned_at'=>'2026-08-14 08:00:00','status_scan'=>'0']],'first_last')===['08:00:00',null],'Satu scan tidak otomatis dianggap pulang');
 check(scan_times([['scanned_at'=>'2026-08-14 17:00:00','status_scan'=>'0'],['scanned_at'=>'2026-08-14 08:00:00','status_scan'=>'0']],'first_last')===['08:00:00','17:00:00'],'Mode scan pertama/terakhir menghitung dua scan tanpa tombol pulang');
 $sunday=$raw('08:00:00');$sunday['ScanDate']='2026-08-16 08:00:00';import_easylink($serial,[$sunday]);
 check((bool)row('SELECT id FROM absensi WHERE user_id=? AND tanggal=?',[$uid,'2026-08-16']),'Scan hari Minggu tetap tersimpan');
 $before=(int)row('SELECT COUNT(*) n FROM attendance_logs WHERE device_id=?',[$did])['n'];
 rejects(fn()=>import_easylink($serial,[$raw('10:00:00'),['SN'=>$serial]]),'Seluruh batch divalidasi sebelum penulisan');
 check((int)row('SELECT COUNT(*) n FROM attendance_logs WHERE device_id=?',[$did])['n']===$before,'Batch invalid tidak menyimpan sebagian data');
 $night=$raw('23:55:00');$next=$raw('00:10:00');$next['ScanDate']='2026-08-15 00:10:00';import_easylink($serial,[$night,$next]);
 check((bool)row('SELECT id FROM absensi WHERE user_id=? AND tanggal=?',[$uid,'2026-08-15']),'Batas hari menggunakan tanggal mesin');
 test_env('ATTENDANCE_CHECKOUT_ENABLED=0');
 check(!checkout_enabled(),'Mode hanya Masuk dapat diaktifkan');
 $arrivalEvents=[['scanned_at'=>'2026-08-17 17:00:00','status_scan'=>'1'],['scanned_at'=>'2026-08-17 08:00:00','status_scan'=>'0']];
 check(scan_times($arrivalEvents,'first_last')===['08:00:00',null],'Scan berulang tidak menjadi Pulang dalam mode pertama/terakhir');
 check(scan_times($arrivalEvents,'status')===['08:00:00',null],'Mode hanya Masuk berlaku juga pada perangkat dengan status mesin');
 $arrival=$raw('08:05:00');$arrival['ScanDate']='2026-08-17 08:05:00';
 $repeat=$raw('17:05:00',1);$repeat['ScanDate']='2026-08-17 17:05:00';
 import_easylink($serial,[$repeat,$arrival]);
 $a=row("SELECT * FROM absensi WHERE user_id=? AND tanggal='2026-08-17'",[$uid]);
 check($a['jam_masuk']==='08:05:00'&&$a['jam_pulang']===null,'Database mencatat Masuk paling awal tanpa mengisi Pulang');
 $duplicate=import_easylink($serial,[$arrival]);check($duplicate['duplicate']===1,'Retry scan Masuk tidak menggandakan catatan');
 $oldOut=row("SELECT jam_pulang FROM absensi WHERE user_id=? AND tanggal='2026-08-14'",[$uid])['jam_pulang'];
 import_easylink($serial,[$raw('18:45:00',1)]);
 check(row("SELECT jam_pulang FROM absensi WHERE user_id=? AND tanggal='2026-08-14'",[$uid])['jam_pulang']===$oldOut,'Menonaktifkan Pulang tidak menghapus atau mengganti jam lama');
 test_env('ATTENDANCE_CHECKOUT_ENABLED=1');
 check(row("SELECT jam_pulang FROM absensi WHERE user_id=? AND tanggal='2026-08-17'",[$uid])['jam_pulang']===null,'Mengaktifkan fitur saja tidak mengubah riwayat');
 $checkout=$raw('18:00:00',1);$checkout['ScanDate']='2026-08-17 18:00:00';import_easylink($serial,[$checkout]);
 check(row("SELECT jam_pulang FROM absensi WHERE user_id=? AND tanggal='2026-08-17'",[$uid])['jam_pulang']==='18:00:00','Pulang dapat digunakan kembali setelah diaktifkan');
 $beforePromotion=rows('SELECT * FROM absensi WHERE user_id=? ORDER BY id',[$uid]);
 db("UPDATE users SET role='SUPER_ADMIN' WHERE id=?",[$uid]);
 $excludedScan=$raw('08:00:00');$excludedScan['ScanDate']='2026-08-19 08:00:00';
 $excluded=import_easylink($serial,[$excludedScan]);
 check($excluded['pending']===1,'Scan pengguna yang menjadi Super Admin tidak diproses sebagai absensi');
 check(rows('SELECT * FROM absensi WHERE user_id=? ORDER BY id',[$uid])===$beforePromotion,'Scan Super Admin tidak menambah atau mengubah absensi lama');
 $excludedLog=row("SELECT * FROM attendance_logs WHERE device_id=? AND scanned_at='2026-08-19 08:00:00'",[$did]);
 check($excludedLog && !$excludedLog['processed_at'] && $excludedLog['processing_note']==='Super Admin tidak mengikuti absensi','Log asli Super Admin tetap disimpan dengan alasan penolakan');
 import_easylink($serial,[$excludedScan]);
 check((int)row("SELECT COUNT(*) n FROM attendance_logs WHERE device_id=? AND scanned_at='2026-08-19 08:00:00'",[$did])['n']===1,'Pengiriman ulang scan Super Admin tidak menggandakan log');
 db("UPDATE users SET role='ADMIN' WHERE id=?",[$uid]);
 $conn->begin_transaction();
 check(apply_scan($excludedLog,row('SELECT * FROM devices WHERE id=?',[$did])),'Peran ADMIN tetap dapat mengikuti absensi');
 $conn->commit();
 echo "\n$passed pengujian lulus.\n";
}finally{
 test_env($previousCheckout===false?'ATTENDANCE_CHECKOUT_ENABLED':'ATTENDANCE_CHECKOUT_ENABLED='.$previousCheckout);
 db('DELETE FROM attendance_logs WHERE device_id=?',[$did]);db('DELETE FROM device_users WHERE device_id=?',[$did]);db('DELETE FROM absensi WHERE user_id=?',[$uid]);db('DELETE FROM devices WHERE id=?',[$did]);db('DELETE FROM users WHERE id=?',[$uid]);
}
