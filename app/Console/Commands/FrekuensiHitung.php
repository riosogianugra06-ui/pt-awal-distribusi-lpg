<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Kuota\FrekuensiService;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung dan menyimpan frekuensi kirim otomatis untuk satu SA.
 * Dengan --kering hasilnya hanya ditampilkan (sama dengan frekuensi:lihat).
 */
class FrekuensiHitung extends FrekuensiLihat
{
    protected $signature = 'frekuensi:hitung
        {--sa= : ID SA baru (id_sa); SA basis adalah SA terakhir yang selesai sebelum SA ini}
        {--kering : Hanya tampilkan hasil, tanpa menyimpan}
        {--semua : Tampilkan juga pangkalan yang frekuensinya tetap}';

    protected $description = 'Menghitung ulang dan menyimpan frekuensi kirim otomatis untuk sebuah SA';

    public function handle(FrekuensiService $service): int
    {
        $sa = $this->ambilSa();
        if ($sa === null) {
            return self::FAILURE;
        }

        $this->tampilkan($service, $sa, (bool) $this->option('semua'));

        if ($this->option('kering')) {
            $this->info('Mode kering: tidak ada data yang disimpan.');

            return self::SUCCESS;
        }

        // Aktor audit: admin yang menginput SA tersebut.
        $aktor = User::query()->find($sa->id_user);
        if ($aktor === null) {
            $this->error('Pengguna penginput SA tidak ditemukan untuk dicatat pada audit log.');

            return self::FAILURE;
        }

        $hasil = DB::transaction(fn () => $service->terapkan($sa, $aktor));

        $hasil['dilewati'] === null ? $this->info($hasil['pesan']) : $this->warn($hasil['pesan']);

        return self::SUCCESS;
    }
}
