# Sambungkan Laravel ke database lama tanpa menghapus data

Perintah `hadir:connect-legacy` menggunakan database yang sudah ada. Tidak menyalin SQL, membuat akun demo, mengubah password, menjalankan migrasi, atau menghapus baris. Ini disiapkan untuk aplikasi Hadir lama yang sudah memiliki fitur mesin, jadwal, dan absensi luar toko. Struktur yang belum sesuai akan ditolak sebelum `.env` diubah.

Kode ini belum dijalankan pada PC-Server Anda. Pratinjau Windows tetap memakai database demo terpisah. `localhost` pada Windows bukan PC-Server; jalankan langkah berikut melalui SSH **di PC-Server**, dengan proyek Laravel dalam folder baru.

## 1. Simpan backup terbaru

Di terminal PC-Server, salin blok lengkap berikut. Ini hanya membaca database dan file website lama. Sesuaikan jadwal backup agar tidak bersamaan dengan perubahan skema; `--single-transaction` sesuai tabel InnoDB. Verifikasi pemulihan backup pada database terpisah sebelum perpindahan produksi.

```bash
(
set -eu
umask 077
backup_dir="$HOME/backup-absensi/sebelum-laravel-$(date +%Y%m%d-%H%M%S)"
mkdir -p "$backup_dir"
sudo mysqldump --single-transaction --routines --triggers absensi_toko > "$backup_dir/absensi_toko.sql"
test -s "$backup_dir/absensi_toko.sql"
sudo tar -cz -C /var/www/html/mitramasmotor absensi > "$backup_dir/website-lama.tar.gz"
sudo tar -tzf "$backup_dir/website-lama.tar.gz" > /dev/null
sha256sum "$backup_dir/absensi_toko.sql" "$backup_dir/website-lama.tar.gz" > "$backup_dir/SHA256SUMS"
printf 'Backup tersimpan: %s\n' "$backup_dir"
)
```

Jika bukti foto berada di folder privat lain (`EVIDENCE_STORAGE_PATH`), backup folder tersebut juga. Arsip website tidak otomatis mencakup folder di luar website. Ukuran dan checksum saja belum membuktikan backup dapat dipulihkan.

## 2. Siapkan folder Laravel terpisah

Ekstrak paket baru ke `/home/dan/staging-absensi/laravel-data-lama`. Jangan ekstrak di atas website lama. Dari folder yang berisi `artisan`:

```bash
cd /home/dan/staging-absensi/laravel-data-lama
composer install --no-dev --optimize-autoloader
php artisan config:clear
```

Tidak perlu menjalankan `migrate`, `db:seed`, atau `hadir:demo`. Perintah koneksi dapat membuat `.env` dari `.env.example` dan membuat APP_KEY jika belum tersedia; APP_KEY yang sudah ada dipertahankan.

## 3. Periksa database lama (belum mengganti konfigurasi)

```bash
sudo php artisan hadir:connect-legacy --source=/var/www/html/mitramasmotor/absensi/config --database=absensi_toko
```

Perintah membaca file PHP lokal tepercaya `config/local.php` dan `config/features.local.php` milik aplikasi lama, lalu memeriksa database dengan transaksi hanya baca. Jangan arahkan `--source` ke file dari pihak tidak dipercaya. Jangan mengirim password/API key melalui chat. Nilai kunci tidak dicetak.

Hasil menampilkan jumlah pengguna, absensi, log scan, pemetaan kartu, dan rentang tanggal. Periksa jumlah tersebut terhadap sistem lama **saat ini**, bukan angka 1009 dari backup lama. Jika ada kolom/index/role yang belum sesuai, hentikan dan uji perbaikannya pada salinan database. Perintah ini tidak memperbaiki skema produksi secara otomatis.

## 4. Simpan koneksi setelah pemeriksaan lulus

```bash
sudo php artisan hadir:connect-legacy --source=/var/www/html/mitramasmotor/absensi/config --database=absensi_toko --apply
sudo chown dan:www-data .env
sudo chmod 640 .env
php artisan hadir:doctor
```

Yang berubah hanya `.env` Laravel. Konfigurasi lama dan isi database tetap. `.env` sebelumnya disimpan sebagai `.env.before-legacy-TANGGAL-ACAK` dengan izin privat. Backup ini bukan backup database.

Koneksi, konfigurasi layanan yang tersedia, dan URL produksi disalin dari konfigurasi lama. Environment yang disetel oleh Apache/systemd juga harus diperiksa: environment proses memiliki prioritas atas `.env`. Konfigurasi di terminal belum membuktikan PHP Apache memakai nilai yang sama. Jangan mengunggah `.env` atau backupnya ke folder publik.

`HADIR_LEGACY_PROTECTED=true` memblokir perintah Artisan migrasi/reset/fresh/rollback, `db:wipe`, `db:seed`, demo, dan regression suite. Perlindungan berlaku untuk perintah aplikasi ini; administrator MySQL atau SQL di luar Laravel masih dapat mengubah database. Gunakan akun aplikasi berhak seperlunya, tanpa DROP/ALTER untuk operasi harian setelah skema siap.

## 5. Pertahankan foto dan akun lama

- Akun memakai tabel `users` yang sama; username dan hash password tidak direset. Pengguna login kembali. Password yang lupa tetap harus direset melalui prosedur akun, bukan menggunakan password demo.
- Salin **isi** `uploads/profile` lama ke `storage/app/private/profiles` Laravel dengan nama file tetap. Jangan hapus folder sumber dan jangan gunakan opsi sinkronisasi yang menghapus file tujuan.
- Jika `EVIDENCE_STORAGE_PATH` lama terisi, nilai ini dipertahankan; pastikan folder tetap privat dan dapat diakses `www-data`. Jika kosong tetapi ada data bukti, siapkan folder bukti dari instalasi lama sebelum mengaktifkan fitur luar toko.
- Perintah ini tidak menyalin file foto/bukti dan tidak mengalihkan Apache. Folder Laravel `storage` dan `bootstrap/cache` harus dapat ditulis `www-data`.

## 6. Uji sebelum mengalihkan website

Uji login akun lama, rekap beberapa bulan, karyawan aktif/nonaktif, foto, jadwal, gaji, dan pemetaan kartu. Karena langsung memakai database produksi, tindakan simpan/edit/scan akan memengaruhi data nyata; jangan jalankan suite pengujian atau akun demo pada koneksi ini. Untuk pengujian tulis, gunakan salinan database terpisah.

Pasang Laravel pada Apache dengan folder publik `public`. Untuk URL `/mitramasmotor/absensi`, petakan Alias ke `public` Laravel dan uji URL aset/form. Pertahankan aplikasi lama sampai perpindahan berhasil. Jangan jalankan installer PHP lama terhadap folder Laravel.

Saat pergantian, gunakan satu aplikasi yang menerima penulisan dan satu endpoint webhook aktif. Ambil URL Laravel dengan `php artisan hadir:webhook-url` dan pasang di portal Fingerspot setelah domain mengarah ke Laravel. URL berisi rahasia; jangan dibagikan. Uji satu scan nyata dan cocokkan nama/tanggal/jam. Kunci lama yang disalin belum membuktikan integrasi Laravel telah berhasil.

Untuk kembali sebelum pengalihan Apache, cukup tetap gunakan website lama. Untuk mengembalikan konfigurasi Laravel, pulihkan salinan `.env.before-legacy-*` yang tepat lalu `php artisan config:clear`; jangan memulihkan SQL lama di atas database aktif karena dapat menghilangkan scan baru.
