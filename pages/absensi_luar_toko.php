<?php
require_once __DIR__.'/../config/auth.php';
require_role(['KARYAWAN','ADMIN']);
require_once __DIR__.'/../config/attendance_policy.php';
require_features();
$pageTitle='Absensi luar toko';$activePage='absensi_luar_toko';
$today=date('Y-m-d');$daily=row('SELECT * FROM absensi WHERE user_id=? AND tanggal=?',[(int)$currentUser['id'],$today]);
$available=outside_window(new DateTimeImmutable()) && attendance_eligible($currentUser,$today) && !$daily && filter_var(setting('OUTSIDE_ENABLED','0'),FILTER_VALIDATE_BOOLEAN);
if (($_SESSION['outside_date']??'')!==$today) { $_SESSION['outside_date']=$today;$_SESSION['outside_request']=bin2hex(random_bytes(32)); }
include __DIR__.'/layout_top.php';
?>
<div class="page-heading"><div><p class="eyebrow">KEHADIRAN DI LAPANGAN</p><h1>Absensi luar toko</h1><p class="subtitle">Catat pekerjaan Anda dengan lokasi dan dua foto pendukung.</p></div><span class="date-chip">07:55–08:55 WIB</span></div>
<div class="banner"><div><strong>Waktu server: <?= e(date('d M Y H:i:s')) ?> WIB</strong><p>Waktu diperiksa kembali ketika absensi disimpan. Siapkan foto sebelum batas waktu.</p></div></div>
<?php if (!$available): ?><div class="alert warning"><?= $daily?'Absensi Anda hari ini sudah tercatat.':(!filter_var(setting('OUTSIDE_ENABLED','0'),FILTER_VALIDATE_BOOLEAN)?'Absensi luar toko belum diaktifkan administrator.':'Formulir tersedia pukul 07:55–08:55 WIB untuk akun yang memenuhi syarat.') ?></div><?php endif; ?>
<div class="split"><section class="panel"><div class="panel-body"><form id="outside-form" method="post" enctype="multipart/form-data" action="<?= e(url('process/absensi_luar_toko_process')) ?>">
<?= csrf_field() ?><input type="hidden" name="request_id" value="<?= e($_SESSION['outside_request']) ?>">
<fieldset <?= !$available?'disabled':'' ?> class="plain-fieldset">
<div class="panel-head"><div><h2>1. Lokasi pekerjaan</h2><p>Izinkan akses lokasi saat browser meminta.</p></div><button type="button" id="get-location" class="btn">Ambil lokasi</button></div>
<p id="location-status" role="status">Lokasi belum diambil.</p><a id="location-map" hidden target="_blank" rel="noopener noreferrer">Lihat titik di Maps ↗</a>
<input type="hidden" name="latitude" id="latitude"><input type="hidden" name="longitude" id="longitude"><input type="hidden" name="accuracy" id="accuracy">
<h2>2. Foto pendukung</h2><div class="form-grid">
<div class="field"><label for="selfie">Foto diri</label><input type="file" id="selfie" name="selfie" accept="image/jpeg,image/png" capture="user" required><img class="evidence-preview" id="selfie-preview" hidden alt="Pratinjau foto diri"></div>
<div class="field"><label for="work">Foto pekerjaan</label><input type="file" id="work" name="work" accept="image/jpeg,image/png" capture="environment" required><img class="evidence-preview" id="work-preview" hidden alt="Pratinjau foto pekerjaan"></div></div><p class="hint">JPEG/PNG maksimal 5 MB per foto, 12 megapiksel. Foto hanya dapat dilihat Anda dan pengelola absensi.</p>
<div class="field"><label for="description">3. Keterangan pekerjaan</label><textarea id="description" name="description" rows="4" maxlength="2000" required placeholder="Jelaskan pekerjaan dan lokasi kunjungan Anda."></textarea></div>
<div class="form-actions"><button class="btn-primary" type="submit" id="outside-submit">Simpan absensi luar toko</button></div>
</fieldset></form></div></section><aside class="panel"><div class="panel-body"><h2>Satu catatan per hari</h2><ol class="steps"><li><strong>Gunakan akun sendiri</strong>Absensi dicatat atas nama akun yang sedang login.</li><li><strong>Lengkapi bukti</strong>Lokasi, foto diri, foto pekerjaan, dan keterangan wajib diisi.</li><li><strong>Periksa hasil</strong>Setelah disimpan, lihat jam Masuk dan bukti pada riwayat Anda.</li></ol><a class="btn" href="<?= e(url('riwayat')) ?>">Buka riwayat</a></div></aside></div>
<script src="<?= e(asset_url('outside.js')) ?>" defer></script>
<?php include __DIR__.'/layout_bottom.php'; ?>
