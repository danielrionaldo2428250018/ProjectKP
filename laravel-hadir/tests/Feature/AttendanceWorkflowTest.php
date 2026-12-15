<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\HadirRuntime;
use Tests\TestCase;

class AttendanceWorkflowTest extends TestCase
{
    private function loginAs(User $user): void
    {
        $this->actingAs($user)->withSession(['hadir' => [
            'id' => $user->id, 'role' => $user->role, 'username' => $user->username,
            'authenticated_at' => time(), 'last_activity' => time(),
            'credential_stamp' => hash('sha256', $user->password),
        ]]);
    }

    public function test_laravel_workflow_preserves_cards_inactive_users_and_schedules(): void
    {
        self::assertStringEndsWith('_test', setting('DB_NAME'));
        HadirRuntime::database();
        $suffix = bin2hex(random_bytes(5));
        $serial = 'LARAVEL-'.$suffix;
        $admin = User::create(['nama' => 'Test Admin', 'username' => 'test_admin_'.$suffix, 'password' => password_hash('OnlyTestPassword_2026', PASSWORD_BCRYPT), 'role' => 'SUPER_ADMIN', 'is_active' => 1]);
        $employee = User::create(['nama' => 'Test Employee', 'username' => 'test_employee_'.$suffix, 'password' => password_hash('OnlyTestPassword_2026', PASSWORD_BCRYPT), 'role' => 'KARYAWAN', 'is_active' => 1]);
        $did = null;
        $schedule = null;
        try {
            $this->loginAs($admin);
            $this->post('/process/device_process', ['action' => 'add', 'nama' => 'Test Device', 'serial_number' => $serial, 'mode' => 'status'])->assertRedirect('/devices');
            $did = (int) row('SELECT id FROM devices WHERE serial_number=?', [$serial])['id'];
            $this->post('/process/device_process', ['action' => 'map', 'device_id' => $did, 'user_id' => $employee->id, 'pin' => '0003', 'card_number' => 'CARD3'])->assertRedirect('/devices');
            self::assertSame((int) $employee->id, (int) row('SELECT user_id FROM device_users WHERE device_id=? AND pin=?', [$did, '0003'])['user_id']);
            $secret = str_repeat('b', 64);
            config(['hadir.FINGERSPOT_WEBHOOK_SECRET' => $secret]);
            $scan = ['type' => 'attlog', 'cloud_id' => $serial, 'data' => ['pin' => '0003', 'scan' => date('Y-m-d').' 01:00:00', 'verify' => '2', 'status_scan' => '0']];
            $this->postJson('/api/fingerspot_cloud/'.str_repeat('c', 64), $scan)->assertStatus(401);
            $this->postJson('/api/fingerspot_cloud/'.$secret, $scan)->assertOk()->assertJson(['success' => true]);
            $this->postJson('/api/fingerspot_cloud/'.$secret, $scan)->assertOk();
            self::assertSame(1, (int) row('SELECT COUNT(*) n FROM attendance_logs WHERE device_id=?', [$did])['n']);
            self::assertSame(1, (int) row('SELECT COUNT(*) n FROM absensi WHERE user_id=?', [$employee->id])['n']);
            $this->post('/process/attendance_settings_process', ['action' => 'account_status', 'id' => $employee->id, 'is_active' => '0', 'return_to' => 'users'])->assertRedirect('/users');
            self::assertSame(0, (int) row('SELECT is_active FROM users WHERE id=?', [$employee->id])['is_active']);
            $scan['data']['scan'] = date('Y-m-d').' 01:01:00';
            $this->postJson('/api/fingerspot_cloud/'.$secret, $scan)->assertOk();
            self::assertSame('REJECTED', row('SELECT processing_state FROM attendance_logs WHERE device_id=? ORDER BY id DESC', [$did])['processing_state']);
            $this->get('/dashboard')->assertOk()->assertSee('Test Employee');
            $this->loginAs($employee->fresh());
            $this->get('/riwayat')->assertRedirect('/login');
            $this->loginAs($admin);
            $this->post('/process/attendance_settings_process', ['action' => 'account_status', 'id' => $employee->id, 'is_active' => '1', 'return_to' => 'users'])->assertRedirect('/users');
            $this->post('/process/device_process', ['action' => 'replay'])->assertRedirect('/devices');
            self::assertSame('REJECTED', row('SELECT processing_state FROM attendance_logs WHERE device_id=? ORDER BY id DESC', [$did])['processing_state']);
            $scan['data']['scan'] = date('Y-m-d').' 01:02:00';
            $this->postJson('/api/fingerspot_cloud/'.$secret, $scan)->assertOk();
            self::assertSame('ACCEPTED', row('SELECT processing_state FROM attendance_logs WHERE device_id=? ORDER BY id DESC', [$did])['processing_state']);
            $date = date('Y-m-d', strtotime('+97 days'));
            $this->post('/process/attendance_settings_process', ['action' => 'schedule', 'effective_from' => $date, 'starts_at' => '08:00', 'grace_minutes' => '5'])->assertRedirect('/pengaturan_absensi');
            $schedule = (int) row('SELECT id FROM work_schedules WHERE effective_from=?', [$date])['id'];
            $this->post('/process/attendance_settings_process', ['action' => 'schedule_update', 'id' => $schedule, 'effective_from' => $date, 'starts_at' => '08:30', 'grace_minutes' => '10'])->assertRedirect('/pengaturan_absensi');
            self::assertSame('08:30:00', row('SELECT starts_at FROM work_schedules WHERE id=?', [$schedule])['starts_at']);
            $this->post('/process/attendance_settings_process', ['action' => 'schedule_delete', 'id' => $schedule])->assertRedirect('/pengaturan_absensi');
            self::assertNull(row('SELECT id FROM work_schedules WHERE id=?', [$schedule]));
            $this->loginAs($employee->fresh());
            $this->get('/users')->assertForbidden();
            $this->post('/process/user_add_process', ['nama' => 'forbidden'])->assertForbidden();
            $this->post('/process/payroll_process', ['salary' => '3000000', 'payday' => '1', 'paymonth' => date('n')])->assertRedirect('/kalkulator_gaji');
            $this->get('/kalkulator_gaji')->assertOk()->assertSee('3.000.000');
            $this->post('/asisten_saya', ['question' => 'halo', 'from' => date('Y-m-01'), 'to' => date('Y-m-d')])->assertRedirect('/asisten_saya');
            $this->get('/asisten_saya')->assertOk()->assertSee('halo');
        } finally {
            if ($schedule) {
                db('DELETE FROM work_schedules WHERE id=?', [$schedule]);
            }
            if ($did) {
                db('DELETE FROM attendance_logs WHERE device_id=?', [$did]);
                db('DELETE FROM device_users WHERE device_id=?', [$did]);
                db('DELETE FROM devices WHERE id=?', [$did]);
            }
            db('DELETE FROM absensi WHERE user_id=?', [$employee->id]);
            db('DELETE FROM audit_logs WHERE actor_id IN (?,?)', [$admin->id, $employee->id]);
            db('DELETE FROM users WHERE id IN (?,?)', [$admin->id, $employee->id]);
        }
    }

    public function test_turnstile_cannot_be_bypassed_when_enabled_without_valid_configuration(): void
    {
        config(['hadir.TURNSTILE_ENABLED' => '1', 'hadir.TURNSTILE_SECRET_KEY' => '']);
        $this->post('/process/login_process',['username' => 'demo_admin', 'password' => 'DemoHadirTest_2026', 'cf-turnstile-response' => 'forged'])->assertRedirect('/login');
        $this->assertGuest();
    }
}
