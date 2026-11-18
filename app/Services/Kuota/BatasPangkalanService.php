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
    /**
     * Total kuota pangkalan pada bulan berjalan. Kuota tanggal yang sedang
     * dihitung tidak ikut, sedangkan seluruh pengalihan masuk bulan itu ikut.
     */
    public function totalBulanBerjalan(int $idPangkalan, CarbonInterface|string $tanggal): int
    {
        $tgl = $this->tanggal($tanggal);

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

    /**
     * Kuota harian pangkalan pada satu tanggal (0 bila tidak punya kuota).
     */
    public function kuotaHarian(int $idPangkalan, CarbonInterface|string $tanggal): int
    {
        $tgl = $this->tanggal($tanggal);

        return (int) KuotaHarian::query()
            ->where('id_pangkalan', $idPangkalan)
            ->whereDate('tanggal', $tgl->toDateString())
            ->sum('kuota_tabung');
    }

    /**
     * Jumlah pengalihan masuk ke pangkalan pada satu tanggal.
     */
    public function pengalihanMasukHarian(int $idPangkalan, CarbonInterface|string $tanggal): int
    {
        $tgl = $this->tanggal($tanggal);

        return (int) Pengalihan::query()
            ->where('id_pangkalan_tujuan', $idPangkalan)
            ->whereDate('tanggal', $tgl->toDateString())
            ->sum('jumlah_dialihkan');
    }

    /**
     * Rincian batas harian penerima: kuota tanggal itu + pengalihan masuk.
     *
     * @return array{kuota: int, pengalihan_masuk: int, sebelum: int}
     */
    public function rincianHarian(int $idPangkalan, CarbonInterface|string $tanggal): array
    {
        $kuota = $this->kuotaHarian($idPangkalan, $tanggal);
        $pengalihan = $this->pengalihanMasukHarian($idPangkalan, $tanggal);

        return [
            'kuota' => $kuota,
            'pengalihan_masuk' => $pengalihan,
            'sebelum' => $kuota + $pengalihan,
        ];
    }

    private function tanggal(CarbonInterface|string $tanggal): Carbon
    {
        return $tanggal instanceof CarbonInterface
            ? Carbon::instance($tanggal)
            : Carbon::parse($tanggal);
    }
}
