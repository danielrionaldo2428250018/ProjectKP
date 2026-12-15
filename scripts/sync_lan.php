<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config/easylink.php';
if(cloud_enabled())throw new RuntimeException('Mode cloud aktif. Gunakan webhook; sinkronisasi LAN tidak dijalankan.');
$serial=$argv[1]??null;
$devices=$serial?rows('SELECT * FROM devices WHERE serial_number=? AND active=1',[$serial]):rows('SELECT * FROM devices WHERE active=1 ORDER BY id');
if(!$devices)throw new RuntimeException('Belum ada mesin aktif. Tambahkan SN melalui menu Mesin & kartu.');
$failed=false;
foreach($devices as $device){
 try{$stats=sync_lan_device($device);echo date('c').' '.$device['nama'].' '.json_encode($stats).PHP_EOL;}
 catch(Throwable $error){$failed=true;fwrite(STDERR,date('c').' '.$device['nama'].': '.$error->getMessage().PHP_EOL);}
}
exit($failed?1:0);
