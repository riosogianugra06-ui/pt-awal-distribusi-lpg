<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class Seeder07DataMaster extends Seeder
{
    public function run(): void
    {
        $this->call(DataUjiSeeder::class);
    }
}
