<?php

namespace Database\Seeders;

use Database\Seeders\Support\SuiteFixture;
use Illuminate\Database\Seeder;

class Seeder04RealisasiPengalihan extends Seeder
{
    public function run(): void
    {
        $this->call(DataUjiSeeder::class);
        // TC-031 creates the four realisations and the two unread notifications.
        SuiteFixture::todayRoutes(false, true);
    }
}
