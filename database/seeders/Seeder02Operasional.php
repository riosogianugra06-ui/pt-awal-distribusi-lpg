<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class Seeder02Operasional extends Seeder
{
    public function run(): void
    {
        $this->call(DataUjiSeeder::class);
    }
}
