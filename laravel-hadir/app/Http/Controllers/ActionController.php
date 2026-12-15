<?php

namespace App\Http\Controllers;

use DateTimeImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use mysqli_sql_exception;
use RuntimeException;
use Throwable;

class ActionController extends Controller
{
    public function absensi_process(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);
        require_post();

        $uid = (int) ($_POST['user_id'] ?? 0);
        $date = (string) ($_POST['tanggal'] ?? '');
        $status = (string) ($_POST['status'] ?? '');
        $note = trim((string) ($_POST['catatan'] ?? ''));
        if (! valid_date($date) || ! in_array($status, ['HADIR', 'IZIN', 'SAKIT', 'ALPA'], true) || mb_strlen($note) > 255) {
            fail_form('Periksa tanggal, status, dan keterangan.', 'absensi');
        }
        $conn->begin_transaction();
        try {
            $user = row('SELECT * FROM users WHERE id=? FOR UPDATE', [$uid]);
            if (! $user || ! attendance_eligible($user, $date)) {
                throw new InvalidArgumentException('Pilih pengguna aktif yang mengikuti absensi, bukan Super Admin.');
            }
            db("INSERT INTO absensi(user_id,tanggal,status,catatan,sumber) VALUES(?,?,?,?,'MANUAL')", [$uid, $date, $status, $note]);
            $attendanceId = $conn->insert_id;
            if (features_ready()) {
                db("UPDATE absensi SET sumber_masuk='MANUAL',recorded_at=NOW() WHERE id=?", [$attendanceId]);
            }
            db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)', [(int) $_SESSION['id'], 'attendance_create', json_encode(['user_id' => $uid, 'date' => $date, 'status' => $status])]);
            $conn->commit();
        } catch (Throwable $error) {
            if ($error instanceof HttpResponseException) {
                throw $error;
            }$conn->rollback();
            if ($error instanceof InvalidArgumentException) {
                fail_form($error->getMessage(), 'absensi');
            }if ($error instanceof mysqli_sql_exception && $error->getCode() === 1062) {
                fail_form('Absensi sudah ada. Gunakan Koreksi di riwayat.', 'riwayat?dari='.$date);
            }throw $error;
        }
        flash('Absensi berhasil disimpan.');
        hadir_redirect('riwayat?dari='.$date);
    }

    public function absensi_delete_process(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['SUPER_ADMIN']);
        require_post();
        $id = (int) ($_POST['id'] ?? 0);
        $conn->begin_transaction();
        try {
            $owner = row('SELECT user_id FROM absensi WHERE id=?', [$id]);
            if ($owner) {
                row('SELECT id FROM users WHERE id=? FOR UPDATE', [(int) $owner['user_id']]);
            }
            $a = row('SELECT * FROM absensi WHERE id=? FOR UPDATE', [$id]);
            if (! $a || $a['sumber'] !== 'MANUAL' || $a['jam_masuk'] || $a['jam_pulang'] || row('SELECT id FROM attendance_logs WHERE user_id=? AND scanned_at>=? AND scanned_at<? LIMIT 1', [(int) $a['user_id'], $a['tanggal'].' 00:00:00', (new DateTimeImmutable($a['tanggal']))->modify('+1 day')->format('Y-m-d 00:00:00')])) {
                $conn->rollback();
                fail_form('Hanya catatan manual tanpa log mesin yang dapat dihapus. Gunakan Koreksi untuk data mesin.', 'riwayat');
            }
            db('DELETE FROM absensi WHERE id=?', [$id]);
            db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)', [(int) $_SESSION['id'], 'attendance_delete', json_encode($a)]);
            $conn->commit();
        } catch (Throwable $error) {
            if ($error instanceof HttpResponseException) {
                throw $error;
            }$conn->rollback();
            throw $error;
        }
        flash('Catatan manual dihapus.');
        hadir_redirect('riwayat?dari='.$a['tanggal']);
    }

    public function edit_absensi_process(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);
        require_post();
        $id = (int) ($_POST['id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        $note = trim((string) ($_POST['catatan'] ?? ''));
        if (! in_array($status, ['HADIR', 'IZIN', 'SAKIT', 'ALPA'], true) || $note === '' || mb_strlen($note) > 255) {
            fail_form('Isi status dan alasan koreksi (maksimal 255 karakter).', 'edit_absensi?id='.$id);
        }
        $conn->begin_transaction();
        try {
            $owner = row('SELECT user_id FROM absensi WHERE id=?', [$id]);
            if ($owner) {
                row('SELECT id FROM users WHERE id=? FOR UPDATE', [(int) $owner['user_id']]);
            }
            $before = row('SELECT * FROM absensi WHERE id=? FOR UPDATE', [$id]);
            if (! $before) {
                $conn->rollback();
                fail_form('Catatan tidak ditemukan.', 'riwayat');
            }
            db("UPDATE absensi SET status=?,catatan=?,sumber='MANUAL' WHERE id=?", [$status, $note, $id]);
            db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)', [(int) $_SESSION['id'], 'attendance_correct', json_encode(['before' => $before, 'status' => $status, 'note' => $note])]);
            $conn->commit();
        } catch (Throwable $error) {
            if ($error instanceof HttpResponseException) {
                throw $error;
            }$conn->rollback();
            throw $error;
        }
        flash('Koreksi disimpan; waktu scan asli tetap dipertahankan.');
        hadir_redirect('riwayat?dari='.$before['tanggal']);
    }

    public function device_process(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);
        require_post();

        $action = (string) ($_POST['action'] ?? '');
        try {
            if ($action === 'add') {
                require_role(['SUPER_ADMIN']);
                $name = trim((string) ($_POST['nama'] ?? ''));
                $serial = trim((string) ($_POST['serial_number'] ?? ''));
                $mode = (string) ($_POST['mode'] ?? '');
                if ($name === '' || mb_strlen($name) > 120 || ! preg_match('/^[A-Za-z0-9._-]{1,100}$/D', $serial) || ! in_array($mode, ['status', 'first_last'], true)) {
                    throw new InvalidArgumentException('Isi nama mesin, SN, dan mode dengan benar.');
                }
                db('INSERT INTO devices(nama,serial_number,mode) VALUES(?,?,?)', [$name, $serial, $mode]);
                flash('Perangkat ditambahkan. Lanjutkan dengan pemetaan PIN dan tes koneksi.');
            } elseif ($action === 'map') {
                $did = (int) ($_POST['device_id'] ?? 0);
                $uid = (int) ($_POST['user_id'] ?? 0);
                $pin = trim((string) ($_POST['pin'] ?? ''));
                $card = trim((string) ($_POST['card_number'] ?? ''));
                if (! preg_match('/^[0-9]{1,22}$/D', $pin) || mb_strlen($card) > 40) {
                    throw new InvalidArgumentException('PIN harus 1–22 digit. Nomor kartu maksimal 40 karakter.');
                }
                $conn->begin_transaction();
                try {
                    $lockedDevice = row('SELECT id FROM devices WHERE id=? FOR UPDATE', [$did]);
                    $lockedUser = row("SELECT * FROM users WHERE id=? AND role <> 'SUPER_ADMIN' FOR UPDATE", [$uid]);
                    if (! $lockedDevice || ! $lockedUser || (int) ($lockedUser['is_active'] ?? 1) !== 1) {
                        throw new InvalidArgumentException('Pilih mesin dan pengguna aktif yang mengikuti absensi. Super Admin tidak dapat dipetakan ke kartu absensi.');
                    }
                    $existing = row('SELECT user_id FROM device_users WHERE device_id=? AND pin=?', [$did, $pin]);
                    if ($existing && (int) $existing['user_id'] !== $uid) {
                        throw new InvalidArgumentException('PIN sudah dimiliki pengguna lain. Gunakan PIN baru pada mesin untuk pergantian pemilik kartu agar riwayat tidak tertukar.');
                    }
                    db('INSERT INTO device_users(device_id,pin,user_id,card_number) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE card_number=VALUES(card_number)', [$did, $pin, $uid, $card]);
                    db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)', [(int) $_SESSION['id'], 'device_mapping', json_encode(['device' => $did, 'pin' => $pin, 'user' => $uid])]);
                    $conn->commit();
                } catch (Throwable $error) {
                    if ($error instanceof HttpResponseException) {
                        throw $error;
                    }$conn->rollback();
                    throw $error;
                }
                flash('Pemetaan tersimpan. Klik Proses ulang jika ada scan yang menunggu.');
            } elseif ($action === 'replay') {
                $eligible = features_ready() ? ' AND u.is_active=1 AND (u.employment_start IS NULL OR DATE(l.scanned_at)>=u.employment_start) AND (u.employment_end IS NULL OR DATE(l.scanned_at)<=u.employment_end)' : '';
                $pending = rows("SELECT l.id,l.device_id FROM attendance_logs l JOIN device_users m ON m.device_id=l.device_id AND m.pin=l.pin JOIN devices d ON d.id=l.device_id JOIN users u ON u.id=m.user_id WHERE l.processed_at IS NULL AND d.active=1 AND u.role<>'SUPER_ADMIN'".$eligible.' ORDER BY l.id LIMIT 500');
                $done = 0;
                foreach ($pending as $p) {
                    $conn->begin_transaction();
                    try {
                        $device = row('SELECT * FROM devices WHERE id=? FOR UPDATE', [(int) $p['device_id']]);
                        $log = row('SELECT * FROM attendance_logs WHERE id=? FOR UPDATE', [(int) $p['id']]);
                        if ($device['active'] && ! $log['processed_at'] && apply_scan($log, $device)) {
                            $done++;
                        }
                        $conn->commit();
                    } catch (Throwable $error) {
                        if ($error instanceof HttpResponseException) {
                            throw $error;
                        }$conn->rollback();
                        throw $error;
                    }
                }
                flash($done.' scan diproses. Jika masih ada antrean, klik Proses ulang kembali (maksimal 500 per proses).');
            } elseif (in_array($action, ['check', 'sync', 'toggle'], true)) {
                $device = row('SELECT * FROM devices WHERE id=?', [(int) ($_POST['id'] ?? 0)]);
                if (! $device) {
                    throw new InvalidArgumentException('Perangkat tidak ditemukan.');
                }
                if ($action === 'toggle') {
                    require_role(['SUPER_ADMIN']);
                    db('UPDATE devices SET active=1-active WHERE id=?', [(int) $device['id']]);
                    flash('Status perangkat diperbarui.');
                } else {
                    if (! $device['active']) {
                        throw new InvalidArgumentException('Aktifkan perangkat terlebih dahulu.');
                    }
                    if (cloud_enabled()) {
                        if ($action === 'sync') {
                            throw new InvalidArgumentException('Mode cloud menerima scan otomatis melalui webhook. Penarikan arsip cloud belum tersedia.');
                        }
                        cloud_device_info($device['serial_number']);
                        flash('Cloud ID terkonfirmasi oleh API Fingerspot. Ini belum membuktikan mesin sedang online; uji kartu dan periksa kiriman webhook.');
                    } elseif ($action === 'check') {
                        easylink_request('/dev/info', $device['serial_number']);
                        flash('EasyLink berhasil membaca informasi mesin. Lanjutkan uji scan kartu.');
                    } else {
                        $stats = sync_lan_device($device);
                        flash("Diterima {$stats['received']} scan: {$stats['processed']} baru diproses, {$stats['duplicate']} duplikat, {$stats['pending']} menunggu pemetaan.");
                    }
                }
            } else {
                throw new InvalidArgumentException('Tindakan tidak dikenal.');
            }
        } catch (mysqli_sql_exception $error) {
            if ($error->getCode() === 1062) {
                fail_form('SN atau PIN sudah terdaftar. Periksa data yang ada.', 'devices');
            }throw $error;
        } catch (RuntimeException|InvalidArgumentException $error) {
            fail_form($error->getMessage(), 'devices');
        }
        hadir_redirect('devices');
    }

    public function attendance_settings_process(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['SUPER_ADMIN']);
        require_post();
        require_features();
        $destination = ($_POST['return_to'] ?? '') === 'users' ? 'users' : 'pengaturan_absensi';
        try {
            $conn->begin_transaction();
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'person') {
                $id = (int) ($_POST['id'] ?? 0);
                $active = (string) ($_POST['is_active'] ?? '');
                $required = (string) ($_POST['attendance_required'] ?? '');
                $start = (string) ($_POST['employment_start'] ?? '');
                $end = (string) ($_POST['employment_end'] ?? '');
                if (! in_array($active, ['0', '1'], true) || ! in_array($required, ['', '0', '1'], true) || ($start !== '' && ! valid_date($start)) || ($end !== '' && ! valid_date($end)) || ($start !== '' && $end !== '' && $start > $end)) {
                    throw new InvalidArgumentException('Periksa status dan tanggal masa kerja.');
                }
                $before = row("SELECT id,is_active,attendance_required,employment_start,employment_end FROM users WHERE id=? AND role<>'SUPER_ADMIN' FOR UPDATE", [$id]);
                if (! $before) {
                    throw new InvalidArgumentException('Pengguna tidak ditemukan.');
                }
                db('UPDATE users SET is_active=?,attendance_required=?,employment_start=?,employment_end=? WHERE id=?', [(int) $active, $required === '' ? null : (int) $required, $start ?: null, $end ?: null, $id]);
                $details = ['before' => $before, 'after' => ['is_active' => $active, 'attendance_required' => $required, 'employment_start' => $start, 'employment_end' => $end]];
            } elseif ($action === 'account_status') {
                $id = (int) ($_POST['id'] ?? 0);
                $active = (string) ($_POST['is_active'] ?? '');
                if (! in_array($active, ['0', '1'], true)) {
                    throw new InvalidArgumentException('Status akun tidak valid.');
                }
                $before = row("SELECT id,is_active FROM users WHERE id=? AND role<>'SUPER_ADMIN' FOR UPDATE", [$id]);
                if (! $before) {
                    throw new InvalidArgumentException('Pengguna tidak ditemukan atau status Super Admin tidak dapat diubah.');
                }
                db('UPDATE users SET is_active=? WHERE id=?', [(int) $active, $id]);
                $details = ['action' => $action, 'before' => $before, 'after' => ['is_active' => (int) $active]];
            } elseif (in_array($action, ['schedule', 'schedule_update', 'schedule_delete'], true)) {
                $before = null;
                if ($action !== 'schedule') {
                    $before = row('SELECT * FROM work_schedules WHERE id=? FOR UPDATE', [(int) ($_POST['id'] ?? 0)]);
                    if (! $before) {
                        throw new InvalidArgumentException('Jadwal tidak ditemukan. Muat ulang halaman.');
                    }
                }
                if ($action === 'schedule_delete') {
                    db('DELETE FROM work_schedules WHERE id=?', [(int) $before['id']]);
                    $details = ['action' => $action, 'before' => $before];
                } else {
                    $from = (string) ($_POST['effective_from'] ?? '');
                    $time = (string) ($_POST['starts_at'] ?? '');
                    $grace = filter_var($_POST['grace_minutes'] ?? null, FILTER_VALIDATE_INT);
                    if (! valid_date($from) || ($action === 'schedule' && $from < date('Y-m-d')) || ! preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $time) || $grace === false || $grace === null || $grace < 0 || $grace > 120) {
                        throw new InvalidArgumentException('Periksa tanggal, jam masuk, dan toleransi 0–120 menit. Jadwal baru mulai hari ini atau setelahnya.');
                    }
                    if ($action === 'schedule') {
                        db('INSERT INTO work_schedules(effective_from,starts_at,grace_minutes,created_by) VALUES(?,?,?,?)', [$from, $time.':00', $grace, (int) $currentUser['id']]);
                    } else {
                        db('UPDATE work_schedules SET effective_from=?,starts_at=?,grace_minutes=? WHERE id=?', [$from, $time.':00', $grace, (int) $before['id']]);
                    }
                    $details = ['action' => $action, 'before' => $before, 'after' => ['from' => $from, 'starts_at' => $time, 'grace' => $grace]];
                }
            } else {
                throw new InvalidArgumentException('Tindakan tidak dikenal.');
            }
            db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)', [(int) $currentUser['id'], 'attendance_settings', json_encode($details)]);
            $conn->commit();
            flash('Pengaturan kehadiran disimpan.');
        } catch (Throwable $error) {
            if ($error instanceof HttpResponseException) {
                throw $error;
            }$conn->rollback();
            if ($error instanceof InvalidArgumentException) {
                fail_form($error->getMessage(), $destination);
            }if ($error instanceof mysqli_sql_exception && $error->getCode() === 1062) {
                fail_form('Jadwal untuk tanggal tersebut sudah ada. Pilih tanggal lain atau edit jadwal tersebut.', $destination);
            }throw $error;
        }
        hadir_redirect($destination);
    }

    public function hari_libur_process(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);
        require_post();

        $super = $currentUser['role'] === 'SUPER_ADMIN';
        $ready = features_ready();
        if ((isset($_POST['payroll_paid']) || ($_POST['action'] ?? '') === 'payroll') && ! $super) {
            abort(403, 'Hanya Super Admin yang mengatur libur untuk estimasi gaji.');
        }
        $conn->begin_transaction();
        try {
            if (($_POST['action'] ?? '') === 'payroll') {
                require_features();
                $id = (int) ($_POST['id'] ?? 0);
                $paid = (string) ($_POST['payroll_paid'] ?? '');
                $before = row('SELECT * FROM hari_libur WHERE id=? FOR UPDATE', [$id]);
                if (! $before || $before['status'] !== 'libur' || ! in_array($paid, ['0', '1'], true)) {
                    throw new InvalidArgumentException('Pilih hari libur yang terdaftar.');
                }
                db('UPDATE hari_libur SET payroll_paid=?,payroll_approved_by=?,payroll_approved_at=? WHERE id=?', [(int) $paid, $paid === '1' ? (int) $currentUser['id'] : null, $paid === '1' ? date('Y-m-d H:i:s') : null, $id]);
            } elseif (isset($_POST['hapus'])) {
                $before = row('SELECT * FROM hari_libur WHERE id=? FOR UPDATE', [(int) $_POST['hapus']]);
                if (! $super && ! empty($before['payroll_paid'])) {
                    throw new InvalidArgumentException('Libur untuk estimasi gaji hanya boleh diubah oleh Super Admin.');
                }
                db('DELETE FROM hari_libur WHERE id=?', [(int) $_POST['hapus']]);
            } else {
                $date = (string) ($_POST['tanggal'] ?? '');
                $status = (string) ($_POST['status'] ?? '');
                $note = trim((string) ($_POST['keterangan'] ?? ''));
                if (! valid_date($date) || ! in_array($status, ['libur', 'aktif'], true) || $note === '' || mb_strlen($note) > 255) {
                    throw new InvalidArgumentException('Isi tanggal, jenis hari, dan keterangan dengan benar.');
                }
                $before = row('SELECT * FROM hari_libur WHERE tanggal=? FOR UPDATE', [$date]);
                if (! $super && ! empty($before['payroll_paid'])) {
                    throw new InvalidArgumentException('Libur untuk estimasi gaji hanya boleh diubah oleh Super Admin.');
                }
                db('INSERT INTO hari_libur(tanggal,status,keterangan) VALUES(?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),keterangan=VALUES(keterangan)', [$date, $status, $note]);
                if ($ready && $super) {
                    $paid = $status === 'libur' && ($_POST['payroll_paid'] ?? '0') === '1';
                    db('UPDATE hari_libur SET payroll_paid=?,payroll_approved_by=?,payroll_approved_at=? WHERE tanggal=?', [$paid ? 1 : 0, $paid ? (int) $currentUser['id'] : null, $paid ? date('Y-m-d H:i:s') : null, $date]);
                }
            }
            db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)', [(int) $currentUser['id'], 'holiday_change', json_encode(['before' => $before, 'action' => $_POST['action'] ?? (isset($_POST['hapus']) ? 'delete' : 'save'), 'paid' => $_POST['payroll_paid'] ?? null])]);
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            if ($e instanceof InvalidArgumentException) {
                fail_form($e->getMessage(), 'hari_libur');
            }throw $e;
        }
        flash('Kalender kerja diperbarui.');
        hadir_redirect('hari_libur');
    }

    public function absensi_luar_toko_process(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['KARYAWAN', 'ADMIN']);
        require_post();

        $photos = [];
        try {
            require_features();
            if (! filter_var(setting('OUTSIDE_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN)) {
                throw new InvalidArgumentException('Absensi luar toko belum diaktifkan.');
            }
            $request = $_POST['request_id'] ?? null;
            if (! is_string($request) || ! hash_equals($_SESSION['outside_request'] ?? '', $request) || $request === '') {
                throw new InvalidArgumentException('Formulir kedaluwarsa. Muat ulang halaman.');
            }
            $existing = row('SELECT id FROM attendance_outside WHERE user_id=? AND request_id=?', [(int) $currentUser['id'], $request]);
            if ($existing) {
                hadir_redirect('bukti_absensi?id='.$existing['id']);
            }
            if (! outside_window(new DateTimeImmutable)) {
                throw new InvalidArgumentException('Absensi luar toko hanya tersedia pukul 07:55–08:55 WIB.');
            }
            if (row('SELECT id FROM absensi WHERE user_id=? AND tanggal=?', [(int) $currentUser['id'], date('Y-m-d')])) {
                throw new InvalidArgumentException('Absensi hari ini sudah tercatat.');
            }
            foreach (['description', 'latitude', 'longitude', 'accuracy'] as $field) {
                if (isset($_POST[$field]) && ! is_string($_POST[$field])) {
                    throw new InvalidArgumentException('Formulir tidak valid.');
                }
            }
            foreach (['SELFIE' => 'selfie', 'WORK' => 'work'] as $kind => $field) {
                $photos[$kind] = store_evidence(is_array($_FILES[$field] ?? null) ? $_FILES[$field] : []);
            }
            $id = save_outside_attendance((int) $currentUser['id'], $request, $_POST, $photos);
            // A retried request can resolve to an earlier row. Remove only unused new files.
            foreach ($photos as $photo) {
                if (! row('SELECT id FROM attendance_evidence WHERE file_key=?', [$photo['key']])) {
                    unlink($photo['path']);
                }
            }
            flash('Absensi luar toko tersimpan.');
            hadir_redirect('bukti_absensi?id='.$id);
        } catch (Throwable $error) {
            if ($error instanceof HttpResponseException) {
                throw $error;
            }
            foreach ($photos as $photo) {
                if (is_file($photo['path']) && ! row('SELECT id FROM attendance_evidence WHERE file_key=?', [$photo['key']])) {
                    unlink($photo['path']);
                }
            }
            if ($error instanceof InvalidArgumentException || ($error instanceof RuntimeException && ! ($error instanceof mysqli_sql_exception))) {
                fail_form($error->getMessage(), 'absensi_luar_toko');
            }
            throw $error;
        }
    }

    public function payroll_process(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['KARYAWAN', 'ADMIN']);
        require_post();

        if (($_POST['action'] ?? '') === 'clear') {
            unset($_SESSION['payroll_estimate']);
            hadir_redirect('kalkulator_gaji');
        }
        unset($_SESSION['payroll_estimate']);
        try {
            $day = filter_var($_POST['payday'] ?? null, FILTER_VALIDATE_INT);
            $month = filter_var($_POST['paymonth'] ?? null, FILTER_VALIDATE_INT);
            $salary = $_POST['salary'] ?? null;
            if (! is_string($salary) || $day === false || $month === false) {
                throw new InvalidArgumentException('Isi nominal, tanggal, dan bulan gajian dengan benar.');
            }
            $_SESSION['payroll_estimate'] = payroll_estimate((int) $currentUser['id'], $salary, $day, $month);
        } catch (InvalidArgumentException $e) {
            fail_form($e->getMessage(), 'kalkulator_gaji');
        }
        hadir_redirect('kalkulator_gaji');
    }

    public function profil_update(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_post();

        if (! consume_request_limits([hash('sha256', 'profile-upload|'.(int) $currentUser['id']) => [10, 3600]])) {
            fail_form('Maksimal 10 unggahan foto per jam. Coba lagi nanti.', 'profile');
        }
        $name = null;
        try {
            $file = $_FILES['foto'] ?? [];
            if (! is_array($file)) {
                throw new InvalidArgumentException('Foto tidak valid.');
            }
            $name = save_profile_image($file, (int) $currentUser['id']);
            db('UPDATE users SET foto=? WHERE id=?', [$name, (int) $currentUser['id']]);
        } catch (Throwable $error) {
            if ($error instanceof HttpResponseException) {
                throw $error;
            }
            if ($name && is_file(storage_path('app/private/profiles').'/'.$name)) {
                unlink(storage_path('app/private/profiles').'/'.$name);
            }
            if ($error instanceof InvalidArgumentException) {
                fail_form($error->getMessage(), 'profile');
            }
            throw $error;
        }
        flash('Foto profil diperbarui.');
        hadir_redirect('profile');
    }

    public function user_delete_process(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['SUPER_ADMIN']);
        require_post();

        $id = (int) ($_POST['id'] ?? 0);
        if ($id === (int) $_SESSION['id']) {
            fail_form('Akun sendiri tidak dapat dihapus.', 'users');
        }
        $conn->begin_transaction();
        try {
            $target = row('SELECT id,nama FROM users WHERE id=? FOR UPDATE', [$id]);
            if (! $target) {
                $conn->rollback();
                fail_form('Pengguna tidak ditemukan.', 'users');
            }
            if (row("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attendance_reminders'") && row('SELECT id FROM attendance_reminders WHERE user_id=? LIMIT 1', [$id])) {
                $conn->rollback();
                fail_form('Pengguna memiliki riwayat pengingat. Nonaktifkan akun melalui Aturan kehadiran.', 'users');
            }
            if (row('SELECT id FROM absensi WHERE user_id=? LIMIT 1', [$id]) || row('SELECT id FROM device_users WHERE user_id=? LIMIT 1', [$id]) || row('SELECT id FROM attendance_logs WHERE user_id=? LIMIT 1', [$id])) {
                $conn->rollback();
                fail_form('Pengguna memiliki riwayat atau pemetaan kartu. Akun dipertahankan untuk menjaga data.', 'users');
            }
            db('DELETE FROM users WHERE id=?', [$id]);
            db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)', [(int) $_SESSION['id'], 'user_delete', json_encode($target)]);
            $conn->commit();
        } catch (Throwable $error) {
            if ($error instanceof HttpResponseException) {
                throw $error;
            }$conn->rollback();
            throw $error;
        }
        flash('Pengguna dihapus.');
        hadir_redirect('users');
    }

    public function user_add_process(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        $editing = false;
        require_role(['SUPER_ADMIN']);
        require_post();
        $editing = $editing ?? false;
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['nama'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role = (string) ($_POST['role'] ?? '');
        $back = $editing ? 'user_edit?id='.$id : 'user_add';
        if ($name === '' || mb_strlen($name) > 120 || ! preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $username) || ! in_array($role, ['KARYAWAN', 'ADMIN', 'SUPER_ADMIN'], true)) {
            fail_form('Periksa nama, username, dan peran.', $back);
        }
        if ((! $editing || $password !== '') && (strlen($password) < 12 || strlen($password) > 72)) {
            fail_form('Password harus 12–72 byte.', $back);
        }
        if ($editing && $id === (int) $_SESSION['id'] && $role !== 'SUPER_ADMIN') {
            fail_form('Peran akun Anda sendiri harus tetap SUPER ADMIN.', $back);
        }
        try {
            if ($editing) {
                $target = row('SELECT id FROM users WHERE id=?', [$id]);
                if (! $target) {
                    fail_form('Pengguna tidak ditemukan.', 'users');
                }
                if ($password !== '') {
                    db('UPDATE users SET nama=?,username=?,role=?,password=? WHERE id=?', [$name, $username, $role, password_hash($password, PASSWORD_DEFAULT), $id]);
                } else {
                    db('UPDATE users SET nama=?,username=?,role=? WHERE id=?', [$name, $username, $role, $id]);
                }
            } else {
                db('INSERT INTO users(nama,username,password,role) VALUES(?,?,?,?)', [$name, $username, password_hash($password, PASSWORD_DEFAULT), $role]);
            }
        } catch (mysqli_sql_exception $error) {
            if ($error->getCode() === 1062) {
                fail_form('Username sudah digunakan.', $back);
            }throw $error;
        }
        db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)', [(int) $_SESSION['id'], $editing ? 'user_update' : 'user_create', json_encode(['user_id' => $editing ? $id : $conn->insert_id, 'username' => $username, 'role' => $role])]);
        flash('Pengguna berhasil disimpan.');
        hadir_redirect('users');
    }

    public function user_edit_process(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        $editing = true;
        require_role(['SUPER_ADMIN']);
        require_post();
        $editing = $editing ?? false;
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['nama'] ?? ''));
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role = (string) ($_POST['role'] ?? '');
        $back = $editing ? 'user_edit?id='.$id : 'user_add';
        if ($name === '' || mb_strlen($name) > 120 || ! preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $username) || ! in_array($role, ['KARYAWAN', 'ADMIN', 'SUPER_ADMIN'], true)) {
            fail_form('Periksa nama, username, dan peran.', $back);
        }
        if ((! $editing || $password !== '') && (strlen($password) < 12 || strlen($password) > 72)) {
            fail_form('Password harus 12–72 byte.', $back);
        }
        if ($editing && $id === (int) $_SESSION['id'] && $role !== 'SUPER_ADMIN') {
            fail_form('Peran akun Anda sendiri harus tetap SUPER ADMIN.', $back);
        }
        try {
            if ($editing) {
                $target = row('SELECT id FROM users WHERE id=?', [$id]);
                if (! $target) {
                    fail_form('Pengguna tidak ditemukan.', 'users');
                }
                if ($password !== '') {
                    db('UPDATE users SET nama=?,username=?,role=?,password=? WHERE id=?', [$name, $username, $role, password_hash($password, PASSWORD_DEFAULT), $id]);
                } else {
                    db('UPDATE users SET nama=?,username=?,role=? WHERE id=?',[$name, $username, $role, $id]);
                }
            } else {
                db('INSERT INTO users(nama,username,password,role) VALUES(?,?,?,?)',[$name, $username, password_hash($password,PASSWORD_DEFAULT), $role]);
            }
        } catch (mysqli_sql_exception $error) {
            if ($error->getCode() === 1062) {
                fail_form('Username sudah digunakan.',$back);
            }throw $error;
        }
        db('INSERT INTO audit_logs(actor_id,action,details) VALUES(?,?,?)',[(int) $_SESSION['id'], $editing ? 'user_update' : 'user_create', json_encode(['user_id' => $editing ? $id : $conn->insert_id, 'username' => $username, 'role' => $role])]);
        flash('Pengguna berhasil disimpan.');
        hadir_redirect('users');
    }
}
