<?php

namespace Database\Seeders;

use Database\Seeders\Support\SuiteFixture;
use Illuminate\Database\Seeder;

class Seeder03WhatsappSupir extends Seeder
{
    public function run(): void
    {
        $this->call(DataUjiSeeder::class);
        // TC-029 needs an existing PKL-001 realization with 10 tubes left so
        // the transfer form is rendered after TC-028 prepares WhatsApp data.
        SuiteFixture::todayRoutes(true);
    }
}
