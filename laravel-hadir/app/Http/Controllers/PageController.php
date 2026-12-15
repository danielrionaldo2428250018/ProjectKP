<?php

namespace App\Http\Controllers;

use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class PageController extends Controller
{
    public function dashboard(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        $pageTitle = 'Ringkasan';
        $activePage = 'dashboard';
        $today = date('Y-m-d');
        $scope = is_admin() ? " AND u.role='KARYAWAN'" : ' AND u.id='.(int) $_SESSION['id'];
        $activeFilter = features_ready() ? ' AND u.is_active=1' : '';
        $summary = row("SELECT COUNT(*) total,COALESCE(SUM(a.status='HADIR'),0) hadir,COALESCE(SUM(a.status IN ('IZIN','SAKIT')),0) izin FROM absensi a JOIN users u ON u.id=a.user_id WHERE a.tanggal=? $scope $activeFilter", [$today]);
        $people = is_admin() ? (int) row("SELECT COUNT(*) n FROM users WHERE role='KARYAWAN'".(features_ready() ? ' AND is_active=1' : ''))['n'] : 1;
        $missing = max(0, $people - (int) $summary['total']);
        $history = rows("SELECT a.*,u.nama FROM absensi a JOIN users u ON u.id=a.user_id WHERE a.tanggal=? $scope $activeFilter ORDER BY COALESCE(a.jam_masuk,'23:59:59'),u.nama LIMIT 7", [$today]);
        $inactiveHistory = is_admin() && features_ready() ? rows("SELECT a.*,u.nama FROM absensi a JOIN users u ON u.id=a.user_id WHERE a.tanggal=? AND u.role='KARYAWAN' AND u.is_active=0 ORDER BY u.nama LIMIT 7", [$today]) : [];
        $device = is_admin() ? row('SELECT * FROM devices ORDER BY last_received_at DESC,id LIMIT 1') : null;
        $pending = is_admin() ? (int) row('SELECT COUNT(*) n FROM attendance_logs WHERE processed_at IS NULL')['n'] : 0;
        $monthly = rows("SELECT a.status,COUNT(*) n FROM absensi a JOIN users u ON u.id=a.user_id WHERE a.tanggal BETWEEN ? AND ? $scope GROUP BY a.status", [date('Y-m-01'), date('Y-m-t')]);

        return view('pages.dashboard', get_defined_vars());
    }

    public function riwayat(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        $pageTitle = 'Riwayat absensi';
        $activePage = 'riwayat';
        $dari = (string) ($_GET['dari'] ?? date('Y-m-d'));
        $sampai = (string) ($_GET['sampai'] ?? $dari);
        if (! valid_date($dari)) {
            $dari = date('Y-m-d');
        }if (! valid_date($sampai)) {
            $sampai = $dari;
        }
        if ($dari > $sampai) {
            [$dari,$sampai] = [$sampai, $dari];
        }
        $params = [$dari, $sampai];
        $where = "a.tanggal BETWEEN ? AND ? AND u.role <> 'SUPER_ADMIN'";
        if (! is_admin()) {
            $where .= ' AND a.user_id=?';
            $params[] = (int) $_SESSION['id'];
        }
        $groups = [];
        $hasFeatures = features_ready();
        $pageLinks = ['dari' => $dari, 'sampai' => $sampai, 'page_active' => max(1, (int) ($_GET['page_active'] ?? $_GET['page'] ?? 1)), 'page_inactive' => max(1, (int) ($_GET['page_inactive'] ?? 1))];
        foreach (is_admin() ? [1, 0] : [1] as $active) {
            $groupWhere = $where.' AND '.($hasFeatures ? 'u.is_active' : '1').'='.(int) $active;
            $total = (int) row("SELECT COUNT(*) n FROM absensi a JOIN users u ON u.id=a.user_id WHERE $groupWhere", $params)['n'];
            $pages = max(1, (int) ceil($total / 25));
            $pageKey = $active ? 'page_active' : 'page_inactive';
            $page = min($pages, $pageLinks[$pageKey]);
            $offset = ($page - 1) * 25;
            $pageLinks[$pageKey] = $page;
            $data = rows("SELECT a.*,u.nama FROM absensi a JOIN users u ON u.id=a.user_id WHERE $groupWhere ORDER BY a.tanggal DESC,u.nama,a.id LIMIT 25 OFFSET $offset", $params);
            $groups[] = compact('active', 'total', 'pages', 'page', 'pageKey', 'data');
        }
        $outsideIds = [];
        if (features_ready()) {
            foreach (rows('SELECT id,attendance_id FROM attendance_outside WHERE attendance_date BETWEEN ? AND ?', [$dari, $sampai]) as $o) {
                $outsideIds[$o['attendance_id']] = $o['id'];
            }
        }

        return view('pages.riwayat', get_defined_vars());
    }

    public function absensi(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);
        $pageTitle = 'Input manual';
        $activePage = 'absensi';

        $employees = rows("SELECT id,nama FROM users WHERE role <> 'SUPER_ADMIN'".(features_ready() ? ' AND is_active=1' : '').' ORDER BY nama');

        return view('pages.absensi', get_defined_vars());
    }

    public function rekap(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);

        $bulan = (int) ($_GET['bulan'] ?? date('n'));
        $tahun = (int) ($_GET['tahun'] ?? date('Y'));
        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int) date('n');
        }if ($tahun < 2000 || $tahun > 2100) {
            $tahun = (int) date('Y');
        }
        $start = sprintf('%04d-%02d-01', $tahun, $bulan);
        $end = (new DateTimeImmutable($start))->format('Y-m-t');
        $monthNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $period = $monthNames[$bulan].' '.$tahun;
        preload_holidays($start, $end);
        $reportUsers = rows('SELECT id,nama,'.(features_ready() ? 'is_active' : '1 AS is_active')." FROM users WHERE role='KARYAWAN' ORDER BY nama");
        $reportRows = rows("SELECT a.*,u.nama FROM absensi a JOIN users u ON u.id=a.user_id WHERE a.tanggal BETWEEN ? AND ? AND u.role='KARYAWAN' ORDER BY a.tanggal,u.nama", [$start, $end]);
        $byUser = [];
        foreach ($reportRows as $r) {
            $byUser[$r['user_id']][$r['tanggal']] = $r;
        }$pageTitle = 'Rekap bulanan';
        $activePage = 'rekap';
        $reportGroups = [1 => [], 0 => []];
        foreach ($reportUsers as $u) {
            $reportGroups[(int) $u['is_active'] === 1 ? 1 : 0][] = $u;
        }

        return view('pages.rekap', get_defined_vars());
    }

    public function devices(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);
        $pageTitle = 'Mesin & kartu';
        $activePage = 'devices';
        $devices = rows('SELECT * FROM devices ORDER BY id');
        $users = rows("SELECT id,nama FROM users WHERE role <> 'SUPER_ADMIN'".(features_ready() ? ' AND is_active=1' : '').' ORDER BY nama');
        $mappings = rows("SELECT m.*,u.nama,d.nama device_name FROM device_users m JOIN users u ON u.id=m.user_id JOIN devices d ON d.id=m.device_id WHERE u.role <> 'SUPER_ADMIN' ORDER BY d.id,u.nama");
        $pending = rows('SELECT l.device_id,d.nama,l.pin,COUNT(*) total,MAX(l.scanned_at) latest FROM attendance_logs l JOIN devices d ON d.id=l.device_id WHERE l.processed_at IS NULL GROUP BY l.device_id,d.nama,l.pin ORDER BY latest DESC LIMIT 50');
        $logCount = (int) row('SELECT COUNT(*) n FROM attendance_logs')['n'];
        $logPages = max(1, (int) ceil($logCount / 25));
        $logPage = min($logPages, max(1, (int) ($_GET['page'] ?? 1)));
        $offset = ($logPage - 1) * 25;
        $logs = rows("SELECT l.*,u.nama,d.nama device_name FROM attendance_logs l LEFT JOIN users u ON u.id=l.user_id JOIN devices d ON d.id=l.device_id ORDER BY l.id DESC LIMIT 25 OFFSET $offset");

        return view('pages.devices', get_defined_vars());
    }

    public function users(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['SUPER_ADMIN']);

        $hasFeatures = features_ready();
        $pageTitle = 'Pengguna';
        $activePage = 'users';
        $search = trim((string) ($_GET['search'] ?? ''));
        $params = ['%'.$search.'%', '%'.$search.'%'];
        $total = (int) row('SELECT COUNT(*) n FROM users WHERE nama LIKE ? OR username LIKE ?', $params)['n'];
        $pages = max(1, (int) ceil($total / 25));
        $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
        $offset = ($page - 1) * 25;
        $data = rows('SELECT id,nama,username,role,'.($hasFeatures ? 'is_active' : '1 AS is_active')." FROM users WHERE nama LIKE ? OR username LIKE ? ORDER BY nama LIMIT 25 OFFSET $offset", $params);

        return view('pages.users', get_defined_vars());
    }

    public function hari_libur(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);

        $payrollReady = features_ready();
        $super = $currentUser['role'] === 'SUPER_ADMIN';
        $pageTitle = 'Hari libur';
        $activePage = 'hari_libur';
        $data = rows('SELECT * FROM hari_libur ORDER BY tanggal DESC');

        return view('pages.hari_libur', get_defined_vars());
    }

    public function profile(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        $pageTitle = 'Profil saya';
        $activePage = 'profile';

        return view('pages.profile', get_defined_vars());
    }

    public function edit_absensi(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);

        $data = row('SELECT a.*,u.nama FROM absensi a JOIN users u ON u.id=a.user_id WHERE a.id=?', [(int) ($_GET['id'] ?? 0)]);
        if (! $data) {
            abort(404, 'Catatan tidak ditemukan.');
        }
        $pageTitle = 'Koreksi absensi';
        $activePage = 'riwayat';

        return view('pages.edit_absensi', get_defined_vars());
    }

    public function riwayat_edit(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);

        $data = row('SELECT a.*,u.nama FROM absensi a JOIN users u ON u.id=a.user_id WHERE a.id=?', [(int) ($_GET['id'] ?? 0)]);
        if (! $data) {
            abort(404, 'Catatan tidak ditemukan.');
        }
        $pageTitle = 'Koreksi absensi';
        $activePage = 'riwayat';

        return view('pages.riwayat_edit', get_defined_vars());
    }

    public function statistik(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);
        require_features();
        $from = (string) ($_GET['dari'] ?? date('Y-m-01'));
        $to = (string) ($_GET['sampai'] ?? date('Y-m-d'));
        try {
            $stats = attendance_snapshot($from, $to);
        } catch (InvalidArgumentException $error) {
            flash($error->getMessage(), 'error');
            hadir_redirect('statistik');
        }
        $pageTitle = 'Statistik kehadiran';
        $activePage = 'statistik';

        return view('pages.statistik', get_defined_vars());
    }

    public function pengaturan_absensi(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['SUPER_ADMIN']);
        require_features();
        $people = rows("SELECT id,nama,role,is_active,attendance_required,employment_start,employment_end FROM users WHERE role <> 'SUPER_ADMIN' ORDER BY nama");
        $schedules = rows('SELECT * FROM work_schedules ORDER BY effective_from DESC');
        $editing = null;
        if (isset($_GET['edit_schedule'])) {
            $editing = row('SELECT * FROM work_schedules WHERE id=?', [(int) $_GET['edit_schedule']]);
            if (! $editing) {
                flash('Jadwal tidak ditemukan.', 'error');
                hadir_redirect('pengaturan_absensi');
            }
        }
        $pageTitle = 'Aturan kehadiran';
        $activePage = 'pengaturan_absensi';

        return view('pages.pengaturan_absensi', get_defined_vars());
    }

    public function absensi_luar_toko(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['KARYAWAN', 'ADMIN']);

        require_features();
        $pageTitle = 'Absensi luar toko';
        $activePage = 'absensi_luar_toko';
        $today = date('Y-m-d');
        $daily = row('SELECT * FROM absensi WHERE user_id=? AND tanggal=?', [(int) $currentUser['id'], $today]);
        $available = outside_window(new DateTimeImmutable) && attendance_eligible($currentUser, $today) && ! $daily && filter_var(setting('OUTSIDE_ENABLED', '0'), FILTER_VALIDATE_BOOLEAN);
        if (($_SESSION['outside_date'] ?? '') !== $today) {
            $_SESSION['outside_date'] = $today;
            $_SESSION['outside_request'] = bin2hex(random_bytes(32));
        }

        return view('pages.absensi_luar_toko', get_defined_vars());
    }

    public function bukti_absensi(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_features();
        $params = [(int) ($_GET['id'] ?? 0)];
        $scope = '';
        if (! is_admin()) {
            $scope = ' AND o.user_id=?';
            $params[] = (int) $currentUser['id'];
        }
        $outside = row('SELECT o.*,u.nama FROM attendance_outside o JOIN users u ON u.id=o.user_id WHERE o.id=?'.$scope, $params);
        if (! $outside) {
            abort(404, 'Bukti tidak ditemukan.');
        }
        $photos = rows('SELECT id,kind FROM attendance_evidence WHERE outside_id=?', [(int) $outside['id']]);
        $pageTitle = 'Bukti absensi';
        $activePage = 'riwayat';

        return view('pages.bukti_absensi', get_defined_vars());
    }

    public function kalkulator_gaji(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['KARYAWAN', 'ADMIN']);
        require_features();
        $result = payroll_session_result((int) $currentUser['id']);
        $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $formatDate = static fn ($date) => (int) substr($date, 8, 2).' '.$months[(int) substr($date, 5, 2)].' '.substr($date, 0, 4);
        $pageTitle = 'Kalkulator gaji';
        $activePage = 'kalkulator_gaji';

        return view('pages.kalkulator_gaji', get_defined_vars());
    }

    public function asisten_saya(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['KARYAWAN', 'ADMIN']);
        require_features();
        $uid = (int) $currentUser['id'];
        $error = null;
        $answer = null;
        $question = '';
        $saved = $_SESSION['personal_chat_view'] ?? [];
        if (($saved['uid'] ?? null) !== $uid || ($saved['expires'] ?? 0) < time()) {
            $saved = [];
            unset($_SESSION['personal_chat_view']);
        }
        $from = $saved['from'] ?? date('Y-m-01');
        $to = $saved['to'] ?? date('Y-m-d');
        $includeAttendance = $saved['include'] ?? false;
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            require_post();
            try {
                foreach (['question', 'from', 'to', 'action', 'include_attendance'] as $field) {
                    if (isset($_POST[$field]) && ! is_string($_POST[$field])) {
                        throw new InvalidArgumentException('Formulir tidak valid.');
                    }
                }
                if (($_POST['action'] ?? 'ask') === 'clear') {
                    unset($_SESSION['personal_chat'],$_SESSION['personal_chat_view']);
                    hadir_redirect('asisten_saya');
                }
                $question = $_POST['question'] ?? '';
                $from = $_POST['from'] ?? $from;
                $to = $_POST['to'] ?? $to;
                $includeAttendance = ($_POST['include_attendance'] ?? '') === '1';
                $answer = personal_chat_answer($uid, $question, $from, $to, $includeAttendance, $_SESSION);
                $answer['question'] = $question;
                $_SESSION['personal_chat_view'] = ['uid' => $uid, 'from' => $from, 'to' => $to, 'include' => $includeAttendance, 'answer' => $answer, 'expires' => time() + 1800];
                hadir_redirect('asisten_saya');
            } catch (InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
        $answer ??= $saved['answer'] ?? null;
        $history = personal_chat_state($_SESSION, $uid, $from.'|'.$to.'|'.(int) $includeAttendance, time())['turns'];
        $pageTitle = 'Asisten saya';
        $activePage = 'asisten_saya';

        return view('pages.asisten_saya', get_defined_vars());
    }

    public function admin_chat(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['ADMIN', 'SUPER_ADMIN']);
        require_features();
        $employees = rows("SELECT id,nama,is_active FROM users WHERE role <> 'SUPER_ADMIN' ORDER BY is_active DESC,nama,id");
        $pageTitle = 'Asisten admin';
        $activePage = 'admin_chat';

        return view('pages.admin_chat', get_defined_vars());
    }

    public function user_add(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['SUPER_ADMIN']);
        $user = ['id' => 0, 'nama' => '', 'username' => '', 'role' => 'KARYAWAN'];

        require_role(['SUPER_ADMIN']);
        if (! isset($user)) {
            hadir_redirect('users');
        }
        $editing = (bool) $user['id'];
        $pageTitle = $editing ? 'Edit pengguna' : 'Tambah pengguna';
        $activePage = 'users';

        return view('pages.user_add', get_defined_vars());
    }

    public function user_edit(Request $request)
    {
        global $conn;
        $currentUser = Auth::user()->toArray();
        require_role(['SUPER_ADMIN']);
        $user = row('SELECT id,nama,username,role FROM users WHERE id=?', [(int) ($_GET['id'] ?? 0)]);
        if (! $user) {
            abort(404,'Pengguna tidak ditemukan.');
        }

        require_role(['SUPER_ADMIN']);
        if (! isset($user)) {
            hadir_redirect('users');
        }
        $editing = (bool) $user['id'];
        $pageTitle = $editing ? 'Edit pengguna' : 'Tambah pengguna';
        $activePage = 'users';

        return view('pages.user_edit',get_defined_vars());
    }
}
