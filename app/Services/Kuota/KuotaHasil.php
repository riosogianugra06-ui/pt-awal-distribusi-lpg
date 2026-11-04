<?php

namespace App\Services\Kuota;

/**
 * Hasil lengkap KuotaRuleEngine::hitungKuota() untuk satu tanggal SA.
 *
 * - `total`         : Σ kuota akhir seluruh pangkalan yang dicentang.
 * - `terpotong`     : Σ (usulan − kuota) akibat R4/R5.
 * - `belumTerbagi`  : D − total (boleh negatif bila melebihi SA).
 * - `bolehSimpan`   : true bila semua usulan terisi dan total ≤ D (R6).
 */
final class KuotaHasil
{
    /**
     * @param array<int, KuotaBaris> $baris
     */
    public function __construct(
        public readonly array $baris,
        public readonly int $total,
        public readonly int $terpotong,
        public readonly int $belumTerbagi,
        public readonly bool $bolehSimpan,
    ) {
    }
}
