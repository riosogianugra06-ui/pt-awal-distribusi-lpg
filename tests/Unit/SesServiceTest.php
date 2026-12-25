<?php

namespace Tests\Unit;

use App\Services\Prediksi\SesService;
use Tests\TestCase;

/**
 * Fixture angka dari docs/03-aturan-bisnis.md bagian 8 (US-11).
 *
 * X = [310, 295, 320, 305, 330, 315] (6 periode).
 * Jangan mengubah angka pada test ini: seluruh angka diambil dari dokumen aturan.
 */
class SesServiceTest extends TestCase
{
    private SesService $ses;

    /** @var array<int, float> */
    private array $x = [310, 295, 320, 305, 330, 315];

    protected function setUp(): void
    {
        parent::setUp();

        $this->ses = $this->app->make(SesService::class);
    }

    /**
     * @param  array<int, float>  $nilai
     */
    private function bulatkan(array $nilai, int $desimal): array
    {
        return array_map(
            static fn (float $v): float => (float) sprintf('%.'.$desimal.'f', $v),
            $nilai
        );
    }

    /**
     * Pembulatan desimal yang mengikuti nilai biner asli (seperti sprintf),
     * bukan pra-pembulatan internal round() PHP. Diperlukan untuk F(5)
     * alpha 0,3 = 308,39499... yang di dokumen ditulis 308,39.
     */
    private function desimal(float $nilai, int $desimal): float
    {
        return (float) sprintf('%.'.$desimal.'f', $nilai);
    }

    public function test_ses_alpha_0_1(): void
    {
        $f = $this->ses->ses($this->x, 0.1);

        $this->assertSame(
            [310.0, 308.5, 309.65, 309.19, 311.27, 311.64],
            $this->bulatkan([$f[2], $f[3], $f[4], $f[5], $f[6], $f[7]], 2)
        );
        $this->assertEqualsWithDelta(3.5392, $this->desimal($this->ses->mape($this->x, $f), 4), 0.0001);
        $this->assertSame(312.0, round($f[7]));
    }

    public function test_ses_alpha_0_3(): void
    {
        $f = $this->ses->ses($this->x, 0.3);

        $this->assertSame(
            [310.0, 305.5, 309.85, 308.39, 314.88, 314.91],
            $this->bulatkan([$f[2], $f[3], $f[4], $f[5], $f[6], $f[7]], 2)
        );
        $this->assertEqualsWithDelta(3.5585, $this->desimal($this->ses->mape($this->x, $f), 4), 0.0001);
        $this->assertSame(315.0, round($f[7]));
    }

    public function test_ses_alpha_0_5_dan_0_9(): void
    {
        $f05 = $this->ses->ses($this->x, 0.5);
        $this->assertSame(317.03, $this->desimal($f05[7], 2));
        $this->assertEqualsWithDelta(4.1042, $this->desimal($this->ses->mape($this->x, $f05), 4), 0.0001);

        $f09 = $this->ses->ses($this->x, 0.9);
        $this->assertSame(316.26, $this->desimal($f09[7], 2));
        $this->assertEqualsWithDelta(5.5554, $this->desimal($this->ses->mape($this->x, $f09), 4), 0.0001);
    }

    public function test_grid_alpha_memilih_mape_terkecil(): void
    {
        $grid = $this->ses->gridAlpha($this->x);

        $mapePerAlpha = [];
        foreach ($grid['rows'] as $baris) {
            $mapePerAlpha[(string) $baris['alpha']] = $this->desimal($baris['mape'], 4);
        }

        $this->assertSame([
            '0.1' => 3.5392,
            '0.2' => 3.5537,
            '0.3' => 3.5585,
            '0.4' => 3.8133,
            '0.5' => 4.1042,
            '0.6' => 4.4181,
            '0.7' => 4.7595,
            '0.8' => 5.1355,
            '0.9' => 5.5554,
        ], $mapePerAlpha);

        $this->assertEqualsWithDelta(0.1, $grid['terbaik']['alpha'], 1e-9);
        $this->assertEqualsWithDelta(3.5392, $this->desimal($grid['terbaik']['mape'], 4), 0.0001);
    }

    public function test_alpha_terbaik_saat_mape_seri_memilih_alpha_terkecil(): void
    {
        $grid = $this->ses->gridAlpha([100, 100, 100, 100]);

        foreach ($grid['rows'] as $baris) {
            $this->assertEqualsWithDelta(0.0, $baris['mape'], 1e-9);
        }
        $this->assertEqualsWithDelta(0.1, $grid['terbaik']['alpha'], 1e-9);
    }

    public function test_kategori_mape_batas_lewis(): void
    {
        $this->assertSame('Sangat baik', $this->ses->kategoriMape(9.99));
        $this->assertSame('Baik', $this->ses->kategoriMape(10.0));
        $this->assertSame('Cukup', $this->ses->kategoriMape(20.0));
        $this->assertSame('Cukup', $this->ses->kategoriMape(50.0));
        $this->assertSame('Buruk', $this->ses->kategoriMape(50.01));
        $this->assertSame('Sangat baik', $this->ses->kategoriMape(3.5392));
    }

    public function test_moving_average_3(): void
    {
        $ma3 = $this->ses->movingAverage3($this->x);

        $this->assertTrue($ma3['tersedia']);
        $this->assertEqualsWithDelta(3.0739, $this->desimal($ma3['mape'], 4), 0.0001);
        $this->assertSame(316.67, $this->desimal($ma3['prediksi'], 2));
        $this->assertSame(308.33, $this->desimal($ma3['f'][4], 2));
    }

    public function test_moving_average_3_belum_tersedia_untuk_tiga_periode(): void
    {
        $ma3 = $this->ses->movingAverage3([310, 295, 320]);

        $this->assertFalse($ma3['tersedia']);
        $this->assertNull($ma3['mape']);
        $this->assertNull($ma3['prediksi']);
    }

    public function test_data_kurang_dari_tiga_periode_belum_cukup(): void
    {
        $this->assertFalse($this->ses->cukupData([310, 295]));
        $this->assertTrue($this->ses->cukupData([310, 295, 320]));
    }

    public function test_mape_melewati_aktual_nol(): void
    {
        $x = [100, 0, 100];
        $f = $this->ses->ses($x, 0.5);

        // t = 2 dilewati karena X(2) = 0; hanya t = 3 yang dihitung.
        $this->assertSame(50.0, $this->ses->mape($x, $f));
    }
}
