<?php

namespace App\Services\Prediksi;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Prediksi kebutuhan kuota dengan Single Exponential Smoothing (SES)
 * dan pembanding Moving Average 3 periode (docs/03-aturan-bisnis.md bagian 8).
 *
 * Service ini HANYA membaca data. Tidak menyimpan apa pun dan tidak mengubah
 * kuota. Seluruh pengelompokan periode dilakukan di PHP (Carbon), bukan fungsi
 * tanggal MySQL, agar test SQLite dan MySQL memberi hasil yang sama.
 */
class SesService
{
    /**
     * Nama bulan Indonesia untuk label periode.
     *
     * @var array<int, string>
     */
    private const BULAN = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * Hitung F(1..n+1).
     *
     * F(1) = X(1); F(t+1) = alpha * X(t) + (1 - alpha) * F(t).
     * Indeks array hasil adalah 1..n+1 agar sama dengan notasi dokumen.
     *
     * @param  array<int, int|float>  $x  data aktual X(1..n), indeks 0..n-1
     * @return array<int, float>
     */
    public function ses(array $x, float $alpha): array
    {
        $n = count($x);

        if ($n === 0) {
            return [];
        }

        if ($alpha <= 0.0 || $alpha >= 1.0) {
            throw new InvalidArgumentException('Alpha harus bernilai antara 0 dan 1 (eksklusif).');
        }

        $f = [1 => (float) $x[0]];

        // F(t+1) memakai X(t); untuk t = n hasilnya adalah prediksi F(n+1).
        for ($t = 1; $t <= $n; $t++) {
            $aktual = (float) $x[$t - 1];
            $f[$t + 1] = $alpha * $aktual + (1 - $alpha) * $f[$t];
        }

        return $f;
    }

    /**
     * MAPE = rata-rata |X(t) - F(t)| / X(t) * 100 untuk t = 2..n.
     * X(t) = 0 dilewati agar tidak terjadi pembagian dengan nol.
     *
     * @param  array<int, int|float>  $x  data aktual, indeks 0..n-1
     * @param  array<int, float>  $f  hasil ses(), indeks 1..n+1
     */
    public function mape(array $x, array $f): float
    {
        return $this->mapeDari($x, $f, 2);
    }

    /**
     * Kategori MAPE menurut Lewis (docs/03-aturan-bisnis.md bagian 8).
     */
    public function kategoriMape(float $mape): string
    {
        if ($mape < 10.0) {
            return 'Sangat baik';
        }

        if ($mape < 20.0) {
            return 'Baik';
        }

        if ($mape <= 50.0) {
            return 'Cukup';
        }

        return 'Buruk';
    }

    /**
     * Coba alpha 0,1 sampai 0,9, hitung MAPE masing-masing, lalu pilih yang
     * terkecil. Bila MAPE sama (toleransi 1e-9), alpha terkecil yang dipakai.
     *
     * @param  array<int, int|float>  $x
     * @return array{
     *     rows: array<int, array{alpha: float, mape: float, prediksi: float, f: array<int, float>}>,
     *     terbaik: array{alpha: float, mape: float, prediksi: float, f: array<int, float>},
     *     alpha_terbaik: float,
     *     mape_terbaik: float
     * }
     */
    public function gridAlpha(array $x): array
    {
        $rows = [];
        $terbaik = null;

        for ($i = 1; $i <= 9; $i++) {
            $alpha = round($i / 10, 1);
            $f = $this->ses($x, $alpha);
            $baris = [
                'alpha' => $alpha,
                'mape' => $this->mape($x, $f),
                'prediksi' => $f[count($x) + 1],
                'f' => $f,
            ];
            $rows[] = $baris;

            // Perbandingan dengan toleransi, bukan ==, untuk menghindari
            // kesalahan pembulatan float.
            if ($terbaik === null || $baris['mape'] < $terbaik['mape'] - 1e-9) {
                $terbaik = $baris;
            }
        }

        return [
            'rows' => $rows,
            'terbaik' => $terbaik,
            'alpha_terbaik' => $terbaik['alpha'],
            'mape_terbaik' => $terbaik['mape'],
        ];
    }

    /**
     * Moving Average 3 periode sebagai pembanding (KPI-09).
     *
     * F(t) = rata-rata X(t-3..t-1) untuk t >= 4. Prediksi berikutnya
     * F(n+1) = rata-rata X(n-2..n). Dengan < 4 periode, MA3 belum tersedia.
     *
     * @param  array<int, int|float>  $x
     * @return array{tersedia: bool, f: array<int, float>, mape: float|null, prediksi: float|null}
     */
    public function movingAverage3(array $x): array
    {
        $n = count($x);

        if ($n < 4) {
            return [
                'tersedia' => false,
                'f' => [],
                'mape' => null,
                'prediksi' => null,
            ];
        }

        $f = [];
        for ($t = 4; $t <= $n; $t++) {
            $f[$t] = (
                (float) $x[$t - 4]
                + (float) $x[$t - 3]
                + (float) $x[$t - 2]
            ) / 3;
        }

        $prediksi = (
            (float) $x[$n - 3]
            + (float) $x[$n - 2]
            + (float) $x[$n - 1]
        ) / 3;
        $f[$n + 1] = $prediksi;

        return [
            'tersedia' => true,
            'f' => $f,
            'mape' => $this->mapeDari($x, $f, 4),
            'prediksi' => $prediksi,
        ];
    }

    /**
     * Apakah jumlah periode memenuhi batas minimal dari config.
     *
     * @param  array<int, mixed>  $x
     */
    public function cukupData(array $x): bool
    {
        return count($x) >= (int) config('kuota.min_periode_ses', 3);
    }

    /**
     * Deret aktual X(t) satu pangkalan per periode selesai.
     *
     * X(t) = jumlah realisasi.tabung_terkirim (dikonfirmasi/dikoreksi, tanggal
     * diambil dari jadwal_rute.tanggal) + jumlah pengalihan masuk
     * (pengalihan.id_pangkalan_tujuan, pengalihan.tanggal).
     *
     * Periode berjalan tidak dipakai. Periode kosong di antara periode pertama
     * dan terakhir diisi 0. Bulanan = bulan kalender, mingguan = Senin–Minggu.
     *
     * @return array<int, array{kunci: string, label: string, mulai: string, selesai: string, total: int}>
     */
    public function deretAktual(
        int $idPangkalan,
        string $periode = 'bulanan',
        ?Carbon $sekarang = null
    ): array {
        if (! in_array($periode, ['bulanan', 'mingguan'], true)) {
            throw new InvalidArgumentException('Periode harus bulanan atau mingguan.');
        }

        $batas = ($sekarang?->copy() ?? Carbon::now())->startOfDay();

        $peta = [];

        $realisasi = DB::table('realisasi')
            ->join('jadwal_rute', 'realisasi.id_jadwal', '=', 'jadwal_rute.id_jadwal')
            ->join('kuota_harian', 'jadwal_rute.id_kuota', '=', 'kuota_harian.id_kuota')
            ->where('kuota_harian.id_pangkalan', $idPangkalan)
            ->whereIn('realisasi.status', ['dikonfirmasi', 'dikoreksi'])
            ->select([
                'jadwal_rute.tanggal as tanggal',
                'realisasi.tabung_terkirim as jumlah',
            ])
            ->get();

        foreach ($realisasi as $baris) {
            $this->tambahkanKePeta($peta, Carbon::parse($baris->tanggal), (int) $baris->jumlah, $periode, $batas);
        }

        $pengalihan = DB::table('pengalihan')
            ->where('id_pangkalan_tujuan', $idPangkalan)
            ->select([
                'pengalihan.tanggal as tanggal',
                'pengalihan.jumlah_dialihkan as jumlah',
            ])
            ->get();

        foreach ($pengalihan as $baris) {
            $this->tambahkanKePeta($peta, Carbon::parse($baris->tanggal), (int) $baris->jumlah, $periode, $batas);
        }

        if ($peta === []) {
            return [];
        }

        ksort($peta);
        $kunci = array_keys($peta);

        $kursor = $peta[$kunci[0]]['mulai']->copy();
        $akhir = $peta[$kunci[count($kunci) - 1]]['mulai']->copy();

        $hasil = [];
        while ($kursor->lte($akhir)) {
            if ($periode === 'mingguan') {
                $kunciPeriode = $kursor->format('Y-m-d');
                $mulai = $kursor->copy();
                $selesai = $kursor->copy()->addDays(6)->startOfDay();
                $berikut = $kursor->copy()->addWeek()->startOfWeek(Carbon::MONDAY);
            } else {
                $kunciPeriode = $kursor->format('Y-m');
                $mulai = $kursor->copy();
                $selesai = $kursor->copy()->endOfMonth()->startOfDay();
                $berikut = $kursor->copy()->addMonthNoOverflow()->startOfMonth();
            }

            $hasil[] = [
                'kunci' => $kunciPeriode,
                'label' => $this->labelPeriode($mulai, $periode),
                'mulai' => $mulai->toDateString(),
                'selesai' => $selesai->toDateString(),
                'total' => $peta[$kunciPeriode]['total'] ?? 0,
            ];

            $kursor = $berikut;
        }

        return $hasil;
    }

    /**
     * Label periode Indonesia: "November 2026" atau "Pekan 16.11.2026".
     */
    public function labelPeriode(Carbon $mulai, string $periode): string
    {
        if ($periode === 'mingguan') {
            return 'Pekan '.$mulai->format('d.m.Y');
        }

        return self::BULAN[$mulai->month].' '.$mulai->year;
    }

    /**
     * Awal periode setelah periode terakhir pada deret.
     *
     * @param  array<int, array{mulai: string}>  $deret
     */
    public function mulaiPeriodeBerikutnya(array $deret, string $periode): ?Carbon
    {
        if ($deret === []) {
            return null;
        }

        $terakhir = Carbon::parse($deret[count($deret) - 1]['mulai']);

        return $periode === 'mingguan'
            ? $terakhir->copy()->addWeek()->startOfWeek(Carbon::MONDAY)
            : $terakhir->copy()->addMonthNoOverflow()->startOfMonth();
    }

    /**
     * MAPE mulai dari indeks periode tertentu (2 untuk SES, 4 untuk MA3).
     *
     * @param  array<int, int|float>  $x
     * @param  array<int, float>  $f
     */
    private function mapeDari(array $x, array $f, int $mulai): float
    {
        $n = count($x);
        $jumlah = 0.0;
        $hitung = 0;

        for ($t = $mulai; $t <= $n; $t++) {
            $aktual = (float) $x[$t - 1];

            if ($aktual === 0.0) {
                continue;
            }

            $prediksi = (float) ($f[$t] ?? 0.0);
            $jumlah += abs($aktual - $prediksi) / $aktual;
            $hitung++;
        }

        return $hitung === 0 ? 0.0 : $jumlah / $hitung * 100;
    }

    /**
     * @param  array<string, array{mulai: Carbon, selesai: Carbon, total: int}>  $peta
     */
    private function tambahkanKePeta(
        array &$peta,
        Carbon $tanggal,
        int $jumlah,
        string $periode,
        Carbon $batas
    ): void {
        [$kunci, $mulai, $selesai] = $this->periodeUntuk($tanggal, $periode);

        // Hanya periode yang sudah selesai; periode berjalan tidak dipakai.
        if (! $selesai->lt($batas)) {
            return;
        }

        if (! isset($peta[$kunci])) {
            $peta[$kunci] = ['mulai' => $mulai, 'selesai' => $selesai, 'total' => 0];
        }

        $peta[$kunci]['total'] += $jumlah;
    }

    /**
     * @return array{0: string, 1: Carbon, 2: Carbon}
     */
    private function periodeUntuk(Carbon $tanggal, string $periode): array
    {
        if ($periode === 'mingguan') {
            $mulai = $tanggal->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
            $selesai = $mulai->copy()->addDays(6)->startOfDay();

            return [$mulai->format('Y-m-d'), $mulai, $selesai];
        }

        $mulai = $tanggal->copy()->startOfMonth()->startOfDay();
        $selesai = $tanggal->copy()->endOfMonth()->startOfDay();

        return [$mulai->format('Y-m'), $mulai, $selesai];
    }
}
