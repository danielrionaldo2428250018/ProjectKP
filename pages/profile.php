<?php
require_once __DIR__.'/../config/auth.php';
$pageTitle='Profil saya';$activePage='profile';include __DIR__.'/layout_top.php';
$photo=$currentUser['foto']?basename($currentUser['foto']):'';
?>
<div class="page-heading"><div><p class="eyebrow">AKUN</p><h1>Profil saya</h1><p class="subtitle">Informasi akun dan foto profil Anda.</p></div></div><div class="panel"><div class="panel-body">
<?php if($photo&&is_file(__DIR__.'/../uploads/profile/'.$photo)): ?><img class="profile-avatar" src="<?= e(url('uploads/profile/'.rawurlencode($photo))) ?>" alt="Foto profil"><?php else: ?><div class="profile-avatar" aria-label="Inisial pengguna"><?= e(mb_strtoupper(mb_substr($currentUser['nama'],0,1))) ?></div><?php endif; ?>
<form method="post" action="<?= e(url('process/profil_update')) ?>" enctype="multipart/form-data"><?= csrf_field() ?><div class="form-grid"><div class="field"><label for="nama">Nama</label><input id="nama" value="<?= e($currentUser['nama']) ?>" disabled></div><div class="field"><label for="username">Username</label><input id="username" value="<?= e($currentUser['username']) ?>" disabled></div><div class="field"><label for="role">Peran</label><input id="role" value="<?= e(str_replace('_',' ',$currentUser['role'])) ?>" disabled></div><div class="field"><label for="foto">Ganti foto</label><input type="file" id="foto" name="foto" accept="image/png,image/jpeg" required><small>JPG/PNG maksimal 2 MB dan 12 megapiksel. Foto diperkecil untuk mempercepat tampilan.</small></div></div><div class="form-actions"><button type="submit" class="btn-primary">Simpan foto</button></div></form></div></div>
<?php include __DIR__.'/layout_bottom.php'; ?>
