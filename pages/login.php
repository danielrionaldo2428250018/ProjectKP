<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/turnstile.php';
start_session();
if (isset($_SESSION['id'])) redirect('dashboard');
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#123e38"><title>Masuk · Hadir</title><link rel="stylesheet" href="<?= e(asset_url('style.css')) ?>"><script src="<?= e(asset_url('app.js')) ?>" defer></script>
<?php if(turnstile_enabled() && turnstile_ready()): ?>
<link rel="stylesheet" href="<?= e(asset_url('login-verification.css')) ?>">
<script src="<?= e(asset_url('login-verification.js')) ?>" defer></script>
<?php endif; ?></head>
<body class="login-page"><section class="login-story"><a class="brand" href="<?= e(url('login')) ?>"><span class="brand-mark">h<span>·</span></span><span>hadir<span class="brand-sub">MITRA MAS MOTOR</span></span></a><p class="eyebrow">SETIAP KEHADIRAN BERARTI</p><h1>Hari yang baik,<br>dimulai dari hadir.</h1><p>Pantau kehadiran, kelola waktu, dan tumbuh bersama tim Anda.</p><div class="story-badge"><span class="little-dot"></span> Terintegrasi dengan Fingerspot Revo W-202BNC</div></section>
<main class="login-main"><div class="login-card"><div class="mobile-brand">hadir.</div><p class="eyebrow">SELAMAT DATANG KEMBALI</p><h1>Masuk ke ruang kerja</h1><p class="subtitle">Gunakan akun Anda untuk mengelola absensi.</p>
<?php if (isset($_SESSION['flash'])): [$message,$kind]=$_SESSION['flash']; unset($_SESSION['flash']); ?><div class="alert <?= e($kind) ?>" role="alert"><?= e($message) ?></div><?php endif; ?>
<form method="post" action="<?= e(url('process/login_process')) ?>"><?= csrf_field() ?><div class="field"><label for="username">Username</label><input id="username" name="username" autocomplete="username" placeholder="Masukkan username" maxlength="80" required></div><div class="field"><label for="password">Password</label><input type="password" id="password" name="password" autocomplete="current-password" placeholder="Masukkan password" required></div><label class="checkbox-line"><input type="checkbox" data-password="password">Tampilkan password</label>
<?php if(turnstile_enabled()): ?>
<?php if(turnstile_ready()): ?>
<section class="login-verification" aria-labelledby="verification-title">
<h2 id="verification-title">Verifikasi keamanan</h2>
<div id="login-turnstile" data-sitekey="<?= e(trim((string)setting('TURNSTILE_SITE_KEY'))) ?>" data-context="<?= e(turnstile_context()) ?>"></div>
<p id="verification-status" role="status" aria-live="polite">Sedang memuat verifikasi keamanan…</p>
<button type="button" class="verification-retry" id="verification-retry" hidden>Coba verifikasi lagi</button>
<noscript><p>Aktifkan JavaScript untuk menyelesaikan verifikasi login.</p></noscript>
</section>
<?php else: ?><div class="alert error" role="alert">Verifikasi keamanan belum tersedia. Hubungi administrator.</div><?php endif; ?>
<?php endif; ?>
<button type="submit" class="btn-primary" <?= turnstile_enabled()?'disabled data-verification-submit':'' ?>>Masuk ke akun <span aria-hidden="true">→</span></button></form><p class="login-footer">Kesulitan masuk? Hubungi administrator Anda.<br>© <?= date('Y') ?> Mitra Mas Motor</p></div></main></body></html>
