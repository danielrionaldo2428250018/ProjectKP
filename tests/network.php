<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/network.php';
$passed = 0;
function expect_network(bool $value, string $message): void {
    global $passed;
    if (!$value) throw new RuntimeException('FAIL: ' . $message);
    $passed++;
    echo 'PASS: ' . $message . PHP_EOL;
}
foreach (['http://127.0.0.1:7005', 'http://localhost:8092', 'http://192.168.1.10:7005', 'https://10.0.0.20:8443', 'http://172.16.1.5:7005', 'http://172.31.2.5:7005'] as $address) {
    expect_network(easylink_base_url($address) === $address, 'Alamat FService privat diterima: ' . $address);
}
foreach (['', 'http://8.8.8.8:7005', 'http://172.32.1.1:7005', 'http://192.168.1.10.evil.test:7005', 'http://user:pass@192.168.1.10:7005', 'http://192.168.1.10:7005/path', 'http://192.168.1.10:7005?token=secret', 'http://192.168.1.10:7005#fragment', 'file:///tmp/sdk', 'http://127.0.0.1:0', 'http://127.0.0.1:65536'] as $address) {
    $rejected = false;
    try { easylink_base_url($address); } catch (InvalidArgumentException $error) { $rejected = true; }
    expect_network($rejected, 'Alamat salah/di luar jaringan lokal ditolak');
}
expect_network(easylink_base_url('http://192.168.1.10:7005/') === 'http://192.168.1.10:7005', 'Trailing slash tidak menyebabkan endpoint ganda');
echo "\n$passed pengujian konfigurasi jaringan lulus.\n";
