<?php
declare(strict_types=1);
$localFile = __DIR__ . '/local.php';
$localConfig = is_file($localFile) ? require $localFile : [];
$featuresFile=__DIR__.'/features.local.php';
if(is_file($featuresFile)) {
    $featureConfig=require $featuresFile;
    if(is_array($featureConfig))$localConfig=array_replace($localConfig,array_intersect_key($featureConfig,array_flip(['OUTSIDE_ENABLED','EVIDENCE_STORAGE_PATH','GEMINI_ENABLED','GEMINI_API_KEY','GEMINI_MODEL','REPORT_DB_USER','REPORT_DB_PASSWORD','SESSION_COOKIE_SECURE','TURNSTILE_ENABLED','TURNSTILE_SITE_KEY','TURNSTILE_SECRET_KEY','TURNSTILE_HOSTNAME'])));
}
function setting(string $key, $default = '') {
    global $localConfig;
    $value = getenv($key);
    return $value !== false ? $value : ($localConfig[$key] ?? $default);
}
function checkout_enabled(): bool {
    return filter_var(setting('ATTENDANCE_CHECKOUT_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN);
}
function cloud_enabled(): bool { return setting('FINGERSPOT_CONNECTION', 'easylink') === 'cloud'; }
date_default_timezone_set((string) setting('APP_TIMEZONE', 'Asia/Jakarta'));
$script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
$detectedBase = preg_replace('~/(?:pages|process|api)/[^/]*$~', '/', $script);
if ($detectedBase === $script) $detectedBase = rtrim(str_replace('\\', '/', dirname($script)), '/.') . '/';
$base = '/' . trim((string) setting('APP_BASE_PATH', $detectedBase), '/') . '/';
if ($base === '//') $base = '/';
if (PHP_SAPI !== 'cli') {
    ini_set('display_errors','0');
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: SAMEORIGIN');
    header('Cache-Control: no-store');
    $turnstileOrigin=filter_var(setting('TURNSTILE_ENABLED','0'),FILTER_VALIDATE_BOOLEAN)?' https://challenges.cloudflare.com':'';
    header("Content-Security-Policy: default-src 'self'; script-src 'self'$turnstileOrigin; frame-src 'self'$turnstileOrigin; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
    header('Permissions-Policy: camera=(self), geolocation=(self), microphone=()');
}
function start_session(): void {
    global $base;
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $secure=filter_var(setting('SESSION_COOKIE_SECURE',!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),FILTER_VALIDATE_BOOLEAN);
        session_set_cookie_params(['httponly' => true, 'secure' => $secure, 'samesite' => 'Lax', 'path' => $base]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        if (!session_start()) throw new RuntimeException('Sesi tidak dapat disimpan. Periksa session.save_path dan izin folder PHP.');
    }
}
function e($value): string { return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path = ''): string { global $base; return $base . ltrim($path, '/'); }
function asset_url(string $name): string {
    if (!preg_match('/^[a-zA-Z0-9_-]+\.(css|js|svg)$/D', $name)) throw new InvalidArgumentException('Nama aset tidak valid.');
    static $versions = [];
    if (!array_key_exists($name, $versions)) {
        $file = __DIR__ . '/../assets/' . $name;
        $versions[$name] = is_file($file) ? substr(hash_file('sha256', $file), 0, 16) : '';
    }
    return url('assets/' . $name) . ($versions[$name] !== '' ? '?v=' . $versions[$name] : '');
}
function redirect(string $path): void { header('Location: ' . url($path), true, 303); exit; }
function flash(string $message, string $kind = 'success'): void { start_session(); $_SESSION['flash'] = [$message, $kind]; }
function csrf_token(): string { start_session(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function require_post(): void {
    start_session();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); http_response_code(405); exit('Gunakan formulir untuk menjalankan tindakan ini.'); }
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(csrf_token(), $_POST['csrf'])) { http_response_code(419); exit('Sesi formulir berakhir. Muat ulang halaman dan coba lagi.'); }
}
function valid_date(string $value): bool {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}
function day_name(string $date): string { return ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'][(int) date('w', strtotime($date))]; }
function is_admin(): bool { return in_array($_SESSION['role'] ?? '', ['ADMIN','SUPER_ADMIN'], true); }
function require_role(array $roles): void {
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) { http_response_code(403); exit('Akses ditolak.'); }
}
function fail_form(string $message, string $path): void { flash($message, 'error'); redirect($path); }
set_exception_handler(function (Throwable $error): void {
    error_log(get_class($error) . ': ' . $error->getMessage());
    if (PHP_SAPI === 'cli') { fwrite(STDERR, $error->getMessage() . PHP_EOL); exit(1); }
    http_response_code(503);
    $message = 'Layanan belum tersedia. Periksa konfigurasi database dan jalankan migrasi sesuai README.';
    if (defined('WEBHOOK_REQUEST')) { header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => $message]); }
    else { echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Layanan belum tersedia</title><body><h1>Layanan belum tersedia</h1><p>' . e($message) . '</p></body></html>'; }
});
