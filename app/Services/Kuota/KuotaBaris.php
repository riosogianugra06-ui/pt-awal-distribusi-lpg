<?php

namespace App\Services\Kuota;

/**
 * Satu baris hasil perhitungan RBR (R1–R6) untuk satu pangkalan.
 *
 * Objek ini hanya nilai (tidak menyimpan apa pun). Status `kosong` dan `nol`
 * adalah status tampilan, bukan nilai `kuota_harian.status_batas`:
 * - `nol`    : R1 (tanggal tidak ada di SA atau SA harian = 0).
 * - `kosong` : indeks pangkalan kosong dan admin belum mengisi usulan manual.
 */
final class KuotaBaris
{
    public function __construct(
        public readonly int $id_pangkalan,
        public readonly ?int $jatah,
        public readonly ?int $usulan,
        public readonly int $kuota,
        public readonly string $status,
        public readonly int $terpotong,
    ) {
    }
}
