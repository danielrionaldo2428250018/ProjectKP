@extends('layouts.hadir')
@section('content')

<?php $photo=$currentUser['foto']?basename($currentUser['foto']):'';
?>
<div class="page-heading"><div><p class="eyebrow">AKUN</p><h1>Profil saya</h1><p class="subtitle">Informasi akun dan foto profil Anda.</p></div></div><div class="panel"><div class="panel-body">
<?php if($photo&&is_file(storage_path('app/private/profiles').'/'.$photo)): ?><img class="profile-avatar" src="<?= hadir_e(hadir_url('uploads/profile/'.rawurlencode($photo))) ?>" alt="Foto profil"><?php else: ?><div class="profile-avatar" aria-label="Inisial pengguna"><?= hadir_e(mb_strtoupper(mb_substr($currentUser['nama'],0,1))) ?></div><?php endif; ?>
<form method="post" action="<?= hadir_e(hadir_url('process/profil_update')) ?>" enctype="multipart/form-data"><?= hadir_csrf_field() ?><div class="form-grid"><div class="field"><label for="nama">Nama</label><input id="nama" value="<?= hadir_e($currentUser['nama']) ?>" disabled></div><div class="field"><label for="username">Username</label><input id="username" value="<?= hadir_e($currentUser['username']) ?>" disabled></div><div class="field"><label for="role">Peran</label><input id="role" value="<?= hadir_e(str_replace('_',' ',$currentUser['role'])) ?>" disabled></div><div class="field"><label for="foto">Ganti foto</label><input type="file" id="foto" name="foto" accept="image/png,image/jpeg" required><small>JPG/PNG maksimal 2 MB dan 12 megapiksel. Foto diperkecil untuk mempercepat tampilan.</small></div></div><div class="form-actions"><button type="submit" class="btn-primary">Simpan foto</button></div></form></div></div>


@endsection
