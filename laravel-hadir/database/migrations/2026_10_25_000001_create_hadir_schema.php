<?php

use App\Support\HadirRuntime;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        if (! str_ends_with((string) config('database.connections.mysql.database'), '_test') && ! config('hadir.ALLOW_DATABASE_UPGRADE')) {
            throw new RuntimeException('Gunakan database salinan berakhiran _test. Untuk pemasangan terencana setelah backup, set HADIR_ALLOW_DATABASE_UPGRADE=true.');
        }
        HadirRuntime::database();
        require database_path('upgrades/migrate.php');
        require database_path('upgrades/migrate_features.php');
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback otomatis dinonaktifkan untuk menjaga riwayat absensi. Pulihkan backup database terverifikasi secara terencana.');
    }
};
