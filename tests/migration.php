<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config/database.php';
if(!str_ends_with((string)setting('DB_NAME'),'_test'))throw new RuntimeException('Hanya untuk database _test.');
$legacy='hadir_migration_'.bin2hex(random_bytes(4)).'_test';
$conn->query("CREATE DATABASE $legacy CHARACTER SET utf8mb4");
$original=(string)setting('DB_NAME');$passed=0;
function verify(bool $ok,string $label):void{global $passed;if(!$ok)throw new RuntimeException('FAIL: '.$label);$passed++;echo 'PASS: '.$label.PHP_EOL;}
function migrate_child():array{
 $process=proc_open([PHP_BINARY,__DIR__.'/../scripts/migrate.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__.'/..');
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);return [proc_close($process),$out,$err];
}
try{
 $conn->select_db($legacy);
 $conn->query("CREATE TABLE users(id INT PRIMARY KEY AUTO_INCREMENT,nama VARCHAR(50),username VARCHAR(50),password VARCHAR(255),role ENUM('KARYAWAN','ADMIN','SUPER_ADMIN')) ENGINE=MyISAM");
 $conn->query("CREATE TABLE absensi(id INT PRIMARY KEY AUTO_INCREMENT,user_id INT,tanggal DATE,status ENUM('HADIR','IZIN','SAKIT','ALPHA'),keterangan VARCHAR(255),jam_masuk TIME,jam_pulang TIME) ENGINE=MyISAM");
 $conn->query("CREATE TABLE riwayat_edit(id INT PRIMARY KEY,absensi_id INT,editor_id INT,keterangan TEXT) ENGINE=InnoDB");
 $conn->query("CREATE TABLE hari_libur(id INT PRIMARY KEY AUTO_INCREMENT,tanggal DATE,keterangan VARCHAR(100),status ENUM('libur','kerja') NOT NULL DEFAULT 'libur') ENGINE=MyISAM");
 db("INSERT INTO users(nama,username,password,role) VALUES('User Lama','lama','hash_lama','KARYAWAN')");
 db("INSERT INTO absensi(user_id,tanggal,status) VALUES(1,'2026-08-01','HADIR')");
 db("INSERT INTO absensi(user_id,tanggal,status,keterangan,jam_masuk,jam_pulang) VALUES(1,'2026-02-01','ALPHA','Keterangan lama','08:12:34','17:01:02')");
 db("INSERT INTO riwayat_edit VALUES(1,2,1,'Koreksi lama')");
 db("INSERT INTO hari_libur(tanggal,keterangan) VALUES('2026-08-17','Hari Kemerdekaan')");
 putenv('DB_NAME='.$legacy);[$code,$out,$err]=migrate_child();if($code!==0)fwrite(STDERR,$err);verify($code===0,'Migrasi skema lama berhasil');
 verify(row('SELECT nama,password FROM users WHERE id=1')===['nama'=>'User Lama','password'=>'hash_lama'],'Nama dan password lama tetap utuh');
 $old=row('SELECT * FROM absensi WHERE id=1');verify($old['status']==='HADIR'&&$old['sumber']==='MANUAL'&&$old['jam_masuk']===null,'Catatan lama dipertahankan sebagai manual');
 $legacyRow=row('SELECT * FROM absensi WHERE id=2');
 verify($legacyRow['status']==='ALPHA'&&$legacyRow['keterangan']==='Keterangan lama'&&$legacyRow['catatan']==='Keterangan lama','Status ALPHA asli dan keterangan lama dipertahankan');
 verify($legacyRow['jam_masuk']==='08:12:34'&&$legacyRow['jam_pulang']==='17:01:02','Jam masuk/pulang lama tidak berubah');
 verify(row('SELECT keterangan FROM riwayat_edit WHERE id=1')['keterangan']==='Koreksi lama','Riwayat koreksi lama tetap tersedia');
 $conn->begin_transaction();
 db("INSERT INTO absensi(user_id,tanggal,status) VALUES(1,'2026-08-02','ALPA')");
 verify(row("SELECT status FROM absensi WHERE tanggal='2026-08-02'")['status']==='ALPA','Formulir baru dapat menyimpan ALPA pada skema lama');
 $conn->rollback();
 $conn->begin_transaction();
 db("INSERT INTO hari_libur(tanggal,keterangan,status) VALUES('2026-08-23','Hari kerja khusus','aktif')");
 verify(row("SELECT status FROM hari_libur WHERE tanggal='2026-08-23'")['status']==='aktif','Formulir hari kerja mendukung enum kalender lama');
 $conn->rollback();
 verify(row("SELECT status FROM hari_libur WHERE tanggal='2026-08-17'")['status']==='libur','Hari libur lama tetap valid');
 verify(row("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='absensi'")['ENGINE']==='InnoDB','Tabel lama mendukung transaksi');
 verify((int)row("SELECT CHARACTER_MAXIMUM_LENGTH n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='nama'")['n']===120,'Kolom nama lama diperlebar tanpa pemotongan');
 [$code]=migrate_child();verify($code===0,'Migrasi dapat dijalankan ulang');
 verify((int)row('SELECT COUNT(*) n FROM absensi')['n']===2,'Migrasi ulang tidak menggandakan catatan');
 db("UPDATE absensi SET catatan='Koreksi terbaru' WHERE id=2");
 [$code]=migrate_child();verify($code===0&&row('SELECT catatan FROM absensi WHERE id=2')['catatan']==='Koreksi terbaru','Migrasi ulang tidak menimpa koreksi terbaru dengan keterangan lama');
 $conn->query('ALTER TABLE absensi DROP INDEX uq_absensi_user_date');$conn->query("INSERT INTO absensi(user_id,tanggal,status) VALUES(1,'2026-08-01','SAKIT')");
 [$code,$out,$err]=migrate_child();verify($code!==0&&str_contains($err,'Duplikat'),'Duplikat lama dilaporkan untuk diselesaikan manual');
 verify((int)row('SELECT COUNT(*) n FROM absensi')['n']===3,'Migrasi tidak menghapus duplikat secara diam-diam');
 echo "\n$passed pengujian migrasi lulus.\n";
}finally{putenv('DB_NAME='.$original);$conn->select_db($original);$conn->query("DROP DATABASE $legacy");}
