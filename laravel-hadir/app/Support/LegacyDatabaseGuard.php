<?php

namespace App\Support;

final class LegacyDatabaseGuard
{
    public static function check(?string $command): void
    {
        if (! config('hadir.LEGACY_PROTECTED')) {
            return;
        }
        if (in_array($command, ['migrate', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:wipe', 'db:seed', 'hadir:demo', 'hadir:regression'], true)) {
            throw new \RuntimeException('Database lama terlindungi: '.$command.' diblokir. Uji perubahan skema pada salinan terpisah; koneksi langsung tidak membutuhkan migrasi.');
        }
    }
}
