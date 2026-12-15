<?php
require_once __DIR__.'/app.php';
function evidence_directory(): string {
    $value=(string)setting('EVIDENCE_STORAGE_PATH');
    $real=$value!=='' ? realpath($value) : false;
    $public=realpath(__DIR__.'/..');
    $docroot=!empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    if (!$real || !is_dir($real) || !is_writable($real)) throw new RuntimeException('Penyimpanan bukti privat belum siap. Hubungi administrator.');
    foreach ([$public,$docroot] as $root) {
        if ($root && (strcasecmp($real,$root)===0 || str_starts_with(strtolower($real).DIRECTORY_SEPARATOR,strtolower($root).DIRECTORY_SEPARATOR))) throw new RuntimeException('Folder bukti wajib berada di luar folder website.');
    }
    return $real;
}
function store_evidence(array $file): array {
    if (!extension_loaded('gd')) throw new RuntimeException('Ekstensi GD diperlukan untuk menyimpan foto dengan aman.');
    if (!is_int($file['error'] ?? null) || $file['error']!==UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Kedua foto wajib diunggah.');
    $bytes=filesize($file['tmp_name']);
    if ($bytes===false || $bytes<1 || $bytes>5*1024*1024) throw new InvalidArgumentException('Setiap foto maksimal 5 MB.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $info=@getimagesize($file['tmp_name']);
    if (!in_array($mime,['image/jpeg','image/png'],true) || !$info || $info[0]<1 || $info[1]<1 || $info[0]>6000 || $info[1]>6000 || $info[0]*$info[1]>12000000) throw new InvalidArgumentException('Gunakan foto JPEG/PNG maksimal 12 megapiksel dan sisi maksimal 6000 piksel.');
    $image=@imagecreatefromstring(file_get_contents($file['tmp_name']));
    if (!$image) throw new InvalidArgumentException('Foto tidak dapat dibaca.');
    $path=null;
    try {
        $key=bin2hex(random_bytes(32)).'.jpg'; $path=evidence_directory().DIRECTORY_SEPARATOR.$key;
        $handle=fopen($path,'x+b');
        if (!$handle) throw new RuntimeException('Foto gagal disimpan.');
        try { if (!imagejpeg($image,$handle,85)) throw new RuntimeException('Foto gagal disimpan.'); } finally { fclose($handle); }
        chmod($path,0600);
        return ['key'=>$key,'mime'=>'image/jpeg','bytes'=>filesize($path),'hash'=>hash_file('sha256',$path),'path'=>$path];
    } catch (Throwable $error) { if ($path && is_file($path)) unlink($path); throw $error; }
    finally { imagedestroy($image); }
}
