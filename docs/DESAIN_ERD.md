# ERD Sistem Hadir — Disesuaikan dengan Sistem

Desain awal 7 tabel (Pengguna, Absensi Manual, Status, Kartu Pengguna, Mesin
Absensi, Hari Libur, Jenis Hari) sudah **disesuaikan dengan sistem yang
berjalan**: **11 tabel fisik + 2 lookup logis**, **9 foreign key**, dan
**3 relasi logis**.

Tidak ada perubahan database pada langkah ini. Skema aktif tetap memakai
[`database/schema.sql`](../database/schema.sql),
[`database/features.sql`](../database/features.sql), dan
[`database/relations.sql`](../database/relations.sql).

## Dari desain awal ke sistem

| Desain awal | Tabel sistem | Penyesuaian |
|---|---|---|
| Pengguna | `users` | Ditambah `nama`, `is_active`, `foto`. |
| Absensi Manual | `absensi` | Menampung manual dan mesin; ditambah jam masuk/pulang, sumber, `masuk_log_id`. |
| Status | enum `absensi.status` | HADIR/IZIN/SAKIT/ALPA; tidak dibuat tabel fisik. |
| Kartu Pengguna | `device_users` | Ditambah `device_id`, `user_id`, PIN, nomor kartu. |
| Mesin Absensi | `devices` | Ditambah mode, status aktif, waktu sinkronisasi. |
| Hari Libur | `hari_libur` | Ditambah persetujuan libur untuk estimasi gaji. |
| Jenis Hari | `hari_libur.status` | Nilai `libur`/`aktif`; tidak dibuat tabel fisik. |
| — | `attendance_logs` | Log mentah scan mesin. |
| — | `attendance_outside` | Detail absensi luar toko (GPS, keterangan). |
| — | `attendance_evidence` | Foto selfie dan foto pekerjaan. |
| — | `work_schedules` | Jadwal masuk dan toleransi keterlambatan. |
| — | `audit_logs` | Jejak tindakan admin. |
| — | `login_attempts` | Pembatas percobaan login. |

## ERD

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
```

## Foreign key

| # | Dari | Ke | ON DELETE | Constraint |
|---|---|---|---|---|
| 1 | `absensi.user_id` | `users.id` | RESTRICT | `fk_absensi_user` |
| 2 | `absensi.masuk_log_id` | `attendance_logs.id` | SET NULL | `fk_absensi_log` |
| 3 | `device_users.device_id` | `devices.id` | RESTRICT | `fk_device_users_device` |
| 4 | `device_users.user_id` | `users.id` | RESTRICT | `fk_device_users_user` |
| 5 | `attendance_logs.device_id` | `devices.id` | RESTRICT | `fk_logs_device` |
| 6 | `attendance_logs.user_id` | `users.id` | SET NULL | `fk_logs_user` |
| 7 | `attendance_outside.attendance_id` | `absensi.id` | CASCADE | `fk_outside_attendance` |
| 8 | `attendance_outside.user_id` | `users.id` | RESTRICT | `fk_outside_user` |
| 9 | `attendance_evidence.outside_id` | `attendance_outside.id` | CASCADE | `fk_evidence_outside` |

Semua memakai `ON UPDATE CASCADE`.

**Relasi logis** (tidak dipaksakan agar audit/jadwal tidak hilang saat akun
dihapus): `audit_logs.actor_id`, `work_schedules.created_by`,
`hari_libur.payroll_approved_by`.

**Lookup logis**:

- `absensi.status` → HADIR, IZIN, SAKIT, ALPA.
- `hari_libur.status` → libur, aktif.

## Kolom tampilan

Desain awal menampilkan `Nama Pengguna`, `Nama Mesin`, `Status`, dan `Jenis Hari`
di beberapa tabel. Di sistem, kolom tersebut diambil lewat join, bukan
diduplikasi:

- `absensi` + `users` + status → nama dan label status.
- `device_users` + `devices` + `users` → nama mesin dan nama pengguna.
- `hari_libur` + status → label jenis hari.

Contoh:

```sql
SELECT a.tanggal, u.nama, a.status, a.jam_masuk, l.scanned_at, d.nama AS mesin
FROM absensi a
JOIN users u ON u.id = a.user_id
LEFT JOIN attendance_logs l ON l.id = a.masuk_log_id
LEFT JOIN devices d ON d.id = l.device_id
WHERE a.tanggal BETWEEN ? AND ?;
```

## Catatan

- Skema 7 tabel murni masih tersedia sebagai desain konseptual di
  [`database/desain_absensi.sql`](../database/desain_absensi.sql); file itu
  **bukan** skema aplikasi aktif.
- File draw.io: [`docs/erd-sistem.drawio`](erd-sistem.drawio) — dua halaman:
  **Desain 7 Tabel** (seperti gambar) dan **Sistem Lengkap** (11 tabel fisik +
  2 lookup).
- Detail relasi skema aktual ada di
  [`docs/RELASI_TABEL.md`](RELASI_TABEL.md).
- Visual lengkap ada di [`storage/desain-erd.html`](../storage/desain-erd.html).
