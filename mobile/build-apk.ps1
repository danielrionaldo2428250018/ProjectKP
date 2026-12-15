$ErrorActionPreference = 'Stop'
$env:JAVA_HOME = 'C:\Program Files\Android\Android Studio\jbr'
$env:ANDROID_HOME = "$env:LOCALAPPDATA\Android\Sdk"
$env:ANDROID_SDK_ROOT = $env:ANDROID_HOME
Set-Location $PSScriptRoot

& 'C:\src\flutter\bin\flutter.bat' --suppress-analytics pub get
if ($LASTEXITCODE -ne 0) { throw 'flutter pub get gagal.' }

& 'C:\src\flutter\bin\flutter.bat' --suppress-analytics build apk --release
if ($LASTEXITCODE -ne 0) { throw 'Build APK gagal.' }

$apk = Join-Path $PSScriptRoot 'build\app\outputs\flutter-apk\app-release.apk'
Copy-Item -LiteralPath $apk -Destination (Join-Path $PSScriptRoot 'Hadir-Absensi-v1.0.1.apk') -Force
Write-Host "APK siap: $apk"
