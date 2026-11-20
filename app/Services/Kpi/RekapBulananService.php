<?php

namespace App\Services\Kpi;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Rekap bulanan per pangkalan (F-13, docs/03-aturan-bisnis.md bagian 9).
 *
 * Angka rekap tidak dihitung ulang dengan rumus sendiri: seluruh agregasi
 * diambil dari KpiService::rekapBulanan() agar sumber data dan hasilnya sama
 * dengan penilaian kinerja pangkalan.
 */
class RekapBulananService
{
    public const HEADER_CSV = [
        'kode_pangkalan',
        'nama',
        'area',
        'indeks_bulan',
        'hari_kirim',
        'total_kuota',
        'total_terkirim',
        'total_sisa',
        'pengalihan_keluar',
        'pengalihan_masuk',
        'rasio_ambil_persen',
    ];

    public function __construct(
        private KpiService $kpi,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{
     *     bulan: string,
     *     dari: Carbon,
     *     sampai: Carbon,
     *     ringkasan: array<string, int>,
     *     pangkalan: Collection<int, array<string, mixed>>
     * }
     */
    public function rekapBulanan(CarbonInterface|string $bulan): array
    {
        return $this->kpi->rekapBulanan($this->tanggalAwal($bulan));
    }

    /**
     * Nama alternatif agar pemanggil dapat memakai istilah rekap/data.
     *
     * @return array<string, mixed>
     */
    public function rekap(CarbonInterface|string $bulan): array
    {
        return $this->rekapBulanan($bulan);
    }

    /**
     * @return array<string, mixed>
     */
    public function data(CarbonInterface|string $bulan): array
    {
        return $this->rekapBulanan($bulan);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function baris(CarbonInterface|string $bulan): Collection
    {
        return $this->rekapBulanan($bulan)['pangkalan'];
    }

    /**
     * Daftar bulan untuk halaman Rekap Bulanan: setiap bulan yang punya SA
     * atau jadwal, ditambah bulan berjalan, diurutkan dari yang terbaru.
     * Angka kuota, terkirim, dan dialihkan diambil dari KpiService::ringkasan()
     * agar sama dengan Penilaian Kinerja Pangkalan dan isi CSV.
     *
     * @return Collection<int, array{
     *     bulan: string,
     *     dok_sa: int,
     *     total_sa: int,
     *     total_kuota: int,
     *     terkirim: int,
     *     dialihkan: int,
     *     rasio_ambil_persen: float|null,
     *     berjalan: bool,
     *     ada_data: bool
     * }>
     */
    public function daftarBulan(): Collection
    {
        $bulanIni = now()->format('Y-m');

        $tanggal = DB::table('sa_harian')->distinct()->pluck('tanggal')
            ->merge(DB::table('jadwal_rute')->distinct()->pluck('tanggal'));

        $daftar = $tanggal
            ->map(static fn ($nilai): string => Carbon::parse((string) $nilai)->format('Y-m'))
            ->push($bulanIni)
            ->unique()
            ->filter(static fn (string $bulan): bool => $bulan <= $bulanIni)
            ->sortDesc()
            ->values();

        return $daftar->map(function (string $bulan) use ($bulanIni): array {
            $awal = $this->tanggalAwal($bulan);
            $akhir = $awal->copy()->endOfMonth()->startOfDay();

            $dokSa = DB::table('surat_alokasi')
                ->whereDate('periode_awal', '>=', $awal->toDateString())
                ->whereDate('periode_awal', '<=', $akhir->toDateString())
                ->count();

            $totalSa = (int) DB::table('sa_harian')
                ->whereDate('tanggal', '>=', $awal->toDateString())
                ->whereDate('tanggal', '<=', $akhir->toDateString())
                ->sum('jumlah_tabung');

            $ringkasan = $this->kpi->ringkasan($awal, $akhir);
            $kuota = $ringkasan['kuota_terjadwal'];

            return [
                'bulan' => $bulan,
                'dok_sa' => $dokSa,
                'total_sa' => $totalSa,
                'total_kuota' => $kuota,
                'terkirim' => $ringkasan['terkirim'],
                'dialihkan' => $ringkasan['pengalihan_total'],
                'rasio_ambil_persen' => $kuota > 0
                    ? round(($ringkasan['terkirim'] / $kuota) * 100, 1)
                    : null,
                'berjalan' => $bulan === $bulanIni,
                'ada_data' => $dokSa > 0 || $totalSa > 0 || $kuota > 0,
            ];
        });
    }

    /**
     * Total satu bulan untuk baris "Total" pada pratinjau.
     *
     * @param  Collection<int, array<string, mixed>>  $pangkalan
     * @return array<string, int|float|null>
     */
    public function totalBaris(Collection $pangkalan): array
    {
        $kuota = (int) $pangkalan->sum('total_kuota');
        $terkirim = (int) $pangkalan->sum('total_terkirim');

        return [
            'hari_kirim' => null,
            'total_kuota' => $kuota,
            'total_terkirim' => $terkirim,
            'total_sisa' => (int) $pangkalan->sum('total_sisa'),
            'pengalihan_keluar' => (int) $pangkalan->sum('pengalihan_keluar'),
            'pengalihan_masuk' => (int) $pangkalan->sum('pengalihan_masuk'),
            'rasio_ambil_persen' => $kuota > 0 ? round(($terkirim / $kuota) * 100, 1) : null,
        ];
    }

    /**
     * Menulis CSV lengkap (BOM UTF-8 + header + baris) ke handle yang diberikan.
     *
     * @param  resource  $handle
     * @param  array<string, mixed>  $data
     */
    public function tulisCsv(array $data, $handle): void
    {
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, self::HEADER_CSV, ';');

        foreach ($data['pangkalan'] as $baris) {
            $indeks = $baris['indeks_bulan'] ?? null;
            $rasio = $baris['rasio_ambil_persen'] ?? null;

            fputcsv($handle, [
                $this->selAman((string) $baris['kode_pangkalan']),
                $this->selAman((string) $baris['nama_pangkalan']),
                $this->selAman((string) $baris['area']),
                $indeks === null || $indeks === ''
                    ? ''
                    : number_format((float) $indeks, 6, ',', ''),
                (string) ((int) $baris['hari_kirim']),
                (string) ((int) $baris['total_kuota']),
                (string) ((int) $baris['total_terkirim']),
                (string) ((int) $baris['total_sisa']),
                (string) ((int) $baris['pengalihan_keluar']),
                (string) ((int) $baris['pengalihan_masuk']),
                $rasio === null || $rasio === ''
                    ? ''
                    : number_format((float) $rasio, 1, ',', ''),
            ], ';');
        }
    }

    /**
     * Isi CSV sebagai string; dipakai pengujian dan pemakaian langsung.
     */
    public function csv(CarbonInterface|string $bulan): string
    {
        $handle = fopen('php://temp', 'r+');
        $this->tulisCsv($this->rekapBulanan($bulan), $handle);
        rewind($handle);
        $isi = (string) stream_get_contents($handle);
        fclose($handle);

        return $isi;
    }

    public function namaBerkas(CarbonInterface|string $bulan): string
    {
        return 'rekap-'.$this->tanggalAwal($bulan)->format('Y-m').'.csv';
    }

    /**
     * Catat aktivitas unduh pada rantai audit. Rekap tidak mengubah data
     * bisnis, sehingga dipakai aksi "tambah" dengan keterangan bulan.
     */
    public function catatUnduhan(User $aktor, CarbonInterface|string $bulan): AuditLog
    {
        $kunciBulan = $this->tanggalAwal($bulan)->format('Y-m');

        return $this->auditLogger->catat(
            $aktor,
            'rekap_bulanan',
            null,
            'tambah',
            null,
            ['bulan' => $kunciBulan],
            'Unduh rekap bulanan '.$kunciBulan,
        );
    }

    /**
     * Cegah CSV injection: sel teks yang diawali karakter pemicu rumus diberi
     * awalan kutip tunggal agar tetap dibaca Excel sebagai teks.
     */
    private function selAman(string $nilai): string
    {
        if (preg_match('/^[=+\-@\t\r]/', $nilai) === 1) {
            return "'".$nilai;
        }

        return $nilai;
    }

    private function tanggalAwal(CarbonInterface|string $bulan): Carbon
    {
        if ($bulan instanceof CarbonInterface) {
            return Carbon::instance($bulan)->startOfMonth();
        }

        $teks = trim($bulan);

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $teks) === 1) {
            return Carbon::createFromFormat('!Y-m', $teks)->startOfMonth();
        }

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])-\d{2}$/', $teks) === 1) {
            return Carbon::parse($teks)->startOfMonth();
        }

        throw new InvalidArgumentException('Format bulan harus YYYY-MM.');
    }
}
