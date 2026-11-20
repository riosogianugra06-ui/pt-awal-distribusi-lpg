<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\IndeksBulanan;
use App\Models\Pangkalan;
use App\Models\User;
use App\Services\Kpi\KpiService;
use App\Services\Kpi\RekapBulananService;
use Database\Seeders\DataDummyTigaBulanSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\Support\KpiTestCase;

/**
 * US-13: unduh rekap bulanan (docs/03-aturan-bisnis.md bagian 9).
 */
class RekapTest extends KpiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-19 10:00:00');

        Config::set('audit.hmac_key', '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef');
        DB::table('audit_chain_head')->where('id', 1)->update([
            'last_seq' => 0,
            'last_hash' => str_repeat('0', 64),
            'updated_at' => now(),
        ]);
        DB::table('audit_logs')->truncate();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_hanya_admin_yang_dapat_membuka_rekap_dan_unduhan(): void
    {
        $this->get(route('admin.rekap.index'))->assertRedirect(route('login'));

        foreach ([$this->pemilik, $this->supir] as $pengguna) {
            $this->actingAs($pengguna)
                ->get(route('admin.rekap.index'))
                ->assertForbidden();

            $this->actingAs($pengguna)
                ->get(route('admin.rekap.lihat', ['bulan' => '2026-10']))
                ->assertForbidden();

            $this->actingAs($pengguna)
                ->get(route('admin.rekap.unduh', ['bulan' => '2026-10']))
                ->assertForbidden();
        }

        $this->actingAs($this->admin)
            ->get(route('admin.rekap.index'))
            ->assertOk()
            ->assertSee('Rekap Bulanan')
            ->assertSee('Rekap per bulan');

        $this->actingAs($this->admin)
            ->get(route('admin.rekap.lihat', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertSee('Oktober 2026')
            ->assertSee('Unduh CSV');
    }

    public function test_daftar_bulan_menampilkan_riwayat_dan_bulan_berjalan(): void
    {
        $pangkalanA = $this->pangkalanKpi('PKL-001', 'Area A');
        $pangkalanB = $this->pangkalanKpi('PKL-002', 'Area B');

        $this->realisasiKpi($pangkalanA, '2026-09-10', 100, 100);
        $this->realisasiKpi($pangkalanA, '2026-10-01', 1000, 900);
        $realisasi = $this->realisasiKpi($pangkalanA, '2026-10-02', 500, 480);
        $this->realisasiKpi($pangkalanB, '2026-10-02', 300, 300);
        $this->pengalihanKpi($realisasi, $pangkalanB, 20, '2026-10-02');

        $daftar = app(RekapBulananService::class)->daftarBulan();

        $this->assertSame(['2026-11', '2026-10', '2026-09'], $daftar->pluck('bulan')->all());

        $november = $daftar[0];
        $this->assertTrue($november['berjalan']);
        $this->assertFalse($november['ada_data']);

        $oktober = $daftar[1];
        $this->assertFalse($oktober['berjalan']);
        $this->assertTrue($oktober['ada_data']);
        $this->assertSame(3, $oktober['dok_sa']);
        $this->assertSame(1800, $oktober['total_sa']);
        $this->assertSame(1800, $oktober['total_kuota']);
        $this->assertSame(1680, $oktober['terkirim']);
        $this->assertSame(20, $oktober['dialihkan']);
        $this->assertSame(93.3, $oktober['rasio_ambil_persen']);

        $ringkasan = app(KpiService::class)->ringkasan('2026-10-01', '2026-10-31');
        $this->assertSame($ringkasan['kuota_terjadwal'], $oktober['total_kuota']);
        $this->assertSame($ringkasan['terkirim'], $oktober['terkirim']);
        $this->assertSame($ringkasan['pengalihan_total'], $oktober['dialihkan']);

        $html = $this->actingAs($this->admin)
            ->get(route('admin.rekap.index'))
            ->assertOk()
            ->assertSeeInOrder(['November 2026', 'Oktober 2026', 'September 2026'])
            ->assertSee('Berjalan')
            ->assertSee('Selesai')
            ->assertSee('Belum ada data')
            ->assertSee('1.800')
            ->assertSee('1.680')
            ->assertSee('93,3%')
            ->assertSee('href="'.e(route('admin.rekap.lihat', ['bulan' => '2026-10'])).'"', false)
            ->assertSee('href="'.e(route('admin.rekap.unduh', ['bulan' => '2026-09'])).'"', false)
            ->assertDontSee('href="'.e(route('admin.rekap.lihat', ['bulan' => '2026-11'])).'"', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, '<h1'), 'Judul halaman tidak boleh dobel.');
    }

    public function test_lihat_menampilkan_baris_total_dan_halaman(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $pangkalan = $this->pangkalanKpi(sprintf('PKL-%03d', $i));
            $this->realisasiKpi($pangkalan, '2026-10-05', 100, 90);
        }

        $this->actingAs($this->admin)
            ->get(route('admin.rekap.lihat', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertSee('PKL-001')
            ->assertSee('PKL-025')
            ->assertDontSee('PKL-026')
            ->assertSee('Total 30 pangkalan')
            ->assertSee('3.000')
            ->assertSee('2.700')
            ->assertSee('90,0%')
            ->assertSee('Halaman 1 dari 2');

        $this->actingAs($this->admin)
            ->get(route('admin.rekap.lihat', ['bulan' => '2026-10', 'page' => 2]))
            ->assertOk()
            ->assertSee('PKL-026')
            ->assertSee('PKL-030')
            ->assertDontSee('PKL-024')
            ->assertSee('Total 30 pangkalan');
    }

    public function test_csv_memiliki_bom_header_dan_angka_sama_dengan_kpi(): void
    {
        $pangkalanA = $this->pangkalanKpi('PKL-001', 'Area A');
        $pangkalanB = $this->pangkalanKpi('PKL-002', 'Area B');

        $this->realisasiKpi($pangkalanA, '2026-10-01', 100, 90);
        $realisasiA2 = $this->realisasiKpi($pangkalanA, '2026-10-02', 100, 80);
        $this->realisasiKpi($pangkalanB, '2026-10-01', 200, 200);
        $this->pengalihanKpi($realisasiA2, $pangkalanB, 5, '2026-10-02');

        $this->indeksBulan($pangkalanA, '2026-10', '0.123456');

        $respons = $this->actingAs($this->admin)
            ->get(route('admin.rekap.unduh', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertDownload('rekap-2026-10.csv');

        $csv = $respons->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $baris = $this->bacaCsv($csv);

        $this->assertSame(RekapBulananService::HEADER_CSV, $baris[0]);
        $this->assertCount(3, $baris);

        $this->assertSame('PKL-001', $baris[1][0]);
        $this->assertSame('Pangkalan PKL-001', $baris[1][1]);
        $this->assertSame('Area A', $baris[1][2]);
        $this->assertSame('0,123456', $baris[1][3]);
        $this->assertSame('2', $baris[1][4]);
        $this->assertSame('200', $baris[1][5]);
        $this->assertSame('170', $baris[1][6]);
        $this->assertSame('30', $baris[1][7]);
        $this->assertSame('5', $baris[1][8]);
        $this->assertSame('0', $baris[1][9]);
        $this->assertSame('85,0', $baris[1][10]);

        $this->assertSame('PKL-002', $baris[2][0]);
        $this->assertSame('', $baris[2][3]);
        $this->assertSame('1', $baris[2][4]);
        $this->assertSame('200', $baris[2][5]);
        $this->assertSame('200', $baris[2][6]);
        $this->assertSame('5', $baris[2][9]);
        $this->assertSame('100,0', $baris[2][10]);

        $ringkasan = app(KpiService::class)->ringkasan('2026-10-01', '2026-10-31');

        $this->assertSame($ringkasan['kuota_terjadwal'], $this->jumlahKolom($baris, 5));
        $this->assertSame($ringkasan['terkirim'], $this->jumlahKolom($baris, 6));
        $this->assertSame($ringkasan['sisa'], $this->jumlahKolom($baris, 7));
        $this->assertSame($ringkasan['pengalihan_total'], $this->jumlahKolom($baris, 8));
        $this->assertSame($ringkasan['pengalihan_total'], $this->jumlahKolom($baris, 9));
    }

    public function test_bulan_tanpa_data_menghasilkan_header_saja(): void
    {
        $this->pangkalanKpi('PKL-001');

        $respons = $this->actingAs($this->admin)
            ->get(route('admin.rekap.unduh', ['bulan' => '2026-09']))
            ->assertOk();

        $csv = $respons->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $baris = $this->bacaCsv($csv);
        $this->assertCount(1, $baris);
        $this->assertSame(RekapBulananService::HEADER_CSV, $baris[0]);
    }

    public function test_bulan_masa_depan_dan_format_salah_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.rekap.lihat', ['bulan' => '2026-12']))
            ->assertSessionHasErrors('bulan');

        $this->actingAs($this->admin)
            ->get(route('admin.rekap.lihat', ['bulan' => '2026-13']))
            ->assertSessionHasErrors('bulan');

        $this->actingAs($this->admin)
            ->get(route('admin.rekap.lihat', ['bulan' => 'oktober']))
            ->assertSessionHasErrors('bulan');

        $this->actingAs($this->admin)
            ->get(route('admin.rekap.lihat'))
            ->assertSessionHasErrors('bulan');

        $this->actingAs($this->admin)
            ->get(route('admin.rekap.unduh'))
            ->assertSessionHasErrors('bulan');

        $this->actingAs($this->admin)
            ->get(route('admin.rekap.index'))
            ->assertOk();
    }

    public function test_nama_pangkalan_berbahaya_tidak_memecah_kolom_dan_dineteralkan(): void
    {
        $pangkalanFormula = $this->pangkalanKpi('PKL-001');
        $pangkalanFormula->update(['nama_pangkalan' => '=SUM(1;2)']);

        $pangkalanKutip = $this->pangkalanKpi('PKL-002');
        $pangkalanKutip->update(['nama_pangkalan' => 'Nama; "kutip"']);

        $pangkalanBarisBaru = $this->pangkalanKpi('PKL-003');
        $pangkalanBarisBaru->update(['nama_pangkalan' => "Baris satu\nBaris dua"]);

        foreach ([$pangkalanFormula, $pangkalanKutip, $pangkalanBarisBaru] as $pangkalan) {
            $this->realisasiKpi($pangkalan, '2026-10-01', 100, 100);
        }

        $csv = $this->actingAs($this->admin)
            ->get(route('admin.rekap.unduh', ['bulan' => '2026-10']))
            ->assertOk()
            ->streamedContent();

        $baris = $this->bacaCsv($csv);

        $this->assertCount(4, $baris);
        $this->assertSame("'=SUM(1;2)", $baris[1][1]);
        $this->assertSame('Nama; "kutip"', $baris[2][1]);
        $this->assertSame("Baris satu\nBaris dua", $baris[3][1]);
    }

    public function test_unduhan_tercatat_di_audit_log(): void
    {
        $pangkalan = $this->pangkalanKpi('PKL-001');
        $this->realisasiKpi($pangkalan, '2026-10-01', 100, 100);

        $this->actingAs($this->admin)
            ->get(route('admin.rekap.unduh', ['bulan' => '2026-10']))
            ->assertOk();

        $log = AuditLog::query()->where('tabel_terkait', 'rekap_bulanan')->first();

        $this->assertInstanceOf(AuditLog::class, $log);
        $this->assertSame($this->admin->id_user, $log->id_user);
        $this->assertSame('2026-10', $log->data_baru['bulan']);
        $this->assertStringContainsString('2026-10', (string) $log->alasan);
    }

    public function test_menu_sidebar_rekap_menuju_halaman_index(): void
    {
        $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('Rekap Bulanan')
            ->assertSee('href="'.route('admin.rekap.index').'"', false);
    }

    public function test_unduhan_dengan_data_dummy_selesai_di_bawah_sepuluh_detik(): void
    {
        foreach ([1, 2, 3, 4] as $nomor) {
            User::factory()->supir()->create([
                'username' => 'supir'.$nomor,
                'status' => 'aktif',
            ]);
        }

        $this->seed(DataDummyTigaBulanSeeder::class);

        $mulai = microtime(true);

        $this->actingAs($this->admin)
            ->get(route('admin.rekap.unduh', ['bulan' => '2026-10']))
            ->assertOk();

        $detik = microtime(true) - $mulai;

        $this->assertLessThan(10.0, $detik, 'Unduhan rekap lebih dari 10 detik.');
    }

    private function indeksBulan(Pangkalan $pangkalan, string $bulan, ?string $nilai): IndeksBulanan
    {
        return IndeksBulanan::create([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'bulan' => $bulan.'-01',
            'indeks' => $nilai,
            'pengambilan' => 0,
            'total_pengambilan' => 0,
            'periode_dari' => $bulan.'-01',
            'periode_sampai' => $bulan.'-01',
            'sumber_data' => 'sistem',
        ]);
    }

    /**
     * @return list<list<string|null>>
     */
    private function bacaCsv(string $csv): array
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, substr($csv, 3));
        rewind($handle);

        $baris = [];
        while (($kolom = fgetcsv($handle, 0, ';')) !== false) {
            $baris[] = $kolom;
        }

        fclose($handle);

        return $baris;
    }

    /**
     * Menjumlahkan kolom data (tanpa header). Kolom kosong dianggap 0.
     *
     * @param  list<list<string|null>>  $baris
     */
    private function jumlahKolom(array $baris, int $kolom): int
    {
        $total = 0;
        foreach (array_slice($baris, 1) as $item) {
            $total += (int) ($item[$kolom] ?? 0);
        }

        return $total;
    }
}
