@extends('layouts.hadir')
@section('content')

<div class="page-heading"><div><p class="eyebrow">KEHADIRAN</p><h1>Koreksi absensi</h1><p class="subtitle"><?= hadir_e($data['nama']) ?> · <?= hadir_e(day_name($data['tanggal']).', '.$data['tanggal']) ?></p></div></div>
<div class="panel"><div class="panel-body"><form method="post" action="<?= hadir_e(hadir_url('process/edit_absensi_process')) ?>"><?= hadir_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$data['id'] ?>"><div class="form-grid"><div class="field"><label for="status">Status</label><select name="status" id="status"><?php foreach(['HADIR','IZIN','SAKIT','ALPA'] as $s): ?><option <?= normalizeStatus($data['status'])===$s?'selected':'' ?> value="<?= $s ?>"><?= ucfirst(strtolower($s)) ?></option><?php endforeach; ?></select></div><div class="field"><label for="catatan">Alasan koreksi</label><input id="catatan" name="catatan" required maxlength="255" value="<?= hadir_e($data['catatan']) ?>" placeholder="Jelaskan alasan perubahan"></div></div><div class="hint">Tanggal dan waktu scan asli tetap dipertahankan. Perubahan status dicatat sebagai koreksi manual.</div><div class="form-actions"><button type="submit" class="btn-primary">Simpan koreksi</button><a class="btn" href="<?= hadir_e(hadir_url('riwayat?dari='.$data['tanggal'])) ?>">Batal</a></div></form></div></div>


@endsection
