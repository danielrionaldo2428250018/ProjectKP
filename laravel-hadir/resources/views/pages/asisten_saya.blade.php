@extends('layouts.hadir')
@section('content')

<link rel="stylesheet" href="<?= hadir_e(asset_url('personal-assistant.css')) ?>">
<div class="page-heading"><div><p class="eyebrow">ASISTEN PRIBADI</p><h1>Apa yang ingin Anda tanyakan?</h1><p class="subtitle">Tulis dengan bahasa sehari-hari. Minta penjelasan, ide, bantuan menulis, atau bahas absensi Anda.</p></div><a class="btn" href="<?= hadir_e(hadir_url('kalkulator_gaji')) ?>">Kalkulator gaji</a></div>
<p class="hint" role="status"><?= gemini_available()?'Gemini dikonfigurasi · jawaban memerlukan koneksi ke layanan AI.':'Mode bantuan lokal · Gemini belum diaktifkan atau konfigurasi belum lengkap.' ?></p>
<?php if($error): ?><div class="alert error" role="alert"><?= hadir_e($error) ?></div><?php endif; ?>
<?php if($history): ?><section class="panel chat-history" aria-label="Percakapan"><div class="panel-body">
<?php foreach($history as$turn): ?><article class="chat-turn"><p class="eyebrow">ANDA</p><p class="preserve-lines"><?= hadir_e($turn['question']) ?></p><div class="chat-reply"><p class="eyebrow">ASISTEN AI</p><div class="preserve-lines"><?= hadir_e($turn['text']) ?></div></div></article><?php endforeach; ?>
</div></section><?php endif; ?>
<?php if($answer!==null): ?><section class="panel" id="personal-answer"><div class="panel-body">
<p class="eyebrow">JAWABAN UNTUK <?= hadir_e($answer['name']) ?></p>
<?php if($answer['provider']!=='gemini'||!$history): ?><p class="preserve-lines"><?= hadir_e($answer['question']??'') ?></p><?php endif; ?>
<?php if($answer['notice']): ?><div class="alert error" role="status"><?= hadir_e($answer['notice']) ?></div><?php endif; ?>
<?php if($answer['provider']!=='gemini'||!$history): ?><p class="eyebrow"><?= $answer['provider']==='gemini'?'ASISTEN AI':'BANTUAN DARI APLIKASI' ?></p><p class="preserve-lines"><?= hadir_e($answer['text']) ?></p><?php if($answer['items']): ?><ul><?php foreach($answer['items']as$item): ?><li><?= hadir_e($item) ?></li><?php endforeach; ?></ul><?php endif; ?><?php endif; ?>
<p class="hint"><?= hadir_e($answer['generated_at']) ?> WIB<?php if($answer['from']!==null): ?> · Data <?= hadir_e($answer['from']) ?> sampai <?= hadir_e($answer['to']) ?><?php endif; ?>. Jawaban AI dapat keliru; cocokkan angka dengan Riwayat absensi.</p>
</div></section><?php endif; ?>
<section class="panel"><div class="panel-body"><form method="post" id="personal-assistant-form"><?= hadir_csrf_field() ?>
<div class="field"><label for="question">Pesan Anda</label><textarea id="question" name="question" rows="4" maxlength="2000" required placeholder="Tanyakan apa saja, atau lanjutkan percakapan sebelumnya…"><?= hadir_e($question) ?></textarea></div>
<label class="chat-context"><input type="checkbox" name="include_attendance" value="1" <?= $includeAttendance?'checked':'' ?>> Sertakan absensi saya untuk membantu menjawab</label>
<div class="form-grid"><div class="field"><label for="from">Data dari tanggal</label><input id="from" name="from" type="date" value="<?= hadir_e($from) ?>" max="<?= date('Y-m-d') ?>" required></div><div class="field"><label for="to">Sampai tanggal</label><input id="to" name="to" type="date" value="<?= hadir_e($to) ?>" max="<?= date('Y-m-d') ?>" required></div></div>
<p class="hint">Maksimal 93 hari. Untuk data bulan/hari tertentu, pilih periode di atas. Mengganti periode atau pilihan data memulai konteks percakapan baru.</p>
<p class="hint">Saat AI aktif, pesan dan hingga 6 percakapan terakhir dikirim ke Google Gemini. Jika dicentang, ringkasan serta tanggal/jam absensi akun Anda ikut dikirim. Nama, data karyawan lain, foto, GPS, dan nominal Kalkulator gaji tidak disertakan otomatis. Jangan menulis password, token, atau informasi rahasia dalam pesan.</p>
<div class="form-actions"><button type="submit" class="btn-primary" id="chat-send">Kirim pertanyaan</button><a class="btn" href="<?= hadir_e(hadir_url('riwayat')) ?>">Riwayat absensi</a><span id="chat-loading" role="status" hidden>Asisten sedang menyiapkan jawaban…</span></div>
</form><form method="post" class="chat-clear"><?= hadir_csrf_field() ?><input type="hidden" name="action" value="clear"><button type="submit" class="btn">Percakapan baru</button><small>Ingatan percakapan disimpan dalam sesi ini selama 30 menit. Menghapusnya tidak mereset batas permintaan.</small></form></div></section>
<script src="<?= hadir_e(asset_url('personal-assistant.js')) ?>" defer></script>


@endsection
