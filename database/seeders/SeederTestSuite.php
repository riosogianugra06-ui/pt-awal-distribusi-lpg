<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Menjalankan seeder milik satu Test Suite berdasarkan nomor suite.
 *
 * Pemakaian (dari folder aplikasi):
 *   php artisan db:seed --class=SeederTestSuite -- 01
 */
class SeederTestSuite extends Seeder
{
    use WithoutModelEvents;

    /** @var array<string, class-string<Seeder>> */
    public const SUITE = [
        '01' => Seeder01AuthAkun::class,
        '02' => Seeder02Operasional::class,
        '03' => Seeder03WhatsappSupir::class,
        '04' => Seeder04RealisasiPengalihan::class,
        '05' => Seeder05AuditLog::class,
        '06' => Seeder06KinerjaPrediksiRekap::class,
        '07' => Seeder07DataMaster::class,
    ];

    public function run(): void
    {
        $nomor = $this->argumentNomor();

        if ($nomor === null) {
            $this->command?->error('Sebutkan nomor suite, mis. "php artisan seeder:suite 01".');
            $this->command?->line('Tersedia: '.implode(', ', array_keys(self::SUITE)));

            return;
        }

        if (! isset(self::SUITE[$nomor])) {
            $this->command?->error('Suite '.$nomor.' tidak dikenal. Tersedia: '.implode(', ', array_keys(self::SUITE)));

            return;
        }

        $this->command?->info('Menjalankan seeder Test Suite '.$nomor.'.');
        $this->call(self::SUITE[$nomor]);
        $this->command?->info('Seeder Test Suite '.$nomor.' selesai.');
    }

    private function argumentNomor(): ?string
    {
        $nomor = $this->command?->argument('nomor');

        if (is_string($nomor) && trim($nomor) !== '') {
            return str_pad(trim($nomor), 2, '0', STR_PAD_LEFT);
        }

        return null;
    }
}
