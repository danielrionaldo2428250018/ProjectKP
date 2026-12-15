<?php
require_once __DIR__.'/../config/auth.php';require_role(['ADMIN','SUPER_ADMIN']);require_post();
require_once __DIR__.'/../config/easylink.php';
$action=(string)($_POST['action']??'');
try {
 if($action==='add'){
    require_role(['SUPER_ADMIN']);
    $name=trim((string)($_POST['nama']??''));$serial=trim((string)($_POST['serial_number']??''));$mode=(string)($_POST['mode']??'');
    if($name===''||mb_strlen($name)>120||!preg_match('/^[A-Za-z0-9._-]{1,100}$/D',$serial)||!in_array($mode,['status','first_last'],true))throw new InvalidArgumentException('Isi nama mesin, SN, dan mode dengan benar.');
    db('INSERT INTO devices(nama,serial_number,mode) VALUES(?,?,?)',[$name,$serial,$mode]);
    flash('Perangkat ditambahkan. Lanjutkan dengan pemetaan PIN dan tes koneksi.');
 } elseif($action==='map'){
    $did=(int)($_POST['device_id']??0);$uid=(int)($_POST['user_id']??0);$pin=trim((string)($_POST['pin']??''));$card=trim((string)($_POST['card_number']??''));
    if(!preg_match('/^[0-9]{1,22}$/D',$pin)||mb_strlen($card)>40)throw new InvalidArgumentException('PIN harus 1–22 digit. Nomor kartu maksimal 40 karakter.');
    $conn->begin_transaction();
    try {
      $lockedDevice=row('SELECT id FROM devices WHERE id=? FOR UPDATE',[$did]);
      $lockedUser=row("SELECT * FROM users WHERE id=? AND role <> 'SUPER_ADMIN' FOR UPDATE",[$uid]);
      if(!$lockedDevice||!$lockedUser||(int)($lockedUser['is_active']??1)!==1)throw new InvalidArgumentException('Pilih mesin dan pengguna aktif yang mengikuti absensi. Super Admin tidak dapat dipetakan ke kartu absensi.');
      $existing=row('SELECT user_id FROM device_users WHERE device_id=? AND pin=?',[$did,$pin]);
      if($existing && (int)$existing['user_id']!==$uid)throw new InvalidArgumentException('PIN sudah dimiliki pengguna lain. Gunakan PIN baru pada mesin untuk pergantian pemilik kartu agar riwayat tidak tertukar.');
      db('INSERT INTO device_users(device_id,pin,user_id,card_number) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE card_number=VALUES(card_number)',[$did,$pin,$uid,$card]);
      db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)',[(int)$_SESSION['id'],'device_mapping',json_encode(['device'=>$did,'pin'=>$pin,'user'=>$uid])]);
      $conn->commit();
    }catch(Throwable $error){$conn->rollback();throw $error;}
    flash('Pemetaan tersimpan. Klik Proses ulang jika ada scan yang menunggu.');
 } elseif($action==='replay'){
    $eligible=features_ready()?" AND u.is_active=1 AND (u.employment_start IS NULL OR DATE(l.scanned_at)>=u.employment_start) AND (u.employment_end IS NULL OR DATE(l.scanned_at)<=u.employment_end)":'';
    $pending=rows("SELECT l.id,l.device_id FROM attendance_logs l JOIN device_users m ON m.device_id=l.device_id AND m.pin=l.pin JOIN devices d ON d.id=l.device_id JOIN users u ON u.id=m.user_id WHERE l.processed_at IS NULL AND d.active=1 AND u.role<>'SUPER_ADMIN'".$eligible.' ORDER BY l.id LIMIT 500');
    $done=0;
    foreach($pending as $p){
      $conn->begin_transaction();
      try{
        $device=row('SELECT * FROM devices WHERE id=? FOR UPDATE',[(int)$p['device_id']]);
        $log=row('SELECT * FROM attendance_logs WHERE id=? FOR UPDATE',[(int)$p['id']]);
        if($device['active']&&!$log['processed_at']&&apply_scan($log,$device))$done++;
        $conn->commit();
      }catch(Throwable $error){$conn->rollback();throw $error;}
    }
    flash($done.' scan diproses. Jika masih ada antrean, klik Proses ulang kembali (maksimal 500 per proses).');
 } elseif(in_array($action,['check','sync','toggle'],true)){
    $device=row('SELECT * FROM devices WHERE id=?',[(int)($_POST['id']??0)]);
    if(!$device)throw new InvalidArgumentException('Perangkat tidak ditemukan.');
    if($action==='toggle'){require_role(['SUPER_ADMIN']);db('UPDATE devices SET active=1-active WHERE id=?',[(int)$device['id']]);flash('Status perangkat diperbarui.');}
    else{
      if(!$device['active'])throw new InvalidArgumentException('Aktifkan perangkat terlebih dahulu.');
      if(cloud_enabled()){
        if($action==='sync')throw new InvalidArgumentException('Mode cloud menerima scan otomatis melalui webhook. Penarikan arsip cloud belum tersedia.');
        require_once __DIR__.'/../config/cloud.php';cloud_device_info($device['serial_number']);
        flash('Cloud ID terkonfirmasi oleh API Fingerspot. Ini belum membuktikan mesin sedang online; uji kartu dan periksa kiriman webhook.');
      }
      elseif($action==='check'){easylink_request('/dev/info',$device['serial_number']);flash('EasyLink berhasil membaca informasi mesin. Lanjutkan uji scan kartu.');}
      else{$stats=sync_lan_device($device);flash("Diterima {$stats['received']} scan: {$stats['processed']} baru diproses, {$stats['duplicate']} duplikat, {$stats['pending']} menunggu pemetaan.");}
    }
 } else throw new InvalidArgumentException('Tindakan tidak dikenal.');
}catch(mysqli_sql_exception $error){if($error->getCode()===1062)fail_form('SN atau PIN sudah terdaftar. Periksa data yang ada.','devices');throw $error;}
catch(RuntimeException|InvalidArgumentException $error){fail_form($error->getMessage(),'devices');}
redirect('devices');
