@extends('layouts.hadir')
@section('content')

<div class="page-heading"><div><p class="eyebrow">KEHADIRAN</p><h1>Input absensi manual</h1><p class="subtitle">Untuk izin, sakit, atau pencatatan saat mesin belum tersedia.</p></div></div>
<div class="panel"><div class="panel-head"><div><h2>Catat kehadiran</h2><p>Absensi kartu otomatis masuk melalui penghubung pada jaringan Wi-Fi lokal.</p></div></div><div class="panel-body">
<form method="post" action="<?= hadir_e(hadir_url('process/absensi_process')) ?>"><?= hadir_csrf_field() ?><div class="form-grid"><div class="field"><label for="user_id">Karyawan / pengguna</label><select id="user_id" name="user_id" required><option value="">Pilih pengguna</option><?php foreach($employees as $u): ?><option value="<?= (int)$u['id'] ?>"><?= hadir_e($u['nama']) ?></option><?php endforeach; ?></select></div><div class="field"><label for="tanggal">Tanggal</label><input type="date" id="tanggal" name="tanggal" value="<?= date('Y-m-d') ?>" required></div><div class="field"><label for="status">Status</label><select name="status" id="status"><option value="HADIR">Hadir</option><option value="IZIN">Izin</option><option value="SAKIT">Sakit</option><option value="ALPA">Alpa</option></select></div><div class="field"><label for="catatan">Keterangan</label><input name="catatan" id="catatan" maxlength="255" placeholder="Contoh: izin keperluan keluarga"></div></div><div class="hint">Data yang sudah ada tidak akan ditimpa. Gunakan tombol Koreksi di riwayat untuk mengubah status. Jam mesin tetap disimpan meskipun status dikoreksi.</div><div class="form-actions"><button type="submit" class="btn-primary">Simpan absensi</button><a class="btn" href="<?= hadir_e(hadir_url('riwayat')) ?>">Lihat riwayat</a></div></form></div></div>


@endsection
