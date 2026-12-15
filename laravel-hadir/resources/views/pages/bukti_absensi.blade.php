@extends('layouts.hadir')
@section('content')

<div class="page-heading"><div><p class="eyebrow">LUAR TOKO</p><h1>Bukti kehadiran</h1><p class="subtitle"><?= hadir_e($outside['nama']) ?> · <?= hadir_e($outside['recorded_at']) ?> WIB</p></div><a class="btn" href="<?= hadir_e(hadir_url('riwayat?dari='.$outside['attendance_date'])) ?>">Kembali ke riwayat</a></div>
<div class="panel"><div class="panel-body"><h2>Pekerjaan</h2><p class="preserve-lines"><?= hadir_e($outside['description']) ?></p><p>Lokasi: <?= hadir_e($outside['latitude'].', '.$outside['longitude']) ?> · Akurasi: <?= $outside['accuracy_m']===null?'tidak tersedia':hadir_e($outside['accuracy_m']).' m' ?></p><a class="btn" target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps/search/?api=1&amp;query=<?= rawurlencode($outside['latitude'].','.$outside['longitude']) ?>">Lihat lokasi di Maps ↗</a></div></div>
<div class="form-grid"><?php foreach($photos as $photo): ?><section class="panel"><div class="panel-body"><h2><?= $photo['kind']==='SELFIE'?'Foto diri':'Foto pekerjaan' ?></h2><img class="evidence-photo" src="<?= hadir_e(hadir_url('api/attendance_evidence.php?id='.$photo['id'])) ?>" alt="<?= $photo['kind']==='SELFIE'?'Foto diri':'Foto pekerjaan' ?>"></div></section><?php endforeach; ?></div>


@endsection
