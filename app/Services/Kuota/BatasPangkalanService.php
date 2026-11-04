<?php

namespace App\Services\Kuota;

use App\Models\KuotaHarian;
use App\Models\Pengalihan;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Pemeriksaan batas pangkalan (docs/03-aturan-bisnis.md bagian 2).
 *
 * `totalBulanBerjalan()` = Σ kuota_harian pangkalan pada bulan kalender yang
 * sama TANPA tanggal yang sedang dihitung, ditambah Σ pengalihan masuk pada
 * bulan yang sama. Pengalihan masuk ikut dihitung sesuai asumsi dokumen.
 */
class BatasPangkalanService
{
    public function totalBulanBerjalan(int $idPangkalan, CarbonInterface|string $tanggal): int
    {
        $tgl = $tanggal instanceof CarbonInterface
            ? Carbon::instance($tanggal)
            : Carbon::parse($tanggal);

        // whereYear/whereMonth dipakai agar cocok di MySQL maupun SQLite
        // (kolom DATE bisa tersimpan dengan komponen waktu di SQLite).
        $kuota = (int) KuotaHarian::query()
            ->where('id_pangkalan', $idPangkalan)
            ->whereYear('tanggal', $tgl->year)
            ->whereMonth('tanggal', $tgl->month)
            ->whereDate('tanggal', '!=', $tgl->toDateString())
            ->sum('kuota_tabung');

        $pengalihan = (int) Pengalihan::query()
            ->where('id_pangkalan_tujuan', $idPangkalan)
            ->whereYear('tanggal', $tgl->year)
            ->whereMonth('tanggal', $tgl->month)
            ->sum('jumlah_dialihkan');

        return $kuota + $pengalihan;
    }
}
