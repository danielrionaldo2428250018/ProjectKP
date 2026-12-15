#!/usr/bin/env bash
# Fixed-target installer for the verified PC-Server. Run from the staged release.
# Revision: probe-routing-v2
set -Eeuo pipefail
umask 077

if [[ "${1:-}" != '--install' || $# -ne 1 ]]; then
  printf 'Penggunaan: sudo bash scripts/deploy_production.sh --install\n'
  printf 'Target tetap: /var/www/html/mitramasmotor/absensi; database: absensi_toko.\n'
  exit 1
fi
[[ $EUID -eq 0 && $(uname -s) == Linux ]] || { echo 'Jalankan dengan sudo pada PC-Server Linux.'; exit 1; }
for command_name in php mysqldump tar curl apache2ctl flock realpath stat install find cp mv sudo; do
  command -v "$command_name" >/dev/null || { echo "Perintah tidak tersedia: $command_name"; exit 1; }
done
stage=$(realpath -- "$(dirname -- "${BASH_SOURCE[0]}")/..")
target=/var/www/html/mitramasmotor/absensi
case "$stage" in /home/dan/staging-absensi/*) ;; *) echo 'Lokasi staging tidak sesuai PC-Server.'; exit 1;; esac
[[ -d "$target" && ! -L "$target" && $(realpath -- "$target") == "$target" ]] || { echo 'Folder website aktif tidak sesuai atau berupa symlink.'; exit 1; }
[[ -f "$target/.htaccess" && -f "$stage/config/production.php" && -f "$stage/scripts/production_data_check.php" ]] || { echo 'Konfigurasi, .htaccess lama, atau helper pemeriksaan belum tersedia.'; exit 1; }
[[ ! -e "$target/config/local.php" ]] || { echo 'Target sudah mempunyai config/local.php. Jangan mengulang pemasangan; periksa status website terlebih dahulu.'; exit 1; }
[[ -z $(find "$stage/api" "$stage/assets" "$stage/config" "$stage/database" "$stage/pages" "$stage/process" "$stage/scripts" "$target" -type l -print -quit) ]] || { echo 'Ada symlink di kode/upload. Periksa sebelum pemasangan.'; exit 1; }
exec 9>/var/lock/hadir-production-deploy.lock
flock -n 9 || { echo 'Pemasangan lain sedang berjalan.'; exit 1; }
php "$stage/scripts/production_preflight.php"
apache2ctl configtest

stamp=$(date +%Y%m%d-%H%M%S)-$(php -r 'echo bin2hex(random_bytes(4));')
backup="/home/dan/backup-absensi/pemasangan-$stamp"
release="/var/www/.hadir-release-$stamp"
previous="/var/www/.hadir-previous-$stamp"
[[ ! -e "$backup" && ! -e "$release" && ! -e "$previous" ]] || { echo 'Folder pemasangan sudah ada.'; exit 1; }
[[ $(stat -c %d /var/www) == $(stat -c %d "$target") ]] || { echo 'Folder rilis dan website berbeda filesystem; pergantian atomik tidak tersedia.'; exit 1; }
mkdir -m 700 "$backup" "$release"
cp -a "$target/.htaccess" "$backup/htaccess.original"
cp "$stage/.htaccess" "$backup/htaccess.new"
maintenance=0
migration_started=0
old_moved=0
success=0
probe_name=''

finish() {
  result=$?
  trap - EXIT
  if [[ $success -eq 0 ]]; then
    # If the second rename failed, put the maintenance-protected old tree back.
    if [[ $old_moved -eq 1 && ! -e "$target" && -d "$previous" ]]; then
      mv -T -- "$previous" "$target" || true
    fi
    if [[ -n "$probe_name" && -f "$target/$probe_name" ]]; then rm -f -- "$target/$probe_name"; fi
    if [[ $maintenance -eq 1 && $migration_started -eq 0 ]]; then
      if install -o dan -g www-data -m 644 "$backup/htaccess.original" "$target/.htaccess.recover" && mv -f -- "$target/.htaccess.recover" "$target/.htaccess"; then
        echo 'Pemeriksaan berhenti sebelum migrasi; akses website lama dipulihkan.'
      else
        echo 'Pemulihan .htaccess gagal. Website mungkin masih dalam pemeliharaan.'
      fi
    elif [[ $migration_started -eq 1 ]]; then
      echo 'PEMASANGAN BERHENTI. Website tetap dalam pemeliharaan karena migrasi sudah dimulai.'
      echo 'Jangan impor SQL atau membuka akses otomatis; kirim pesan error untuk pemeriksaan.'
    fi
    echo "Folder pemeriksaan/backup: $backup"
    [[ $result -ne 0 ]] || result=1
  fi
  exit "$result"
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

echo 'Menyiapkan kode baru di luar folder publik...'
for directory in api assets config database pages process scripts; do
  cp -a -- "$stage/$directory" "$release/$directory"
done
# These two files were copied from staging; only the production copy becomes active.
rm -f -- "$release/config/local.php" "$release/config/production.php"
install -m 600 "$stage/config/production.php" "$release/config/local.php"
cp "$stage/index.php" "$release/index.php"
cp "$stage/.htaccess" "$release/.htaccess"
while IFS= read -r -d '' source_file; do php -l "$source_file" >/dev/null; done < <(find "$release" -type f -name '*.php' -print0)

token=$(php -r 'echo bin2hex(random_bytes(32));')
probe_name="deploy_check_${token:0:16}.php"
printf 'Host: localdan.web.id\nX-Hadir-Deploy: %s\n' "$token" > "$backup/probe.headers"
make_gate() {
  printf 'Options -Indexes\nRewriteEngine On\nRewriteCond %%{HTTP:X-Hadir-Deploy} !^%s$\nRewriteRule ^ - [R=503,L]\nErrorDocument 503 "Sistem absensi sedang diperbarui. Silakan coba beberapa menit lagi."\n' "$token"
  # The legacy site redirects all .php URLs. Only our authenticated, random
  # probe may bypass that routing; other requests still follow the old rules.
  printf 'RewriteCond %%{HTTP:X-Hadir-Deploy} ^%s$\nRewriteRule ^deploy_check_%s\\.php$ - [END]\n' "$token" "${token:0:16}"
  cat "$1"
}
make_probe() {
  printf "<?php\nconst DEPLOY_TOKEN = '%s';\nconst CHECK_DATABASE = %s;\n" "$token" "$2" > "$1"
  cat >> "$1" <<'PHP'
if (!hash_equals(DEPLOY_TOKEN, $_SERVER['HTTP_X_HADIR_DEPLOY'] ?? '')) { http_response_code(404); exit; }
header('Content-Type: application/json');
header('Cache-Control: no-store');
try {
    if (PHP_VERSION_ID < 80200) throw new RuntimeException('Versi PHP Apache belum sesuai.');
    foreach (['mysqli','mysqlnd','curl','mbstring','fileinfo','iconv','session'] as $extension) {
        if (!extension_loaded($extension)) throw new RuntimeException('Ekstensi Apache belum aktif: ' . $extension);
    }
    if (CHECK_DATABASE) {
        $expected = require __DIR__ . '/config/local.php';
        require __DIR__ . '/config/database.php';
        foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASSWORD','APP_BASE_PATH','APP_PUBLIC_URL','APP_TIMEZONE','ATTENDANCE_CHECKOUT_ENABLED','FINGERSPOT_CONNECTION','FINGERSPOT_WEBHOOK_SECRET','FINGERSPOT_API_TOKEN'] as $key) {
            if ((string) setting($key) !== (string) ($expected[$key] ?? '')) throw new RuntimeException('Environment Apache berbeda untuk ' . $key);
        }
        if (row('SELECT DATABASE() AS nama')['nama'] !== 'absensi_toko') throw new RuntimeException('Database Apache tidak sesuai.');
        if (setting('APP_BASE_PATH') !== '/mitramasmotor/absensi/' || !cloud_enabled() || checkout_enabled()) throw new RuntimeException('Konfigurasi Apache tidak sesuai.');
        if (!preg_match('/^[a-f0-9]{64}$/D', (string) setting('FINGERSPOT_WEBHOOK_SECRET'))) throw new RuntimeException('Konfigurasi webhook Apache belum sesuai.');
        db('SELECT sumber, catatan FROM absensi LIMIT 0');
        session_name('HADIR_DEPLOY_CHECK');
        start_session();
        $_SESSION['deployment_check'] = true;
        if (!session_write_close()) throw new RuntimeException('Sesi Apache tidak dapat disimpan.');
    }
    echo json_encode(['ok'=>true]);
} catch (Throwable $error) {
    http_response_code(500);
    error_log('Deployment check: ' . $error->getMessage());
    echo json_encode(['ok'=>false]);
}
PHP
  chown root:www-data "$1"
  chmod 640 "$1"
}
request() {
  curl --noproxy '*' --connect-timeout 3 --max-time 20 -sS --header "@$backup/probe.headers" -o "$backup/http-response" -w '%{http_code}' "http://127.0.0.1/mitramasmotor/absensi/$1"
}
check_probe() {
  local probe_status
  probe_status=$(request "$probe_name") || { echo 'Koneksi ke pemeriksaan Apache gagal.'; return 1; }
  [[ "$probe_status" == 200 ]] || { echo "Pemeriksaan PHP Apache gagal (HTTP $probe_status). Lihat log error Apache yang aktif."; return 1; }
  php -r '$r=json_decode(file_get_contents($argv[1]),true); if (($r["ok"]??false)!==true) {fwrite(STDERR,"Respons pemeriksaan Apache tidak valid.\n");exit(1);}' "$backup/http-response"
}

echo 'Mengaktifkan pemeliharaan hanya pada aplikasi absensi...'
make_gate "$backup/htaccess.original" > "$backup/htaccess.maintenance"
install -o dan -g www-data -m 644 "$backup/htaccess.maintenance" "$target/.htaccess.next"
maintenance=1
mv -f -- "$target/.htaccess.next" "$target/.htaccess"
[[ $(curl --noproxy '*' --connect-timeout 3 --max-time 15 -sS -H 'Host: localdan.web.id' -o /dev/null -w '%{http_code}' http://127.0.0.1/mitramasmotor/absensi/login) == 503 ]] || { echo 'Pemeliharaan tidak terkonfirmasi; migrasi dibatalkan.'; exit 1; }
apache2ctl graceful
echo 'Menunggu 35 detik agar permintaan sebelumnya selesai...'
sleep 35
make_probe "$target/$probe_name" false
check_probe
rm -f -- "$target/$probe_name"

echo 'Mencadangkan kode, foto, dan database setelah akses dihentikan...'
mkdir -m 700 "$backup/code-snapshot"
cp -a -- "$target/." "$backup/code-snapshot/"
cp -a -- "$backup/htaccess.original" "$backup/code-snapshot/.htaccess"
tar -czf "$backup/website-lama.tar.gz" -C "$backup/code-snapshot" .
mysqldump --host=localhost --protocol=SOCKET -u root --single-transaction --routines --triggers absensi_toko > "$backup/absensi_toko.sql"
test -s "$backup/absensi_toko.sql"
grep -q '^-- Dump completed on ' "$backup/absensi_toko.sql"
tar -tzf "$backup/website-lama.tar.gz" >/dev/null
php "$stage/scripts/production_data_check.php" save "$release/config/local.php" "$backup/data-before.json"

mkdir -p "$release/uploads/profile"
if [[ -d "$target/uploads" ]]; then cp -a -- "$target/uploads/." "$release/uploads/"; fi
# Preserve old root-level profile photos at the location used by the new app.
php -r '$root=$argv[1];$finfo=new finfo(FILEINFO_MIME_TYPE);foreach(glob($root."/uploads/*") as $file){if(!is_file($file))continue;$mime=$finfo->file($file);if(!in_array($mime,["image/jpeg","image/png","image/gif","image/webp"],true))continue;$dest=$root."/uploads/profile/".basename($file);if(!file_exists($dest)&&!copy($file,$dest))throw new RuntimeException("Foto gagal disalin.");}' "$release"
cp "$stage/uploads/profile/.htaccess" "$release/uploads/profile/.htaccess"
chown -R root:www-data "$release"
find "$release" -type d -exec chmod 750 {} +
find "$release" -type f -exec chmod 640 {} +
chown -R www-data:www-data "$release/uploads"
make_gate "$backup/htaccess.new" > "$release/.htaccess"
chmod 640 "$release/.htaccess"

echo 'Menjalankan migrasi produksi dan membandingkan seluruh nilai data lama...'
migration_started=1
sudo -u www-data php "$release/scripts/migrate.php"
php "$stage/scripts/production_data_check.php" verify "$release/config/local.php" "$backup/data-before.json"
sudo -u www-data php "$release/scripts/doctor.php"

echo 'Mengganti folder kode; akses tetap dalam pemeliharaan selama pemeriksaan...'
mv -T -- "$target" "$previous"
old_moved=1
mv -T -- "$release" "$target"
chmod 700 "$previous"
make_probe "$target/$probe_name" true
apache2ctl graceful
sleep 2
check_probe
[[ $(request login) == 200 ]] && grep -q '<title>Masuk' "$backup/http-response" || { echo 'Halaman login baru gagal diperiksa.'; exit 1; }
[[ $(request assets/style.css) == 200 ]] || { echo 'Stylesheet tidak dapat dimuat.'; exit 1; }
config_status=$(request config/local.php)
[[ "$config_status" == 403 || "$config_status" == 404 ]] || { echo 'Proteksi konfigurasi gagal.'; exit 1; }
php "$stage/scripts/production_data_check.php" verify "$target/config/local.php" "$backup/data-before.json"
rm -f -- "$target/$probe_name"

# Private recovery instructions stay outside both public document roots.
printf 'Target: %s\nKode lama: %s\nBackup SQL: %s/absensi_toko.sql\nBackup kode: %s/website-lama.tar.gz\n' "$target" "$previous" "$backup" "$backup" > "$backup/LOKASI.txt"
chown -R "dan:$(id -gn dan)" "$backup"
install -o root -g www-data -m 640 "$backup/htaccess.new" "$target/.htaccess.next"
mv -f -- "$target/.htaccess.next" "$target/.htaccess"
success=1
maintenance=0
echo 'PEMASANGAN SELESAI. Nilai data lama sudah dibandingkan dan dipertahankan.'
echo "Backup terbaru: $backup"
echo "Salinan folder lama: $previous"
echo 'Buka https://localdan.web.id/mitramasmotor/absensi/login dan uji login, rekap, serta ekspor.'
echo 'Pemeriksaan HTTP dilakukan langsung ke Apache; akses HTTPS melalui Cloudflare dan mesin fisik tetap perlu diuji.'
