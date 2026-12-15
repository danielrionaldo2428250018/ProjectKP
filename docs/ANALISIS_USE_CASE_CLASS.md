# Analisis Use Case & Class Diagram — Sistem Absensi Hadir

Dokumen ini melengkapi dua halaman di [`docs/use-case-class.drawio`](use-case-class.drawio):

1. **Use Case Diagram**
2. **Class Diagram**

Penyusunan mengikuti pedoman pada PPT `IF0074-151106-001-9-5Dn.pptx`:
aktor adalah **peran**, use case berupa **kata kerja + objek**, `«include»` untuk
bagian wajib, `«extend»` untuk perilaku kondisional, class memiliki
**atribut/operasi bertipe dan visibilitas**, serta relasi memakai
**multiplicity** dan **komposisi** di sisi keseluruhan.

## 1. Aktor

| Aktor | Jenis | Peran |
|---|---|---|
| Karyawan | Pengguna | Melihat kehadiran, riwayat, absensi luar toko, estimasi gaji |
| Admin | Pengguna | Mengelola absensi manual, mesin/kartu, hari libur, rekap, ekspor, sinkronisasi |
| Super Admin | Pengguna (spesialisasi Admin) | Mengelola pengguna, aturan kehadiran, persetujuan libur gaji |
| Fingerspot Cloud | Sistem eksternal | Mengirim scan absensi melalui webhook |

Super Admin digambarkan dengan **generalisasi** ke Admin: ia mewarisi semua
use case Admin, lalu menambah use case khusus.

## 2. Kebutuhan (K1–K10)

| Kode | Kebutuhan |
|---|---|
| K1 | Karyawan melihat ringkasan kehadiran hari ini dan status keterlambatan |
| K2 | Karyawan/Admin melihat riwayat absensi beserta keterlambatan |
| K3 | Karyawan melakukan absensi luar toko dengan GPS dan dua foto |
| K4 | Karyawan menghitung estimasi gaji dari kehadiran |
| K5 | Admin mencatat dan mengoreksi absensi manual |
| K6 | Admin mengelola mesin absensi, PIN, dan kartu pengguna |
| K7 | Admin melihat rekap bulanan dan mengekspor laporan |
| K8 | Admin mengelola kalender hari libur |
| K9 | Super Admin mengelola pengguna, aturan kehadiran, dan persetujuan libur gaji |
| K10 | Sistem menerima scan Fingerspot (cloud/LAN) dan mengubahnya menjadi absensi |

## 3. Daftar use case

| Kode | Use case | Aktor | Jenis | Kebutuhan |
|---|---|---|---|---|
| UC1 | Melihat Kehadiran & Riwayat | Karyawan | Dasar | K1, K2 |
| UC2 | Menilai Keterlambatan | — (include) | `«include»` dari UC1, UC12 | K1, K2 |
| UC3 | Melakukan Absensi Luar Toko | Karyawan | Dasar | K3 |
| UC4 | Validasi Waktu & Lokasi | — (include) | `«include»` dari UC3 | K3 |
| UC5 | Menyimpan Bukti Foto | — (include) | `«include»` dari UC3 | K3 |
| UC6 | Menghitung Estimasi Gaji | Karyawan | Dasar | K4 |
| UC7 | Mengelola Absensi Manual | Admin | Dasar | K5 |
| UC8 | Mengelola Mesin & Kartu | Admin | Dasar | K6 |
| UC9 | Memetakan PIN Mesin | — (include) | `«include»` dari UC8 | K6 |
| UC10 | Mengelola Hari Libur | Admin | Dasar | K8 |
| UC11 | Menyetujui Libur Gaji | Super Admin | `«extend»` dari UC10 | K9 |
| UC12 | Melihat Rekap Bulanan | Admin | Dasar | K7 |
| UC13 | Mengekspor Laporan | Admin | `«extend»` dari UC12 | K7 |
| UC14 | Menyinkronkan Scan Mesin | Admin | Dasar | K10 |
| UC15 | Mengelola Pengguna | Super Admin | Dasar | K9 |
| UC16 | Mengatur Aturan Kehadiran | Super Admin | Dasar | K9 |
| UC17 | Menerima Scan Cloud | Fingerspot Cloud | Dasar | K10 |

**Arah panah:** `«include»` dari use case dasar ke bagian wajib; `«extend»` dari
use case tambahan ke use case dasar. Login tidak dijadikan use case yang
di-include ke semua layanan; login adalah **prakondisi** yang ditulis di skenario.

## 4. Skenario contoh — Melakukan Absensi Luar Toko (K3)

| Bagian | Isi |
|---|---|
| Use case | Melakukan Absensi Luar Toko (UC3) |
| Aktor | Karyawan (utama) |
| Prakondisi | Sudah login; fitur luar toko aktif; waktu server 07:55–08:55; belum ada absensi hari ini |
| Alur utama | 1. Karyawan membuka formulir.<br>2. Sistem menampilkan waktu server dan status ketersediaan.<br>3. Karyawan mengambil lokasi GPS.<br>4. Karyawan mengunggah foto selfie dan foto pekerjaan, lalu mengisi keterangan.<br>5. Sistem memvalidasi waktu dan lokasi `«include»` UC4.<br>6. Sistem menyimpan serta memverifikasi dua foto `«include»` UC5.<br>7. Sistem menyimpan absensi HADIR sumber LUAR_TOKO dan bukti.<br>8. Sistem menampilkan bukti absensi. |
| Alur alternatif | 2a. Di luar jendela waktu → sistem menolak.<br>5a. Koordinat/akurasi tidak valid → sistem menolak.<br>6a. Foto bukan JPEG/PNG atau melebihi batas → sistem menolak.<br>7a. Absensi hari ini sudah ada → sistem menolak.<br>7b. `request_id` yang sama dikirim ulang → sistem menampilkan data yang sudah ada. |
| Pascakondisi | Satu baris `absensi` (HADIR, LUAR_TOKO) dan dua baris `attendance_evidence` tersimpan; percobaan perubahan tercatat di audit. |

## 5. Class diagram

Class inti: **Pengguna, Absensi, StatusKehadiran, KartuPengguna, MesinAbsensi,
LogScan, AbsensiLuarToko, BuktiAbsensi, JadwalKerja, HariLibur, Laporan**.
**AuditLog** dan **PercobaanLogin** adalah class pendukung (infrastruktur) dan
tidak dihubungkan ke use case bisnis.

### Relasi dan multiplicity

| Dari | Ke | Jenis | Multiplicity | Alasan |
|---|---|---|---|---|
| Pengguna | Absensi | Asosiasi | 1 — 0..* | Satu pengguna punya banyak absensi; satu absensi milik satu pengguna |
| Pengguna | KartuPengguna | Asosiasi | 1 — 0..* | Satu pengguna dapat dipetakan ke beberapa kartu/mesin |
| MesinAbsensi | KartuPengguna | Asosiasi | 1 — 0..* | Satu mesin menyimpan banyak PIN |
| MesinAbsensi | LogScan | Asosiasi | 1 — 0..* | Satu mesin mengirim banyak log |
| Pengguna | LogScan | Asosiasi | 0..1 — 0..* | Log boleh belum terpetakan ke pengguna |
| StatusKehadiran | Absensi | Asosiasi | 1 — 0..* | Satu status dipakai banyak absensi |
| Absensi | AbsensiLuarToko | **Komposisi** | 1 — 0..1 | Detail luar toko tidak bermakna tanpa absensi induk |
| AbsensiLuarToko | BuktiAbsensi | **Komposisi** | 1 — 2 | Dua foto wajib; foto ikut terhapus bersama detail |
| JadwalKerja | Absensi | Asosiasi | 1 — 0..* | Jadwal dipakai menghitung keterlambatan banyak absensi |
| AuditLog | Pengguna | Asosiasi (logis) | 0..* — 1 | Setiap audit dicatat oleh satu aktor |
| Laporan | Absensi | Asosiasi | 1 — 0..* | Laporan merangkum banyak absensi |
| Pengguna | JadwalKerja | Asosiasi (logis) | 1 — 0..* | Super Admin membuat jadwal |
| HariLibur | Absensi | Asosiasi (logis) | 1 — 0..* | Kalender menentukan hari kerja/libur |

**Komposisi** dipilih untuk `Absensi ◆— AbsensiLuarToko` dan
`AbsensiLuarToko ◆— BuktiAbsensi` karena di database relasinya memakai
`FOREIGN KEY ... ON DELETE CASCADE`: bagian tidak hidup tanpa keseluruhan.
Relasi lain memakai asosiasi karena setiap objek punya siklus hidup sendiri.

### Atribut dan operasi

- Visibilitas: `-` private untuk atribut, `+` public untuk operasi.
- Tipe data ditulis setelah titik dua, mis. `- tanggal : Date`.
- Operasi yang mendukung use case: `hitungKeterlambatan()`, `catat()`,
  `koreksi()`, `petakan()`, `sinkronkan()`, `proses()`, `simpan()`,
  `rekapBulanan()`, `ekspor()`, `hitungGaji()`.
- `StatusKehadiran` dimodelkan sebagai class lookup (HADIR/IZIN/SAKIT/ALPA);
  di database aktual berupa enum `absensi.status`.
- `Pengguna.peran` menyimpan KARYAWAN/ADMIN/SUPER_ADMIN; aktor tetap dipisah
  di use case karena aktor adalah peran, bukan class data.

## 6. Traceability matrix

| Kebutuhan | Use case | Class | Operasi pendukung |
|---|---|---|---|
| K1 | UC1, UC2 | Pengguna, Absensi, JadwalKerja | `lihatRiwayat()`, `hitungKeterlambatan()` |
| K2 | UC1, UC2, UC12 | Absensi, JadwalKerja, Laporan | `hitungKeterlambatan()`, `rekapBulanan()` |
| K3 | UC3, UC4, UC5 | AbsensiLuarToko, BuktiAbsensi, Absensi | `validasiWaktu()`, `simpan()`, `simpan(f)` |
| K4 | UC6 | Pengguna, Absensi, JadwalKerja, HariLibur | `hitungGaji()` |
| K5 | UC7 | Absensi | `catat()`, `koreksi()` |
| K6 | UC8, UC9 | MesinAbsensi, KartuPengguna, LogScan | `petakan()`, `lepas()`, `sinkronkan()` |
| K7 | UC12, UC13 | Laporan, Absensi | `rekapBulanan()`, `ekspor()` |
| K8 | UC10 | HariLibur | `cekLibur()` |
| K9 | UC11, UC15, UC16 | Pengguna, JadwalKerja, HariLibur | `aturPeran()`, `hitungBatas()`, `setujuiGaji()` |
| K10 | UC14, UC17 | MesinAbsensi, LogScan, Absensi | `sinkronkan()`, `proses()`, `cekDuplikat()` |

## 7. Catatan desain

- Class diagram ini **konseptual**; tabel fisik aktual tetap 11 tabel
  (`users`, `absensi`, `devices`, dst.) dengan 9 foreign key. Pemetaannya ada di
  [`docs/RELASI_TABEL.md`](RELASI_TABEL.md).
- `Laporan` tidak disimpan sebagai tabel; ia dihasilkan dari query `absensi`.
- `AuditLog` dan `PercobaanLogin` adalah class pendukung, bukan domain bisnis.
- Tidak ada use case “Login” yang di-include ke semua layanan; login adalah
  prakondisi, sesuai pedoman “kesalahan umum” pada PPT.
