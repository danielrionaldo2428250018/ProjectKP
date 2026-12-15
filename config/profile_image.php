<?php
require_once __DIR__.'/app.php';
function save_profile_image(array $file,int $uid): string {
    if($uid<1||!extension_loaded('gd'))throw new RuntimeException('Pemrosesan foto belum tersedia. Hubungi admin.');
    if(($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))throw new InvalidArgumentException('Pilih foto JPG/PNG maksimal 2 MB.');
    $bytes=filesize($file['tmp_name']);$info=@getimagesize($file['tmp_name']);$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if(!$bytes||$bytes>2*1024*1024||!in_array($mime,['image/jpeg','image/png'],true)||!$info||$info[0]<1||$info[1]<1||$info[0]>6000||$info[1]>6000||$info[0]*$info[1]>12000000)throw new InvalidArgumentException('Gunakan JPG/PNG maksimal 2 MB, 12 megapiksel, dan sisi 6000 piksel.');
    $source=@imagecreatefromstring(file_get_contents($file['tmp_name']));
    if(!$source)throw new InvalidArgumentException('Foto tidak dapat dibaca.');
    $target=null;$path=null;
    try{
        $scale=min(1,512/max($info[0],$info[1]));$width=max(1,(int)round($info[0]*$scale));$height=max(1,(int)round($info[1]*$scale));
        $target=imagecreatetruecolor($width,$height);imagefill($target,0,0,imagecolorallocate($target,255,255,255));
        if(!imagecopyresampled($target,$source,0,0,0,0,$width,$height,$info[0],$info[1]))throw new RuntimeException('Foto gagal diproses.');
        $name='user_'.$uid.'_'.bin2hex(random_bytes(10)).'.jpg';$path=__DIR__.'/../uploads/profile/'.$name;
        $handle=fopen($path,'x+b');if(!$handle)throw new RuntimeException('Foto gagal disimpan.');
        try{if(!imagejpeg($target,$handle,82))throw new RuntimeException('Foto gagal disimpan.');}finally{fclose($handle);}
        chmod($path,0644);return $name;
    }catch(Throwable $error){if($path&&is_file($path))unlink($path);throw $error;}
    finally{imagedestroy($source);if($target)imagedestroy($target);}
}
