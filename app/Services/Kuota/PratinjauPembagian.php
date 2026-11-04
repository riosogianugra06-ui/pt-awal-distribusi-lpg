<?php

namespace App\Services\Kuota;

use App\Models\SaHarian;

/**
 * Data siap tampil untuk halaman Pembagian Kuota (US-04).
 *
 * Objek ini hanya nilai. Angka kuota berasal dari KuotaRuleEngine yang sama
 * dengan proses simpan, sehingga pratinjau di browser tidak pernah menjadi
 * sumber kebenaran saat menyimpan.
 */
final class PratinjauPembagian
{
    /**
     * @param  array<int, array<string, mixed>>  $baris
     */
    public function __construct(
        public readonly ?SaHarian $saHarian,
        public readonly int $jumlahSa,
        public readonly int $mingguan,
        public readonly int $totalPangkalan,
        public readonly int $penerima,
        public readonly array $baris,
        public readonly int $totalKuota,
        public readonly int $totalTerpotong,
        public readonly int $belumTerbagi,
        public readonly bool $bolehSimpan,
        public readonly int $jumlahManual,
        public readonly bool $perluAlasan,
    ) {}

    /**
     * Bentuk JSON untuk endpoint pratinjau (POST /admin/pembagian/{sa}/hitung).
     *
     * @return array<string, mixed>
     */
    public function keArray(): array
    {
        return [
            'sa_harian' => $this->saHarian === null ? null : [
                'id_sa_harian' => (int) $this->saHarian->id_sa_harian,
                'tanggal' => $this->saHarian->tanggal->format('Y-m-d'),
                'jumlah_tabung' => (int) $this->saHarian->jumlah_tabung,
                'mingguan' => $this->mingguan,
                'nomor_sa' => $this->saHarian->suratAlokasi?->nomor_sa,
                'jenis_sa' => $this->saHarian->suratAlokasi?->jenis_sa,
            ],
            'baris' => $this->baris,
            'ringkasan' => [
                'total_pangkalan' => $this->totalPangkalan,
                'penerima' => $this->penerima,
                'jumlah_sa' => $this->jumlahSa,
                'mingguan' => $this->mingguan,
                'total_kuota' => $this->totalKuota,
                'terpotong' => $this->totalTerpotong,
                'belum_terbagi' => $this->belumTerbagi,
                'boleh_simpan' => $this->bolehSimpan,
                'jumlah_manual' => $this->jumlahManual,
                'perlu_alasan' => $this->perluAlasan,
            ],
        ];
    }
}
