<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\HadirRuntime;
use Tests\TestCase;

class OutsideAttendanceTest extends TestCase
{
    public function test_outside_receipt_is_owned_and_retry_does_not_duplicate(): void
    {
        self::assertStringEndsWith('_test', setting('DB_NAME'));
        HadirRuntime::database();
        $u = User::create(['nama' => 'Outside Fixture', 'username' => 'outside_'.bin2hex(random_bytes(4)), 'password' => 'not-a-login', 'role' => 'KARYAWAN', 'is_active' => 1]);
        $oid = null;
        $paths = [];
        try {
            $photos = [];
            foreach (['SELFIE', 'WORK'] as $type) {
                $key = bin2hex(random_bytes(32)).'.jpg';
                $path = storage_path('app/private/evidence/'.$key);
                file_put_contents($path, 'synthetic-evidence');
                $paths[] = $path;
                $photos[$type] = ['key' => $key, 'mime' => 'image/jpeg', 'bytes' => 18, 'hash' => hash('sha256', 'synthetic-evidence')];
            }
            $request = str_repeat('f', 64);
            $data = ['latitude' => '-6.2', 'longitude' => '106.8', 'accuracy' => '10', 'description' => 'Synthetic outside test'];
            $now = new \DateTimeImmutable(date('Y-m-d').' 08:10:00');
            $oid = save_outside_attendance($u->id, $request, $data, $photos, $now);
            self::assertSame($oid, save_outside_attendance($u->id, $request, $data, $photos, $now));
            self::assertSame(1, (int) row('SELECT COUNT(*) n FROM absensi WHERE user_id=?', [$u->id])['n']);
            $this->actingAs($u)->withSession(['hadir' => ['id' => $u->id, 'role' => $u->role, 'authenticated_at' => time(), 'last_activity' => time(), 'credential_stamp' => hash('sha256', $u->password), 'outside_request' => $request]]);
            config(['hadir.OUTSIDE_ENABLED' => '1']);
            $this->post('/process/absensi_luar_toko_process', ['request_id' => $request])->assertRedirect('/bukti_absensi?id='.$oid);
            $photo = (int) row('SELECT id FROM attendance_evidence WHERE outside_id=?', [$oid])['id'];
            $this->get('/api/attendance_evidence.php?id='.$photo)->assertOk();
            $other = User::where('username', 'demo_karyawan')->firstOrFail();
            $this->actingAs($other)->withSession(['hadir' => ['id' => $other->id, 'role' => $other->role, 'authenticated_at' => time(), 'last_activity' => time(), 'credential_stamp' => hash('sha256', $other->password)]]);
            $this->get('/api/attendance_evidence.php?id='.$photo)->assertNotFound();
            $this->get('/bukti_absensi?id='.$oid)->assertNotFound();
            self::assertFalse(outside_window(new \DateTimeImmutable(date('Y-m-d').' 08:56:00')));
        } finally {
            if ($oid) {
                db('DELETE FROM attendance_evidence WHERE outside_id=?', [$oid]);
                db('DELETE FROM attendance_outside WHERE id=?', [$oid]);
            }
            db('DELETE FROM absensi WHERE user_id=?', [$u->id]);
            db('DELETE FROM audit_logs WHERE actor_id=?', [$u->id]);
            db('DELETE FROM users WHERE id=?', [$u->id]);
            foreach ($paths as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
}
