param(
    [string]$PhpPath = 'C:\xampp\php\php.exe',
    [int]$IntervalMinutes = 5,
    [string]$TaskName = 'Hadir - Sinkronisasi Fingerspot LAN'
)
$ErrorActionPreference = 'Stop'
if ($IntervalMinutes -lt 1 -or $IntervalMinutes -gt 1440) { throw 'Interval harus 1–1440 menit.' }
$projectPath = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$phpExecutable = (Resolve-Path -LiteralPath $PhpPath).Path
$syncScript = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot 'sync_lan.php')).Path
if (-not (Test-Path -LiteralPath (Join-Path $projectPath 'config/local.php'))) {
    throw 'Isi config/local.php dan jalankan sync_lan.php satu kali sampai berhasil sebelum menjadwalkan.'
}
$action = New-ScheduledTaskAction -Execute $phpExecutable -Argument ('"' + $syncScript + '"') -WorkingDirectory $projectPath
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes $IntervalMinutes)
$settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable -ExecutionTimeLimit (New-TimeSpan -Minutes 30)
$principal = New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited
# Do not overwrite an existing task silently.
Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Description 'Tarik log Fingerspot melalui EasyLink lokal. Tidak menghapus data mesin.' | Out-Null
Write-Output "Task '$TaskName' dibuat. Berjalan setiap $IntervalMinutes menit saat akun Windows ini login."
Write-Output 'Pastikan FService, MySQL, dan komputer tetap menyala. Lihat hasil terakhir di menu Mesin & kartu.'
