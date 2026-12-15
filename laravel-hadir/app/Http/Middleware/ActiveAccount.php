<?php

namespace App\Http\Middleware;

use App\Support\HadirRuntime;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();
        if (! $user || ! $user->is_active || ! session_access_valid($_SESSION, $user->password, time())) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $_SESSION = [];

            return redirect()->route('login');
        }
        $_SESSION['id'] = (int) $user->id;
        $_SESSION['role'] = $user->role;
        $_SESSION['username'] = $user->username;
        $_SESSION['last_activity'] = time();
        HadirRuntime::database();

        return $next($request);
    }
}
