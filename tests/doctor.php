<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/app.php';
if (!str_ends_with((string) setting('DB_NAME'), '_test')) throw new RuntimeException('Hanya untuk konfigurasi database _test.');
$passed = 0;
function doctor_check(bool $condition, string $label): void {
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    $passed++;
    echo 'PASS: ' . $label . PHP_EOL;
}
function run_doctor(array $changes = [], array $arguments = []): array {
    $root = dirname(__DIR__);
    $environment = array_merge(getenv(), $changes);
    $process = proc_open(array_merge([PHP_BINARY, '-d', 'session.save_path=' . $root . '/storage/sessions', $root . '/scripts/doctor.php', '--json'], $arguments),
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $environment);
    $body = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $code = proc_close($process);
    $report = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
    return [$code, $report, $body, $error];
}
function state_of(array $report, string $id): ?string {
    foreach ($report['checks'] as $check) if ($check['id'] === $id) return $check['state'];
    return null;
}
[$code, $report, $body, $error] = run_doctor();
doctor_check($code === 0 && $report['ok'], 'Konfigurasi dan database uji lulus pemeriksaan');
doctor_check(!$report['device_probe_succeeded'] && state_of($report, 'device_probe') === 'skip', 'Tanpa opsi device, mesin tidak dinyatakan teruji');
$secrets = array_filter([(string) setting('DB_PASSWORD'), (string) setting('LAN_INGEST_TOKEN')], fn($secret) => $secret !== '');
doctor_check(!array_filter($secrets, fn($secret) => str_contains($body, $secret)), 'Laporan tidak menampilkan password atau token');
doctor_check($error === '', 'Pemeriksaan normal tidak menimbulkan warning PHP');
[$code, $report] = run_doctor(['EASYLINK_URL' => 'http://8.8.8.8:7005']);
doctor_check($code === 1 && state_of($report, 'sdk_address') === 'fail', 'Alamat nonlokal dilaporkan sebelum jaringan dihubungi');
[$code, $report] = run_doctor(['EASYLINK_IN_CODE' => '1', 'EASYLINK_OUT_CODE' => '1']);
doctor_check($code === 1 && state_of($report, 'scan_codes') === 'fail', 'Kode masuk dan pulang yang sama dilaporkan');
[$code, $report] = run_doctor(['DB_NAME' => 'missing_' . bin2hex(random_bytes(5)) . '_test']);
doctor_check($code === 1 && state_of($report, 'database') === 'fail', 'Database tidak tersedia menghasilkan pesan perbaikan');
[$code, $report] = run_doctor([], ['--device=UNKNOWN-DEVICE']);
doctor_check($code === 1 && state_of($report, 'device_probe') === 'fail', 'SN yang belum didaftarkan tidak diuji ke SDK');
[$code, $report] = run_doctor([], ['--device=DEMO-LAN-001']);
doctor_check($code === 0 && $report['device_probe_succeeded'], 'Informasi perangkat simulasi dapat diperiksa');
[$code, $report] = run_doctor(['EASYLINK_URL' => 'http://127.0.0.1:1'], ['--device=DEMO-LAN-001']);
doctor_check($code === 1 && !$report['device_probe_succeeded'], 'Koneksi FService gagal tidak ditampilkan sebagai berhasil');
echo "\n$passed pengujian diagnostik lulus.\n";
