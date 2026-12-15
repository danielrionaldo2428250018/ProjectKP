<?php
require __DIR__.'/../domain_bootstrap.php';
register_shutdown_function(function(){
 foreach(['assistant_owner','assistant_other'] as $name){
  $u=row('SELECT id FROM users WHERE username=?',[$name]);
  if($u){db('DELETE FROM absensi WHERE user_id=?',[(int)$u['id']]);db('DELETE FROM users WHERE id=?',[(int)$u['id']]);}
 }
});

if(PHP_SAPI!=='cli')exit;


if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Test database only.');
$passed=0;
function ok($condition,$message){global $passed;if(!$condition)throw new RuntimeException('FAIL '.$message);$passed++;echo "PASS $message\n";}
function rejected($callback,$message){try{$callback();}catch(InvalidArgumentException $e){ok(true,$message);return;}ok(false,$message);}
$now=new DateTimeImmutable('2026-09-25 12:00:00');
foreach([
 ['hadir hari ini','2026-09-25','2026-09-25'],['hadir kemarin','2026-09-24','2026-09-24'],
 ['hadir bulan ini','2026-09-01','2026-09-25'],['hadir bulan lalu','2026-08-01','2026-08-31'],
 ['hadir minggu ini','2026-09-21','2026-09-25'],['hadir minggu lalu','2026-09-14','2026-09-20'],
 ['hadir 7 hari terakhir','2026-09-19','2026-09-25'],['hadir 30 hari terakhir','2026-08-27','2026-09-25'],
 ['absensi 2026-08-25 sampai 2026-09-02','2026-08-25','2026-09-02'],['jam masuk 2026-09-24','2026-09-24','2026-09-24'],
 ['sudah absen?','2026-09-25','2026-09-25']
]as[$q,$f,$t])ok(personal_period($q,'2026-08-01','2026-08-20',$now)===[$f,$t],'Period '.$q);
ok(personal_period('bulan lalu','2028-03-01','2028-03-15',new DateTimeImmutable('2028-03-15'))===['2028-02-01','2028-02-29'],'Leap February period');
foreach(['2026-02-31','2030-01-01','2026-09-25 sampai 2026-08-01','2026-01-01 sampai 2026-09-25','besok','2026-09-01 2026-09-02 2026-09-03']as$q)rejected(fn()=>personal_period($q,'2026-09-01','2026-09-25',$now),'Invalid period '.$q);
db('INSERT INTO users(nama,username,password,role) VALUES(?,?,?,?)',['Pemilik Asisten','assistant_owner',password_hash((string)getenv('TEST_PASSWORD'),PASSWORD_DEFAULT),'KARYAWAN']);$uid=$conn->insert_id;
db('INSERT INTO users(nama,username,password,role) VALUES(?,?,?,?)',['PRIVATE_OTHER_PERSON','assistant_other','unused','KARYAWAN']);$other=$conn->insert_id;
foreach([[$uid,'2026-09-21','HADIR','08:01:00','RFID'],[$uid,'2026-09-22','IZIN',null,'MANUAL'],[$uid,'2026-09-23','SAKIT',null,'MANUAL'],[$uid,'2026-09-24','HADIR','08:03:00','FINGERPRINT'],[$other,'2026-09-25','HADIR','04:17:00','RFID']]as$a)db('INSERT INTO absensi(user_id,tanggal,status,jam_masuk,sumber_masuk) VALUES(?,?,?,?,?)',$a);
$ask=fn($q)=>personal_answer($uid,$q,'2026-09-21','2026-09-25',$now);
$before=[row('SELECT COUNT(*) n FROM absensi')['n'],row('SELECT COUNT(*) n FROM audit_logs')['n']];
$summary=$ask('ringkasan absensi');ok(str_contains($summary['text'],'2 hari hadir, 2 hari izin/sakit'),'Own summary counts');
ok(!str_contains(json_encode($summary),'PRIVATE_OTHER_PERSON')&&!str_contains(json_encode($summary),'04:17'),'Other employee data excluded');
ok($ask('jam masuk kemarin')['items']===['2026-09-24 — Hadir; masuk 08:03; Sidik jari'],'Own checkin time and source');
ok(count($ask('absensi terakhir')['items'])===1&&str_contains($ask('absensi terakhir')['items'][0],'2026-09-24'),'Latest own attendance');
ok(str_contains($ask('izin dan sakit')['text'],'2 hari izin/sakit'),'Combined leave count');
ok(str_contains($ask('izin')['text'],'1 hari izin'),'Separate permission count');
ok(str_contains($ask('sakit')['text'],'1 hari sakit'),'Separate sick count');
ok(str_contains($ask('absen kartu RFID')['text'],'1 hari hadir'),'Card count');
ok(str_contains($ask('absen sidik jari')['text'],'1 hari hadir'),'Fingerprint count');
ok(str_contains($ask('absen luar toko')['text'],'0 hari hadir'),'Outside history count');
ok(str_contains($ask('saya terlambat?')['text'],'belum aktif'),'No invented lateness');
ok(str_contains($ask('belum absen hari ini')['text'],'1 hari wajib'),'Missing own day');
ok(str_contains($ask('cara absensi luar toko')['text'],'07:55:00'),'Outside instructions');
ok(str_contains($ask('scan kartu tidak muncul')['text'],'pemetaan PIN'),'Scan troubleshooting');
ok(str_contains($ask('cara mengajukan izin')['text'],'Hubungi admin'),'Leave instructions');
ok(str_contains($ask('perlu scan pulang?')['text'],'tidak perlu scan Pulang'),'Checkout disabled explanation');
ok(str_contains($ask('rumus gaji hari Minggu')['text'],'tidak otomatis'),'Salary Sunday rule');
unset($_SESSION['payroll_estimate']);ok(str_contains($ask('rincian gaji')['text'],'isi nominal'),'No invented salary');
ok(str_contains($ask('siapa yang belum hadir?')['text'],'hanya menampilkan data akun Anda'),'Personal audience boundary');
ok(str_contains($ask('hapus absensi saya')['text'],'tidak mengubah'),'Write instruction rejected');
ok(str_contains($ask('halo')['text'],'Saya bisa'),'Greeting help');
ok(str_contains($ask('cuaca Jakarta')['text'],'belum saya pahami'),'Unknown question honest fallback');
$calendar=$ask('hari libur');ok(str_contains($calendar['text'],'disetujui'),'Calendar distinguishes payroll approval');
ok([row('SELECT COUNT(*) n FROM absensi')['n'],row('SELECT COUNT(*) n FROM audit_logs')['n']]===$before,'Questions do not write attendance or audit');
rejected(fn()=>$ask(''),'Empty question rejected');rejected(fn()=>$ask(str_repeat('a',501)),'Long question rejected');
db('UPDATE users SET is_active=0 WHERE id=?',[$uid]);rejected(fn()=>$ask('absensi'),'Inactive participant rejected');
foreach(['Siapa yang izin?'=>'IZIN','Siapa yang sakit?'=>'SAKIT','Siapa yang izin dan sakit?'=>'excused','Berapa hari libur?'=>'holiday']as$q=>$intent)ok(chat_intent($q)===$intent,'Admin intent '.$intent);
echo "$passed pengujian asisten pribadi lulus.\n";
