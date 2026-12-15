<?php
require_once __DIR__.'/../config/auth.php';require_role(['ADMIN','SUPER_ADMIN']);
require_once __DIR__.'/../config/hari.php';
$data=row('SELECT a.*,u.nama FROM absensi a JOIN users u ON u.id=a.user_id WHERE a.id=?',[(int)($_GET['id']??0)]);
if(!$data){http_response_code(404);exit('Catatan tidak ditemukan.');}
$pageTitle='Koreksi absensi';$activePage='riwayat';include __DIR__.'/layout_top.php';
?>
<div class="page-heading"><div><p class="eyebrow">KEHADIRAN</p><h1>Koreksi absensi</h1><p class="subtitle"><?= e($data['nama']) ?> · <?= e(day_name($data['tanggal']).', '.$data['tanggal']) ?></p></div></div>
<div class="panel"><div class="panel-body"><form method="post" action="<?= e(url('process/edit_absensi_process')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$data['id'] ?>"><div class="form-grid"><div class="field"><label for="status">Status</label><select name="status" id="status"><?php foreach(['HADIR','IZIN','SAKIT','ALPA'] as $s): ?><option <?= normalizeStatus($data['status'])===$s?'selected':'' ?> value="<?= $s ?>"><?= ucfirst(strtolower($s)) ?></option><?php endforeach; ?></select></div><div class="field"><label for="catatan">Alasan koreksi</label><input id="catatan" name="catatan" required maxlength="255" value="<?= e($data['catatan']) ?>" placeholder="Jelaskan alasan perubahan"></div></div><div class="hint">Tanggal dan waktu scan asli tetap dipertahankan. Perubahan status dicatat sebagai koreksi manual.</div><div class="form-actions"><button type="submit" class="btn-primary">Simpan koreksi</button><a class="btn" href="<?= e(url('riwayat?dari='.$data['tanggal'])) ?>">Batal</a></div></form></div></div>
<?php include __DIR__.'/layout_bottom.php'; ?>
