<?php
require_once __DIR__.'/../config/auth.php';require_post();
require_once __DIR__.'/../config/profile_image.php';
require_once __DIR__.'/../config/rate_limit.php';
if(!consume_request_limits([hash('sha256','profile-upload|'.(int)$currentUser['id'])=>[10,3600]]))fail_form('Maksimal 10 unggahan foto per jam. Coba lagi nanti.','profile');
$name=null;
try{
    $file=$_FILES['foto']??[];if(!is_array($file))throw new InvalidArgumentException('Foto tidak valid.');
    $name=save_profile_image($file,(int)$currentUser['id']);
    db('UPDATE users SET foto=? WHERE id=?',[$name,(int)$currentUser['id']]);
}catch(Throwable $error){
    if($name&&is_file(__DIR__.'/../uploads/profile/'.$name))unlink(__DIR__.'/../uploads/profile/'.$name);
    if($error instanceof InvalidArgumentException)fail_form($error->getMessage(),'profile');
    throw $error;
}
flash('Foto profil diperbarui.');redirect('profile');
