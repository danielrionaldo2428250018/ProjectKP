<?php

use App\Support\HadirRuntime;
use Illuminate\Http\Exceptions\HttpResponseException;

// Preserved business functions use adapters; Laravel owns routing, CSRF and session storage.
function setting(string $key, $default = '')
{
    $map = ['DB_HOST' => 'host', 'DB_PORT' => 'port', 'DB_NAME' => 'database', 'DB_USER' => 'username', 'DB_PASSWORD' => 'password'];

    return isset($map[$key]) ? config('database.connections.mysql.'.$map[$key], $default) : config('hadir.'.$key, $default);
}
function db(string $sql, array $params = []): mysqli_stmt
{
    $stmt = HadirRuntime::database()->prepare($sql);
    if ($params) {
        $types = '';
        foreach ($params as $p) {
            $types .= is_int($p) ? 'i' : 's';
        }$stmt->bind_param($types, ...$params);
    }$stmt->execute();

    return $stmt;
}
function rows(string $sql, array $params = []): array
{
    return db($sql, $params)->get_result()->fetch_all(MYSQLI_ASSOC);
}
function row(string $sql, array $params = []): ?array
{
    return db($sql, $params)->get_result()->fetch_assoc();
}
function start_session(): void {}
function hadir_csrf_token(): string
{
    return csrf_token();
}
function hadir_csrf_field(): string
{
    return (string) csrf_field();
}
function hadir_e($value): string
{
    return e($value ?? '');
}
function hadir_url(string $path = ''): string
{
    return url($path);
}
function asset_url(string $name): string
{
    if (! preg_match('/^[a-zA-Z0-9_-]+\.(css|js|svg)$/D', $name)) {
        throw new InvalidArgumentException('Aset tidak valid.');
    }
    $file = public_path('assets/'.$name);

    return asset('assets/'.$name).(is_file($file) ? '?v='.substr(hash_file('sha256', $file), 0, 16) : '');
}
function hadir_redirect(string $path): never
{
    throw new HttpResponseException(redirect(hadir_url($path), 303));
}
function flash(string $message, string $kind = 'success'): void
{
    $_SESSION['flash'] = [$message, $kind];
}
function fail_form(string $message, string $path): never
{
    flash($message, 'error');
    hadir_redirect($path);
}
function require_post(): void
{
    abort_unless(request()->isMethod('POST'), 405);
}
function is_admin(): bool
{
    return in_array($_SESSION['role'] ?? '', ['ADMIN', 'SUPER_ADMIN'], true);
}
function require_role(array $roles): void
{
    abort_unless(in_array($_SESSION['role'] ?? '', $roles, true), 403, 'Akses ditolak.');
}
function checkout_enabled(): bool
{
    return filter_var(setting('ATTENDANCE_CHECKOUT_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN);
}
function cloud_enabled(): bool
{
    return setting('FINGERSPOT_CONNECTION', 'cloud') === 'cloud';
}
function valid_date(string $v): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);

    return $d !== false && $d->format('Y-m-d') === $v;
}
function day_name(string $d): string
{
    return ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][(int) date('w', strtotime($d))];
}
function csv_safe($value): string
{
    $s = (string) ($value ?? '');

    return preg_match('/^[\s]*[=+@-]/u',$s) ? "'".$s : $s;
}
