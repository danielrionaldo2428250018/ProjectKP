<?php

use App\Http\Controllers\ActionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect(auth()->check() ? '/dashboard' : '/login'));
Route::get('/login', [AuthController::class, 'show'])->name('login');
Route::post('/process/login_process', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/logout', [AuthController::class, 'logout']);
Route::post('/api/fingerspot_cloud/{secret}', [IntegrationController::class, 'cloud'])->where('secret', '[a-f0-9]{64}');
Route::post('/api/fingerspot.php', [IntegrationController::class, 'lan']);
Route::middleware('hadir.auth')->group(function () {
    Route::get('/dashboard', [PageController::class, 'dashboard']);
    Route::get('/riwayat', [PageController::class, 'riwayat']);
    Route::get('/absensi', [PageController::class, 'absensi']);
    Route::get('/rekap', [PageController::class, 'rekap']);
    Route::get('/devices', [PageController::class, 'devices']);
    Route::get('/users', [PageController::class, 'users']);
    Route::get('/hari_libur', [PageController::class, 'hari_libur']);
    Route::get('/profile', [PageController::class, 'profile']);
    Route::get('/edit_absensi', [PageController::class, 'edit_absensi']);
    Route::get('/riwayat_edit', [PageController::class, 'riwayat_edit']);
    Route::get('/statistik', [PageController::class, 'statistik']);
    Route::get('/pengaturan_absensi', [PageController::class, 'pengaturan_absensi']);
    Route::get('/absensi_luar_toko', [PageController::class, 'absensi_luar_toko']);
    Route::get('/bukti_absensi', [PageController::class, 'bukti_absensi']);
    Route::get('/kalkulator_gaji', [PageController::class, 'kalkulator_gaji']);
    Route::match(['GET', 'POST'], '/asisten_saya', [PageController::class, 'asisten_saya']);
    Route::get('/admin_chat', [PageController::class, 'admin_chat']);
    Route::get('/user_add', [PageController::class, 'user_add']);
    Route::get('/user_edit', [PageController::class, 'user_edit']);
    Route::post('/process/absensi_process', [ActionController::class, 'absensi_process']);
    Route::post('/process/absensi_delete_process', [ActionController::class, 'absensi_delete_process']);
    Route::post('/process/edit_absensi_process', [ActionController::class, 'edit_absensi_process']);
    Route::post('/process/device_process', [ActionController::class, 'device_process']);
    Route::post('/process/attendance_settings_process', [ActionController::class, 'attendance_settings_process']);
    Route::post('/process/hari_libur_process', [ActionController::class, 'hari_libur_process']);
    Route::post('/process/absensi_luar_toko_process', [ActionController::class, 'absensi_luar_toko_process']);
    Route::post('/process/payroll_process', [ActionController::class, 'payroll_process']);
    Route::post('/process/profil_update', [ActionController::class, 'profil_update']);
    Route::post('/process/user_delete_process', [ActionController::class, 'user_delete_process']);
    Route::post('/process/user_add_process', [ActionController::class, 'user_add_process']);
    Route::post('/process/user_edit_process', [ActionController::class, 'user_edit_process']);
    Route::get('/absen_admin', [PageController::class, 'absensi']);
    Route::post('/process/absen_admin_process', [ActionController::class, 'absensi_process']);
    Route::get('/export_excel', [ReportController::class, 'csv']);
    Route::get('/export_pdf', [ReportController::class, 'pdf']);
    Route::get('/api/attendance_evidence.php', [IntegrationController::class, 'evidence']);
    Route::get('/uploads/profile/{name}', [IntegrationController::class, 'profile'])->where('name', '[a-zA-Z0-9_.-]+');
    Route::post('/api/admin_chat.php', [IntegrationController::class, 'chat']);
});
// Serialize requests that share authenticated session state, including chat history.
foreach (Route::getRoutes() as $route) {
    if (! str_starts_with($route->uri(), 'api/fingerspot')) {
        $route->block(120, 10);
    }
}
