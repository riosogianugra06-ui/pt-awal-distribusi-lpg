<?php

namespace App\Services\Kpi;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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
