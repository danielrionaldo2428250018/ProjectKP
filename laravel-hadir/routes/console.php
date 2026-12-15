<?php

use App\Support\HadirRuntime;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;

Artisan::command('hadir:doctor', function () {
    $fails = 0;
    foreach (['mysqli', 'pdo_mysql', 'curl', 'mbstring', 'fileinfo', 'gd'] as $ext) {
        $ok = extension_loaded($ext);
        $this->line(($ok ? '[OK] ' : '[FAIL] ').$ext);
        if (! $ok) {
            $fails++;
        }
    }
    try {
        HadirRuntime::database();
        $this->info('Database: '.row('SELECT DATABASE() nama')['nama']);
        $this->line('Jumlah absensi: '.row('SELECT COUNT(*) n FROM absensi')['n']);
        $this->line('Struktur fitur: '.(features_ready() ? 'lengkap' : 'belum lengkap'));
        $this->line('Perangkat aktif: '.row('SELECT COUNT(*) n FROM devices WHERE active=1')['n']);
        $this->line('PIN dipetakan: '.row('SELECT COUNT(*) n FROM device_users')['n']);
    } catch (Throwable $e) {
        $this->error('Database/skema belum siap. Jalankan migrasi pada database salinan.');
        $fails++;
    }
    $this->line('Turnstile: '.(turnstile_enabled() ? (turnstile_ready() ? 'konfigurasi tersedia; perlu uji browser' : 'konfigurasi belum lengkap') : 'nonaktif'));
    $this->line('Gemini: '.(filter_var(setting('GEMINI_ENABLED'), FILTER_VALIDATE_BOOLEAN) ? 'aktif; koneksi belum diuji' : 'nonaktif'));
    $this->line('Pemeriksaan tidak menghubungi mesin atau layanan eksternal.');

    return $fails ? 1 : 0;
});

Artisan::command('hadir:demo', function () {
    if (! app()->environment('local', 'testing') || ! str_ends_with(setting('DB_NAME'), '_test')) {
        $this->error('Hanya database _test pada lingkungan lokal.');

        return 1;
    }
    HadirRuntime::database();
    if ((int) row('SELECT COUNT(*) n FROM users')['n'] > 0) {
        $this->error('Database harus kosong agar data yang ada tidak berubah.');

        return 1;
    }
    $hash = password_hash('DemoHadirTest_2026', PASSWORD_BCRYPT);
    foreach ([['Admin Demo', 'demo_admin', 'SUPER_ADMIN', 1], ['Karyawan Demo', 'demo_karyawan', 'KARYAWAN', 1], ['Karyawan Nonaktif', 'demo_nonaktif', 'KARYAWAN', 0]] as [$name,$username,$role,$active]) {
        db('INSERT INTO users(nama,username,password,role,is_active,attendance_required,employment_start) VALUES(?,?,?,?,?,?,?)', [$name, $username, $hash, $role, $active, $role === 'KARYAWAN' ? 1 : 0, date('Y-m-01')]);
    }
    $id = (int) row("SELECT id FROM users WHERE username='demo_karyawan'")['id'];
    for ($i = 1; $i <= 14; $i++) {
        $day = date('Y-m-d', strtotime('-'.$i.' days'));
        if (date('w', strtotime($day)) === '0') {
            continue;
        }
        db('INSERT INTO absensi(user_id,tanggal,status,jam_masuk,sumber,sumber_masuk,catatan) VALUES(?,?,?,?,?,?,?)', [$id, $day, $i === 5 ? 'IZIN' : 'HADIR', $i === 5 ? null : '08:00:00', 'MANUAL', 'MANUAL', 'Data contoh Laravel']);
    }
    $this->info('Akun demo_admin dan demo_karyawan dibuat. Password demo: DemoHadirTest_2026');
});

Artisan::command('hadir:create-admin', function () {
    HadirRuntime::database();
    $username = trim((string) $this->ask('Username admin baru'));
    $name = trim((string) $this->ask('Nama lengkap'));
    $password = (string) $this->secret('Password baru (minimal 12 karakter)');
    if (! preg_match('/^[a-zA-Z0-9._-]{1,80}$/D', $username) || $name === '' || mb_strlen($name) > 120 || strlen($password) < 12 || strlen($password) > 72) {
        $this->error('Isian tidak valid.');

        return 1;
    }
    if (row('SELECT id FROM users WHERE username=?', [$username])) {
        $this->error('Username sudah digunakan; akun lama tidak diubah.');

        return 1;
    }
    db('INSERT INTO users(nama,username,password,role,is_active,attendance_required) VALUES(?,?,?,?,1,0)', [$name, $username, password_hash($password, PASSWORD_BCRYPT), 'SUPER_ADMIN']);
    $this->info('Admin dibuat.');
});

Artisan::command('hadir:webhook-url', function () {
    $secret = (string) setting('FINGERSPOT_WEBHOOK_SECRET');
    if (! preg_match('/^[a-f0-9]{64}$/D', $secret)) {
        $this->error('Isi FINGERSPOT_WEBHOOK_SECRET dengan 64 karakter hex.');

        return 1;
    }
    $this->line(rtrim((string) setting('APP_PUBLIC_URL'), '/').'/api/fingerspot_cloud/'.$secret);
});

Artisan::command('hadir:sync {serial}', function () {
    if (cloud_enabled()) {
        $this->error('Sinkronisasi ini hanya untuk koneksi EasyLink.');

        return 1;
    }
    HadirRuntime::database();
    $device = row('SELECT * FROM devices WHERE serial_number=? AND active=1', [$this->argument('serial')]);
    if (! $device) {
        $this->error('Perangkat aktif tidak ditemukan.');

        return 1;
    }
    $this->line(json_encode(sync_lan_device($device), JSON_UNESCAPED_UNICODE));
});

Artisan::command('hadir:check-turnstile', function () {
    $this->line('Turnstile: '.(turnstile_enabled() ? 'aktif' : 'nonaktif'));
    $this->line('Konfigurasi: '.(turnstile_ready() ? 'tersedia' : 'belum lengkap'));
    $this->line('Kunci tidak ditampilkan. Uji login di hostname yang terdaftar untuk membuktikan verifikasi server.');

    return turnstile_enabled() && ! turnstile_ready() ? 1 : 0;
});

Artisan::command('hadir:check-gemini {--sample}', function () {
    if (! $this->option('sample')) {
        $this->line(gemini_available() ? 'Konfigurasi tersedia; koneksi belum diuji.' : 'Gemini nonaktif atau konfigurasi belum lengkap.');
        $this->line('Tambahkan --sample untuk mengirim angka sintetis ke Gemini.');

        return gemini_available() ? 0 : 1;
    }
    try {
        gemini_summary(['scope' => 'employee', 'present' => 2, 'excused' => 1, 'absent' => 0, 'missing' => 0, 'pending_scans' => 0, 'lateness_configured' => false], 'summary');
        $this->info('Gemini menjawab contoh sintetis. Tidak ada data karyawan dikirim.');
    } catch (Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }
});

Artisan::command('hadir:regression', function () {
    foreach (['run', 'payroll', 'personal_chat', 'personal_assistant', 'gemini_response', 'turnstile'] as $suite) {
        $process = new Process([PHP_BINARY, base_path('tests/DomainCompatibility/'.$suite.'.php')], base_path());
        $process->setTimeout(120);
        $process->run();
        if (! $process->isSuccessful()) {
            $this->error($process->getOutput().$process->getErrorOutput());

            return 1;
        }
        $this->info($suite.': lulus');
    }
});
