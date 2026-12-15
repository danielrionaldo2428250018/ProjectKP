# Jalankan aplikasi legacy (port 8080) dengan database demo di
# laravel-hadir/storage/test-mysql (port 3309).
# Ini hanya untuk demo di laptop. Untuk data sendiri, gunakan Apache + MySQL
# XAMPP dan config/local.php seperti pada README.
$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$envFile = Join-Path $root 'laravel-hadir\.env'
$myIni = Join-Path $root 'laravel-hadir\storage\test-mysql\my.ini'
$mysqlExe = 'C:\xampp\mysql\bin\mysqld.exe'
$phpExe = 'C:\xampp\php\php.exe'

foreach ($path in @($envFile, $myIni, $mysqlExe, $phpExe)) {
    if (-not (Test-Path -LiteralPath $path)) { throw "Tidak ditemukan: $path" }
}
if (Test-NetConnection -ComputerName 127.0.0.1 -Port 8080 -InformationLevel Quiet -WarningAction SilentlyContinue) {
    throw 'Port 8080 sudah dipakai. Hentikan server lain atau buka http://127.0.0.1:8080.'
}

# Baca kredensial demo dari .env Laravel tanpa menampilkannya.
$settings = @{}
foreach ($line in Get-Content -LiteralPath $envFile) {
    if ($line -match '^\s*([A-Z0-9_]+)\s*=\s*(.*)$') {
        $settings[$matches[1]] = $matches[2].Trim().Trim('"')
    }
}
if (-not $settings['DB_USERNAME'] -or -not $settings['DB_DATABASE']) {
    throw 'DB_USERNAME/DB_DATABASE tidak ditemukan di laravel-hadir/.env.'
}

if (-not (Test-NetConnection -ComputerName 127.0.0.1 -Port 3309 -InformationLevel Quiet -WarningAction SilentlyContinue)) {
    Start-Process -FilePath $mysqlExe -ArgumentList "--defaults-file=$myIni", '--bind-address=127.0.0.1' -WindowStyle Hidden
    $ready = $false
    for ($i = 0; $i -lt 40; $i++) {
        Start-Sleep -Milliseconds 500
        if (Test-NetConnection -ComputerName 127.0.0.1 -Port 3309 -InformationLevel Quiet -WarningAction SilentlyContinue) { $ready = $true; break }
    }
    if (-not $ready) { throw 'MariaDB demo tidak siap di port 3309.' }
}

$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3309'
$env:DB_USER = $settings['DB_USERNAME']
$env:DB_PASSWORD = $settings['DB_PASSWORD']
$env:DB_NAME = $settings['DB_DATABASE']
$env:APP_BASE_PATH = '/'
$env:SESSION_COOKIE_SECURE = '0'

$sessionDir = Join-Path $root 'storage\sessions'
New-Item -ItemType Directory -Force -Path $sessionDir | Out-Null

Write-Host 'Aplikasi: http://127.0.0.1:8080/login'
Write-Host 'Demo admin: demo_admin / DemoHadirTest_2026'
Write-Host 'Tekan Ctrl+C untuk menghentikan server PHP.'
Start-Process 'http://127.0.0.1:8080/login'

& $phpExe -d extension=gd -d extension=zip -d session.save_path="$sessionDir" -S 127.0.0.1:8080 router.php

