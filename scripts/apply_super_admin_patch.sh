#!/usr/bin/env bash
# Apply only the attendance-role/cache patch to the already deployed PC-Server.
set -Eeuo pipefail
umask 077
[[ ${1:-} == --apply && $# -eq 1 ]] || { echo 'Penggunaan: sudo bash apply_update.sh --apply'; exit 1; }
[[ $EUID -eq 0 && $(uname -s) == Linux ]] || { echo 'Jalankan dengan sudo di PC-Server Linux.'; exit 1; }
patch_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
target=/var/www/html/mitramasmotor/absensi
[[ -d "$target" && ! -L "$target" && $(realpath "$target") == "$target" && -f "$target/config/local.php" ]] || { echo 'Website versi baru belum ditemukan pada lokasi produksi.'; exit 1; }
files=(config/app.php config/fingerspot.php pages/login.php pages/layout_top.php pages/absensi.php pages/riwayat.php pages/devices.php process/absensi_process.php process/device_process.php)
exec 9>/var/lock/hadir-production-deploy.lock
flock -n 9 || { echo 'Pembaruan lain sedang berjalan.'; exit 1; }
cd "$patch_dir"
sha256sum -c manifest.sha256
for file in "${files[@]}"; do
  [[ -f "$file" && ! -L "$file" && -f "$target/$file" && ! -L "$target/$file" ]] || { echo "Berkas tidak sesuai: $file"; exit 1; }
  [[ $(realpath "$target/$(dirname "$file")") == "$target/$(dirname "$file")" ]] || { echo 'Folder tujuan berupa symlink.'; exit 1; }
  php -l "$file"
done
apache2ctl configtest
backup="/home/dan/backup-absensi/super-admin-$(date +%Y%m%d-%H%M%S)-$(php -r 'echo bin2hex(random_bytes(3));')"
mkdir -m 700 "$backup"
for file in "${files[@]}"; do
  mkdir -p "$backup/files/$(dirname "$file")"
  cp -p "$target/$file" "$backup/files/$file"
done
tar -czf "$backup/kode-sebelum-pembaruan.tar.gz" -C "$backup/files" .
started=0
done_ok=0
finish_patch() {
  code=$?
  trap - EXIT
  if [[ $done_ok -eq 0 && $started -eq 1 ]]; then
    echo 'Pembaruan gagal; mencoba mengembalikan file kode sebelumnya.'
    restored=1
    for ((i=${#files[@]}-1;i>=0;i--)); do
      file=${files[$i]}
      temp="$target/$(dirname "$file")/.ht-role-patch-$(basename "$file")"
      if ! { install -o root -g www-data -m 640 "$backup/files/$file" "$temp" && mv -f "$temp" "$target/$file"; }; then restored=0; fi
    done
    if ! apache2ctl graceful; then restored=0; fi
    [[ $restored -eq 1 ]] && echo 'Kode sebelumnya berhasil dipulihkan.' || echo 'Pemulihan perlu diperiksa administrator.'
    [[ $code -ne 0 ]] || code=1
  fi
  echo "Backup kode: $backup"
  exit "$code"
}
trap finish_patch EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
started=1
for file in "${files[@]}"; do
  temp="$target/$(dirname "$file")/.ht-role-patch-$(basename "$file")"
  install -o root -g www-data -m 640 "$file" "$temp"
  mv -f "$temp" "$target/$file"
done
apache2ctl graceful
chown -R "dan:$(id -gn dan)" "$backup"
done_ok=1
echo 'PEMBARUAN SELESAI. Super Admin dikeluarkan dari peserta absensi; hak pengelolaan tetap tersedia.'
echo 'Script ini tidak mengubah atau menghapus data database dan tidak mengganti config/local.php.'
echo 'Muat ulang website dengan Ctrl+F5, lalu periksa Input manual, Riwayat absensi, serta Mesin & kartu.'
