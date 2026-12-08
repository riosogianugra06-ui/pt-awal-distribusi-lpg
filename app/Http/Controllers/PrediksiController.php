<?php

namespace App\Http\Controllers;

use App\Http\Requests\PrediksiRequest;
use App\Models\Pangkalan;
use App\Services\Prediksi\SesService;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Prediksi kebutuhan kuota dengan SES (US-11, halaman 10 docs/07-antarmuka.md).
 * Nilai alpha dipilih otomatis oleh server berdasarkan MAPE terkecil.
 *
 * Halaman hanya membaca data lewat SesService. Tidak ada penyimpanan dan tidak
 * ada perubahan kuota. Grafik dirender Blade sebagai SVG di server; tanpa
 * library CDN dan tanpa inline script (CSP).
 */
class PrediksiController extends Controller
{
    public function __construct(private SesService $ses) {}

    public function index(PrediksiRequest $request): View
    {
        $data = $request->validated();

        /** @var Collection<int, Pangkalan> $daftarPangkalan */
        $daftarPangkalan = Pangkalan::query()
            ->where('status', 'aktif')
            ->orderBy('kode_pangkalan')
            ->get();

        $pilihan = $this->pilihPangkalan($data['pangkalan'] ?? null);

        if ($pilihan !== null && ! $daftarPangkalan->contains('id_pangkalan', $pilihan->id_pangkalan)) {
            $daftarPangkalan->push($pilihan);
        }

        $periode = $data['periode'] ?? 'bulanan';

        $deret = $pilihan !== null
            ? $this->ses->deretAktual($pilihan->id_pangkalan, $periode)
            : [];

        $cukup = $this->ses->cukupData($deret);
        $x = array_map(static fn (array $baris): float => (float) $baris['total'], $deret);

        $hasil = null;
        $alpha = null;
        $grafik = null;
        $labelPeriodeBerikut = null;

        if ($cukup) {
            // Alpha dipilih otomatis di server: MAPE terkecil dari 0,1 sampai 0,9.
            $grid = $this->ses->gridAlpha($x);
            $alpha = $grid['terbaik']['alpha'];
            $f = $grid['terbaik']['f'];
            $mape = $grid['terbaik']['mape'];

            $mulaiBerikut = $this->ses->mulaiPeriodeBerikutnya($deret, $periode);
            $labelPeriodeBerikut = $mulaiBerikut !== null
                ? $this->ses->labelPeriode($mulaiBerikut, $periode)
                : null;

            $hasil = [
                'f' => $f,
                'prediksi' => $f[count($x) + 1],
                'mape' => $mape,
                'kategori' => $this->ses->kategoriMape($mape),
            ];

            $grafik = $this->siapkanGrafik($x, $f);
        }

        return view('prediksi.index', [
            'daftarPangkalan' => $daftarPangkalan,
            'pilihan' => $pilihan,
            'periode' => $periode,
            'alpha' => $alpha,
            'deret' => $deret,
            'cukup' => $cukup,
            'hasil' => $hasil,
            'grafik' => $grafik,
            'labelPeriodeBerikut' => $labelPeriodeBerikut,
        ]);
    }

    /**
     * Terima id_pangkalan atau kode_pangkalan pada query `pangkalan`.
     */
    private function pilihPangkalan(mixed $nilai): ?Pangkalan
    {
        if ($nilai === null || $nilai === '') {
            return Pangkalan::query()
                ->where('status', 'aktif')
                ->orderBy('kode_pangkalan')
                ->first();
        }

        return Pangkalan::query()
            ->where('id_pangkalan', $nilai)
            ->orWhere('kode_pangkalan', $nilai)
            ->first();
    }

    /**
     * Geometri grafik aktual vs prediksi untuk dirender sebagai SVG.
     *
     * @param  array<int, float>  $x
     * @param  array<int, float>  $f
     * @return array<string, mixed>
     */
    private function siapkanGrafik(array $x, array $f): array
    {
        $lebar = 460;
        $tinggi = 270;
        $kiri = 52;
        $kanan = 34;
        $atas = 14;
        $bawah = 30;

        $n = count($x);
        $nilai = $x;
        for ($t = 2; $t <= $n + 1; $t++) {
            $nilai[] = $f[$t];
        }

        $minimum = max(0, floor(min($nilai) / 50) * 50 - 50);
        $maksimum = ceil(max($nilai) / 50) * 50 + 50;

        if ($maksimum <= $minimum) {
            $maksimum = $minimum + 100;
        }

        $langkah = max(1, $n);
        $posisiX = static fn (int $i): float => $kiri + ($lebar - $kiri - $kanan) * $i / $langkah;
        $posisiY = static function (float $v) use ($atas, $tinggi, $bawah, $minimum, $maksimum): float {
            return $atas + ($tinggi - $atas - $bawah) * (1 - ($v - $minimum) / ($maksimum - $minimum));
        };

        $grid = [];
        for ($k = 0; $k <= 4; $k++) {
            $nilaiGrid = $minimum + ($maksimum - $minimum) * $k / 4;
            $grid[] = [
                'y' => round($posisiY($nilaiGrid), 2),
                'label' => number_format($nilaiGrid, 0, ',', '.'),
            ];
        }

        $titikAktual = [];
        foreach ($x as $i => $v) {
            $titikAktual[] = [
                'x' => round($posisiX($i), 2),
                'y' => round($posisiY($v), 2),
            ];
        }

        $titikPrediksi = [];
        for ($t = 2; $t <= $n + 1; $t++) {
            $titikPrediksi[] = [
                'x' => round($posisiX($t - 1), 2),
                'y' => round($posisiY($f[$t]), 2),
            ];
        }

        // Label sumbu X hanya untuk periode aktual. Titik prediksi diberi
        // penanda tersendiri, tanpa teks "Prediksi" di ujung grafik.
        $labelX = [];
        for ($i = 0; $i < $n; $i++) {
            $labelX[] = [
                'x' => round($posisiX($i), 2),
                'teks' => 'P'.($i + 1),
            ];
        }

        $gabung = static fn (array $titik): string => implode(' ', array_map(
            static fn (array $t): string => $t['x'].','.$t['y'],
            $titik
        ));

        return [
            'lebar' => $lebar,
            'tinggi' => $tinggi,
            'kiri' => $kiri,
            'kanan_x' => $lebar - $kanan,
            'grid' => $grid,
            'aktual_points' => $gabung($titikAktual),
            'prediksi_points' => $gabung($titikPrediksi),
            'aktual_titik' => $titikAktual,
            'prediksi_titik' => $titikPrediksi,
            'label_x' => $labelX,
            'titik_prediksi' => $titikPrediksi[count($titikPrediksi) - 1],
        ];
    }
}
