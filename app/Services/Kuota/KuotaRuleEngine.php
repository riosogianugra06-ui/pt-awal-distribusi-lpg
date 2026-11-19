<?php

namespace App\Services\Kuota;

use App\Models\Pangkalan;
use App\Models\SaHarian;
use InvalidArgumentException;

/**
 * Mesin RBR R1–R6 (docs/03-aturan-bisnis.md bagian 3).
 *
 * `hitungKuota()` MURNI: hanya membaca data dan menghitung, tidak menulis
 * apa pun. Penyimpanan dilakukan PembagianKuotaService::simpan() yang
 * memanggil ulang fungsi ini di server.
 */
class KuotaRuleEngine
{
    public function __construct(
        private BatasPangkalanService $batas,
        private IndeksBulananService $indeksBulanan,
    ) {}

    /**
     * Hitung kuota akhir untuk satu tanggal SA.
     *
     * @param  array<int, int|string>  $idPangkalanDicentang
     * @param  array<int|string, int|string|null>  $usulanManual  usulan dari admin, kunci = id_pangkalan
     *
     * @throws InvalidArgumentException bila tidak ada pangkalan yang dicentang
     */
    public function hitungKuota(
        ?SaHarian $saHarian,
        array $idPangkalanDicentang,
        array $usulanManual = []
    ): KuotaHasil {
        $dicentang = $this->normalisasiId($idPangkalanDicentang);

        // R1: tanggal tidak ada di SA (mis. Minggu).
        if ($saHarian === null) {
            return $this->hasilNol($dicentang, 0);
        }

        $jumlahSa = (int) $saHarian->jumlah_tabung;

        // R1: SA harian 0 (hari libur) → semua kuota 0, tidak perlu disimpan.
        if ($jumlahSa === 0) {
            return $this->hasilNol($dicentang, 0);
        }

        if ($dicentang === []) {
            throw new InvalidArgumentException('Pilih minimal satu pangkalan');
        }

        $mingguan = (int) SaHarian::query()
            ->where('id_sa', $saHarian->id_sa)
            ->sum('jumlah_tabung');

        $manual = $this->normalisasiManual($usulanManual);

        $daftar = Pangkalan::query()
            ->whereIn('id_pangkalan', $dicentang)
            ->orderBy('kode_pangkalan')
            ->get();

        // R2 memakai indeks bulan tanggal SA, dimuat sekaligus untuk semua
        // pangkalan agar tidak ada query indeks di dalam loop.
        $petaIndeks = $this->indeksBulanan->petaIndeks($daftar, $saHarian->tanggal);

        $baris = [];
        $adaUsulanKosong = false;

        foreach ($daftar as $pangkalan) {
            $id = (int) $pangkalan->id_pangkalan;

            // Jatah mingguan hanya bisa dihitung bila indeks terisi.
            $jatah = $this->jatahMingguan($petaIndeks[$id] ?? null, $mingguan);

            $usulan = $this->tentukanUsulan($pangkalan, $jatah, $manual);

            if ($usulan === null) {
                // Indeks kosong dan belum diisi admin: usulan kosong (R2).
                $adaUsulanKosong = true;
                $baris[] = new KuotaBaris($id, $jatah, null, 0, 'kosong', 0);

                continue;
            }

            [$kuota, $status] = $this->terapkanBatas($pangkalan, $usulan, $saHarian);

            $baris[] = new KuotaBaris($id, $jatah, $usulan, $kuota, $status, $usulan - $kuota);
        }

        $total = 0;
        $terpotong = 0;
        foreach ($baris as $b) {
            $total += $b->kuota;
            $terpotong += $b->terpotong;
        }

        $belumTerbagi = $jumlahSa - $total;

        // R6: total kuota akhir tidak boleh melebihi D. Usulan yang masih
        // kosong juga membuat hasil belum boleh disimpan (admin wajib isi).
        $bolehSimpan = ! $adaUsulanKosong && $total <= $jumlahSa;

        return new KuotaHasil($baris, $total, $terpotong, $belumTerbagi, $bolehSimpan);
    }

    /**
     * Hasil R1: semua pangkalan yang dicentang mendapat kuota 0.
     *
     * @param  array<int, int>  $dicentang
     */
    private function hasilNol(array $dicentang, int $jumlahSa): KuotaHasil
    {
        $baris = array_map(
            static fn (int $id) => new KuotaBaris($id, null, null, 0, 'nol', 0),
            $dicentang
        );

        return new KuotaHasil($baris, 0, 0, $jumlahSa, false);
    }

    /**
     * R2: usulan manual menang; bila tidak ada, hitung dari jatah dan frekuensi.
     *
     * @param  array<int, int>  $manual
     */
    private function tentukanUsulan(Pangkalan $pangkalan, ?int $jatah, array $manual): ?int
    {
        $id = (int) $pangkalan->id_pangkalan;

        if (array_key_exists($id, $manual)) {
            return $manual[$id];
        }

        if ($jatah === null) {
            return null;
        }

        return $this->usulanAwal($jatah, (int) $pangkalan->frekuensi_kirim);
    }

    /**
     * R3–R5: pangkalan besar tidak dipotong; reguler dibatasi 125/hari dan
     * 2.900/bulan. Status akhir mengikuti pemotongan terakhir (R5 menimpa R4).
     *
     * @return array{0: int, 1: string}
     */
    private function terapkanBatas(Pangkalan $pangkalan, int $usulan, SaHarian $saHarian): array
    {
        $batasHarian = (int) config('kuota.batas_harian', 125);
        $batasBulanan = (int) config('kuota.batas_bulanan', 2900);

        $bulanBerjalan = $this->batas->totalBulanBerjalan(
            (int) $pangkalan->id_pangkalan,
            $saHarian->tanggal
        );

        if ($pangkalan->pangkalan_besar) {
            $status = ($usulan > $batasHarian || $bulanBerjalan + $usulan > $batasBulanan)
                ? 'melampaui_standar'
                : 'aman';

            return [$usulan, $status];
        }

        $kuota = $usulan;
        $status = 'aman';

        // R4: batas harian.
        if ($kuota > $batasHarian) {
            $kuota = $batasHarian;
            $status = 'dipotong_harian';
        }

        // R5: batas bulanan; status akhir dipotong_bulanan.
        if ($bulanBerjalan + $kuota > $batasBulanan) {
            $kuota = max(0, $batasBulanan - $bulanBerjalan);
            $status = 'dipotong_bulanan';
        }

        return [$kuota, $status];
    }

    /**
     * ROUND(indeks × W) dengan aritmetika integer (tanpa galat float).
     *
     * Dipublikasikan agar halaman pratinjau dapat menampilkan jatah pangkalan
     * yang belum dicentang tanpa menduplikasi rumus R2.
     */
    public function jatahMingguan(?string $indeks, int $mingguan): ?int
    {
        if ($indeks === null || $indeks === '') {
            return null;
        }

        $indeksMikro = (int) round(((float) $indeks) * 1_000_000);

        return intdiv($indeksMikro * $mingguan + 500_000, 1_000_000);
    }

    /**
     * Usulan awal R2 = ⌊ jatah ÷ frekuensi ÷ kelipatan ⌋ × kelipatan.
     */
    public function usulanAwal(?int $jatah, int $frekuensiKirim): ?int
    {
        if ($jatah === null) {
            return null;
        }

        $frekuensi = max(1, $frekuensiKirim);
        $kelipatan = max(1, (int) config('kuota.kelipatan_usulan', 5));

        return intdiv($jatah, $frekuensi * $kelipatan) * $kelipatan;
    }

    /**
     * @param  array<int, int|string>  $id
     * @return array<int, int>
     */
    private function normalisasiId(array $id): array
    {
        $hasil = [];
        foreach ($id as $nilai) {
            $n = (int) $nilai;
            if ($n > 0) {
                $hasil[$n] = $n;
            }
        }

        $hasil = array_values($hasil);
        sort($hasil);

        return $hasil;
    }

    /**
     * @param  array<int|string, int|string|null>  $usulanManual
     * @return array<int, int>
     */
    private function normalisasiManual(array $usulanManual): array
    {
        $hasil = [];
        foreach ($usulanManual as $id => $nilai) {
            if ($nilai === null || $nilai === '') {
                continue;
            }
            $hasil[(int) $id] = max(0, (int) $nilai);
        }

        return $hasil;
    }
}
