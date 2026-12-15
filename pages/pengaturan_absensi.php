<?php
require_once __DIR__.'/../config/auth.php';require_role(['SUPER_ADMIN']);
require_once __DIR__.'/../config/attendance_policy.php';require_features();
$people=rows("SELECT id,nama,role,is_active,attendance_required,employment_start,employment_end FROM users WHERE role <> 'SUPER_ADMIN' ORDER BY nama");
$schedules=rows('SELECT * FROM work_schedules ORDER BY effective_from DESC');
$editing=null;
if(isset($_GET['edit_schedule'])){
    $editing=row('SELECT * FROM work_schedules WHERE id=?',[(int)$_GET['edit_schedule']]);
    if(!$editing){flash('Jadwal tidak ditemukan.','error');redirect('pengaturan_absensi');}
}
$pageTitle='Aturan kehadiran';$activePage='pengaturan_absensi';include __DIR__.'/layout_top.php';
?>
<div class="page-heading"><div><p class="eyebrow">PENGATURAN TIM</p><h1>Aturan kehadiran</h1><p class="subtitle">Atur kewajiban absensi dan jadwal yang berlaku. Super Admin tidak mengikuti absensi.</p></div></div>
<div class="panel"><div class="panel-head"><div><h2>Peserta absensi</h2><p>Akun nonaktif tidak dapat login. Tanggal masa kerja membantu menjaga statistik historis.</p></div></div><div class="panel-body"><div class="people-settings"><?php foreach($people as $p): ?><form method="post" action="<?= e(url('process/attendance_settings_process')) ?>" class="person-setting"><?= csrf_field() ?><input type="hidden" name="action" value="person"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><h3><?= e($p['nama']) ?></h3><div class="form-grid"><div class="field"><label>Status akun<select name="is_active"><option value="1" <?= $p['is_active']?'selected':'' ?>>Aktif</option><option value="0" <?= !$p['is_active']?'selected':'' ?>>Nonaktif</option></select></label></div><div class="field"><label>Kewajiban absensi<select name="attendance_required"><option value="" <?= $p['attendance_required']===null?'selected':'' ?>>Ikuti peran (karyawan wajib)</option><option value="1" <?= $p['attendance_required']!==null&&(int)$p['attendance_required']===1?'selected':'' ?>>Wajib</option><option value="0" <?= $p['attendance_required']!==null&&(int)$p['attendance_required']===0?'selected':'' ?>>Tidak wajib</option></select></label></div><div class="field"><label>Mulai bekerja<input name="employment_start" type="date" value="<?= e($p['employment_start']) ?>"></label></div><div class="field"><label>Akhir bekerja<input name="employment_end" type="date" value="<?= e($p['employment_end']) ?>"></label></div></div><div class="form-actions"><button type="submit">Simpan <?= e(explode(' ',$p['nama'])[0]) ?></button></div></form><?php endforeach; ?></div></div></div>
<div class="panel" id="jadwal"><div class="panel-head"><div><h2><?= $editing?'Edit jadwal masuk kerja':'Jadwal masuk kerja' ?></h2><p><?= !$schedules?'Belum ditetapkan. Perhitungan terlambat nonaktif.':'Jadwal berlaku sampai jadwal berikutnya mulai berlaku.' ?></p></div></div>
<div class="panel-body"><form method="post" action="<?= e(url('process/attendance_settings_process')) ?>" <?= $editing?'data-confirm="Simpan perubahan jadwal? Perhitungan keterlambatan pada periode terkait akan mengikuti jadwal yang diubah."':'' ?>>
<?= csrf_field() ?><input type="hidden" name="action" value="<?= $editing?'schedule_update':'schedule' ?>">
<?php if($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
<div class="form-grid"><div class="field"><label>Mulai berlaku<input type="date" name="effective_from" <?= !$editing?'min="'.date('Y-m-d').'"':'' ?> value="<?= e($editing['effective_from']??'') ?>" required></label></div>
<div class="field"><label>Jam masuk<input type="time" name="starts_at" value="<?= e(isset($editing['starts_at'])?substr($editing['starts_at'],0,5):'') ?>" required></label></div>
<div class="field"><label>Toleransi (menit)<input type="number" name="grace_minutes" min="0" max="120" value="<?= (int)($editing['grace_minutes']??0) ?>" required></label></div></div>
<p class="hint">Edit atau hapus jadwal dapat mengubah hasil perhitungan terlambat pada periode terkait. Jam scan dan catatan absensi tetap disimpan. Jika jadwal dihapus, jadwal sebelumnya berlaku; jika tidak ada, keterlambatan tidak dihitung.</p>
<div class="form-actions"><button type="submit" class="btn-primary"><?= $editing?'Simpan perubahan':'Tambahkan jadwal' ?></button><?php if($editing): ?><a class="btn" href="<?= e(url('pengaturan_absensi#jadwal')) ?>">Batal</a><?php endif; ?></div></form></div>
<div class="table-wrap"><table><thead><tr><th>Berlaku mulai</th><th>Jam masuk</th><th>Toleransi</th><th>Aksi</th></tr></thead><tbody>
<?php foreach($schedules as $s): ?><tr><td><?= e($s['effective_from']) ?></td><td><?= e($s['starts_at']) ?></td><td><?= (int)$s['grace_minutes'] ?> menit</td><td>
<a class="btn btn-small" href="<?= e(url('pengaturan_absensi?edit_schedule='.$s['id'].'#jadwal')) ?>">Edit</a>
<form class="inline-form" method="post" action="<?= e(url('process/attendance_settings_process')) ?>" data-confirm="Hapus jadwal ini? Perhitungan terlambat akan mengikuti jadwal sebelumnya jika tersedia. Catatan absensi tetap tersimpan."><?= csrf_field() ?><input type="hidden" name="action" value="schedule_delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button type="submit" class="btn-danger">Hapus</button></form></td></tr><?php endforeach; ?>
<?php if(!$schedules): ?><tr><td colspan="4" class="empty">Belum ada jadwal masuk kerja.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php include __DIR__.'/layout_bottom.php'; ?>
