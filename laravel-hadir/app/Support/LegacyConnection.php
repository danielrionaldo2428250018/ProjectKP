<?php

namespace App\Support;

use Dotenv\Dotenv;
use RuntimeException;

/** Connect to an existing Hadir database without executing migration SQL. */
final class LegacyConnection
{
    public static function settings(string $directory, string $expectedDatabase): array
    {
        $directory = realpath($directory);
        if (! $directory || ! is_file($directory.'/local.php')) {
            throw new RuntimeException('Folder config lama harus memiliki local.php yang mengembalikan array.');
        }
        // Only load the two administrator-supplied configuration arrays, never database.php/app.php.
        $read = static function (string $path): array {
            ob_start();
            try {
                $data = require $path;
            } finally {
                ob_end_clean();
            }
            if (! is_array($data)) {
                throw new RuntimeException('Konfigurasi lama bukan array.');
            }

            return $data;
        };
        $old = $read($directory.'/local.php');
        $featureKeys = ['OUTSIDE_ENABLED', 'EVIDENCE_STORAGE_PATH', 'GEMINI_ENABLED', 'GEMINI_API_KEY', 'GEMINI_MODEL', 'REPORT_DB_USER', 'REPORT_DB_PASSWORD', 'SESSION_COOKIE_SECURE', 'TURNSTILE_ENABLED', 'TURNSTILE_SITE_KEY', 'TURNSTILE_SECRET_KEY', 'TURNSTILE_HOSTNAME'];
        if (is_file($directory.'/features.local.php')) {
            $old = array_replace($old, array_intersect_key($read($directory.'/features.local.php'), array_flip($featureKeys)));
        }
        foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $key) {
            if (! isset($old[$key]) || ! is_scalar($old[$key])) {
                throw new RuntimeException('Konfigurasi wajib belum tersedia: '.$key);
            }
        }
        if ($expectedDatabase === '' || $old['DB_NAME'] !== $expectedDatabase) {
            throw new RuntimeException('Nama database berbeda dari --database. Koneksi tidak diaktifkan.');
        }
        $values = [
            'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_SOCKET' => '',
            'DB_HOST' => $old['DB_HOST'], 'DB_PORT' => $old['DB_PORT'] ?? '3306',
            'DB_DATABASE' => $old['DB_NAME'], 'DB_USERNAME' => $old['DB_USER'], 'DB_PASSWORD' => $old['DB_PASSWORD'],
            'HADIR_LEGACY_PROTECTED' => 'true', 'HADIR_ALLOW_DATABASE_UPGRADE' => 'false',
            'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_PREVIEW_LABEL' => '',
            'SESSION_DRIVER' => 'file', 'SESSION_COOKIE' => 'hadir_laravel_session',
            'CACHE_STORE' => 'file', 'QUEUE_CONNECTION' => 'sync',
        ];
        foreach (array_keys(config('hadir')) as $key) {
            if (in_array($key, ['ALLOW_DATABASE_UPGRADE', 'LEGACY_PROTECTED', 'APP_PREVIEW_LABEL', 'APP_PUBLIC_URL'], true)) {
                continue;
            }
            // Clear demo integration settings when absent from the old configuration.
            $values[$key] = $old[$key] ?? '';
        }
        $values['APP_TIMEZONE'] = $old['APP_TIMEZONE'] ?? 'Asia/Jakarta';
        $values['FINGERSPOT_CONNECTION'] = $old['FINGERSPOT_CONNECTION'] ?? 'easylink';
        $values['ATTENDANCE_CHECKOUT_ENABLED'] = $old['ATTENDANCE_CHECKOUT_ENABLED'] ?? '0';
        $values['SESSION_IDLE_SECONDS'] = $old['SESSION_IDLE_SECONDS'] ?? '1800';
        $values['SESSION_MAX_SECONDS'] = $old['SESSION_MAX_SECONDS'] ?? '28800';
        $values['EASYLINK_TIMEOUT'] = $old['EASYLINK_TIMEOUT'] ?? '60';
        $values['EASYLINK_IN_CODE'] = $old['EASYLINK_IN_CODE'] ?? '0';
        $values['EASYLINK_OUT_CODE'] = $old['EASYLINK_OUT_CODE'] ?? '1';
        $url = (string) ($old['APP_PUBLIC_URL'] ?? '');
        if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('APP_PUBLIC_URL lama harus berupa URL HTTPS produksi.');
        }
        $values['APP_URL'] = rtrim($url, '/');
        $values['SESSION_SECURE_COOKIE'] = 'true';
        $values['EVIDENCE_STORAGE_PATH'] = $old['EVIDENCE_STORAGE_PATH'] ?? storage_path('app/private/evidence');
        foreach ($values as $key => $value) {
            if (! is_scalar($value) || preg_match('/[\r\n\x00]/', (string) $value)) {
                throw new RuntimeException('Nilai konfigurasi tidak valid: '.$key);
            }
            $values[$key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        return $values;
    }

    public static function inspect(array $values): array
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $db = mysqli_init();
        $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 8);
        try {
            $db->real_connect($values['DB_HOST'], $values['DB_USERNAME'], $values['DB_PASSWORD'], $values['DB_DATABASE'], (int) $values['DB_PORT']);
            $db->set_charset('utf8mb4');
            $db->query('START TRANSACTION READ ONLY');
            $required = self::requiredColumns();
            $available = [];
            foreach ($db->query('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()') as $row) {
                $available[$row['TABLE_NAME']][] = $row['COLUMN_NAME'];
            }
            $missing = [];
            foreach ($required as $table => $columns) {
                foreach (array_diff($columns, $available[$table] ?? []) as $column) {
                    $missing[] = $table.'.'.$column;
                }
            }
            if ($missing) {
                throw new RuntimeException('Struktur belum kompatibel: '.implode(', ', $missing).'. Uji pembaruan pada database salinan dahulu. Tidak ada migrasi dijalankan.');
            }
            foreach ($db->query('SELECT DISTINCT role FROM users') as $row) {
                if (! in_array($row['role'], ['SUPER_ADMIN', 'ADMIN', 'KARYAWAN'], true)) {
                    throw new RuntimeException('Format role lama belum kompatibel. Perlu penyesuaian pada salinan terlebih dahulu.');
                }
            }
            foreach (['users' => 'username', 'absensi' => 'user_id,tanggal', 'device_users' => 'device_id,pin', 'attendance_logs' => 'event_hash', 'hari_libur' => 'tanggal', 'work_schedules' => 'effective_from', 'devices' => 'serial_number', 'login_attempts' => 'attempt_key', 'attendance_outside' => 'request_id', 'attendance_evidence' => 'file_key'] as $table => $columns) {
                $indexes = [];
                foreach ($db->query('SHOW INDEX FROM `'.$table.'`') as $index) {
                    if (! $index['Non_unique'] && $index['Sub_part'] === null) {
                        $indexes[$index['Key_name']][(int) $index['Seq_in_index']] = $index['Column_name'];
                    }
                }
                $matches = false;
                foreach ($indexes as $index) {
                    ksort($index);
                    if (implode(',', $index) === $columns) {
                        $matches = true;
                    }
                }
                if (! $matches) {
                    throw new RuntimeException('Indeks unik wajib belum tersedia: '.$table.' ('.$columns.'). Tidak ada perubahan database.');
                }
            }
            $counts = [];
            foreach (array_keys($required) as $table) {
                $counts[$table] = (int) $db->query('SELECT COUNT(*) n FROM `'.$table.'`')->fetch_assoc()['n'];
            }
            if (! $counts['users']) {
                throw new RuntimeException('Database tidak berisi akun lama. Periksa database yang dipilih.');
            }
            $range = $db->query('SELECT MIN(tanggal) awal,MAX(tanggal) akhir FROM absensi')->fetch_assoc();

            return ['database' => $values['DB_DATABASE'], 'counts' => $counts, 'range' => $range];
        } finally {
            $db->close();
        }
    }

    public static function requiredColumns(): array
    {
        $required = [];
        foreach (['schema.sql', 'features.sql'] as $file) {
            preg_match_all('/CREATE TABLE IF NOT EXISTS (\w+) \((.*?)\) ENGINE/s', file_get_contents(database_path('sql/'.$file)), $tables, PREG_SET_ORDER);
            foreach ($tables as $table) {
                preg_match_all('/^\s*(\w+)\s+(?:INT|BIGINT|TINYINT|SMALLINT|VARCHAR|CHAR|ENUM|DATE|TIME|TEXT|DECIMAL)\b/im', $table[2], $columns);
                // DATETIME/TIMESTAMP are matched explicitly below.
                preg_match_all('/^\s*(\w+)\s+(?:DATETIME|TIMESTAMP)\b/im', $table[2], $dates);
                $required[$table[1]] = array_merge($columns[1], $dates[1]);
            }
        }
        foreach ([
            'users' => ['is_active', 'attendance_required', 'employment_start', 'employment_end'],
            'absensi' => ['sumber_masuk', 'masuk_log_id', 'recorded_at'],
            'attendance_logs' => ['integration', 'processing_state'],
            'hari_libur' => ['payroll_paid', 'payroll_approved_by', 'payroll_approved_at'],
        ] as $table => $columns) {
            $required[$table] = array_merge($required[$table], $columns);
        }

        return $required;
    }

    public static function environment(string $existing, array $values): string
    {
        foreach ($values as $key => $value) {
            if (! preg_match('/^[A-Z][A-Z0-9_]*$/D', $key) || preg_match('/[\r\n\x00]/', (string) $value)) {
                throw new RuntimeException('Konfigurasi env tidak valid.');
            }
            $existing = preg_replace('/^(?:export\s+)?'.preg_quote($key, '/').'\s*=.*(?:\r?\n|$)/m', '', $existing);
        }
        $existing = rtrim($existing)."\n\n# Koneksi lama terverifikasi; tanpa import, migrasi, atau seeder.\n";
        foreach ($values as $key => $value) {
            $encoded = str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], (string) $value);
            $existing .= $key.'="'.$encoded.'"'."\n";
        }
        // Reject malformed or multiline old values before touching .env.
        Dotenv::parse($existing);

        return $existing;
    }
}
