<?php

namespace App\Console\Commands;

use App\Support\LegacyConnection;
use Dotenv\Dotenv;
use Illuminate\Console\Command;
use RuntimeException;

class ConnectLegacy extends Command
{
    protected $signature = 'hadir:connect-legacy {--source= : Folder config aplikasi lama di PC server} {--database=absensi_toko : Nama database yang harus cocok} {--apply : Simpan koneksi ke .env setelah pemeriksaan lulus}';

    protected $description = 'Periksa dan sambungkan database lama tanpa import, migrasi, seeder, atau penghapusan data';

    public function handle(): int
    {
        try {
            if ($this->laravel->configurationIsCached()) {
                throw new RuntimeException('Jalankan php artisan config:clear dahulu, lalu ulangi pemeriksaan.');
            }
            $values = LegacyConnection::settings((string) $this->option('source'), (string) $this->option('database'));
            // Real process environment overrides .env: do not silently connect to a different DB.
            foreach ($values as $key => $value) {
                $external = defined('HADIR_PROCESS_ENV') ? (HADIR_PROCESS_ENV[$key] ?? false) : false;
                if ($external !== false && (string) $external !== $value) {
                    throw new RuntimeException('Environment proses menimpa '.$key.'. Sesuaikan environment server dahulu; nilainya tidak ditampilkan.');
                }
            }
            $report = LegacyConnection::inspect($values);
            $this->info('Database terverifikasi: '.$report['database']);
            foreach ($report['counts'] as $table => $count) {
                $this->line($table.': '.$count.' baris');
            }
            $this->line('Rentang absensi: '.($report['range']['awal'] ?? '-').' sampai '.($report['range']['akhir'] ?? '-'));
            $this->info('Pemeriksaan database hanya baca. ID, password, absensi dan pemetaan kartu tidak diubah.');
            if (! $this->option('apply')) {
                $this->line('Belum mengubah koneksi Laravel. Tambahkan --apply untuk menyimpan konfigurasi.');

                return self::SUCCESS;
            }
            $envPath = $this->laravel->environmentFilePath();
            if (is_link($envPath)) {
                throw new RuntimeException('.env berupa symlink; simpan konfigurasi secara manual.');
            }
            $old = is_file($envPath) ? file_get_contents($envPath) : file_get_contents(base_path('.env.example'));
            if ($old === false) {
                throw new RuntimeException('Konfigurasi Laravel tidak dapat dibaca.');
            }
            $parsed = Dotenv::parse($old);
            if (empty($parsed['APP_KEY'])) {
                $values['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
            }
            $next = LegacyConnection::environment($old, $values);
            $backup = null;
            if (is_file($envPath)) {
                $backup = $envPath.'.before-legacy-'.date('Ymd-His').'-'.bin2hex(random_bytes(4));
                self::writePrivate($backup, $old);
            }
            $temporary = $envPath.'.tmp-'.bin2hex(random_bytes(8));
            try {
                self::writePrivate($temporary, $next);
                if (! rename($temporary, $envPath)) {
                    throw new RuntimeException('Tidak dapat mengganti .env. Backup konfigurasi tetap tersedia.');
                }
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
            $this->info('Koneksi disimpan. Tidak ada SQL penulisan dijalankan.');
            if ($backup) {
                $this->line('Backup konfigurasi: '.$backup);
            }
            $this->warn('Backup ini hanya .env, bukan backup database. Pertahankan backup database dan file lama Anda.');
            $this->line('Berikutnya: php artisan hadir:doctor. Pastikan environment Apache sama, salin foto profil/bukti sesuai panduan, lalu uji login akun lama.');
            $this->line('Migrasi, seeder, reset dan wipe diblokir pada koneksi terlindungi. Jangan menjalankan hadir:demo.');
            $this->line('Website lama dan webhook belum dialihkan. Gunakan satu penerima webhook saat pergantian.');

            return self::SUCCESS;
        } catch (\mysqli_sql_exception $e) {
            $this->error('Koneksi/pemeriksaan MySQL gagal (kode '.(int) $e->getCode().'). Periksa host, port, akun dan hak SELECT. Nilai rahasia tidak ditampilkan.');
        } catch (\Throwable $e) {
            // Only controlled validation messages are shown; never expose config file errors/secrets.
            $this->error($e instanceof RuntimeException ? $e->getMessage() : 'Konfigurasi gagal dibaca/disimpan. Periksa format PHP dan izin file.');
        }

        return self::FAILURE;
    }

    private static function writePrivate(string $path, string $contents): void
    {
        $mask = umask(0077);
        try {
            $file = fopen($path, 'xb');
            if (! $file) {
                throw new RuntimeException('Tidak dapat membuat file konfigurasi privat.');
            }
            try {
                if (fwrite($file, $contents) !== strlen($contents) || ! fflush($file)) {
                    throw new RuntimeException('Penulisan konfigurasi tidak lengkap.');
                }
            } finally {
                fclose($file);
            }
        } finally {
            umask($mask);
        }
    }
}
