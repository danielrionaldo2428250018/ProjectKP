<?php
// PC-Server only. Creates a separate SELECT-only database account; never edits core DB credentials.
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--initialize'){fwrite(STDERR,"Gunakan: sudo php scripts/setup_features.php --initialize\n");exit(1);}
if(PHP_OS_FAMILY!=='Linux'||!function_exists('posix_geteuid')||posix_geteuid()!==0)throw new RuntimeException('Jalankan dengan sudo pada PC-Server.');
require __DIR__.'/../config/attendance_policy.php';require_features();
if(setting('DB_NAME')!=='absensi_toko'||!in_array(setting('DB_HOST'),['localhost','127.0.0.1'],true)||(int)setting('DB_PORT',3306)!==3306)throw new RuntimeException('Konfigurasi bukan database produksi PC-Server.');
if(!extension_loaded('gd'))throw new RuntimeException('Pasang ekstensi PHP GD sebelum mengaktifkan foto.');
$path=dirname(__DIR__).'/config/features.local.php';
$config=is_file($path)?require $path:[];
if(!is_array($config))throw new RuntimeException('Konfigurasi fitur tidak valid.');
if(!empty($config['EVIDENCE_STORAGE_PATH'])&&$config['EVIDENCE_STORAGE_PATH']!=='/var/lib/hadir/evidence')throw new RuntimeException('Lokasi bukti khusus ditemukan. Pertahankan konfigurasi tersebut dan lakukan pemasangan manual.');
$root=new mysqli('localhost','root','','absensi_toko');$root->set_charset('utf8mb4');
if(empty($config['REPORT_DB_USER'])&&empty($config['REPORT_DB_PASSWORD'])){
    $reader='hadir_read_'.bin2hex(random_bytes(5));$password=bin2hex(random_bytes(32));
    $readerHost=setting('DB_HOST')==='127.0.0.1'?'127.0.0.1':'localhost';
    $root->query("CREATE USER '$reader'@'$readerHost' IDENTIFIED BY '$password'");
    foreach(['users'=>'id,nama,role,is_active,attendance_required,employment_start,employment_end','absensi'=>'id,user_id,tanggal,status,jam_masuk,sumber,sumber_masuk','hari_libur'=>'tanggal,status','work_schedules'=>'effective_from,starts_at,grace_minutes','attendance_logs'=>'id,processed_at,scanned_at'] as$table=>$columns)$root->query("GRANT SELECT ($columns) ON absensi_toko.$table TO '$reader'@'$readerHost'");
    $config['REPORT_DB_USER']=$reader;$config['REPORT_DB_PASSWORD']=$password;
}elseif(empty($config['REPORT_DB_USER'])||empty($config['REPORT_DB_PASSWORD']))throw new RuntimeException('Konfigurasi akun laporan tidak lengkap; periksa sebelum mengulang.');
// Existing installations also need this column to count pending scans for one employee.
$reader=$root->real_escape_string((string)$config['REPORT_DB_USER']);
$readerHost=setting('DB_HOST')==='127.0.0.1'?'127.0.0.1':'localhost';
if($config['REPORT_DB_USER']===setting('DB_USER'))throw new RuntimeException('Akun laporan harus terpisah dari akun utama.');
$root->query("GRANT SELECT (user_id) ON absensi_toko.attendance_logs TO '$reader'@'$readerHost'");
$dir='/var/lib/hadir/evidence';
foreach(['/var/lib/hadir',$dir]as$d){if(is_link($d))throw new RuntimeException('Folder bukti tidak boleh symlink.');if(!is_dir($d)&&!mkdir($d,0750))throw new RuntimeException('Folder bukti gagal dibuat.');}
chown('/var/lib/hadir','root');chgrp('/var/lib/hadir','www-data');chmod('/var/lib/hadir',0750);
chown($dir,'www-data');chgrp($dir,'www-data');chmod($dir,0700);
$config=array_replace(['GEMINI_ENABLED'=>'0','GEMINI_API_KEY'=>'','GEMINI_MODEL'=>''], $config,['EVIDENCE_STORAGE_PATH'=>$dir,'OUTSIDE_ENABLED'=>'1','SESSION_COOKIE_SECURE'=>'1']);
$temp=$path.'.'.bin2hex(random_bytes(6));umask(0077);
if(file_put_contents($temp,"<?php\nreturn ".var_export($config,true).";\n",LOCK_EX)===false)throw new RuntimeException('Konfigurasi gagal disimpan.');
chown($temp,'root');chgrp($temp,'www-data');chmod($temp,0640);
if(!rename($temp,$path))throw new RuntimeException('Konfigurasi gagal diaktifkan.');
echo "Folder foto privat dan konfigurasi fitur siap. Akun laporan terpisah tersimpan tanpa ditampilkan. Jalankan doctor_features.php sebagai www-data.\n";
