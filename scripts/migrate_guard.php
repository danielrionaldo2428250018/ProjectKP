<?php
// Pasang proteksi database: baris users dengan role SUPER_ADMIN tidak dapat dihapus.
// Jalankan: php scripts/migrate_guard.php
// Hapus proteksi: php scripts/migrate_guard.php --drop
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../config/database.php';

$name = 'trg_users_block_super_admin_delete';
if (in_array('--drop', $argv, true)) {
    $conn->query("DROP TRIGGER IF EXISTS `$name`");
    echo "Proteksi Super Admin dihapus.\n";
    exit(0);
}

$conn->query("DROP TRIGGER IF EXISTS `$name`");
$sql = "CREATE TRIGGER `$name` BEFORE DELETE ON `users` FOR EACH ROW
BEGIN
    IF OLD.`role` = 'SUPER_ADMIN' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Akun Super Admin tidak dapat dihapus.';
    END IF;
END";
$conn->query($sql);
$exists = row('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?', [$name]);
if (!$exists) throw new RuntimeException('Trigger proteksi gagal dibuat.');
echo "Proteksi database aktif: Super Admin tidak dapat dihapus, termasuk lewat phpMyAdmin.\n";
