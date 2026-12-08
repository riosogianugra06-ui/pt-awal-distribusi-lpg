<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Data mandiri untuk Test Suite 01 (TC-001 s.d. TC-007). */
class Seeder01AuthAkun extends Seeder
{
    public function run(): void
    {
        // Baseline penuh memastikan seluruh akun uji dibuat dengan password awal.
        $this->call(DataUjiSeeder::class);
    }
}
