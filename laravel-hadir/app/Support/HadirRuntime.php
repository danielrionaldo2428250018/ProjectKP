<?php

namespace App\Support;

final class HadirRuntime
{
    public static function database(): \mysqli
    {
        global $conn;
        if ($conn instanceof \mysqli) {
            return $conn;
        }
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $c = config('database.connections.mysql');
        $conn = new \mysqli($c['host'], $c['username'], $c['password'], $c['database'], (int) $c['port']);
        $conn->set_charset('utf8mb4');
        $conn->query("SET time_zone='".(new \DateTimeImmutable)->format('P')."'");

        return $conn;
    }

    public static function load(): void
    {
        require_once app_path('Support/helpers.php');
        foreach (['hari', 'attendance_policy', 'attendance_queries', 'attendance_service', 'evidence_storage', 'fingerspot', 'cloud', 'network', 'easylink', 'payroll', 'personal_assistant', 'personal_chat', 'gemini', 'chatbot', 'rate_limit', 'profile_image', 'session_security', 'turnstile', 'reminders', 'icons', 'fpdf', 'pdf_helpers', 'report_context'] as $m) {
            require_once app_path('Domain/'.$m.'.php');
        }
    }
}
