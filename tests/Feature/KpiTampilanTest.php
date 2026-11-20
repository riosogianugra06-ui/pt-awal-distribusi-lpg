<?php

namespace Tests\Feature;

use App\Models\IndeksBulanan;
use App\Models\Pangkalan;
use Illuminate\Support\Carbon;
use Tests\Support\KpiTestCase;

/**
 * Tampilan dan akses Penilaian Kinerja Pangkalan (US-10, docs/07 bagian 09).
 */
class KpiTampilanTest extends KpiTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_admin_dan_pemilik_dapat_membuka_halaman_supir_403_tamu_dialihkan(): void
    {
        $pangkalan = $this->pangkalanKpi('PKL-001');
        $this->realisasiKpi($pangkalan, '2026-10-02', 100, 98);

        $parameter = ['dari' => '2026-10-01', 'sampai' => '2026-10-31'];

        $this->get(route('kpi.index', $parameter))->assertRedirect(route('login'));

        $this->actingAs($this->admin)
            ->get(route('kpi.index', $parameter))
            ->assertOk()
            ->assertSee('Penilaian Kinerja Pangkalan')
            ->assertSee('Pemantauan distribusi dan pengambilan kuota setiap pangkalan.')
            ->assertSee('Hanya data, tanpa skor atau peringkat otomatis.')
            ->assertSee('PKL-001')
            ->assertDontSee('KPI Dashboard');

        $this->actingAs($this->pemilik)
            ->get(route('kpi.index', $parameter))
            ->assertOk()
            ->assertSee('Penilaian Kinerja Pangkalan')
            ->assertDontSee('KPI Dashboard');

        $this->actingAs($this->supir)
            ->get(route('kpi.index', $parameter))
            ->assertForbidden();
    }

    public function test_nama_menu_dan_kartu_beranda_sudah_diganti(): void
    {
        $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('Kinerja Pangkalan')
            ->assertSee('Kinerja & Prediksi')
            ->assertDontSee('KPI Dashboard')
            ->assertDontSee('KPI & Prediksi');

        $this->actingAs($this->pemilik)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('Kinerja Pangkalan')
            ->assertDontSee('KPI Dashboard');
    }

    public function test_default_tanggal_awal_bulan_dan_periode_indonesia(): void
    {
        Carbon::setTestNow('2026-11-19 10:30:00');

        $this->actingAs($this->admin)
            ->get(route('kpi.index'))
            ->assertOk()
            ->assertSee('value="2026-11-01"', false)
            ->assertSee('value="2026-11-19"', false)
            ->assertSee('Periode: 1–19 November 2026');
    }

    public function test_kartu_rasio_ambil_keseluruhan_benar(): void
    {
        $pangkalan = $this->pangkalanKpi('PKL-001');
        $this->realisasiKpi($pangkalan, '2026-10-02', 100, 80);

        $response = $this->actingAs($this->admin)
            ->get(route('kpi.index', [
                'dari' => '2026-10-01',
                'sampai' => '2026-10-31',
            ]));

        $response->assertOk()
            ->assertSee('Rasio ambil keseluruhan');

        $this->assertMatchesRegularExpression(
            '/Rasio ambil keseluruhan<\/span>\s*<b>\s*80,0%\s*<\/b>/s',
            $response->getContent()
        );
    }

    public function test_kartu_ringkasan_tanpa_sisa_kuota(): void
    {
        $pangkalan = $this->pangkalanKpi('PKL-001');
        $this->realisasiKpi($pangkalan, '2026-10-02', 100, 80);

        $response = $this->actingAs($this->admin)
            ->get(route('kpi.index', [
                'dari' => '2026-10-01',
                'sampai' => '2026-10-31',
            ]));

        $response->assertOk()
            ->assertSee('Kuota terjadwal')
            ->assertSee('Realisasi')
            ->assertSee('Rasio ambil keseluruhan')
            ->assertSee('Pengalihan')
            ->assertDontSee('Sisa kuota');
    }

    public function test_kolom_tidak_diambil_sesuai_jendela_30_hari(): void
    {
        $pangkalan = $this->pangkalanKpi('PKL-001');

        foreach ([
            ['2026-10-02', 125, 125],
            ['2026-10-03', 125, 120],
            ['2026-10-04', 100, 100],
            ['2026-10-05', 125, 125],
        ] as [$tanggal, $kuota, $terkirim]) {
            $this->realisasiKpi($pangkalan, $tanggal, $kuota, $terkirim);
        }

        $response = $this->actingAs($this->admin)
            ->get(route('kpi.index', [
                'dari' => '2026-10-01',
                'sampai' => '2026-10-31',
            ]));

        $response->assertOk()
            ->assertSee('Tidak diambil')
            ->assertSeeInOrder(['PKL-001', '470', '5', '98,9%'], false);
    }

    public function test_kolom_indeks_satu_kolom_tanpa_bulan_lalu_dan_tanda_arah(): void
    {
        $bulanIni = $this->pangkalanKpi('PKL-001');
        $bulanLaluSaja = $this->pangkalanKpi('PKL-002');
        $tanpaData = $this->pangkalanKpi('PKL-003');

        $this->indeksKpi($bulanIni, '2026-10', '0.210000');
        $this->indeksKpi($bulanLaluSaja, '2026-09', '0.500000');
        $tanpaData->indeks = '0.900000';
        $tanpaData->save();

        $parameter = ['dari' => '2026-10-01', 'sampai' => '2026-10-31'];

        $response = $this->actingAs($this->admin)
            ->get(route('kpi.index', $parameter));

        $response->assertOk()
            ->assertSee('Indeks')
            ->assertSee('0,210000')
            ->assertDontSee('Bulan lalu')
            ->assertDontSee('▲')
            ->assertDontSee('▼')
            ->assertDontSee('≈')
            ->assertDontSee('0,500000')
            ->assertDontSee('0,900000')
            ->assertDontSee('Pakai saran')
            ->assertDontSee('>Aksi</th>', false)
            ->assertDontSee('Indeks saran');

        $this->actingAs($this->pemilik)
            ->get(route('kpi.index', $parameter))
            ->assertOk()
            ->assertSee('Indeks')
            ->assertDontSee('Bulan lalu')
            ->assertDontSee('Pakai saran')
            ->assertDontSee('>Aksi</th>', false);
    }

    public function test_urutan_tidak_diambil_terbanyak_dan_selisih_indeks_tidak_ada(): void
    {
        $kecil = $this->pangkalanKpi('PKL-001');
        $sedang = $this->pangkalanKpi('PKL-002');
        $besar = $this->pangkalanKpi('PKL-003');

        $this->realisasiKpi($kecil, '2026-10-02', 100, 100);
        $this->realisasiKpi($sedang, '2026-10-02', 100, 90);
        $this->realisasiKpi($besar, '2026-10-02', 100, 80);

        $parameter = ['dari' => '2026-10-01', 'sampai' => '2026-10-31'];

        $this->actingAs($this->admin)
            ->get(route('kpi.index', array_merge($parameter, ['urut' => 'tidak_diambil'])))
            ->assertOk()
            ->assertSeeInOrder(['PKL-003', 'PKL-002', 'PKL-001'], false)
            ->assertSee('Tidak diambil terbanyak')
            ->assertDontSee('Selisih indeks terbesar');

        // Parameter urut tak dikenal kembali ke kode pangkalan.
        $this->actingAs($this->admin)
            ->get(route('kpi.index', array_merge($parameter, ['urut' => 'selisih'])))
            ->assertOk()
            ->assertSeeInOrder(['PKL-001', 'PKL-002', 'PKL-003'], false)
            ->assertSee('<option value="kode" selected>', false)
            ->assertDontSee('Selisih indeks terbesar');
    }

    public function test_indeks_bulanan_null_tidak_jatuh_ke_indeks_pangkalan(): void
    {
        $pangkalan = $this->pangkalanKpi('PKL-001');
        $pangkalan->indeks = '0.900000';
        $pangkalan->save();

        IndeksBulanan::create([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'bulan' => '2026-10-01',
            'indeks' => null,
            'pengambilan' => 0,
            'total_pengambilan' => 0,
            'periode_dari' => '2026-07-01',
            'periode_sampai' => '2026-09-30',
            'sumber_data' => 'historis',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('kpi.index', [
                'dari' => '2026-10-01',
                'sampai' => '2026-10-31',
            ]));

        $response->assertOk()
            ->assertSee('Indeks')
            ->assertDontSee('0,900000')
            ->assertDontSee('0,000000');
    }

    private function indeksKpi(Pangkalan $pangkalan, string $bulan, ?string $nilai): IndeksBulanan
    {
        return IndeksBulanan::create([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'bulan' => $bulan.'-01',
            'indeks' => $nilai,
            'pengambilan' => $nilai === null ? 0 : 100,
            'total_pengambilan' => $nilai === null ? 0 : 100,
            'periode_dari' => $bulan.'-01',
            'periode_sampai' => $bulan.'-01',
            'sumber_data' => 'historis',
        ]);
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
            ->assertSeeInOrder(['PKL-001', 'PKL-002', 'PKL-003'], false)
            ->assertDontSee('PKL-030');

        $this->actingAs($this->admin)
            ->get(route('kpi.index', array_merge($parameter, ['q' => 'PKL-030'])))
            ->assertOk()
            ->assertSee('PKL-030')
            ->assertDontSee('PKL-001');
    }

    public function test_urutan_rasio_terendah_dan_filter_lewat_bertahan_di_paginasi(): void
    {
        for ($nomor = 1; $nomor <= 30; $nomor++) {
            $pangkalan = $this->pangkalanKpi('PKL-'.str_pad((string) $nomor, 3, '0', STR_PAD_LEFT));

            if ($nomor <= 3) {
                // Tiga pangkalan normal agar filter "Lewat batas saja" teruji.
                $this->realisasiKpi($pangkalan, '2026-10-02', 200, 100 + $nomor);
            } else {
                // 27 pangkalan lewat batas harian, rasionya makin rendah untuk
                // nomor yang lebih besar.
                $this->realisasiKpi($pangkalan, '2026-10-02', 300, 126 + (30 - $nomor));
            }
        }

        $parameter = [
            'dari' => '2026-10-01',
            'sampai' => '2026-10-31',
            'q' => 'PKL',
            'urut' => 'rasio',
            'batas' => 'lewat',
        ];

        $response = $this->actingAs($this->admin)
            ->get(route('kpi.index', $parameter));

        $response->assertOk()
            ->assertSee('Halaman 1 dari 2')
            ->assertSeeInOrder(['PKL-030', 'PKL-029', 'PKL-028'], false)
            ->assertDontSee('PKL-001')
            ->assertDontSee('PKL-004')
            ->assertSee('name="urut" value="rasio"', false)
            ->assertSee('name="batas" value="lewat"', false)
            ->assertSee('urut=rasio', false)
            ->assertSee('batas=lewat', false);

        $this->actingAs($this->admin)
            ->get(route('kpi.index', array_merge($parameter, ['page' => 2])))
            ->assertOk()
            ->assertSee('Halaman 2 dari 2')
            ->assertSeeInOrder(['PKL-005', 'PKL-004'], false)
            ->assertDontSee('PKL-030');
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
            ->assertSee('Kinerja per pangkalan')
            ->assertSee('Realisasi per area')
            ->assertSee('30 hari terakhir s.d. 31 Oktober 2026')
            ->assertSee('indeks otomatis (3 bulan sebelumnya)')
            ->assertSee('kpi-bar-fill', false);

        $this->assertLessThan(3.0, $durasi, 'Halaman kinerja pangkalan harus tampil kurang dari 3 detik.');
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
