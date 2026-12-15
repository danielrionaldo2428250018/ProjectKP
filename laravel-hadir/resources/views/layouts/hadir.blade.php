<?php


$pageTitle = $pageTitle ?? 'Dashboard';
$activePage = $activePage ?? request()->path();
$navigation = ['dashboard'=>'Ringkasan','riwayat'=>'Riwayat absensi'];
if (is_admin()) $navigation += ['absensi'=>'Input manual','rekap'=>'Rekap bulanan','devices'=>'Mesin & kartu','hari_libur'=>'Hari libur'];
if ($_SESSION['role'] === 'SUPER_ADMIN') $navigation += ['users'=>'Pengguna'];
if(features_ready()) {
    if($_SESSION['role']!=='SUPER_ADMIN')$navigation+=['absensi_luar_toko'=>'Absensi luar toko','kalkulator_gaji'=>'Kalkulator gaji','asisten_saya'=>'Asisten saya'];
    if(is_admin())$navigation+=['statistik'=>'Statistik','admin_chat'=>'Asisten admin'];
    if($_SESSION['role']==='SUPER_ADMIN')$navigation+=['pengaturan_absensi'=>'Aturan kehadiran'];
}
?>
<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#123e38"><title><?= hadir_e($pageTitle) ?> · Hadir</title><link rel="stylesheet" href="<?= hadir_e(asset_url('style.css')) ?>"><script src="<?= hadir_e(asset_url('app.js')) ?>" defer></script></head>
<body>
<a class="skip-link" href="#main">Lewati navigasi</a>
<div class="sidebar-backdrop" id="backdrop" hidden></div>
<aside class="sidebar" id="sidebar" aria-label="Navigasi utama">
<a href="<?= hadir_e(hadir_url('dashboard')) ?>" class="brand"><span class="brand-mark">h<span>·</span></span><span>hadir<span class="brand-sub">MITRA MAS MOTOR</span></span></a>
<div class="nav-label">RUANG KERJA</div>
<nav><?php foreach ($navigation as $path=>$label): ?><a href="<?= hadir_e(hadir_url($path)) ?>" class="nav-item <?= $activePage === $path ? 'active' : '' ?>" <?= $activePage === $path ? 'aria-current="page"' : '' ?>><?= icon($path) ?><span><?= hadir_e($label) ?></span><?php if ($activePage === $path): ?><span class="nav-dot"></span><?php endif; ?></a><?php endforeach; ?></nav>
<div class="sidebar-note"><span class="little-dot"></span><strong>Absensi lebih sederhana</strong><p>Satu tempat untuk memantau kehadiran tim Anda.</p></div>
<div class="sidebar-bottom"><a class="nav-item <?= $activePage==='profile'?'active':'' ?>" href="<?= hadir_e(hadir_url('profile')) ?>"><?= icon('profile') ?>Profil saya</a><form method="post" action="<?= hadir_e(hadir_url('logout')) ?>"><?= hadir_csrf_field() ?><button class="nav-item logout" type="submit"><?= icon('logout') ?>Keluar</button></form></div>
</aside>
<div class="workspace">
<header class="topbar"><div class="topbar-start"><button type="button" class="menu-toggle icon-button" aria-label="Buka navigasi" aria-controls="sidebar" aria-expanded="false"><?= icon('menu') ?></button><span class="breadcrumb">Ruang kerja <span>/</span> <strong><?= hadir_e($pageTitle) ?></strong></span></div><a class="account" href="<?= hadir_e(hadir_url('profile')) ?>"><span class="avatar"><?= hadir_e(mb_strtoupper(mb_substr($currentUser['nama'],0,1))) ?></span><span class="account-text"><strong><?= hadir_e($currentUser['nama']) ?></strong><small><?= hadir_e(str_replace('_',' ',strtolower($currentUser['role']))) ?></small></span></a></header>
<main class="content" id="main">
<?php if (str_ends_with((string) setting('DB_NAME'), '_test')): ?><div class="alert warning"><?= hadir_e(setting('APP_PREVIEW_LABEL', 'Mode pratinjau · data contoh untuk pengujian, bukan data mesin Anda.')) ?></div><?php endif; ?>
<?php if (isset($_SESSION['flash'])): [$flashMessage,$flashKind] = $_SESSION['flash']; unset($_SESSION['flash']); ?><div class="alert <?= hadir_e($flashKind) ?>" role="status"><?= hadir_e($flashMessage) ?></div><?php endif; ?>

@yield('content')
<?php

if (!isset($pageTitle)) hadir_redirect('dashboard');
?></main><footer class="footer"><span>Hadir · Mitra Mas Motor</span><span>Zona waktu <?= hadir_e(date_default_timezone_get()) ?></span></footer></div></body></html>
