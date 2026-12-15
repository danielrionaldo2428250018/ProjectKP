#!/usr/bin/env bash
# Fixed-target update. Core credentials and existing uploaded files are preserved.
set -Eeuo pipefail
umask 077
[[ ${1:-} == --install && $# == 1 && $EUID == 0 ]] || { echo 'Gunakan: sudo bash scripts/update_features.sh --install'; exit 1; }
stage=$(realpath "$(dirname "${BASH_SOURCE[0]}")/..")
target=/var/www/html/mitramasmotor/absensi
case "$stage" in /home/dan/staging-absensi/*) ;; *) echo 'Ekstrak paket di /home/dan/staging-absensi/ terlebih dahulu.'; exit 1;; esac
[[ -d "$target" && ! -L "$target" && $(realpath "$target") == "$target" && -f "$target/config/local.php" ]] || { echo 'Website produksi baru/config lokal belum ditemukan.'; exit 1; }
for c in php mysqldump tar curl apache2ctl flock sha256sum sudo; do command -v "$c" >/dev/null; done
exec 9>/var/lock/hadir-production-deploy.lock
flock -n 9 || { echo 'Pemasangan lain berjalan.'; exit 1; }
cd "$stage"
sha256sum --quiet -c MANIFEST.sha256
[[ -z $(find "$target" "$stage" -type l -print -quit) ]] || { echo 'Periksa symlink sebelum pemasangan.'; exit 1; }
php -r 'foreach(["mysqli","gd","fileinfo","curl","mbstring"] as $x)if(!extension_loaded($x))throw new RuntimeException("Ekstensi belum aktif: ".$x);$c=require $argv[1];if(($c["DB_NAME"]??"")!=="absensi_toko"||!in_array($c["DB_HOST"]??"",["localhost","127.0.0.1"],true))throw new RuntimeException("Target database salah.");' "$target/config/local.php"
php -r '$c=require $argv[1];if(($c["APP_BASE_PATH"]??"")!=="/mitramasmotor/absensi/"||(int)($c["DB_PORT"]??3306)!==3306)throw new RuntimeException("Path/port produksi tidak sesuai.");foreach($c as $k=>$v){$e=getenv($k);if($e!==false&&(string)$e!==(string)$v)throw new RuntimeException("Environment berbeda untuk ".$k);}if(is_file($argv[2])){$f=require $argv[2];if(!empty($f["EVIDENCE_STORAGE_PATH"])&&$f["EVIDENCE_STORAGE_PATH"]!=="/var/lib/hadir/evidence")throw new RuntimeException("Lokasi bukti khusus perlu pemasangan manual.");}' "$target/config/local.php" "$target/config/features.local.php"
apache2ctl configtest
stamp=$(date +%Y%m%d-%H%M%S)-$(php -r 'echo bin2hex(random_bytes(4));')
backup="/home/dan/backup-absensi/fitur-$stamp"
release="/var/www/.hadir-features-$stamp"
previous="/var/www/.hadir-before-features-$stamp"
[[ ! -e "$backup" && ! -e "$release" && ! -e "$previous" ]]
[[ $(stat -c %d /var/www) == $(stat -c %d "$target") ]]
mkdir -m 700 "$backup" "$release"
cp -a "$target/.htaccess" "$backup/htaccess.original"
success=0; maintenance=0; migration=0; moved=0
probe="feature_probe_$(php -r 'echo bin2hex(random_bytes(12));').php"
finish() {
 result=$?; trap - EXIT
 if [[ $success == 0 ]]; then
  if [[ $moved == 1 && ! -e "$target" && -d "$previous" ]]; then mv -T "$previous" "$target"; fi
  if [[ -f "$target/$probe" ]]; then rm -f -- "$target/$probe"; fi
  if [[ $maintenance == 1 && $migration == 0 ]]; then
   install -o root -g www-data -m 640 "$backup/htaccess.original" "$target/.htaccess"
   echo 'Dibatalkan sebelum migrasi. Website sebelumnya dipulihkan.'
  elif [[ $migration == 1 ]]; then
   echo 'Pemasangan berhenti setelah migrasi dimulai; pemeliharaan tetap aktif. Jangan impor ulang database. Periksa pesan error.'
  fi
  echo "Backup/pemeriksaan: $backup"; [[ $result != 0 ]] || result=1
 fi
 exit "$result"
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
token=$(php -r 'echo bin2hex(random_bytes(32));')
printf 'Host: localdan.web.id\nX-Hadir-Deploy: %s\n' "$token" > "$backup/headers"
gate() {
 printf 'Options -Indexes\nRewriteEngine On\nRewriteCond %%{HTTP:X-Hadir-Deploy} !^%s$\nRewriteRule ^ - [R=503,L]\nErrorDocument 503 "Absensi sedang diperbarui."\n' "$token"
 printf 'RewriteRule ^%s$ - [END]\n' "${probe//./\.}"
 cat "$1"
}
request() { curl --noproxy '*' --connect-timeout 3 --max-time 20 -sS --header "@$backup/headers" -o "$backup/response" -w '%{http_code}' "http://127.0.0.1/mitramasmotor/absensi/$1"; }
gate "$backup/htaccess.original" > "$backup/gate"
install -o root -g www-data -m 640 "$backup/gate" "$target/.htaccess.next"
maintenance=1
mv -f "$target/.htaccess.next" "$target/.htaccess"
[[ $(curl --noproxy '*' -sS --max-time 15 -H 'Host: localdan.web.id' -o /dev/null -w '%{http_code}' http://127.0.0.1/mitramasmotor/absensi/login) == 503 ]]
apache2ctl graceful
echo 'Pemeliharaan aktif. Menunggu permintaan sebelumnya selesai (35 detik)...'
sleep 35
cat > "$target/$probe" <<'PHP'
<?php
header('Content-Type: text/plain');
foreach(['gd','mysqli','curl','mbstring','fileinfo']as$x)if(!extension_loaded($x)){http_response_code(500);exit('Ekstensi Apache belum aktif: '.$x);}
echo 'PHP_READY';
PHP
chown root:www-data "$target/$probe"; chmod 640 "$target/$probe"
[[ $(request "$probe") == 200 ]] && grep -qx 'PHP_READY' "$backup/response" || { echo 'Pemeriksaan ekstensi PHP Apache gagal.'; exit 1; }
rm -f -- "$target/$probe"
cp -a "$target/." "$release/"
cp -a "$backup/htaccess.original" "$release/.htaccess"
tar -czf "$backup/website.tar.gz" -C "$release" .
mysqldump --protocol=SOCKET -u root --single-transaction --routines --triggers absensi_toko > "$backup/absensi_toko.sql"
test -s "$backup/absensi_toko.sql"
grep -q '^-- Dump completed on ' "$backup/absensi_toko.sql"
tar -tzf "$backup/website.tar.gz" >/dev/null
if [[ -d /var/lib/hadir/evidence ]]; then tar -czf "$backup/bukti-privat.tar.gz" -C /var/lib/hadir evidence; fi
php scripts/features_data_check.php save "$target/config/local.php" "$backup/before.json"
while IFS= read -r entry; do
 file=${entry:66}
 case "$file" in config/local.php|config/features.local.php|config/production.php|*..*|/*) echo 'File paket tidak diizinkan.'; exit 1;; esac
 case "$file" in api/*|assets/*|config/*|database/*|pages/*|process/*|scripts/*|index.php|router.php|.htaccess|PANDUAN_FITUR_BARU.md) ;; *) echo 'Isi paket tidak dikenal.'; exit 1;; esac
 mkdir -p "$release/$(dirname "$file")"
 cp -- "$stage/$file" "$release/$file"
done < MANIFEST.sha256
while IFS= read -r -d '' file; do php -l "$file" >/dev/null; done < <(find "$release" -name '*.php' -type f -print0)
chown -R root:www-data "$release"
find "$release" -type d -exec chmod 750 {} +
find "$release" -type f -exec chmod 640 {} +
chown -R www-data:www-data "$release/uploads"
gate "$stage/.htaccess" > "$release/.htaccess"
echo 'Migrasi tambahan tanpa menghapus data lama...'
migration=1
sudo -u www-data php "$release/scripts/migrate_features.php"
php "$stage/scripts/features_data_check.php" verify "$release/config/local.php" "$backup/before.json"
php "$release/scripts/setup_features.php" --initialize
sudo -u www-data php -d upload_max_filesize=5M -d post_max_size=12M "$release/scripts/doctor_features.php"
mv -T "$target" "$previous"; moved=1
mv -T "$release" "$target"
chmod 700 "$previous"
cat > "$target/$probe" <<'PHP'
<?php
require __DIR__.'/config/attendance_policy.php';require_features();
require __DIR__.'/config/evidence_storage.php';evidence_directory();
if(row('SELECT DATABASE() n')['n']!=='absensi_toko')throw new RuntimeException('Database Apache tidak sesuai.');
if(!extension_loaded('gd'))throw new RuntimeException('GD Apache belum aktif.');
session_name('HADIR_FEATURE_CHECK');start_session();$_SESSION['check']=1;session_write_close();
echo 'FEATURES_READY';
PHP
chown root:www-data "$target/$probe"; chmod 640 "$target/$probe"
apache2ctl graceful
sleep 2
[[ $(request "$probe") == 200 ]] && grep -qx 'FEATURES_READY' "$backup/response"
[[ $(request login) == 200 ]] && grep -q '<title>Masuk' "$backup/response"
[[ $(request assets/style.css) == 200 ]]
status=$(request config/features.local.php); [[ $status == 403 || $status == 404 ]]
php "$stage/scripts/features_data_check.php" verify "$target/config/local.php" "$backup/before.json"
rm -f -- "$target/$probe"
install -o root -g www-data -m 640 "$stage/.htaccess" "$target/.htaccess.next"
mv -f "$target/.htaccess.next" "$target/.htaccess"
success=1
echo "Pembaruan selesai. Backup: $backup"
echo "Kode sebelumnya: $previous"
echo 'Uji login, kartu, bukti luar toko, dan rekap melalui HTTPS publik. Gemini diaktifkan terpisah sesuai panduan.'
