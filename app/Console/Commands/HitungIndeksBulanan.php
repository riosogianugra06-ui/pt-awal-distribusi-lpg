<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Kuota\IndeksBulananService;
use Illuminate\Console\Command;
use InvalidArgumentException;

class HitungIndeksBulanan extends Command
{
    protected $signature = 'indeks:hitung-bulanan
        {--bulan= : Bulan yang dihitung (YYYY-MM), default bulan berjalan}
        {--ulang : Hitung ulang bulan yang sudah pernah dihitung}';

    protected $description = 'Menghitung indeks pangkalan otomatis dari pengambilan tiga bulan sebelumnya';

    public function handle(IndeksBulananService $service): int
    {
        $bulan = (string) ($this->option('bulan') ?: now()->format('Y-m'));

        $aktor = User::query()
            ->where('role', 'pemilik')
            ->where('status', 'aktif')
            ->orderBy('id_user')
            ->first();

        if ($aktor === null) {
            $this->error('Tidak ada akun pemilik aktif untuk menjadi aktor audit.');

            return self::FAILURE;
        }

        try {
            $hasil = $service->hitung($bulan, $aktor, (bool) $this->option('ulang'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($hasil['dilewati']) {
            $this->warn($hasil['pesan']);

            return self::SUCCESS;
        }

        $this->info($hasil['pesan']);
        $this->line('Sumber data: '.$hasil['sumber_data'].'.');
        $this->line('Total pengambilan: '.number_format($hasil['total_pengambilan'], 0, ',', '.').' tabung.');
        $this->line('Pangkalan: '.$hasil['jumlah_pangkalan'].' aktif; '.
            $hasil['berubah'].' indeks berubah; '.
            $hasil['tanpa_data'].' tanpa data (indeks kosong).');

        return self::SUCCESS;
    }
}
