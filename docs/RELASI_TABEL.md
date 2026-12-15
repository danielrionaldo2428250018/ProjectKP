# Relasi Tabel Sistem Hadir

Dokumen ini menjelaskan hubungan antar tabel pada database `absensi_toko`.
Relasi **diterapkan** sebagai foreign key di database; relasi **logis** hanya
ditautkan oleh aplikasi dan sengaja tidak dipaksakan agar riwayat tetap utuh.

## 1. Daftar tabel

| Tabel | Fungsi | Kunci utama |
|---|---|---|
| `users` | Akun karyawan, admin, super admin | `id`; `username` unik |
| `absensi` | Satu catatan kehadiran per pengguna per tanggal | `id`; unik `(user_id, tanggal)` |
| `devices` | Mesin Fingerspot terdaftar | `id`; `serial_number` unik |
| `device_users` | Pemetaan PIN mesin ke akun pengguna | `id`; unik `(device_id, pin)` |
| `attendance_logs` | Log mentah setiap scan dari mesin | `id`; `event_hash` unik |
| `attendance_outside` | Detail absensi luar toko (GPS, keterangan) | `id`; `attendance_id` unik |
| `attendance_evidence` | Foto bukti absensi luar toko | `id`; unik `(outside_id, kind)` |
| `work_schedules` | Jadwal masuk kerja + toleransi | `id`; `effective_from` unik |
| `hari_libur` | Kalender hari libur / hari kerja | `id`; `tanggal` unik |
| `audit_logs` | Jejak tindakan admin | `id` |
| `login_attempts` | Pembatas percobaan login | `attempt_key` |

## 2. ERD

```mermaid
erDiagram
    users ||--o{ absensi : "memiliki"
    users ||--o{ device_users : "dipetakan"
    devices ||--o{ device_users : "menyimpan PIN"
    devices ||--o{ attendance_logs : "mengirim scan"
    users ||--o{ attendance_logs : "memiliki scan"
    absensi ||--o| attendance_outside : "bukti luar toko"
    users ||--o{ attendance_outside : "mengajukan"
    attendance_outside ||--o{ attendance_evidence : "foto bukti"
    attendance_logs ||--o| absensi : "scan masuk terpilih"
    users ||--o{ work_schedules : "membuat (logis)"
    users ||--o{ audit_logs : "aktor (logis)"
    users ||--o{ hari_libur : "menyetujui (logis)"

    users {
        int id PK
        varchar username UK
        varchar password
        enum role
        tinyint is_active
    }
    absensi {
        int id PK
        int user_id FK
        date tanggal
        enum status
        time jam_masuk
        time jam_pulang
        bigint masuk_log_id FK
    }
    devices {
        int id PK
        varchar serial_number UK
        tinyint active
    }
    device_users {
        int id PK
        int device_id FK
        int user_id FK
        varchar pin
    }
    attendance_logs {
        bigint id PK
        int device_id FK
        int user_id FK
        datetime scanned_at
        char event_hash UK
    }
    attendance_outside {
        bigint id PK
        int attendance_id FK
        int user_id FK
        char request_id UK
    }
    attendance_evidence {
        bigint id PK
        bigint outside_id FK
        varchar kind
        char file_key UK
    }
```

## 3. Relasi yang diterapkan (foreign key)

| # | Dari | Ke | Kardinalitas | ON DELETE | Nama constraint |
|---|---|---|---|---|---|
| 1 | `absensi.user_id` | `users.id` | N : 1 | RESTRICT | `fk_absensi_user` |
| 2 | `absensi.masuk_log_id` | `attendance_logs.id` | 0..1 : 1 | SET NULL | `fk_absensi_log` |
| 3 | `device_users.device_id` | `devices.id` | N : 1 | RESTRICT | `fk_device_users_device` |
| 4 | `device_users.user_id` | `users.id` | N : 1 | RESTRICT | `fk_device_users_user` |
| 5 | `attendance_logs.device_id` | `devices.id` | N : 1 | RESTRICT | `fk_logs_device` |
| 6 | `attendance_logs.user_id` | `users.id` | N : 1 | SET NULL | `fk_logs_user` |
| 7 | `attendance_outside.attendance_id` | `absensi.id` | 1 : 1 | CASCADE | `fk_outside_attendance` |
| 8 | `attendance_outside.user_id` | `users.id` | N : 1 | RESTRICT | `fk_outside_user` |
| 9 | `attendance_evidence.outside_id` | `attendance_outside.id` | N : 1 | CASCADE | `fk_evidence_outside` |

Semua memakai `ON UPDATE CASCADE` karena ID tidak pernah berubah.

**Arti aksi hapus**

- `RESTRICT` — pengguna/tabel induk tidak bisa dihapus selama masih punya data turunan.
  Ini melindungi riwayat absensi, pemetaan kartu, dan bukti luar toko.
- `SET NULL` — baris turunan tetap ada, tetapi referensinya dikosongkan
  (dipakai untuk `attendance_logs.user_id` dan `absensi.masuk_log_id`).
- `CASCADE` — menghapus `absensi` ikut menghapus `attendance_outside` dan
  `attendance_evidence`; menghapus `attendance_outside` ikut menghapus fotonya.

## 4. Relasi logis (tidak dipaksakan)

| Kolom | Mengacu ke | Alasan |
|---|---|---|
| `audit_logs.actor_id` | `users.id` | Audit harus tetap ada meskipun akun dihapus. |
| `work_schedules.created_by` | `users.id` | Jadwal kerja harus tetap berlaku meskipun pembuatnya dihapus. |
| `hari_libur.payroll_approved_by` | `users.id` | Jejak persetujuan gaji tidak boleh hilang. |

`login_attempts` dan `hari_libur` berdiri sendiri (tidak punya foreign key).

## 5. Menerapkan ke database

Selalu cadangkan database terlebih dahulu.

```bash
# 1. Periksa tanpa mengubah apa pun
php scripts/migrate_relations.php

# 2. Terapkan relasi yang aman
php scripts/migrate_relations.php --apply

# 3. Cetak SQL untuk diperiksa manual / phpMyAdmin
php scripts/migrate_relations.php --print-sql
```

Script akan:

1. melewati relasi yang sudah ada,
2. menghitung baris yatim untuk setiap relasi,
3. **menolak** relasi yang masih memiliki baris yatim (tidak menghapus data),
4. menambahkan foreign key satu per satu dan melaporkan hasilnya.

Jika ada baris yatim, perbaiki dulu. Contoh pemeriksaan:

```sql
SELECT a.id, a.user_id
FROM absensi a
LEFT JOIN users u ON u.id = a.user_id
WHERE u.id IS NULL;
```

Baris seperti ini bisa berasal dari impor lama atau penghapusan manual. Pilih
tindakan yang sesuai: hubungkan ke pengguna yang benar, atau hapus baris yatim
setelah dicadangkan. Script tidak pernah menghapus data otomatis.

## 6. Instalasi baru

`database/schema.sql` dan `database/features.sql` sudah memuat sebagian besar
foreign key untuk instalasi baru. Jalankan tetap:

```bash
php scripts/migrate_relations.php --apply
```

untuk menambahkan `fk_absensi_log` dan memastikan seluruh relasi ada.

## 7. Contoh query relasi

```sql
-- Riwayat lengkap dengan nama pengguna dan perangkat
SELECT a.tanggal, u.nama, a.status, a.jam_masuk, l.scanned_at, d.nama AS mesin
FROM absensi a
JOIN users u ON u.id = a.user_id
LEFT JOIN attendance_logs l ON l.id = a.masuk_log_id
LEFT JOIN devices d ON d.id = l.device_id
WHERE a.tanggal BETWEEN ? AND ?
ORDER BY a.tanggal DESC, u.nama;

-- Bukti luar toko beserta foto
SELECT o.id, u.nama, o.attendance_date, o.latitude, o.longitude,
       e.kind, e.file_key
FROM attendance_outside o
JOIN users u ON u.id = o.user_id
JOIN attendance_evidence e ON e.outside_id = o.id
WHERE o.id = ?;
```

## 8. Indeks pendukung

Foreign key membutuhkan indeks pada kolom anak. Indeks yang sudah tersedia:

- `absensi`: unik `(user_id, tanggal)`
- `device_users`: unik `(device_id, pin)`, indeks `(user_id)`
- `attendance_logs`: `(device_id, pin, processed_at)`, `(user_id, scanned_at)`
- `attendance_outside`: unik `(attendance_id)`, unik `(user_id, attendance_date)`
- `attendance_evidence`: unik `(outside_id, kind)`
- `absensi.masuk_log_id`: indeks dibuat otomatis oleh MySQL saat foreign key ditambahkan.
