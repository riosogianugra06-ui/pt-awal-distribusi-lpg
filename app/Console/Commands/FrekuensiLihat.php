<?php

namespace App\Console\Commands;

use App\Models\SuratAlokasi;
use App\Services\Kuota\FrekuensiService;
use Illuminate\Console\Command;

/**
 * Pratinjau (dry-run) frekuensi kirim otomatis untuk satu SA tanpa menyimpan apa pun.
 */
class FrekuensiLihat extends Command
{
    protected $signature = 'frekuensi:lihat
        {--sa= : ID SA baru (id_sa); SA basis adalah SA terakhir yang selesai sebelum SA ini}
        {--semua : Tampilkan juga pangkalan yang frekuensinya tetap}';

    protected $description = 'Melihat hasil hitung frekuensi kirim otomatis untuk sebuah SA tanpa menyimpan';

    public function handle(FrekuensiService $service): int
    {
        $sa = $this->ambilSa();
        if ($sa === null) {
            return self::FAILURE;
        }

        return $this->tampilkan($service, $sa, (bool) $this->option('semua'));
    }

    protected function ambilSa(): ?SuratAlokasi
    {
        $id = $this->option('sa');
        if ($id === null || ! ctype_digit((string) $id)) {
            $this->error('Isi --sa=<id_sa> dengan angka.');

            return null;
        }

        $sa = SuratAlokasi::query()->find((int) $id);
        if ($sa === null) {
            $this->error('SA dengan id '.$id.' tidak ditemukan.');
        }

        return $sa;
    }

    protected function tampilkan(FrekuensiService $service, SuratAlokasi $sa, bool $semua): int
    {
        $rencana = $service->rencana($sa);

        $this->line('SA: '.$sa->nomor_sa.' ('.$service->labelPeriode($sa).')');

        if ($rencana['basis'] === null) {
            $this->warn($rencana['dilewati']);

            return self::SUCCESS;
        }

        $this->line('SA basis: '.$rencana['basis']->nomor_sa.' ('.$service->labelPeriode($rencana['basis']).'), '.
            $rencana['hari_kerja'].' hari kerja'.($rencana['hari_kerja'] > 7 ? ' (dinormalisasi ke 6 hari)' : ''));

        if ($rencana['dilewati'] !== null) {
            $this->warn($rencana['dilewati']);

            return self::SUCCESS;
        }

        $baris = collect($rencana['baris']);
        $tampil = $semua ? $baris : $baris->where('keterangan', '!=', 'Tetap');

        $this->table(
            ['Kode', 'Hari kirim', 'Lama', 'Baru', 'Keterangan'],
            $tampil->map(fn (array $b): array => [$b['kode'], $b['hari_kirim'], $b['lama'], $b['baru'], $b['keterangan']])->all()
        );

        $this->line($baris->count().' pangkalan dihitung; '.
            $baris->where('keterangan', 'Berubah')->count().' berubah; '.
            $baris->filter(fn (array $b): bool => str_starts_with($b['keterangan'], 'Dilewati'))->count().' dilewati.');

        return self::SUCCESS;
    }
}
