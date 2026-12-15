<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/attendance_policy.php';
$pageTitle = $pageTitle ?? 'Dashboard';
$activePage = $activePage ?? basename($_SERVER['SCRIPT_NAME'], '.php');
function icon(string $name): string {
    $paths = [
        'dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'riwayat'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'absensi'=>'<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M8 13l3 3 5-6"/>',
        'rekap'=>'<path d="M4 3v17h17M8 16V9m5 7V5m5 11v-5"/>',
        'devices'=>'<rect x="6" y="2" width="12" height="20" rx="3"/><path d="M9 6h6M9 10h6M10 16h4M11 19h2"/>',
        'users'=>'<circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0112 0v3m1-16a3 3 0 010 6m2 3a5 5 0 013 4v3"/>',
        'hari_libur'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 11h18m-14 4h3"/>',
        'profile'=>'<circle cx="12" cy="8" r="4"/><path d="M4 22v-2a8 8 0 0116 0v2"/>',
        'arrow'=>'<path d="M5 12h14m-5-5 5 5-5 5"/>',
        'menu'=>'<path d="M4 6h16M4 12h16M4 18h16"/>',
        'logout'=>'<path d="M9 4H4v16h5m4-8h8m-4-4 4 4-4 4"/>',
    ];
    return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['dashboard']) . '</svg>';
}
$navigation = ['dashboard'=>'Ringkasan','riwayat'=>'Riwayat absensi'];
if (is_admin()) $navigation += ['absensi'=>'Input manual','rekap'=>'Rekap bulanan','devices'=>'Mesin & kartu','hari_libur'=>'Hari libur'];
if ($_SESSION['role'] === 'SUPER_ADMIN') $navigation += ['users'=>'Pengguna'];
if(features_ready()) {
    if($_SESSION['role']!=='SUPER_ADMIN')$navigation+=['absensi_luar_toko'=>'Absensi luar toko'];
    if($_SESSION['role']==='ADMIN')$navigation+=['kalkulator_gaji'=>'Kalkulator gaji'];
    if($_SESSION['role']==='SUPER_ADMIN')$navigation+=['pengaturan_absensi'=>'Aturan kehadiran'];
}
?>
<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#123e38"><title><?= e($pageTitle) ?> · Hadir</title><link rel="stylesheet" href="<?= e(asset_url('style.css')) ?>"><script src="<?= e(asset_url('app.js')) ?>" defer></script></head>
<body>
<a class="skip-link" href="#main">Lewati navigasi</a>
<div class="sidebar-backdrop" id="backdrop" hidden></div>
<aside class="sidebar" id="sidebar" aria-label="Navigasi utama">
<a href="<?= e(url('dashboard')) ?>" class="brand"><span class="brand-mark">h<span>·</span></span><span>hadir<span class="brand-sub">MITRA MAS MOTOR</span></span></a>
<div class="nav-label">RUANG KERJA</div>
<nav><?php foreach ($navigation as $path=>$label): ?><a href="<?= e(url($path)) ?>" class="nav-item <?= $activePage === $path ? 'active' : '' ?>" <?= $activePage === $path ? 'aria-current="page"' : '' ?>><?= icon($path) ?><span><?= e($label) ?></span><?php if ($activePage === $path): ?><span class="nav-dot"></span><?php endif; ?></a><?php endforeach; ?></nav>
<div class="sidebar-note"><span class="little-dot"></span><strong>Absensi lebih sederhana</strong><p>Satu tempat untuk memantau kehadiran tim Anda.</p></div>
<div class="sidebar-bottom"><a class="nav-item <?= $activePage==='profile'?'active':'' ?>" href="<?= e(url('profile')) ?>"><?= icon('profile') ?>Profil saya</a><form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="nav-item logout" type="submit"><?= icon('logout') ?>Keluar</button></form></div>
</aside>
<div class="workspace">
<header class="topbar"><div class="topbar-start"><button type="button" class="menu-toggle icon-button" aria-label="Buka navigasi" aria-controls="sidebar" aria-expanded="false"><?= icon('menu') ?></button><span class="breadcrumb">Ruang kerja <span>/</span> <strong><?= e($pageTitle) ?></strong></span></div><a class="account" href="<?= e(url('profile')) ?>"><span class="avatar"><?= e(mb_strtoupper(mb_substr($currentUser['nama'],0,1))) ?></span><span class="account-text"><strong><?= e($currentUser['nama']) ?></strong><small><?= e(str_replace('_',' ',strtolower($currentUser['role']))) ?></small></span></a></header>
<main class="content" id="main">
<?php if (str_ends_with((string) setting('DB_NAME'), '_test')): ?><div class="alert warning"><?= e(setting('APP_PREVIEW_LABEL', 'Mode pratinjau · data contoh untuk pengujian, bukan data mesin Anda.')) ?></div><?php endif; ?>
<?php if (isset($_SESSION['flash'])): [$flashMessage,$flashKind] = $_SESSION['flash']; unset($_SESSION['flash']); ?><div class="alert <?= e($flashKind) ?>" role="status"><?= e($flashMessage) ?></div><?php endif; ?>
