<?php
require_once __DIR__ . '/app.php';

/** FService runs on the local computer/network, over Wi-Fi or Ethernet. */
function easylink_base_url(?string $value = null): string {
    $base = rtrim($value ?? (string) setting('EASYLINK_URL'), '/');
    $parts = parse_url($base);
    $host = $parts['host'] ?? '';
    $private = $host === 'localhost' || $host === '127.0.0.1'
        || (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            && preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)/', $host));
    if (!$private || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['query'])
        || isset($parts['fragment']) || !empty($parts['path'])
        || (isset($parts['port']) && $parts['port'] < 1)) {
        throw new InvalidArgumentException('Isi EASYLINK_URL dengan alamat komputer FService pada jaringan lokal, misalnya http://127.0.0.1:7005. Gunakan port FService yang sebenarnya.');
    }
    return $base;
}
