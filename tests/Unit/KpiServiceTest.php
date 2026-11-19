<?php

namespace Tests\Unit;

use App\Services\Kpi\KpiService;
use Tests\Support\KpiTestCase;

/**
 * US-10: perhitungan KPI (docs/03-aturan-bisnis.md bagian 7).
 * Angka contoh rasio/hari penuh diambil langsung dari dokumen.
 */
class KpiServiceTest extends KpiTestCase
{
    private function service(): KpiService
    {
        return app(KpiService::class);
    }

    public function test_rasio_ambil_dan_hari_penuh_sesuai_contoh_dokumen(): void
    {
        $pangkalan = $this->pangkalanKpi('PKL-001');

        foreach ([
            ['2026-10-01', 125, 125],
            ['2026-10-02', 125, 120],
            ['2026-10-03', 100, 100],
            ['2026-10-04', 125, 125],
        ] as [$tanggal, $kuota, $terkirim]) {
            $this->realisasiKpi($pangkalan, $tanggal, $kuota, $terkirim);
        }

        $metrik = $this->service()->metrikPangkalan($pangkalan, '2026-10-04');

        $this->assertSame(98.9, $metrik['rasio_ambil']);
        $this->assertSame(3, $metrik['hari_penuh']);
        $this->assertSame(4, $metrik['hari_kirim']);
        $this->assertSame('3 dari 4 hari kirim', $metrik['teks_hari_penuh']);
        $this->assertSame(470, $metrik['realisasi']);
        $this->assertSame(475, $metrik['kuota']);
    }

    public function test_indeks_saran_sama_dengan_hitungan_manual_enam_desimal(): void
    {
        $pangkalanA = $this->pangkalanKpi('PKL-001');
        $pangkalanB = $this->pangkalanKpi('PKL-002');

        $this->realisasiKpi($pangkalanA, '2026-10-02', 300, 300);
        $this->realisasiKpi($pangkalanB, '2026-10-02', 700, 700);

        $service = $this->service();

        $this->assertEqualsWithDelta(0.300000, (float) $service->indeksSaran($pangkalanA, '2026-10-31'), 1e-9);
        $this->assertEqualsWithDelta(0.700000, (float) $service->indeksSaran($pangkalanB, '2026-10-31'), 1e-9);

        $metrikA = $service->metrikPangkalan($pangkalanA, '2026-10-31');
        $this->assertEqualsWithDelta(0.300000, (float) $metrikA['indeks_saran'], 1e-9);
        $this->assertSame('0.001000', (string) $pangkalanA->indeks);
    }

    public function test_status_normal_dan_lewat_karena_batas_harian(): void
    {
        $normal = $this->pangkalanKpi('PKL-001');
        $lewat = $this->pangkalanKpi('PKL-002');

        $this->realisasiKpi($normal, '2026-10-02', 125, 125);
        $this->realisasiKpi($lewat, '2026-10-02', 130, 130);

        $service = $this->service();

        $this->assertSame('Normal', $service->metrikPangkalan($normal, '2026-10-31')['status']);
        $this->assertSame('Lewat', $service->metrikPangkalan($lewat, '2026-10-31')['status']);
    }

    public function test_status_lewat_karena_total_bulanan(): void
    {
        $pangkalan = $this->pangkalanKpi('PKL-001');

        // 24 hari x 125 = 3.000 tabung. Tiap hari masih 125, tetapi total
        // bulan melewati batas 2.900.
        for ($hari = 2; $hari <= 25; $hari++) {
            $this->realisasiKpi(
                $pangkalan,
                '2026-10-'.str_pad((string) $hari, 2, '0', STR_PAD_LEFT),
                125,
                125
            );
        }

        $metrik = $this->service()->metrikPangkalan($pangkalan, '2026-10-31');

        $this->assertSame(3000, $metrik['realisasi']);
        $this->assertSame('Lewat', $metrik['status']);
    }

    public function test_pengalihan_masuk_dihitung_pada_ringkasan_dan_batas_harian(): void
    {
        $asal = $this->pangkalanKpi('PKL-001');
        $tujuan = $this->pangkalanKpi('PKL-002');

        $realisasi = $this->realisasiKpi($asal, '2026-10-02', 130, 125);
        $this->pengalihanKpi($realisasi, $tujuan, 126, '2026-10-02');

        $service = $this->service();
        $ringkasan = $service->ringkasan('2026-10-02', '2026-10-02');

        $this->assertSame(1, $ringkasan['pengalihan_jumlah']);
        $this->assertSame(126, $ringkasan['pengalihan_total']);
        $this->assertSame('Lewat', $service->metrikPangkalan($tujuan, '2026-10-31')['status']);
    }

    public function test_ringkasan_dan_daftar_pangkalan_difilter_area(): void
    {
        $areaA = $this->pangkalanKpi('PKL-001', 'Area A');
        $areaB = $this->pangkalanKpi('PKL-002', 'Area B');

        $this->realisasiKpi($areaA, '2026-10-02', 100, 100);
        $this->realisasiKpi($areaB, '2026-10-02', 200, 200);

        $service = $this->service();

        $semua = $service->ringkasan('2026-10-02', '2026-10-02');
        $this->assertSame(300, $semua['kuota_terjadwal']);
        $this->assertSame(300, $semua['terkirim']);

        $hanyaA = $service->ringkasan('2026-10-02', '2026-10-02', 'Area A');
        $this->assertSame(100, $hanyaA['kuota_terjadwal']);
        $this->assertSame(100, $hanyaA['terkirim']);

        $daftar = $service->barisPangkalan('2026-10-31', 'Area A');
        $this->assertSame(1, $daftar->total());
        $this->assertSame('PKL-001', $daftar->items()[0]['kode_pangkalan']);
    }
}
