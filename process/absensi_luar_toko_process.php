<?php
require_once __DIR__.'/../config/auth.php';require_role(['KARYAWAN','ADMIN']);require_post();
require_once __DIR__.'/../config/attendance_service.php';
require_once __DIR__.'/../config/evidence_storage.php';
$photos=[];
try {
    require_features();
    if (!filter_var(setting('OUTSIDE_ENABLED','0'),FILTER_VALIDATE_BOOLEAN)) throw new InvalidArgumentException('Absensi luar toko belum diaktifkan.');
    $request=$_POST['request_id']??null;
    if (!is_string($request) || !hash_equals($_SESSION['outside_request']??'', $request) || $request==='') throw new InvalidArgumentException('Formulir kedaluwarsa. Muat ulang halaman.');
    $existing=row('SELECT id FROM attendance_outside WHERE user_id=? AND request_id=?',[(int)$currentUser['id'],$request]);
    if ($existing) redirect('bukti_absensi?id='.$existing['id']);
    if (!outside_window(new DateTimeImmutable())) throw new InvalidArgumentException('Absensi luar toko hanya tersedia pukul 07:55–08:55 WIB.');
    if (row('SELECT id FROM absensi WHERE user_id=? AND tanggal=?',[(int)$currentUser['id'],date('Y-m-d')])) throw new InvalidArgumentException('Absensi hari ini sudah tercatat.');
    foreach (['description','latitude','longitude','accuracy'] as $field) if (isset($_POST[$field]) && !is_string($_POST[$field])) throw new InvalidArgumentException('Formulir tidak valid.');
    foreach (['SELFIE'=>'selfie','WORK'=>'work'] as $kind=>$field) $photos[$kind]=store_evidence(is_array($_FILES[$field]??null)?$_FILES[$field]:[]);
    $id=save_outside_attendance((int)$currentUser['id'],$request,$_POST,$photos);
    // A retried request can resolve to an earlier row. Remove only unused new files.
    foreach ($photos as $photo) if (!row('SELECT id FROM attendance_evidence WHERE file_key=?',[$photo['key']])) unlink($photo['path']);
    flash('Absensi luar toko tersimpan.');redirect('bukti_absensi?id='.$id);
} catch (Throwable $error) {
    foreach ($photos as $photo) if (is_file($photo['path']) && !row('SELECT id FROM attendance_evidence WHERE file_key=?',[$photo['key']])) unlink($photo['path']);
    if ($error instanceof InvalidArgumentException || ($error instanceof RuntimeException && !($error instanceof mysqli_sql_exception))) fail_form($error->getMessage(),'absensi_luar_toko');
    throw $error;
}
