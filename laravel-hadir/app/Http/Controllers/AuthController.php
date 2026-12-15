<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\HadirRuntime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function show()
    {
        return Auth::check() ? redirect('/dashboard') : view('auth.login');
    }

    public function login(Request $request)
    {
        HadirRuntime::database();
        $data = $request->validate(['username' => 'required|string|max:80', 'password' => 'required|string|max:1024']);
        $username = trim($data['username']);
        $ipKey = hash('sha256', 'login-ip|'.$request->ip());
        if (! consume_request_limits([$ipKey => [100, 900]])) {
            fail_form('Terlalu banyak percobaan. Coba lagi dalam 15 menit.', 'login');
        }
        if (turnstile_enabled() && ! turnstile_verify($request->input('cf-turnstile-response'))) {
            fail_form('Verifikasi keamanan belum berhasil. Muat ulang halaman dan coba lagi.', 'login');
        }
        $user = User::where('username', $username)->first();
        $key = hash('sha256', 'login-account|'.($user ? (string) $user->id : mb_strtolower($username)));
        if (! consume_request_limits([$key => [10, 900]])) {
            fail_form('Terlalu banyak percobaan. Coba lagi dalam 15 menit.', 'login');
        }
        $valid = password_verify($data['password'], $user?->password ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
        if (! $user || ! $user->is_active || ! $valid) {
            fail_form('Username atau password tidak sesuai.', 'login');
        }
        db('DELETE FROM login_attempts WHERE attempt_key=?', [$key]);
        Auth::login($user);
        $request->session()->regenerate();
        $_SESSION = ['id' => (int) $user->id, 'role' => $user->role, 'username' => $user->username, 'authenticated_at' => time(), 'last_activity' => time(), 'credential_stamp' => hash('sha256', $user->password)];

        return redirect('/dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $_SESSION = [];

        return redirect('/login');
    }
}
