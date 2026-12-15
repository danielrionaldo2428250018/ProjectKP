<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (\Illuminate\Support\Facades\Artisan::call('hadir:demo') !== 0) {
            throw new \RuntimeException('Seeder hanya untuk database demo kosong. Gunakan hadir:create-admin untuk pemasangan nyata.');
        }
    }
}
