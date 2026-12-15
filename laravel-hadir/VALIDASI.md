# Validasi Laravel Hadir — 25 Oktober 2026

Pengujian memakai database demo terpisah. Tidak ada pengujian terhadap data produksi atau mesin fisik.

- Enam suite aturan bisnis: **173 pemeriksaan lulus** (scan 39, gaji 30, percakapan AI 28, asisten pribadi 49, parser Gemini 8, Turnstile 19).
- Laravel PHPUnit: **4 tes, 60 assertions lulus**. Meliputi pemetaan kartu, webhook, duplikat, penolakan scan akun nonaktif, aktivasi kembali, jadwal tambah/edit/hapus, pembatasan peran, kalkulator gaji, asisten, bukti privat, dan kegagalan Turnstile yang menolak login.
- HTTP sungguhan: login admin/karyawan, CSRF tanpa token ditolak, halaman utama, CSV/PDF, laporan satu karyawan, penolakan akun nonaktif, file konfigurasi tidak dapat diakses, unggahan foto diubah menjadi JPEG, serta berkas script berkedok gambar ditolak.
- Cache rute, konfigurasi, dan kompilasi Blade berhasil.
- Browser: login admin berhasil; desain desktop 1440 piksel dan ponsel 390 piksel diperiksa. Navigasi ponsel dapat dibuka; tidak ada luapan horizontal pada dashboard.
- Pratinjau: http://127.0.0.1:8091/login dengan database contoh baru.

Fingerspot, Gemini, dan Turnstile dinonaktifkan pada demo sampai konfigurasi privat diisi. Integrasi layanan eksternal perlu uji end-to-end pada server tujuan. Kamera/GPS fisik dan migrasi terhadap backup produksi terbaru belum diuji. Pemeriksaan ini tidak menjanjikan seluruh kondisi perangkat/jaringan bebas masalah.
# Pembaruan koneksi database lama — 26 Oktober 2026

- `hadir:connect-legacy`: pemeriksaan hanya baca dan penerapan konfigurasi diuji pada database demo terpisah. Seluruh isi 11 tabel aplikasi dibandingkan sebelum/sesudah; identik. Pemeriksaan nama database yang salah menolak aktivasi.
- Penulisan `.env` mempertahankan APP_KEY dan menguji password dengan spasi, tanda kutip, backslash, serta dolar tanpa interpolasi; backup konfigurasi dibuat sebelum penggantian.
- Guard memblokir migrasi/reset/wipe/seeder/demo/regression pada koneksi terlindungi, termasuk saat PHPUnit. Saat pengembangan, pengujian menemukan event console Laravel tidak diaktifkan secara default pada PHPUnit; guard diperbaiki dan data demo sintetis dipulihkan. Database PC server tidak digunakan.
- Tiga pengujian khusus koneksi lulus (33 assertions); seluruh suite PHPUnit juga lulus (7 tests, 93 assertions). Koneksi nyata `absensi_toko`, environment Apache, login produksi, file bukti, dan webhook tetap harus diverifikasi di PC server.

