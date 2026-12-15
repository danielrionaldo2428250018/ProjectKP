<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../config/turnstile.php';
if(!turnstile_ready()){
    fwrite(STDERR,"[FAIL] Periksa ekstensi curl, Site Key, Secret Key, dan TURNSTILE_HOSTNAME (nama domain saja). Kunci pengujian tidak boleh digunakan.\n");
    exit(1);
}
echo "[OK] Konfigurasi Turnstile tersedia; nilai kunci tidak ditampilkan.\n";
echo turnstile_enabled()?"[OK] Verifikasi login aktif.\n":"[INFO] Verifikasi belum aktif; TURNSTILE_ENABLED masih 0.\n";
echo "Pemeriksaan ini tidak menghubungi Cloudflare. Validitas pasangan kunci dan domain harus diuji melalui login di browser.\n";
