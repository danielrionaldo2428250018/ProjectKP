<?php
require_once __DIR__ . '/fingerspot.php';
require_once __DIR__ . '/network.php';
function easylink_request(string $endpoint, string $serial): array {
    if (!in_array($endpoint, ['/dev/info','/scanlog/all/paging'], true)) throw new InvalidArgumentException('Perintah SDK tidak diizinkan.');
    $base = easylink_base_url();
    if (!extension_loaded('curl')) throw new RuntimeException('Ekstensi PHP cURL belum aktif.');
    $body='';$overflow=false;
    $ch=curl_init($base.$endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['sn'=>$serial]),
        CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>max(5,min(180,(int)setting('EASYLINK_TIMEOUT',60))),
        CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',
        CURLOPT_WRITEFUNCTION=>function($handle,string $chunk) use (&$body,&$overflow): int {
            if(strlen($body)+strlen($chunk)>32*1024*1024){$overflow=true;return 0;}
            $body.=$chunk;return strlen($chunk);
        }
    ]);
    $ok=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($overflow)throw new RuntimeException('Respons SDK melebihi 32 MB. Kurangi arsip pada mesin setelah backup atau sesuaikan integrasi SDK.');
    if($ok===false)throw new RuntimeException('FService tidak merespons. Periksa komputer penghubung, alamat/port SDK, dan jaringan Wi-Fi lokal.');
    if($code<200||$code>=300)throw new RuntimeException('FService mengembalikan HTTP '.$code.'. Periksa versi dan konfigurasi SDK.');
    try{$result=json_decode($body,true,64,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);}catch(JsonException $e){throw new RuntimeException('Respons FService bukan JSON yang valid.');}
    if(!is_array($result)||($result['Result']??null)!==true)throw new RuntimeException('SDK gagal membaca mesin. Periksa SN, aktivasi EasyLink, IP/port/password mesin pada Device.ini.');
    return $result;
}
function easylink_scan(string $serial,array $raw): array {
    if((!is_string($raw['SN']??null)&&!is_int($raw['SN']??null)) || (string)$raw['SN']!==$serial)throw new InvalidArgumentException('SN pada log SDK tidak sesuai perangkat.');
    $io=$raw['IOMode']??null;
    if((!is_string($io)&&!is_int($io))||!preg_match('/^[0-9]{1,2}$/D',(string)$io))throw new InvalidArgumentException('IOMode pada log SDK tidak valid.');
    $io=(string)$io;
    if(isset($raw['WorkCode'])&&!is_string($raw['WorkCode'])&&!is_int($raw['WorkCode']))throw new InvalidArgumentException('WorkCode pada log SDK tidak valid.');
    if((string)setting('EASYLINK_IN_CODE','0')===(string)setting('EASYLINK_OUT_CODE','1'))throw new InvalidArgumentException('Kode masuk dan pulang pada konfigurasi harus berbeda.');
    // Unknown/break codes remain visible but cannot become an in/out by accident.
    $status=$io===(string)setting('EASYLINK_IN_CODE','0')?'0':($io===(string)setting('EASYLINK_OUT_CODE','1')?'1':'9');
    $scan=normalize_scan(['pin'=>$raw['PIN']??null,'scan'=>$raw['ScanDate']??null,'verify'=>$raw['VerifyMode']??null,'status_scan'=>$status]);
    return $scan+['sdk'=>$raw];
}
function import_easylink(string $serial,array $records): array {
    $stats=['received'=>count($records),'processed'=>0,'pending'=>0,'duplicate'=>0];
    // Validate the complete response before writing any record.
    $scans=[];
    foreach($records as $raw){if(!is_array($raw))throw new InvalidArgumentException('Log SDK tidak valid.');$scans[]=easylink_scan($serial,$raw);}
    foreach($scans as $scan){
        $result=ingest_scan($serial,$scan);
        if($result['duplicate'])$stats['duplicate']++;
        elseif($result['processed'])$stats['processed']++;
        else $stats['pending']++;
    }
    return $stats;
}
function sync_lan_device(array $device): array {
    // GET_LOCK survives transactions, prevents overlapping browser/CLI jobs.
    $lock='hadir_lan_'.(int)$device['id'];
    if((int)row('SELECT GET_LOCK(?,0) ok',[$lock])['ok']!==1)throw new RuntimeException('Sinkronisasi perangkat ini sedang berjalan.');
    try {
        db('UPDATE devices SET last_sync_attempt=NOW() WHERE id=?',[(int)$device['id']]);
        $response=easylink_request('/scanlog/all/paging',$device['serial_number']);
        if(!is_array($response['Data']??null)||!array_is_list($response['Data']))throw new RuntimeException('Respons SDK tidak memiliki daftar Data yang valid.');
        $stats=import_easylink($device['serial_number'],$response['Data']);
        db('UPDATE devices SET last_sync_at=NOW(),last_sync_error=NULL WHERE id=?',[(int)$device['id']]);
        return $stats;
    } catch(Throwable $error) {
        db('UPDATE devices SET last_sync_error=? WHERE id=?',[mb_substr($error->getMessage(),0,255),(int)$device['id']]);throw $error;
    } finally { row('SELECT RELEASE_LOCK(?) released',[$lock]); }
}
