<?php

namespace Tests\Feature;

use App\Support\LegacyConnection;
use App\Support\LegacyDatabaseGuard;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegacyConnectionTest extends TestCase
{
    public function test_environment_preserves_key_and_quotes_secret_without_interpolation(): void
    {
        $secret = 'a b#c"d\\e$HOME${DB_HOST}';
        $next = LegacyConnection::environment("APP_KEY=unchanged\nDB_PASSWORD=old\nDB_PASSWORD=duplicate\n", ['DB_PASSWORD' => $secret, 'DB_DATABASE' => 'absensi_toko']);
        $parsed = Dotenv::parse($next);
        self::assertSame('unchanged', $parsed['APP_KEY']);
        self::assertSame($secret, $parsed['DB_PASSWORD']);
        self::assertSame(1, substr_count($next, 'DB_PASSWORD='));
    }

    public function test_protected_database_blocks_destructive_commands_but_allows_doctor(): void
    {
        config(['hadir.LEGACY_PROTECTED' => true]);
        LegacyDatabaseGuard::check('hadir:doctor');
        foreach (['migrate', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:wipe', 'db:seed', 'hadir:demo', 'hadir:regression'] as $command) {
            try {
                LegacyDatabaseGuard::check($command);
                self::fail('Command must be blocked: '.$command);
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('diblokir', $e->getMessage());
            }
        }
        $this->expectException(\RuntimeException::class);
        $this->artisan('hadir:demo')->run();
    }

    public function test_connect_dry_run_and_apply_leave_existing_rows_unchanged(): void
    {
        $c = config('database.connections.mysql');
        self::assertStringEndsWith('_test', $c['database']);
        $directory = storage_path('app/private/legacy-test-'.bin2hex(random_bytes(8)));
        mkdir($directory, 0700, true);
        $oldPath = app()->environmentPath();
        $before = [];
        foreach (array_keys(LegacyConnection::requiredColumns()) as $table) {
            $before[$table] = DB::table($table)->orderBy($table === 'login_attempts' ? 'attempt_key' : 'id')->get()->toJson();
        }
        try {
            file_put_contents($directory.'/local.php', '<?php return '.var_export([
                'DB_HOST' => $c['host'], 'DB_PORT' => $c['port'], 'DB_NAME' => $c['database'],
                'DB_USER' => $c['username'], 'DB_PASSWORD' => $c['password'],
                'APP_PUBLIC_URL' => 'https://example.test/absensi',
            ], true).';');
            file_put_contents($directory.'/.env', "APP_KEY=existing-key\nDB_DATABASE=not-connected\n");
            app()->useEnvironmentPath($directory);
            $this->artisan('hadir:connect-legacy', ['--source' => $directory, '--database' => 'wrong'])->assertExitCode(1);
            $this->artisan('hadir:connect-legacy', ['--source' => $directory, '--database' => $c['database']])->assertExitCode(0);
            self::assertStringContainsString('not-connected', file_get_contents($directory.'/.env'));
            $this->artisan('hadir:connect-legacy', ['--source' => $directory, '--database' => $c['database'], '--apply' => true])->assertExitCode(0);
            $parsed = Dotenv::parse(file_get_contents($directory.'/.env'));
            self::assertSame($c['database'], $parsed['DB_DATABASE']);
            self::assertSame('true', $parsed['HADIR_LEGACY_PROTECTED']);
            self::assertSame('existing-key', $parsed['APP_KEY']);
            self::assertCount(1, glob($directory.'/.env.before-legacy-*'));
            foreach ($before as $table => $rows) {
                self::assertSame($rows, DB::table($table)->orderBy($table === 'login_attempts' ? 'attempt_key' : 'id')->get()->toJson(), $table.' must not change');
            }
        } finally {
            app()->useEnvironmentPath($oldPath);
            foreach (array_merge(glob($directory.'/*'), glob($directory.'/.*')) as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($directory);
        }
    }
}
