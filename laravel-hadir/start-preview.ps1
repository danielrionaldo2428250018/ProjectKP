$ErrorActionPreference = 'Stop'
$projectRoot = $PSScriptRoot
$php = (Get-Command php -ErrorAction Stop).Source
$databasePort = 3309
if (-not (Test-Path -LiteralPath (Join-Path $projectRoot '.env'))) {
    throw 'Isi .env dan pasang database sesuai README terlebih dahulu.'
}
# This helper starts the synthetic DB installed on this development computer only.
if (-not (Get-NetTCPConnection -LocalPort $databasePort -State Listen -ErrorAction SilentlyContinue)) {
    $mysqlConfig = Join-Path $projectRoot 'storage/test-mysql/my.ini'
    if (Test-Path -LiteralPath $mysqlConfig) {
        Start-Process -FilePath 'C:\xampp\mysql\bin\mysqld.exe' -ArgumentList "--defaults-file=$mysqlConfig", '--bind-address=127.0.0.1' -WindowStyle Hidden
    } else {
        Write-Host 'Gunakan layanan MySQL yang Anda atur di .env.'
    }
}
if (Get-NetTCPConnection -LocalPort 8091 -State Listen -ErrorAction SilentlyContinue) {
    Write-Host 'Port 8091 sudah digunakan. Jika pratinjau Hadir sudah berjalan, buka http://127.0.0.1:8091/login'
    exit 0
}
$phpArgs = @()
$gdAvailable = & $php -r 'echo extension_loaded("gd") ? "yes" : "no";'
if ($gdAvailable -ne 'yes') { $phpArgs += @('-d', 'extension=gd') }
Push-Location (Join-Path $projectRoot 'public')
try {
    Write-Host 'Hadir Laravel: http://127.0.0.1:8091/login — Ctrl+C untuk menghentikan pratinjau.'
    & $php @phpArgs -S '127.0.0.1:8091' '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
} finally { Pop-Location }
