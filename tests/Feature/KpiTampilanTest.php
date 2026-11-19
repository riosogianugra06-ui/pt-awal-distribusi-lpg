<?php

namespace Tests\Feature;

use Tests\Support\KpiTestCase;

/**
 * Tampilan dan akses KPI Dashboard (US-10, docs/07 bagian 09).
 */
class KpiTampilanTest extends KpiTestCase
{
    public function test_admin_dan_pemilik_dapat_membuka_halaman_supir_403_tamu_dialihkan(): void
    {
        $pangkalan = $this->pangkalanKpi('PKL-001');
        $this->realisasiKpi($pangkalan, '2026-10-02', 100, 98);

        $parameter = ['dari' => '2026-10-01', 'sampai' => '2026-10-31'];

        $this->get(route('kpi.index', $parameter))->assertRedirect(route('login'));

        $this->actingAs($this->admin)
            ->get(route('kpi.index', $parameter))
            ->assertOk()
            ->assertSee('KPI Dashboard')
            ->assertSee('PKL-001');

        $this->actingAs($this->pemilik)
            ->get(route('kpi.index', $parameter))
            ->assertOk()
            ->assertSee('KPI Dashboard');

        $this->actingAs($this->supir)
            ->get(route('kpi.index', $parameter))
            ->assertForbidden();
    }

    public function test_tombol_pakai_indeks_saran_hanya_tampil_untuk_admin(): void
    {
        $pangkalan = $this->pangkalanKpi('PKL-001');
        $this->realisasiKpi($pangkalan, '2026-10-02', 100, 100);

        $parameter = ['dari' => '2026-10-01', 'sampai' => '2026-10-31'];

        $this->actingAs($this->admin)
            ->get(route('kpi.index', $parameter))
            ->assertOk()
            ->assertSee('Pakai indeks saran');

        $this->actingAs($this->pemilik)
            ->get(route('kpi.index', $parameter))
            ->assertOk()
            ->assertDontSee('Pakai indeks saran');
    }

    public function test_filter_pencarian_dan_paginasi_pangkalan(): void
    {
        for ($nomor = 1; $nomor <= 30; $nomor++) {
            $this->pangkalanKpi('PKL-'.str_pad((string) $nomor, 3, '0', STR_PAD_LEFT));
        }

        $parameter = ['dari' => '2026-10-01', 'sampai' => '2026-10-31'];

        $this->actingAs($this->admin)
            ->get(route('kpi.index', $parameter))
            ->assertOk()
            ->assertSee('Halaman 1 dari 2')
            ->assertSee('PKL-001')
            ->assertDontSee('PKL-030');

        $this->actingAs($this->admin)
            ->get(route('kpi.index', array_merge($parameter, ['q' => 'PKL-030'])))
            ->assertOk()
            ->assertSee('PKL-030')
            ->assertDontSee('PKL-001');
    }

    public function test_halaman_dengan_data_dummy_tampil_kurang_dari_tiga_detik(): void
    {
        $daftarArea = ['Area A', 'Area B', 'Area C', 'Area D'];

        for ($nomor = 1; $nomor <= 12; $nomor++) {
            $pangkalan = $this->pangkalanKpi(
                'PKL-'.str_pad((string) $nomor, 3, '0', STR_PAD_LEFT),
                $daftarArea[$nomor % 4]
            );

            for ($hari = 2; $hari <= 6; $hari++) {
                $this->realisasiKpi(
                    $pangkalan,
                    '2026-10-'.str_pad((string) $hari, 2, '0', STR_PAD_LEFT),
                    100 + $nomor,
                    90 + $nomor
                );
            }
        }

        $mulai = microtime(true);
        $response = $this->actingAs($this->admin)->get(route('kpi.index', [
            'dari' => '2026-10-01',
            'sampai' => '2026-10-31',
        ]));
        $durasi = microtime(true) - $mulai;

        $response->assertOk()
            ->assertSee('Tingkat pengambilan per pangkalan')
            ->assertSee('Realisasi per area')
            ->assertSee('<svg', false);

        $this->assertLessThan(3.0, $durasi, 'Halaman KPI harus tampil kurang dari 3 detik.');
    }

    public function test_rentang_tanggal_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->get(route('kpi.index', [
                'dari' => '2026-10-31',
                'sampai' => '2026-10-01',
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('sampai');
    }
}
