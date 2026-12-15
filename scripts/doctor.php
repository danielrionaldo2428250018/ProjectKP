<?php
// Read-only preflight. Optional device probe uses only the vendor /dev/info call.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/network.php';
$options = getopt('', ['json', 'device:', 'help']);
if (isset($options['help'])) {
    echo "Penggunaan: php scripts/doctor.php [--json] [--device=SERIAL_NUMBER]\n";
    echo "Tanpa --device, mesin tidak dihubungi. Tidak ada konfigurasi/data yang diubah.\n";
    exit;
}
$checks = [];
function diagnostic(string $id, string $state, string $message): void {
    global $checks;
    $checks[] = ['id' => $id, 'state' => $state, 'message' => $message];
}
diagnostic('php', PHP_VERSION_ID >= 80200 ? 'ok' : 'fail', 'PHP ' . PHP_VERSION . ' (minimal 8.2).');
foreach (['mysqli', 'mysqlnd', 'curl', 'mbstring', 'fileinfo', 'iconv', 'session'] as $extension) {
    diagnostic('extension_' . $extension, extension_loaded($extension) ? 'ok' : 'fail', 'Ekstensi ' . $extension . '.');
}
$hasConfig = is_file(__DIR__ . '/../config/local.php') || (getenv('DB_NAME') !== false && getenv('DB_USER') !== false);
diagnostic('configuration', $hasConfig ? 'ok' : 'fail', $hasConfig
    ? 'Konfigurasi lokal atau environment tersedia. Nilai rahasia tidak ditampilkan.'
    : 'Salin config/local.example.php menjadi config/local.php dan isi database serta alamat FService.');
if (ini_get('session.save_handler') === 'files') {
    $sessionPath = (string) ini_get('session.save_path');
    $sessionPath = $sessionPath === '' ? sys_get_temp_dir() : substr(strrchr(';' . $sessionPath, ';'), 1);
    diagnostic('session_directory', is_dir($sessionPath) && is_writable($sessionPath) ? 'ok' : 'fail',
        'Folder session.save_path harus tersedia dan dapat ditulis oleh PHP. Akun Apache mungkin berbeda dari akun terminal ini.');
} else {
    diagnostic('session_directory', 'warn', 'Sesi memakai handler khusus; uji login dari browser diperlukan.');
}
$uploadPath = __DIR__ . '/../uploads/profile';
diagnostic('uploads', is_dir($uploadPath) && is_writable($uploadPath) ? 'ok' : 'fail', 'Folder uploads/profile tersedia dan dapat ditulis.');
diagnostic('timezone', 'ok', 'Zona waktu aplikasi: ' . date_default_timezone_get() . '. Samakan jam mesin dengan zona ini.');
diagnostic('attendance_mode', 'ok', checkout_enabled() ? 'Pencatatan Masuk dan Pulang aktif.' : 'Hanya Masuk aktif. Pulang disimpan sebagai fitur opsional dan tidak dihitung.');
$sdkConfigured = false;
try {
    if(cloud_enabled()){
        if(!preg_match('/^[a-f0-9]{64}$/D',(string)setting('FINGERSPOT_WEBHOOK_SECRET')))throw new InvalidArgumentException('Rahasia webhook cloud belum diisi dengan 64 karakter hex.');
        $sdkConfigured=true;
        diagnostic('sdk_address','ok','Mode cloud dipilih; FService lokal tidak digunakan. Pasang URL webhook pada portal Developer.');
    }else{
    easylink_base_url();
    $sdkConfigured = true;
    diagnostic('sdk_address', 'ok', 'Format alamat FService lokal valid. Alamat ini menunjuk komputer penghubung, bukan mesin/modem.');
    }
} catch (InvalidArgumentException $error) {
    diagnostic('sdk_address', 'fail', $error->getMessage());
}
$in = (string) setting('EASYLINK_IN_CODE', '0');
$out = (string) setting('EASYLINK_OUT_CODE', '1');
diagnostic('scan_codes', preg_match('/^[0-9]{1,2}$/D', $in) && preg_match('/^[0-9]{1,2}$/D', $out) && $in !== $out ? 'ok' : 'fail',
    'Kode masuk/pulang harus berupa angka yang berbeda dan sesuai IOMode mesin.');
$dbReady = false;
if ($hasConfig && extension_loaded('mysqli')) {
    try {
        require_once __DIR__ . '/../config/database.php';
        $dbReady = true;
        diagnostic('database', 'ok', 'Database dapat diakses.');
    } catch (Throwable $error) {
        diagnostic('database', 'fail', 'Database tidak dapat diakses. Periksa MySQL, DB_HOST, DB_PORT, DB_NAME, DB_USER, dan DB_PASSWORD.');
    }
} else {
    diagnostic('database', 'skip', 'Pemeriksaan database menunggu konfigurasi dan ekstensi mysqli.');
}
$schemaReady = $dbReady;
if ($dbReady) {
    $required = [
        'users' => ['id', 'nama', 'username', 'password', 'role', 'foto'],
        'absensi' => ['id', 'user_id', 'tanggal', 'status', 'jam_masuk', 'jam_pulang', 'sumber', 'catatan'],
        'hari_libur' => ['tanggal', 'status', 'keterangan'],
        'devices' => ['id', 'serial_number', 'nama', 'mode', 'active', 'last_received_at', 'last_scan_at', 'last_sync_at', 'last_sync_attempt', 'last_sync_error'],
        'device_users' => ['device_id', 'pin', 'user_id', 'card_number'],
        'attendance_logs' => ['device_id', 'pin', 'user_id', 'scanned_at', 'verify_method', 'status_scan', 'event_hash', 'raw_payload', 'processed_at', 'processing_note'],
        'audit_logs' => ['actor_id', 'action', 'details'],
        'login_attempts' => ['attempt_key', 'attempts', 'window_start'],
    ];
    foreach ($required as $table => $columns) {
        $actual = array_column(rows('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]), 'COLUMN_NAME');
        $missing = array_diff($columns, $actual);
        if ($missing) $schemaReady = false;
        diagnostic('schema_' . $table, $missing ? 'fail' : 'ok', $missing
            ? 'Tabel ' . $table . ' belum lengkap (' . implode(', ', $missing) . '). Jalankan php scripts/migrate.php.'
            : 'Struktur tabel ' . $table . ' tersedia.');
    }
}
if ($schemaReady) {
    $activeDevices = (int) row('SELECT COUNT(*) n FROM devices WHERE active=1')['n'];
    diagnostic('devices', $activeDevices ? 'ok' : 'warn', $activeDevices . ' perangkat aktif. Tambahkan SN melalui menu Mesin & kartu bila belum ada.');
    $mappings = (int) row('SELECT COUNT(*) n FROM device_users')['n'];
    diagnostic('mappings', $mappings ? 'ok' : 'warn', $mappings . ' pemetaan PIN tersedia. PIN yang belum dipetakan akan masuk antrean.');
}
$hardwareTested = false;
if (isset($options['device'])) {
    if ($schemaReady && $sdkConfigured && extension_loaded('curl')) {
        $device = row('SELECT id FROM devices WHERE serial_number=? AND active=1', [(string) $options['device']]);
        if (!$device) {
            diagnostic('device_probe', 'fail', 'SN tidak terdaftar atau perangkat dinonaktifkan.');
        } else {
            try {
                if(cloud_enabled()){
                    require_once __DIR__.'/../config/cloud.php';
                    cloud_device_info((string)$options['device']);
                }else{
                    require_once __DIR__ . '/../config/easylink.php';
                    easylink_request('/dev/info', (string) $options['device']);
                }
                $hardwareTested = true;
                diagnostic('device_probe', 'ok', cloud_enabled()?'API cloud mengonfirmasi Cloud ID. Ini bukan bukti mesin online; uji scan dan penerimaan webhook.':'FService berhasil mengembalikan informasi perangkat. Tetap lakukan uji scan kartu sesuai mode pencatatan yang aktif.');
            } catch (Throwable $error) {
                diagnostic('device_probe', 'fail', cloud_enabled()?'API cloud belum mengonfirmasi perangkat. Periksa token API, Cloud ID, dan akses layanan Developer.':'Perangkat belum dapat dibaca melalui FService. Periksa layanan, Wi-Fi, IP mesin di Device.ini, SN, dan aktivasi SDK.');
            }
        }
    } else {
        diagnostic('device_probe', 'fail', 'Selesaikan konfigurasi, database, struktur tabel, dan ekstensi sebelum menguji perangkat.');
    }
} else {
    diagnostic('device_probe', 'skip', 'Mesin tidak dihubungi. Gunakan --device=SERIAL_NUMBER saat berada di jaringan mesin.');
}
$failed = count(array_filter($checks, fn($check) => $check['state'] === 'fail'));
$report = ['ok' => $failed === 0, 'device_probe_succeeded' => $hardwareTested, 'checks' => $checks];
if (isset($options['json'])) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
} else {
    echo "Pemeriksaan aplikasi absensi Wi-Fi lokal\n\n";
    foreach ($checks as $check) echo '[' . strtoupper($check['state']) . '] ' . $check['message'] . PHP_EOL;
    echo "\n" . ($failed ? "$failed pemeriksaan perlu diperbaiki." : 'Konfigurasi yang diperiksa lulus.') . PHP_EOL;
    echo "SSID/password Wi-Fi diatur pada mesin/router, bukan di website. Tes ini tidak mengubah data.\n";
}
exit($failed ? 1 : 0);
