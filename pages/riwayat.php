<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__.'/../config/attendance_policy.php';
require_once __DIR__ . '/../config/hari.php';
$pageTitle='Riwayat absensi'; $activePage='riwayat';
$dari=(string)($_GET['dari']??date('Y-m-d'));$sampai=(string)($_GET['sampai']??$dari);
if(!valid_date($dari))$dari=date('Y-m-d');if(!valid_date($sampai))$sampai=$dari;
if($dari>$sampai)[$dari,$sampai]=[$sampai,$dari];
$params=[$dari,$sampai]; $where="a.tanggal BETWEEN ? AND ? AND u.role <> 'SUPER_ADMIN'";
if(!is_admin()){$where.=' AND a.user_id=?';$params[]=(int)$_SESSION['id'];}
$groups=[];$hasFeatures=features_ready();
$pageLinks=['dari'=>$dari,'sampai'=>$sampai,'page_active'=>max(1,(int)($_GET['page_active']??$_GET['page']??1)),'page_inactive'=>max(1,(int)($_GET['page_inactive']??1))];
foreach(is_admin()?[1,0]:[1] as $active){
    $groupWhere=$where.' AND '.($hasFeatures?'u.is_active':'1').'='.(int)$active;
    $total=(int)row("SELECT COUNT(*) n FROM absensi a JOIN users u ON u.id=a.user_id WHERE $groupWhere",$params)['n'];
    $pages=max(1,(int)ceil($total/25));$pageKey=$active?'page_active':'page_inactive';
    $page=min($pages,$pageLinks[$pageKey]);$offset=($page-1)*25;$pageLinks[$pageKey]=$page;
    $data=rows("SELECT a.*,u.nama FROM absensi a JOIN users u ON u.id=a.user_id WHERE $groupWhere ORDER BY a.tanggal DESC,u.nama,a.id LIMIT 25 OFFSET $offset",$params);
    $groups[]=compact('active','total','pages','page','pageKey','data');
}
$outsideIds=[];if(features_ready())foreach(rows('SELECT id,attendance_id FROM attendance_outside WHERE attendance_date BETWEEN ? AND ?', [$dari,$sampai]) as $o)$outsideIds[$o['attendance_id']]=$o['id'];
include __DIR__.'/layout_top.php';
?>
<div class="page-heading"><div><p class="eyebrow">KEHADIRAN</p><h1>Riwayat absensi</h1><p class="subtitle"><?= checkout_enabled()?'Tanggal, hari, dan waktu masuk/pulang dalam satu catatan.':'Tanggal, hari, dan waktu masuk dalam satu catatan.' ?></p></div><?php if(is_admin()): ?><a class="btn btn-primary" href="<?= e(url('absensi')) ?>">+ Input manual</a><?php endif; ?></div>
<div class="panel"><form class="filter-form" method="get"><div class="field"><label for="dari">Dari tanggal</label><input type="date" id="dari" name="dari" value="<?= e($dari) ?>" required></div><div class="field"><label for="sampai">Sampai tanggal</label><input type="date" id="sampai" name="sampai" value="<?= e($sampai) ?>" required></div><button type="submit" class="btn-primary">Tampilkan</button><a class="btn" href="<?= e(url('riwayat')) ?>">Hari ini</a></form></div>
<p class="table-note">Keterlambatan dihitung dari jam masuk kerja + toleransi pada Aturan kehadiran. “Belum diatur” berarti jadwal masuk belum ditetapkan.</p>
<?php if(is_admin() && !schedule_for_date($sampai)): ?><div class="alert warning">Jadwal masuk kerja belum ditetapkan, sehingga keterlambatan belum dapat dihitung. <?php if($_SESSION['role']==='SUPER_ADMIN'): ?><a href="<?= e(url('pengaturan_absensi')) ?>">Atur jadwal masuk</a><?php endif; ?></div><?php endif; ?>
<?php if(is_admin()): ?><p class="muted">Dua tabel mengikuti status akun saat ini. Riwayat lama tetap tersimpan meskipun akun dinonaktifkan.</p><?php endif; ?>
<?php foreach($groups as $group): extract($group,EXTR_OVERWRITE); ?>
<div class="panel" id="riwayat-<?= $active?'aktif':'nonaktif' ?>"><div class="panel-head"><div><h2><?= is_admin()?('Kehadiran karyawan '.($active?'aktif':'nonaktif')):'Riwayat kehadiran saya' ?></h2><p><?= $active?'Catatan pada periode yang dipilih.':'Akun tidak dapat login atau membuat absensi baru. Riwayat tetap dapat diperiksa.' ?></p></div><span class="badge <?= $active?'success':'warning' ?>"><?= $total ?> catatan</span></div>
<div class="table-wrap"><table><thead><tr><th>Karyawan</th><th>Hari / tanggal</th><th>Masuk</th><?php if(checkout_enabled()): ?><th>Pulang</th><?php endif; ?><th>Status</th><th>Keterlambatan</th><th>Sumber</th><?php if(is_admin()): ?><th>Aksi</th><?php endif; ?></tr></thead><tbody>
<?php foreach($data as $a): ?><tr><td><strong><?= e($a['nama']) ?></strong><?php if(isset($outsideIds[$a['id']])): ?><br><a class="link" href="<?= e(url('bukti_absensi?id='.$outsideIds[$a['id']])) ?>">Lihat bukti luar toko</a><?php endif; ?><?php if($a['catatan']): ?><small style="display:block;max-width:220px;white-space:normal"><?= e($a['catatan']) ?></small><?php endif; ?></td><td><?= e(day_name($a['tanggal'])) ?><br><small><?= e($a['tanggal']) ?><?= isHariLibur($conn,$a['tanggal'])?' · Hari libur':'' ?></small></td><td class="time"><?= e($a['jam_masuk']??'—') ?></td><?php if(checkout_enabled()): ?><td class="time"><?= e($a['jam_pulang']??'—') ?></td><?php endif; ?><td><span class="badge <?= e(strtolower(normalizeStatus($a['status']))) ?>"><?= e(labelStatus($a['status'])) ?></span></td><?php $lateRow=late_status($a['tanggal'],$a['jam_masuk'],$a['status']); ?><td><span class="badge <?= e($lateRow['class']) ?>" title="<?= e($lateRow['title']) ?>"><?= e($lateRow['label']) ?></span></td><td><span class="badge <?= strtolower(e($a['sumber'])) ?>"><?= e(source_label(attendance_source($a))) ?></span></td><?php if(is_admin()): ?><td><a class="btn btn-small" href="<?= e(url('edit_absensi?id='.$a['id'])) ?>">Koreksi</a><?php if($_SESSION['role']==='SUPER_ADMIN' && $a['sumber']==='MANUAL' && !$a['jam_masuk'] && !$a['jam_pulang']): ?> <form class="inline-form" method="post" action="<?= e(url('process/absensi_delete_process')) ?>" data-confirm="Hapus catatan manual ini?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button type="submit" class="btn-danger">Hapus</button></form><?php endif; ?></td><?php endif; ?></tr><?php endforeach; ?>
<?php if(!$data): ?><tr><td colspan="<?= 6+(is_admin()?1:0)+(checkout_enabled()?1:0) ?>" class="empty"><strong>Tidak ada catatan pada periode ini</strong>Pilih rentang tanggal lain atau periksa koneksi mesin.</td></tr><?php endif; ?>
</tbody></table></div><div class="panel-foot"><span><?= $total ?> catatan · halaman <?= $page ?> / <?= $pages ?></span><div class="pagination"><?php if($page>1): ?><a class="btn btn-small" href="?<?= e(http_build_query(array_replace($pageLinks,[$pageKey=>$page-1])).'#riwayat-'.($active?'aktif':'nonaktif')) ?>">← Sebelumnya</a><?php endif; ?><?php if($page<$pages): ?><a class="btn btn-small" href="?<?= e(http_build_query(array_replace($pageLinks,[$pageKey=>$page+1])).'#riwayat-'.($active?'aktif':'nonaktif')) ?>">Berikutnya →</a><?php endif; ?></div></div></div>
<?php endforeach; ?>
<?php include __DIR__.'/layout_bottom.php'; ?>
