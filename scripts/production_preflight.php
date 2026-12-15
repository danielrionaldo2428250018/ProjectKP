<?php
// Read-only production checks. This script never runs a migration or changes grants.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
$failures = 0;
function production_check(string $label, bool $ok): void {
    global $failures;
    echo ($ok ? '[OK] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$ok) $failures++;
}

echo "Pemeriksaan sebelum pemasangan produksi (hanya baca)\n";
production_check('PHP minimal 8.2.', PHP_VERSION_ID >= 80200);
foreach (['mysqli', 'mysqlnd', 'curl', 'mbstring', 'fileinfo', 'iconv', 'session'] as $extension) {
    production_check('Ekstensi ' . $extension . '.', extension_loaded($extension));
}

$configPath = $root . '/config/production.php';
if (!is_file($configPath)) {
    production_check('config/production.php tersedia. Buat dari local.php lalu isi koneksi website aktif.', false);
    exit(1);
}
try {
    // Do not print accidental output or credentials from the configuration file.
    ob_start();
    try { $config = require $configPath; } finally { ob_end_clean(); }
    if (!is_array($config)) throw new RuntimeException('Konfigurasi harus mengembalikan array.');
} catch (Throwable $error) {
    production_check('config/production.php dapat dibaca sebagai konfigurasi PHP yang valid.', false);
    exit(1);
}

production_check('Database produksi adalah absensi_toko.', ($config['DB_NAME'] ?? '') === 'absensi_toko');
production_check('Host database berada di PC-Server.', in_array($config['DB_HOST'] ?? '', ['localhost', '127.0.0.1'], true));
production_check('Port database 3306.', (string) ($config['DB_PORT'] ?? '') === '3306');
production_check('Akun produksi diisi dan bukan akun absensi_staging.', !empty($config['DB_USER']) && $config['DB_USER'] !== 'absensi_staging');
production_check('Password produksi sudah diisi.', is_string($config['DB_PASSWORD'] ?? null) && $config['DB_PASSWORD'] !== '');
production_check('Path website /mitramasmotor/absensi/.', ($config['APP_BASE_PATH'] ?? '') === '/mitramasmotor/absensi/');
production_check('Domain HTTPS produksi sesuai.', ($config['APP_PUBLIC_URL'] ?? '') === 'https://localdan.web.id/mitramasmotor/absensi');
production_check('Zona waktu Asia/Jakarta.', ($config['APP_TIMEZONE'] ?? '') === 'Asia/Jakarta');
production_check('Mode hanya Masuk aktif.', (string) ($config['ATTENDANCE_CHECKOUT_ENABLED'] ?? '') === '0');
production_check('Koneksi Fingerspot memakai cloud.', ($config['FINGERSPOT_CONNECTION'] ?? '') === 'cloud');
production_check('Rahasia webhook berupa 64 karakter hex.', is_string($config['FINGERSPOT_WEBHOOK_SECRET'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $config['FINGERSPOT_WEBHOOK_SECRET']) === 1);

// Environment overrides must be reconciled before using the normal migration CLI.
foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'APP_BASE_PATH', 'APP_PUBLIC_URL', 'APP_TIMEZONE', 'ATTENDANCE_CHECKOUT_ENABLED', 'FINGERSPOT_CONNECTION', 'FINGERSPOT_WEBHOOK_SECRET'] as $key) {
    $value = getenv($key);
    if ($value !== false && $value !== (string) ($config[$key] ?? '')) {
        production_check('Environment ' . $key . ' berbeda dari konfigurasi produksi; jalankan dari terminal SSH baru tanpa override.', false);
    }
}
if ($failures) {
    echo "Perbaiki pemeriksaan FAIL terlebih dahulu. Website dan database belum diubah.\n";
    exit(1);
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($config['DB_HOST'], $config['DB_USER'], $config['DB_PASSWORD'], $config['DB_NAME'], (int) $config['DB_PORT']);
    $db->set_charset('utf8mb4');
    production_check('Koneksi produksi berhasil.', true);
    production_check('Database yang diakses benar-benar absensi_toko.', $db->query('SELECT DATABASE()')->fetch_row()[0] === 'absensi_toko');

    $attendance = $db->query('SELECT COUNT(*) AS n, MIN(tanggal) AS first_date, MAX(tanggal) AS last_date FROM absensi')->fetch_assoc();
    $users = $db->query('SELECT COUNT(*) FROM users')->fetch_row()[0];
    echo 'Jumlah absensi: ' . $attendance['n'] . PHP_EOL;
    echo 'Rentang tanggal: ' . ($attendance['first_date'] ?? '-') . ' sampai ' . ($attendance['last_date'] ?? '-') . PHP_EOL;
    echo 'Jumlah pengguna: ' . $users . PHP_EOL;
    production_check('Data produksi masih mencakup setidaknya 1009 absensi dan 9 pengguna yang sebelumnya diverifikasi.', (int) $attendance['n'] >= 1009 && (int) $users >= 9);

    foreach (['absensi' => 'user_id,tanggal', 'users' => 'username', 'hari_libur' => 'tanggal'] as $table => $columns) {
        $duplicate = $db->query("SELECT 1 FROM `$table` GROUP BY $columns HAVING COUNT(*) > 1 LIMIT 1")->fetch_row();
        production_check('Tidak ada duplikat yang menghalangi indeks pada ' . $table . '.', !$duplicate);
    }

    // Read privilege names only; never display SHOW GRANTS authentication hashes.
    $account = $db->query('SELECT CURRENT_USER()')->fetch_row()[0];
    $at = strrpos($account, '@');
    if ($at === false) throw new RuntimeException('Format akun database tidak dikenali.');
    $grantee = "'" . substr($account, 0, $at) . "'@'" . substr($account, $at + 1) . "'";
    $stmt = $db->prepare('SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=? UNION SELECT PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES WHERE GRANTEE=? AND TABLE_SCHEMA=DATABASE()');
    $stmt->bind_param('ss', $grantee, $grantee);
    $stmt->execute();
    $privileges = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'PRIVILEGE_TYPE');
    $missing = array_diff(['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'ALTER', 'INDEX'], $privileges);
    production_check('Hak database untuk migrasi tersedia' . ($missing ? ' (belum terkonfirmasi: ' . implode(', ', $missing) . ')' : '') . '.', !$missing);
    if ($missing) echo "Hak tabel/peran khusus mungkin perlu diperiksa administrator. Script ini tidak menambah hak akun.\n";
} catch (Throwable $error) {
    production_check('Pemeriksaan database selesai. Periksa kredensial, struktur tabel, atau hak akses jika baris ini FAIL.', false);
    echo 'Kode error: ' . (int) $error->getCode() . ' (nilai rahasia tidak ditampilkan).' . PHP_EOL;
}

echo $failures ? "Belum siap dipasang. Website dan database tidak diubah.\n" : "Pemeriksaan produksi lulus. Belum ada pemasangan atau migrasi produksi.\n";
exit($failures ? 1 : 0);
