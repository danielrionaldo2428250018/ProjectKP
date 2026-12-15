<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../config/database.php';
$username = trim($argv[1] ?? '');
$password = (string) getenv('ADMIN_PASSWORD');
if (!preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $username) || strlen($password) < 12 || strlen($password) > 72 || mb_strlen($argv[2] ?? $username) > 120) throw new RuntimeException('Gunakan: ADMIN_PASSWORD melalui environment (12–72 byte), lalu php scripts/create_admin.php username "Nama Admin". Username hanya huruf, angka, titik, garis bawah, atau tanda hubung.');
if (row('SELECT id FROM users WHERE username=?', [$username])) throw new RuntimeException('Username sudah ada; gunakan halaman Pengguna untuk mengubah akun.');
db('INSERT INTO users(nama,username,password,role) VALUES(?,?,?,?)', [$argv[2] ?? $username, $username, password_hash($password, PASSWORD_DEFAULT), 'SUPER_ADMIN']);
echo "Akun administrator dibuat.\n";
