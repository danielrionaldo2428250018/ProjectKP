# Hadir Absensi — Android (Flutter)

Aplikasi Android untuk sistem absensi Hadir. Aplikasi ini membungkus sistem web
yang sudah berjalan di XAMPP menggunakan WebView, dengan logo **A**.

## Lokasi proyek

```
C:\Users\User\Documents\absensi\hadir-mobile
```

## APK

- Build output: `build\app\outputs\flutter-apk\app-release.apk`
- Salinan mudah: `Hadir-Absensi-v1.0.1.apk`
- Ukuran: ±44 MB
- Package: `com.mitramasmotor.hadir_mobile`
- Versi: `1.0.1` (versionCode 2)
- Minimum Android: **7.0 (API 24)**
- Target SDK: 35
- Flutter: 3.35.3

APK release ini ditandatangani dengan debug key Flutter agar bisa langsung
di-install. Untuk Google Play, buat keystore release sendiri.

## Cara install

1. Kirim `Hadir-Absensi-v1.0.1.apk` ke HP.
2. Buka file APK.
3. Izinkan **Install unknown apps** untuk aplikasi file manager/browser.
4. Install, lalu buka **Hadir Absensi**.
5. Aplikasi langsung membuka:
   `https://localdan.web.id/mitramasmotor/absensi/login`
6. Login dengan akun Hadir Anda.

Jika alamat server berubah, tekan ikon ⚙️ di kanan atas aplikasi dan ganti
alamat server. APK ini default ke:

```
https://localdan.web.id/mitramasmotor/absensi/login
```

## Server web

APK langsung membuka alamat publik di atas. Pastikan server web
`localdan.web.id` aktif dan database produksinya berjalan.

Untuk pengembangan lokal di laptop:

1. Buka `C:\xampp\xampp-control.exe`.
2. Start **Apache** dan **MySQL**.
3. Buka `http://localhost/absensi/login` di laptop.
4. Ganti alamat server di aplikasi ke `http://192.168.8.14/absensi/` bila
   ingin memakai server lokal (HP dan laptop harus di Wi-Fi yang sama).

Agar HP bisa mengakses server lokal, izinkan port 80 di Windows Firewall. Jalankan
PowerShell sebagai Administrator:

```powershell
netsh advfirewall firewall add rule name="Hadir Apache 80" dir=in action=allow protocol=TCP localport=80
```

## Fitur aplikasi

- WebView penuh untuk sistem web Hadir (login, dashboard, absensi, riwayat).
- APK langsung membuka URL publik; tidak memerlukan XAMPP di HP.
- Sesi login tersimpan seperti browser.
- Tombol **Kembali** mengikuti navigasi WebView.
- Muat ulang, halaman awal, pengaturan alamat server, dan tombol
  **Buka di browser** (fallback verifikasi Cloudflare).
- Unggah foto profil/bukti dari **kamera atau galeri**.
- Logo A pada ikon launcher dan halaman awal.

## Batasan

- Aplikasi ini adalah pembungkus WebView, bukan aplikasi absensi native.
- Geolocation WebView di Android 7+ memerlukan origin **HTTPS**. Untuk fitur
  absensi luar toko berbasis GPS, gunakan domain HTTPS. Di HTTP lokal, GPS
  browser/WebView dapat ditolak oleh Android.
- APK memakai debug signing; jangan dipakai untuk distribusi publik tanpa
  keystore release.

## Build ulang

Jalankan dari PowerShell:

```powershell
cd C:\Users\User\Documents\absensi\hadir-mobile
powershell -ExecutionPolicy Bypass -File .\build-apk.ps1
```

Atau manual:

```powershell
$env:JAVA_HOME = 'C:\Program Files\Android\Android Studio\jbr'
$env:ANDROID_HOME = "$env:LOCALAPPDATA\Android\Sdk"
$env:ANDROID_SDK_ROOT = $env:ANDROID_HOME
C:\src\flutter\bin\flutter.bat pub get
C:\src\flutter\bin\flutter.bat build apk --release
```

## Struktur

```
lib/main.dart                      aplikasi Flutter (setup + WebView)
android/app/src/main/AndroidManifest.xml
android/app/build.gradle.kts       minSdk 24, target 35
android/app/src/main/res/mipmap-*  ikon launcher logo A
assets/icon/icon.png               sumber ikon 1024 px
build-apk.ps1                      skrip build
```
