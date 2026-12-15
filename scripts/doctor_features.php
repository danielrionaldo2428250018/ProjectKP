<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config/attendance_policy.php';
require __DIR__.'/../config/evidence_storage.php';
require __DIR__.'/../config/chatbot.php';
require_once __DIR__.'/../config/turnstile.php';
$failed=0;
function check_feature(string $label,callable $fn):void{global $failed;try{$fn();echo "[OK] $label\n";}catch(Throwable $e){$failed++;echo "[FAIL] $label\n";}}
if(turnstile_enabled())check_feature('Konfigurasi verifikasi login Turnstile tersedia (uji browser tetap diperlukan).',function(){if(!turnstile_ready())throw new RuntimeException();});
else echo "[INFO] Turnstile belum aktif; isi kunci dan aktifkan setelah pemasangan.\n";
check_feature('Migrasi fitur lengkap.',fn()=>require_features());
check_feature('Ekstensi GD, fileinfo, dan batas upload foto.',function(){if(!extension_loaded('gd')||!extension_loaded('fileinfo'))throw new RuntimeException();$bytes=static function($s){$n=(float)$s;return $n*match(strtolower(substr(trim($s),-1))){'g'=>1073741824,'m'=>1048576,'k'=>1024,default=>1};};if($bytes(ini_get('upload_max_filesize'))<5*1024*1024||$bytes(ini_get('post_max_size'))<12*1024*1024)throw new RuntimeException();});
check_feature('Folder bukti privat dapat ditulis.',fn()=>evidence_directory());
check_feature('Laporan dengan akun khusus baca.',function(){$before=getenv('GEMINI_ENABLED');putenv('GEMINI_ENABLED=0');try{chat_answer('ringkasan',date('Y-m-d'),date('Y-m-d'));}finally{$before===false?putenv('GEMINI_ENABLED'):putenv('GEMINI_ENABLED='.$before);}});
echo filter_var(setting('OUTSIDE_ENABLED','0'),FILTER_VALIDATE_BOOLEAN)?"[OK] Absensi luar toko aktif.\n":"[INFO] Absensi luar toko belum diaktifkan.\n";
echo row('SELECT id FROM work_schedules LIMIT 1')?"[INFO] Jadwal tersedia; keterlambatan dihitung sejak tanggal efektif.\n":"[OK] Keterlambatan nonaktif karena jadwal belum ditetapkan.\n";
echo "[INFO] Uji daftar model Gemini terpisah: php scripts/check_gemini.php.\n";
exit($failed?1:0);
