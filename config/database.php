<?php
require_once __DIR__ . '/app.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli((string) setting('DB_HOST', '127.0.0.1'), (string) setting('DB_USER', 'absensi_user'), (string) setting('DB_PASSWORD'), (string) setting('DB_NAME', 'absensi_toko'), (int) setting('DB_PORT', 3306));
$conn->set_charset('utf8mb4');
$offset = (new DateTimeImmutable())->format('P');
$conn->query("SET time_zone = '" . $conn->real_escape_string($offset) . "'");
function db(string $sql, array $params = []): mysqli_stmt {
    global $conn;
    $stmt = $conn->prepare($sql);
    if ($params) { $types = ''; foreach ($params as $p) $types .= is_int($p) ? 'i' : 's'; $stmt->bind_param($types, ...$params); }
    $stmt->execute();
    return $stmt;
}
function rows(string $sql, array $params = []): array { return db($sql, $params)->get_result()->fetch_all(MYSQLI_ASSOC); }
function row(string $sql, array $params = []): ?array { return db($sql, $params)->get_result()->fetch_assoc(); }
