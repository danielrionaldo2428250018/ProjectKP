# Hadir — Laravel + Blade

Versi baru Sistem Absensi Mitra Mas Motor, dibuat di folder `laravel-hadir` pada 25 Oktober 2026. Aplikasi lama tetap terpisah. Data pratinjau merupakan contoh, bukan salinan data karyawan.

## Teknologi dan struktur

- Laravel 12, PHP 8.2 atau 8.3, MySQL/MariaDB.
- Frontend Blade menggunakan desain Hadir dan aset CSS/JavaScript lokal yang responsif. Tidak memerlukan build Node untuk menjalankan halaman.
- Laravel menangani routing, controller, autentikasi melalui model Eloquent `User`, session terenkripsi, CSRF, rate limit, dan middleware hak akses.
- `app/Domain/` memuat aturan bisnis yang dipindahkan dari aplikasi sebelumnya. Query bisnis tetap menggunakan prepared statements mysqli melalui `app/Support/helpers.php`, termasuk transaksi dan penguncian scan. Ini migrasi ke Laravel dengan kompatibilitas skema lama, bukan penulisan ulang seluruh query menjadi Eloquent.
- `resources/views/` berisi layout dan halaman Blade; `public/assets/` berisi frontend; `database/migrations/` menjalankan pembaruan skema tambahan.
- Tidak ada pemanggilan file aplikasi lama saat runtime. Folder ini bisa dipindahkan sebagai proyek mandiri setelah dependensi Composer dipasang.

## Fitur yang tersedia

- Login, logout POST, Super Admin/Admin/Karyawan, sesi kedaluwarsa, pembatasan percobaan login, Turnstile opsional.
- Dashboard, riwayat, input/koreksi absensi, audit, pemisahan kehadiran akun aktif dan nonaktif. Super Admin tidak mengikuti absensi.
- Aktivasi/nonaktivasi karyawan: login dan absensi diblokir ketika nonaktif; riwayat tetap tersimpan. Scan yang ditolak saat nonaktif tidak berubah menjadi hadir saat diproses ulang.
- Mesin Fingerspot cloud webhook atau EasyLink lokal, pemetaan PIN/kartu, antrean scan, proses ulang, deduplikasi. Mode awal hanya Masuk; Pulang tetap opsional.
- Jadwal mulai kerja, toleransi, tanggal berlaku, edit/hapus jadwal; hari libur dan persetujuan hari libur berbayar.
- Rekap, statistik, CSV UTF-8 yang aman dari formula, PDF.
- Absensi luar toko dengan koordinat GPS, tautan Maps, foto diri dan pekerjaan, bukti privat dan pembatasan akses pemilik/admin. Jam server 07:55–08:55:59 WIB. GPS browser merupakan bukti yang dilaporkan perangkat, bukan jaminan anti-pemalsuan lokasi.
- Foto profil, kalkulator gaji dengan tarif harian dibulatkan turun per bulan, periode berdasarkan tanggal gajian, data nominal disimpan sementara dalam sesi.
- Asisten pribadi dan asisten admin dengan cakupan karyawan yang dipilih. Gemini opsional; statistik dihitung aplikasi dan akun laporan hanya membaca. Integrasi WhatsApp yang sebelumnya dihapus tidak diaktifkan kembali.

## Pratinjau pada komputer ini

Alamat: `http://127.0.0.1:8091/login`.

- Admin: `demo_admin`
- Karyawan: `demo_karyawan`
- Password demo keduanya: `DemoHadirTest_2026`

Pratinjau memakai MariaDB terpisah pada port 3309 dan database baru berakhiran `_test`. Kunci layanan produksi tidak disalin. Jangan memasang akun demo pada produksi.

Jika layanan pratinjau berhenti, jalankan dari folder proyek di PowerShell:

```powershell
.\start-preview.ps1
```

Helper memeriksa port 3309, menyalakan database demo bila diperlukan, lalu menjalankan PHP dengan GD pada port 8091. Untuk pemeriksaan CLI di XAMPP komputer ini gunakan `php -d extension=gd artisan hadir:doctor`. Pada server, aktifkan GD pada konfigurasi PHP CLI dan web. Folder `storage/test-mysql` khusus pratinjau komputer ini dan tidak termasuk paket instalasi.

## Instalasi baru di server uji

1. Siapkan PHP 8.2/8.3 dengan ekstensi `pdo_mysql`, `mysqli`, `mysqlnd`, `curl`, `mbstring`, `fileinfo`, `gd`, `openssl`, `dom`, `xml`, `session`, `iconv` serta Composer. Pasang ZIP untuk mempercepat pemasangan dependensi.
2. Ekstrak proyek di folder baru, kemudian:

```bash
composer install --no-interaction
cp .env.example .env
php artisan key:generate
```

3. Buat database **baru** berakhiran `_test` dan akun database khusus database tersebut. Isi `.env`: `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `APP_URL`. Akun database perlu hak DDL selama migrasi. Jangan menunjuk database lama langsung saat pertama mencoba.
4. Jalankan:

```bash
php artisan migrate
php artisan hadir:demo
php artisan hadir:doctor
php artisan serve --host=127.0.0.1 --port=8091
```

`hadir:demo` hanya berjalan pada database kosong berakhiran `_test` dan lingkungan local/testing. Untuk akun nyata gunakan `php artisan hadir:create-admin`; password dimasukkan melalui prompt tersembunyi.

## Membawa data lama tanpa kehilangan riwayat

**Koneksi langsung ke instalasi lama yang skemanya sudah lengkap:** lihat [KONEKSI_DATA_LAMA.md](KONEKSI_DATA_LAMA.md). Gunakan `hadir:connect-legacy --source=/var/www/html/mitramasmotor/absensi/config --database=absensi_toko` untuk pemeriksaan hanya baca; tambahkan `--apply` untuk menyimpan koneksi. Tidak ada import/migrasi/seeder. Struktur yang belum sesuai ditolak. Koneksi terlindungi memblokir perintah Artisan yang mereset/memigrasi/seed database. Jalur salinan di bawah dipakai bila struktur belum kompatibel.

1. Backup database lama dan file upload/bukti, lalu verifikasi backup. Simpan di luar document root.
2. Pulihkan SQL ke **database salinan** baru. Arahkan `.env` Laravel ke database salinan tersebut.
3. Jalankan `php artisan migrate`. Migrasi menambahkan struktur/index dan menyesuaikan peran lama; hash password, ID, relasi PIN, dan catatan lama dipertahankan. Jangan gunakan `migrate:fresh`, `db:wipe`, atau seeder demo pada data lama. Rollback skema otomatis sengaja ditolak.
4. Salin foto profil lama ke `storage/app/private/profiles`, pertahankan nama file. Salin bukti luar toko ke `storage/app/private/evidence`, pertahankan `file_key`. `EVIDENCE_STORAGE_PATH` boleh menunjuk folder privat yang telah ada dan dapat diakses server.
5. Bandingkan jumlah users/absensi/log, rentang tanggal, rekap beberapa bulan, pemetaan PIN, status akun, dan login akun lama pada database salinan. Sessions lama tidak dipindahkan; pengguna login ulang.
6. Saat jadwal perpindahan produksi disepakati, hentikan penulisan pada aplikasi lama dan kiriman webhook sementara, buat backup terbaru, ulangi import/migrasi ke database rilis, lalu alihkan virtual host dan webhook. Hindari dua versi aktif menulis bersamaan ke database berbeda. Jangan hapus server/database lama sampai hasil produksi diverifikasi.

Untuk database rilis yang tidak berakhiran `_test`, set `HADIR_ALLOW_DATABASE_UPGRADE=true` hanya selama pemasangan terencana, lalu jalankan `php artisan migrate --force` dan kembalikan menjadi `false`. Flag ini tidak membuat backup otomatis.

## Apache dan folder publik

**DocumentRoot wajib folder `public` milik Laravel**, bukan folder proyek. Gunakan virtual host staging terpisah dahulu. Contoh bila proyek disalin ke `/var/www/hadir-laravel`:

```apache
DocumentRoot /var/www/hadir-laravel/public
<Directory /var/www/hadir-laravel/public>
    AllowOverride All
    Require all granted
</Directory>
```

Aktifkan `mod_rewrite`. Akun `www-data` memerlukan akses tulis hanya pada `storage` dan `bootstrap/cache`; `.env` harus dapat dibaca PHP tanpa dapat diakses web. Folder bukti tidak boleh berada di `public` atau melalui symlink publik. Untuk pemasangan di subfolder, petakan Alias hanya ke folder `public` dan isi `APP_URL` lengkap dengan subfolder; uji URL aset, form, dan webhook sebelum mengalihkan domain utama.

Produksi: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, HTTPS, serta `APP_URL` domain sebenarnya. Bila memakai reverse proxy/Cloudflare Tunnel, konfigurasikan proxy yang dipercaya secara eksplisit pada middleware Laravel dan pastikan HTTPS dikenali; jangan mempercayai semua proxy secara sembarang. Periksa kembali hasil login dan URL yang dibentuk.

Setelah konfigurasi selesai:

```bash
composer install --no-dev --optimize-autoloader
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan hadir:doctor
```

Setelah `.env` berubah, jalankan ulang `config:cache`. Jangan menggunakan PHP development server sebagai server produksi. Versi ini ditujukan untuk PHP-FPM/mod_php biasa, belum untuk worker persisten Octane.

## Konfigurasi integrasi

Semua pengaturan baru berada di `.env`; file `config/local.php` dan `config/features.local.php` dari aplikasi lama **tidak dibaca**.

- **Fingerspot Cloud:** `FINGERSPOT_CONNECTION=cloud`, `FINGERSPOT_WEBHOOK_SECRET` 64 karakter hex acak, dan bila diperlukan `FINGERSPOT_API_TOKEN`. Jalankan `php artisan hadir:webhook-url`, lalu pasang URL tersebut pada portal Developer. URL mengandung rahasia: jangan dibagikan. Tambahkan Cloud ID di Mesin & kartu dan petakan PIN ke pengguna aktif. Uji satu kartu sampai muncul di riwayat.
- **EasyLink:** `FINGERSPOT_CONNECTION=easylink`, isi `EASYLINK_URL` komputer FService yang dapat dijangkau server serta kode I/O yang sesuai perangkat. `php artisan hadir:sync SERIAL` dapat dijadwalkan oleh administrator. Mode cloud tidak memerlukan FService.
- **Luar toko:** aktifkan `OUTSIDE_ENABLED=1` sesudah GD, HTTPS, dan penyimpanan privat siap. Izin kamera/lokasi diberikan pengguna melalui browser. Jendela waktu diuji di server dan tidak dapat diubah melalui formulir.
- **Turnstile:** isi `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, `TURNSTILE_HOSTNAME` tanpa protokol/path, lalu `TURNSTILE_ENABLED=1`. Jalankan `php artisan hadir:check-turnstile`; lanjutkan uji browser. Ketika aktif, token salah/kosong atau layanan gagal harus menolak login.
- **Gemini:** isi `GEMINI_API_KEY`, model yang tersedia bagi akun Anda pada `GEMINI_MODEL`, dan `GEMINI_ENABLED=1`. `php artisan hadir:check-gemini --sample` mengirim contoh sintetis. Integrasi jaringan dan biaya layanan mengikuti akun Anda.
- **Asisten admin:** siapkan `REPORT_DB_USER` dan `REPORT_DB_PASSWORD` untuk akun SELECT-only terpisah. Lihat `database/sql/report_reader.example.sql`. Jangan gunakan akun utama yang memiliki hak tulis.
- **Pulang:** `ATTENDANCE_CHECKOUT_ENABLED=0` mempertahankan mode hanya Masuk. Nilai `1` mengaktifkan kembali perhitungan/tampilannya tanpa menghapus jam lama.

Integrasi perangkat fisik, kunci Turnstile produksi, Gemini sungguhan, dan GPS/kamera ponsel memerlukan pengujian pada lingkungan tujuan. Pengujian otomatis memakai data dan respons sintetis.

## Pengujian

Jalankan pada database demo `_test` yang sudah dimigrasi dan diisi `hadir:demo`:

```bash
php artisan test
php artisan hadir:regression
python tests/http_smoke.py http://127.0.0.1:8091
```

Pengujian mencakup login/CSRF, otorisasi, deduplikasi webhook, akun nonaktif, jadwal, gaji, privasi asisten, kepemilikan bukti, parser Gemini, serta Turnstile. Suite HTTP memerlukan server demo aktif. Hasil pemeriksaan pengembangan ada di `VALIDASI.md`.
