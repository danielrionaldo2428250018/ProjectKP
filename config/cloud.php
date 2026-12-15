<?php
require_once __DIR__.'/fingerspot.php';

function import_cloud_attlog(array $payload): array {
    if(($payload['type']??null)!=='attlog')throw new InvalidArgumentException('Jenis webhook bukan attlog.');
    $cloudId=$payload['cloud_id']??null;
    if(!is_string($cloudId)||!preg_match('/^[A-Za-z0-9._-]{1,100}$/D',$cloudId))throw new InvalidArgumentException('Cloud ID tidak valid.');
    // In cloud mode the local device identifier is the Cloud ID, not an assumed hardware SN.
    if(!row('SELECT id FROM devices WHERE serial_number=? AND active=1',[$cloudId]))throw new DomainException('Cloud ID belum terdaftar atau nonaktif.');
    $raw=$payload['data']??null;
    if(!is_array($raw)||array_is_list($raw))throw new InvalidArgumentException('Data scan tidak valid.');
    $scan=normalize_scan($raw);
    if(!in_array($scan['status_scan'],['0','1'],true))$scan['status_scan']='9';
    // Retain only attendance fields, never unrelated biometric templates or credentials.
    $scan['cloud']=array_intersect_key($raw,array_flip(['pin','scan','verify','status_scan']));
    return ingest_scan($cloudId,$scan);
}

function cloud_device_info(string $cloudId): array {
    $token=(string)setting('FINGERSPOT_API_TOKEN');
    if($token===''||preg_match('/[\r\n]/',$token))throw new RuntimeException('Isi FINGERSPOT_API_TOKEN pada konfigurasi server.');
    if(!extension_loaded('curl'))throw new RuntimeException('Ekstensi cURL belum aktif.');
    $response='';$overflow=false;
    $ch=curl_init('https://developer.fingerspot.io/api/get_device');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode(['trans_id'=>bin2hex(random_bytes(8)),'cloud_id'=>$cloudId]),
        CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$token],
        CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>30,
        CURLOPT_WRITEFUNCTION=>function($handle,string $chunk)use(&$response,&$overflow):int{if(strlen($response)+strlen($chunk)>1048576){$overflow=true;return 0;}$response.=$chunk;return strlen($chunk);}]);
    $ok=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($ok===false||$overflow||$code<200||$code>=300)throw new RuntimeException('API Fingerspot belum dapat diakses. Periksa token, layanan Developer, dan koneksi internet server.');
    try{$data=json_decode($response,true,64,JSON_THROW_ON_ERROR);}catch(JsonException $error){throw new RuntimeException('Respons API Fingerspot tidak valid.');}
    if(!is_array($data)||($data['success']??null)!==true||($data['data']['cloud_id']??null)!==$cloudId)throw new RuntimeException('API belum mengonfirmasi Cloud ID perangkat ini.');
    return $data;
}
