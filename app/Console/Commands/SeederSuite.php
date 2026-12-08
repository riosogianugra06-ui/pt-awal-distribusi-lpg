<?php

namespace App\Console\Commands;

use Database\Seeders\SeederTestSuite;
use Illuminate\Console\Command;

class SeederSuite extends Command
{
    protected $signature = 'seeder:suite {nomor : Nomor suite 01 sampai 07}';

    protected $description = 'Menyiapkan data mandiri untuk satu Test Suite STQA';

    public function handle(): int
    {
        $nomor = str_pad(trim((string) $this->argument('nomor')), 2, '0', STR_PAD_LEFT);
        if (! isset(SeederTestSuite::SUITE[$nomor])) {
            $this->error('Suite '.$nomor.' tidak dikenal. Pilih 01 sampai 07.');
            return self::INVALID;
        }

        $this->call('db:seed', ['--class' => SeederTestSuite::SUITE[$nomor]]);
        return self::SUCCESS;
    }
}
