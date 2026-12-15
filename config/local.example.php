<?php
// Salin ke config/local.php. Environment variables memiliki prioritas.
return [
 'DB_HOST'=>'127.0.0.1', 'DB_PORT'=>'3306', 'DB_NAME'=>'absensi_toko',
 'DB_USER'=>'absensi_user', 'DB_PASSWORD'=>'',
 'APP_BASE_PATH'=>'/mitramasmotor/absensi/', // / jika dipasang pada root domain
 'APP_TIMEZONE'=>'Asia/Jakarta',
 // Sesi berakhir setelah 30 menit tidak aktif atau 8 jam sejak login.
 'SESSION_IDLE_SECONDS'=>'1800', 'SESSION_MAX_SECONDS'=>'28800',
 // Default hanya Masuk. Ubah ke '1' untuk mengaktifkan perhitungan/tampilan Pulang.
 // Data jam pulang yang sudah ada tetap disimpan saat fitur dinonaktifkan.
 'ATTENDANCE_CHECKOUT_ENABLED'=>'0',
 // cloud untuk SDK Online Fingerspot; easylink untuk FService lokal.
 'FINGERSPOT_CONNECTION'=>'cloud',
 'APP_PUBLIC_URL'=>'https://localdan.web.id/mitramasmotor/absensi',
 // Token API dari portal Developer, hanya untuk pemeriksaan informasi perangkat.
 'FINGERSPOT_API_TOKEN'=>'',
 // Buat 64 karakter hex acak di server: php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
 // Rahasia webhook berbeda dari token API. Kosong = webhook dinonaktifkan.
 'FINGERSPOT_WEBHOOK_SECRET'=>'',
 // Alamat komputer yang menjalankan FService EasyLink, BUKAN IP mesin.
 // Mesin memakai Wi-Fi router; SSID/password diatur pada mesin.
 // Komputer FService boleh memakai Wi-Fi atau Ethernet di jaringan yang sama.
 // Pada hosting, 127.0.0.1 menunjuk server hosting, bukan lokasi mesin.
 // Jika jaringan berbeda, baca PANDUAN_WIFI.md sebelum mengisi alamat ini.
 // Port harus sama dengan FService; 7005 di bawah hanya contoh.
 'EASYLINK_URL'=>'http://127.0.0.1:7005',
 'EASYLINK_TIMEOUT'=>'60',
 // Kode IOMode sesuai perangkat/versi SDK. Verifikasi pada uji masuk/pulang.
 'EASYLINK_IN_CODE'=>'0', 'EASYLINK_OUT_CODE'=>'1',
 // Opsional: token endpoint penerima lokal. Kosong = endpoint dinonaktifkan.
 'LAN_INGEST_TOKEN'=>'',
];
