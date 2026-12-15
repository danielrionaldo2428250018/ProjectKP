# ProjectKP — Hadir: Absensi Mitra Mas Motor

Aplikasi PHP/MySQL dengan tampilan responsif untuk komputer dan smartphone. Integrasi mesin tersedia melalui **SDK Online Fingerspot (cloud/webhook)** atau **EasyLink SDK/FService lokal**. Panduan untuk website publik Anda tersedia di [PANDUAN_CLOUD.md](PANDUAN_CLOUD.md).

**Struktur repo:** aplikasi web utama ada di root (`pages/`, `process/`, `api/`, `config/`); port Laravel ada di `laravel-hadir/`; aplikasi Android Flutter ada di `mobile/`; dokumentasi, ERD, dan diagram ada di `docs/`.

**Status:** kode dan simulasi integrasi sudah diuji. Mesin fisik Revo W-202BNC belum terhubung pada sesi pengembangan ini karena komputer sedang berada pada jaringan berbeda. IP, serial number, versi firmware, dan aktivasi EasyLink harus diverifikasi di lokasi. Jangan menganggap demo sebagai bukti koneksi mesin fisik.

**Hosting lintas jaringan:** mesin sudah terdaftar di portal Developer dan website tujuan menggunakan domain HTTPS publik. Penerima attlog cloud telah dibuat dan diuji lokal, tetapi belum dipasang pada PC-Server atau diuji dengan mesin nyata. Pengirim HTTPS EasyLink dan push firmware langsung belum diimplementasikan. Kedua endpoint cloud dan EasyLink menggunakan format serta autentikasi berbeda.

## Cara kerja

Panduan langkah demi langkah untuk mesin yang memakai Wi-Fi tersedia di [PANDUAN_WIFI.md](PANDUAN_WIFI.md). SSID/password diatur pada mesin; website tidak perlu menyimpan password Wi-Fi. Nama script `sync_lan.php` tetap digunakan untuk jaringan lokal melalui Wi-Fi maupun Ethernet.

Kartu RFID → Revo W-202BNC → Wi-Fi router → EasyLink FService pada komputer Windows → aplikasi PHP/MySQL → browser komputer/smartphone.

Pada mode `easylink`, aplikasi mengambil log melalui HTTP ke FService dan FService berkomunikasi dengan mesin melalui pengaturan vendor. Pada mode `cloud`, aplikasi menerima callback attlog dari SDK Online melalui HTTPS; Cloud ID digunakan sebagai identitas perangkat lokal. Tombol pemeriksaan perangkat membaca API get_device resmi. Aplikasi tidak menebak protokol TCP/UDP langsung mesin.

Sumber vendor:
- [Spesifikasi Revo W-202BNC](https://fingerspot.com/product/mesin-absensi-sidik-jari-revo-w-202bnc): LAN/Wi-Fi dan kartu RFID.
- [Penjelasan EasyLink SDK oleh Fingerspot](https://fingerspot.io/news/29): integrasi lokal Revo melalui HTTP.
- [EasyLink SDK User Guide 2.0, dokumen Fingerspot yang diarsipkan pemerintah](https://smart-wan.medan.go.id/proses/undangan/lampiran/jdPEroNDbz1HjTIf7AVEgzwVF1KY0hQCuWyltXPU_EasyLink_SDK_User_Guide_2.0.pdf): halaman 9–10 konfigurasi mesin, 21–24 scanlog, 28 informasi mesin. Panduan ini mendahului firmware modern; konfirmasi SDK yang cocok untuk SN Anda kepada Fingerspot.

## Persyaratan

- PHP **8.2+**, ekstensi mysqli/mysqlnd, curl, mbstring, fileinfo, iconv, session.
- MySQL 8 atau MariaDB 10.4+; tabel menggunakan InnoDB.
- Apache dengan mod_rewrite dan AllowOverride yang mengizinkan .htaccess.
- Folder sesi PHP dan uploads/profile dapat ditulis akun server.
- Komputer Windows satu jaringan dengan mesin dan EasyLink SDK/FService resmi yang kompatibel serta aktif. Installer/aktivasi SDK tidak disertakan. Layanan cloud tidak diperlukan, tetapi ketentuan lisensi SDK tetap mengikuti vendor.
- Jam dan zona waktu mesin disamakan dengan APP_TIMEZONE (default Asia/Jakarta).

## Pemasangan / pembaruan

1. **Backup database serta berkas aplikasi lama terlebih dahulu.** Migrasi bersifat tambahan, tidak menghapus catatan lama. DDL MySQL tidak bisa di-rollback sebagai satu transaksi; pemulihan menggunakan backup.
2. Pasang folder proyek ini di lokasi web Anda. Root proyek yang diperbarui adalah folder ini, bukan salinan lain di folder induknya.
3. Salin config/local.example.php menjadi config/local.php. Isi DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD. Kredensial lama tidak ditanam di source code lagi. Pilih FINGERSPOT_CONNECTION: `cloud` untuk SDK Online atau `easylink` untuk petunjuk FService lokal di bawah. Contoh konfigurasi memakai cloud; nilai fallback tanpa konfigurasi tetap easylink untuk kompatibilitas instalasi lokal sebelumnya.
4. APP_BASE_PATH harus sesuai folder web: / untuk root domain atau /mitramasmotor/absensi/ jika menggunakan alamat lama. Konfigurasi ini juga menentukan path cookie sesi.
5. Buat database kosong hanya jika instalasi baru. Untuk instalasi lama gunakan database yang sama.
6. Dari root proyek jalankan:

~~~powershell
C:\xampp\php\php.exe scripts\migrate.php
~~~

Migrasi membuat tabel integrasi, menambah jam masuk/pulang, sumber dan catatan, serta indeks unik pengguna+tanggal. Data dan password lama tetap dipertahankan. Jika ditemukan duplikat username, tanggal libur, atau absensi pengguna+tanggal, migrasi berhenti dengan penjelasan; rapikan berdasarkan backup lalu jalankan ulang. Akun migrasi memerlukan izin CREATE/ALTER/INDEX. Untuk pemakaian harian dapat memakai akun database terbatas sesuai kebutuhan.

7. Untuk **instalasi baru saja**, buat administrator melalui CLI. Password minimal 12 karakter, jangan gunakan contoh password umum:

~~~powershell
$adminSecret = Read-Host 'Password awal administrator' -AsSecureString
$env:ADMIN_PASSWORD = [Net.NetworkCredential]::new('', $adminSecret).Password
C:\xampp\php\php.exe scripts\create_admin.php admin 'Administrator'
Remove-Item Env:ADMIN_PASSWORD
~~~

Perintah membuat akun baru dan tidak menimpa akun yang sudah ada. Untuk akun lama, masuk dengan username/password sebelumnya.

8. Jalankan Apache dan MySQL, buka alamat aplikasi. Gunakan halaman Pengguna untuk membuat akun karyawan.
9. Untuk pengembangan lokal dengan server bawaan PHP:

~~~powershell
$env:APP_BASE_PATH = '/'
C:\xampp\php\php.exe -S 127.0.0.1:8080 router.php
~~~

Buka http://127.0.0.1:8080. Server bawaan hanya untuk pengembangan; pemakaian harian gunakan Apache. Pada Nginx, buat aturan setara .htaccess untuk memblokir config, scripts, database, tests, storage, dotfiles, dan eksekusi script pada uploads.

## Hubungkan mesin nanti saat jaringan siap

1. Sambungkan Revo W-202BNC ke Wi-Fi router. Komputer penghubung boleh memakai Wi-Fi atau kabel Ethernet pada jaringan lokal yang sama. **IP modem/router, IP mesin, dan IP komputer adalah alamat yang berbeda.** Wi-Fi yang berbeda tidak otomatis bisa mengakses mesin.
2. Catat SN mesin. Dapatkan EasyLink SDK resmi yang cocok untuk SN/firmware dari Fingerspot. Tambahkan/aktifkan mesin pada EasyLink.
3. Isi Device.ini EasyLink sesuai **nama/tipe mesin, SN, activation code, device number, IP mesin, Ethernet port, dan communication password** yang diberikan mesin/vendor. Jangan menyalin port generik mesin lain. Password disimpan lokal di konfigurasi vendor.
4. Jalankan FService dan uji koneksi mesin memakai sample bawaan SDK.
5. Isi EASYLINK_URL di config/local.php dengan alamat **komputer FService**, bukan IP mesin. Contoh http://127.0.0.1:7005 bila PHP dan FService berada di komputer yang sama. **7005 hanya contoh; pakai port yang benar dari FService Anda.** Jika komputer berbeda, pakai IP LAN komputer tersebut. Adapter hanya menerima localhost/IPv4 privat yang ditetapkan di konfigurasi server.
6. Pada website masuk sebagai SUPER_ADMIN → Mesin & kartu → Tambah perangkat. Masukkan SN persis seperti Device.ini.
7. Daftarkan kartu RFID pada mesin dan hubungkan ke PIN pengguna mesin. Pada website petakan **PIN → akun karyawan**. Nomor kartu di website adalah referensi administrasi, tidak mendaftarkan kartu ke perangkat.
8. Pilih Tes koneksi, lakukan scan kartu, lalu Tarik data sekarang. Periksa hari, tanggal, waktu, PIN, dan pemiliknya. Ulangi untuk scan pulang.
9. Setelah uji sekali berhasil, jalankan sinkronisasi otomatis pada komputer yang bisa menjangkau FService dan database.

Endpoint SDK yang digunakan: POST /dev/info dan POST /scanlog/all/paging, content type application/x-www-form-urlencoded, parameter sn. Respons diharapkan Result=true dan Data berisi SN, PIN, ScanDate, VerifyMode, IOMode, WorkCode sesuai panduan SDK 2.0. Adapter mengambil semua log untuk memungkinkan retry setelah gangguan, lalu menghilangkan duplikat. Adapter tidak memakai /scanlog/new karena penanda sudah-diunduh pada SDK dapat mendahului penyimpanan aplikasi. Tidak ada perintah menghapus log, reset, atau mengubah jam mesin.

Untuk mesin dengan arsip besar, sesuaikan EASYLINK_TIMEOUT (maksimum 180 detik) dan interval sinkronisasi. Respons dibatasi 32 MB; lakukan pengarsipan dengan backup dan prosedur vendor bila kapasitas ini tercapai. Versi SDK dengan kontrak pagination berbeda harus disesuaikan dengan manual versi tersebut.

## Sinkronisasi otomatis Windows

Uji terlebih dahulu:

~~~powershell
C:\xampp\php\php.exe scripts\sync_lan.php
# Atau satu perangkat:
C:\xampp\php\php.exe scripts\sync_lan.php SERIAL_NUMBER_MESIN
~~~

Setelah berhasil, jalankan:

~~~powershell
.\scripts\register_sync_task.ps1 -PhpPath 'C:\xampp\php\php.exe' -IntervalMinutes 5
~~~

Script mendaftarkan task Windows setiap 5 menit, dengan akun Windows saat ini dan hanya saat akun tersebut login. **Task belum dipasang otomatis pada sesi pengembangan.** Komputer, database, dan FService harus menyala. Script tidak menimpa task bernama sama. Gunakan Windows Task Scheduler untuk mengubah jadwal, memeriksa Last Run Result, atau mengatur run whether user is logged on sesuai kebijakan komputer Anda. Interval 1 menit bisa digunakan jika ukuran log dan respons SDK memadai. Database lock mencegah sinkronisasi perangkat yang sama berjalan bersamaan.

Pada Linux/web server lokal yang bisa mengakses FService Windows, jadwalkan PHP CLI yang sama dengan scheduler server. Sinkronisasi ini melakukan polling; keterlambatan pembaruan mengikuti interval scheduler, bukan push real-time langsung dari firmware.

## Mengakses dari smartphone

- Paling mudah: smartphone terhubung ke Wi-Fi LAN yang sama, kemudian buka alamat **IP LAN komputer Apache + path aplikasi**, misalnya http://192.168.1.10/absensi/.
- 127.0.0.1/localhost pada smartphone menunjuk ke smartphone sendiri, bukan komputer.
- Izinkan hanya port web yang diperlukan pada profil firewall LAN privat. Jangan membuka port MySQL/FService langsung ke internet.
- Akses dari luar kantor memerlukan jaringan privat/VPN atau deployment HTTPS yang dirancang terpisah. Tampilan responsif tidak dengan sendirinya membuka akses lintas jaringan.
- CSS, JavaScript, dan ikon tersimpan lokal; UI tidak bergantung pada CDN.

## Aturan pencatatan

- **Default hanya Masuk:** `ATTENDANCE_CHECKOUT_ENABLED='0'`. Scan pertama (waktu paling awal) per orang per tanggal menjadi jam masuk; scan berikutnya tidak mengisi jam pulang. Kolom Pulang disembunyikan dari dashboard, riwayat, CSV, dan PDF.
- Untuk menggunakan Pulang nanti, ubah `ATTENDANCE_CHECKOUT_ENABLED` menjadi `'1'` pada `config/local.php` atau environment server, kemudian uji scan sesuai mode mesin. Environment memiliki prioritas atas file. Mode pertama/terakhir dan status mesin di bawah berlaku ketika fitur Pulang aktif. Mengubah pengaturan saja tidak menghitung ulang catatan lama. Jam pulang yang sudah tersimpan tidak dihapus ketika fitur dinonaktifkan.
- Migrasi mempertahankan kode lama `ALPHA` beserta seluruh kolom aslinya, menambahkan dukungan `ALPA` untuk formulir baru, dan menyalin `keterangan` lama ke `catatan` yang masih kosong. Tabel `riwayat_edit` lama tetap disimpan. Backup file foto di folder uploads secara terpisah karena dump SQL hanya menyimpan nama file, bukan gambar.

- PIN disimpan sebagai teks, termasuk nol awal dan 22 digit.
- Tanggal/hari mengikuti ScanDate mesin dengan timezone aplikasi, bukan waktu log diterima.
- Mode **scan pertama & terakhir**: waktu paling awal sebagai masuk, waktu paling akhir sebagai pulang. Satu waktu unik hanya mengisi masuk. Scan terakhir masih dapat berubah sampai karyawan menyelesaikan aktivitasnya.
- Mode **status mesin**: masuk paling awal dan pulang paling akhir; kode lainnya disimpan sebagai log tetapi tidak mengisi masuk/pulang. EASYLINK_IN_CODE dan EASYLINK_OUT_CODE harus cocok dengan IOMode mesin. Default 0/1 perlu diverifikasi dengan uji nyata.
- VerifyMode SDK dipertahankan sebagai kode mentah. Jangan menyamakan kode kartu SDK dengan kode cloud. Aplikasi menyimpan semua metode scan; agar hanya kartu, atur metode verifikasi yang diizinkan pada mesin.
- Satu catatan per pengguna per tanggal. Retry dan urutan kiriman tidak membuat duplikat.
- PIN belum dipetakan tetap disimpan. Setelah pemetaan dibuat, klik Proses ulang (maksimal 500 per permintaan).
- PIN yang sudah dimiliki karyawan tidak boleh dialihkan ke orang lain melalui formulir. Gunakan PIN baru untuk pemilik baru agar unduhan ulang riwayat tidak tertukar.
- Scan pada hari libur tetap tercatat. Minggu default libur, tetapi dapat ditandai hari kerja.
- Koreksi admin mengubah status dan keterangan tanpa menghapus timestamp/log asli. Koreksi disimpan dalam audit_logs dan tetap berlaku setelah sinkronisasi berikutnya.
- Data mesin tidak bisa dihapus melalui tombol hapus riwayat. Pengguna dengan riwayat/pemetaan tidak bisa dihapus.
- **Shift melewati tengah malam belum didukung sebagai satu shift**; log dikelompokkan per tanggal kalender. Penjadwalan shift, keterlambatan, lembur, dan payroll tidak dihitung.
- Rekap dan ekspor mencakup akun berperan KARYAWAN. Riwayat admin dapat menampilkan semua pengguna; karyawan hanya melihat data dirinya.

## Penerima lokal opsional

Sinkronisasi bawaan tidak memerlukan endpoint ini. Untuk penghubung tambahan milik Anda, tersedia POST /api/fingerspot dengan header X-Ingest-Token. Isi LAN_INGEST_TOKEN dengan minimal 32 karakter acak di server; kosong berarti endpoint dinonaktifkan. Jangan meletakkan token pada URL.

~~~json
{
  "serial_number": "SN_MESIN",
  "data": [{
    "SN": "SN_MESIN",
    "PIN": "000123",
    "ScanDate": "2026-09-16 08:00:00",
    "VerifyMode": 2,
    "IOMode": 0,
    "WorkCode": 0
  }]
}
~~~

Angka VerifyMode di atas hanya contoh. Body maksimal 1 MB/1000 log. Retry batch aman; kegagalan database sebagian dapat diulang karena event idempoten. PIN yang belum dikenal diakui setelah log tersimpan. Gunakan LAN tepercaya atau HTTPS. Endpoint ini adalah kontrak aplikasi untuk penghubung lokal, bukan klaim mesin dapat mengirim JSON tersebut langsung.

## Pengujian

Semua tes mutasi dibatasi pada database bernama dengan akhiran _test. Jangan gunakan data produksi. tests/seed_demo.php menggunakan akun dan data fiktif; tidak dijalankan saat instalasi normal.

~~~powershell
# Set DB_* melalui environment ke database pengujian terlebih dahulu.
php scripts/migrate.php
php tests/run.php
php tests/migration.php
php tests/network.php
$env:TEST_PASSWORD = 'password-pengujian-minimal-12-karakter'
php tests/seed_demo.php
# Terminal terpisah:
php -S 127.0.0.1:8092 tests/mock_easylink.php
# Terminal aplikasi, tetap gunakan DB_NAME berakhiran _test:
$env:APP_BASE_PATH = '/'
$env:EASYLINK_URL = 'http://127.0.0.1:8092'
$env:LAN_INGEST_TOKEN = 'TestIngestToken_OnlyLocal_1234567890'
php -S 127.0.0.1:8085 router.php
# Terminal tes:
# Gunakan environment DB_*, EASYLINK_URL, LAN_INGEST_TOKEN, dan TEST_PASSWORD yang sama.
New-Item -ItemType Directory -Force storage/sessions | Out-Null
php tests/doctor.php
php scripts/sync_lan.php DEMO-LAN-001
php tests/http.php http://127.0.0.1:8085
~~~

Hasil pengujian lanjutan 17 September 2026: 18 tes validasi alamat jaringan, 10 tes diagnostik, 26 tes logika, dan 62 tes HTTP lulus (116 total); seluruh 63 file PHP lolos pemeriksaan sintaks. Sepuluh tes migrasi serta pemeriksaan sintaks JavaScript dan PowerShell juga telah lulus pada sesi sebelumnya. Pengujian mencakup sesi/login, CSRF, hak akses, data duplikat, waktu tidak berurutan, PIN panjang/nol awal, koreksi manual, hari libur, batch invalid, CSV/PDF, dan koneksi EasyLink simulasi. Tampilan smartphone 320/390 piksel, tablet 768 piksel, dan desktop 1440 piksel diperiksa melalui browser pada sesi sebelumnya; tidak ada halaman yang melebar keluar viewport pada halaman yang diuji. Pengujian perangkat/SDK nyata dan database produksi masih diperlukan sebelum digunakan operasional.

Pembaruan berikutnya pada tanggal yang sama untuk backup lama dan mode hanya Masuk: 34 tes logika, 16 tes migrasi, 65 tes HTTP, dan 12 pemeriksaan render dengan salinan backup (Pulang nonaktif/aktif) lulus. Nilai seluruh kolom asli pada empat tabel backup dibandingkan sebelum/sesudah migrasi dan tetap sama; backup sumber tidak diubah. Pemeriksaan pada salinan lokal ini tidak menjalankan migrasi pada PC-Server. Foto profil perlu dipindahkan terpisah dari backup SQL.

Tambahan integrasi cloud: 16 tes endpoint attlog pada path subfolder lulus, termasuk autentikasi URL rahasia, Cloud ID, PIN tidak dikenal, ukuran body, tanggal invalid, dan retry idempoten. Jalankan `tests/cloud.php` terhadap server uji di 127.0.0.1:8087 dengan APP_BASE_PATH `/mitramasmotor/absensi/`, FINGERSPOT_CONNECTION `cloud`, ATTENDANCE_CHECKOUT_ENABLED `0`, serta FINGERSPOT_WEBHOOK_SECRET berupa 64 huruf `a` **khusus fixture lokal**. Server dan CLI harus memakai database `_test` yang sama. Jangan gunakan rahasia fixture di produksi. Setelah perubahan cloud, 34 tes logika dan 65 tes HTTP EasyLink juga lulus, serta 67 file PHP lolos pemeriksaan sintaks.

## Pemecahan masalah

Jalankan `php scripts/doctor.php` untuk memeriksa PHP, konfigurasi, izin folder, database, struktur tabel, dan format alamat FService tanpa menghubungi mesin. Untuk uji informasi perangkat secara baca-saja saat satu jaringan, gunakan `php scripts/doctor.php --device=SERIAL_NUMBER`. Opsi `--json` memberikan hasil terstruktur. Exit code 0 berarti pemeriksaan yang dijalankan lulus; 1 berarti ada hal yang perlu diperbaiki. Uji tanpa `--device` tidak membuktikan koneksi fisik, dan uji SDK simulasi tetap bukan pengganti uji kartu nyata.

- **Layanan belum tersedia:** periksa kredensial database, apakah MySQL menyala, dan hasil scripts/migrate.php. Detail berada di log error PHP, tidak dibocorkan ke browser.
- **Sesi formulir berakhir saat baru login:** pastikan session.save_path PHP dapat ditulis dan APP_BASE_PATH sesuai path website. Setelah perubahan path, buka ulang login.
- **FService tidak merespons:** periksa IP komputer FService, port aktual, firewall LAN, dan FService sedang berjalan.
- **SDK gagal membaca mesin:** cek SN, aktivasi, firmware kompatibel, IP/port/password di Device.ini, dan pastikan sample vendor berhasil.
- **PIN menunggu pemetaan:** petakan PIN persis termasuk nol awal, kemudian Proses ulang.
- **Tidak ada jam pulang:** mesin mungkin mengirim semua IOMode sebagai masuk. Gunakan mode pertama/terakhir atau atur tombol status dan kode masuk/pulang sesuai SDK.
- **Tanggal salah:** betulkan jam mesin dan timezone komputer. Aplikasi tidak mengganti jam mesin secara otomatis.
- **PDF/CSV:** CSV adalah file UTF-8 yang dapat dibuka Excel, bukan XLSX. PDF menyingkat nama/keterangan panjang; CSV mempertahankan teks lengkap.
