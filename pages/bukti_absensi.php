<?php
require_once __DIR__.'/../config/auth.php';
require_once __DIR__.'/../config/attendance_policy.php';require_features();
$params=[(int)($_GET['id']??0)];$scope='';
if(!is_admin()){$scope=' AND o.user_id=?';$params[]=(int)$currentUser['id'];}
$outside=row('SELECT o.*,u.nama FROM attendance_outside o JOIN users u ON u.id=o.user_id WHERE o.id=?'.$scope,$params);
if(!$outside){http_response_code(404);exit('Bukti tidak ditemukan.');}
$photos=rows('SELECT id,kind FROM attendance_evidence WHERE outside_id=?',[(int)$outside['id']]);
$pageTitle='Bukti absensi';$activePage='riwayat';include __DIR__.'/layout_top.php';
?>
<div class="page-heading"><div><p class="eyebrow">LUAR TOKO</p><h1>Bukti kehadiran</h1><p class="subtitle"><?= e($outside['nama']) ?> · <?= e($outside['recorded_at']) ?> WIB</p></div><a class="btn" href="<?= e(url('riwayat?dari='.$outside['attendance_date'])) ?>">Kembali ke riwayat</a></div>
<div class="panel"><div class="panel-body"><h2>Pekerjaan</h2><p class="preserve-lines"><?= e($outside['description']) ?></p><p>Lokasi: <?= e($outside['latitude'].', '.$outside['longitude']) ?> · Akurasi: <?= $outside['accuracy_m']===null?'tidak tersedia':e($outside['accuracy_m']).' m' ?></p><a class="btn" target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps/search/?api=1&amp;query=<?= rawurlencode($outside['latitude'].','.$outside['longitude']) ?>">Lihat lokasi di Maps ↗</a></div></div>
<div class="form-grid"><?php foreach($photos as $photo): ?><section class="panel"><div class="panel-body"><h2><?= $photo['kind']==='SELFIE'?'Foto diri':'Foto pekerjaan' ?></h2><img class="evidence-photo" src="<?= e(url('api/attendance_evidence.php?id='.$photo['id'])) ?>" alt="<?= $photo['kind']==='SELFIE'?'Foto diri':'Foto pekerjaan' ?>"></div></section><?php endforeach; ?></div>
<?php include __DIR__.'/layout_bottom.php'; ?>
