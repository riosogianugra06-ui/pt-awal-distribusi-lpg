<?php

namespace Tests\Feature;

use App\Models\IndeksBulanan;
use App\Models\Pangkalan;
use App\Models\PengambilanHistoris;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Services\Kuota\IndeksBulananService;
use App\Services\Kuota\KuotaRuleEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\Support\KpiTestCase;

/**
 * Indeks bulanan otomatis (Prompt 4.6) dan data pengambilan historis.
 */
class IndeksBulananTest extends KpiTestCase
{
    private IndeksBulananService $service;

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

        $this->service = app(IndeksBulananService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function pangkalanUji(string $kode, string $status = 'aktif'): Pangkalan
    {
        return Pangkalan::create([
            'kode_pangkalan' => $kode,
            'nama_pangkalan' => 'Pangkalan '.$kode,
            'alamat' => 'Alamat '.$kode,
            'area' => 'Area A',
            'no_wa' => '6281234567890',
            'kontrak_bulanan' => 2900,
            'indeks' => null,
            'frekuensi_kirim' => 6,
            'pangkalan_besar' => false,
            'status' => $status,
        ]);
    }

    private function historis(Pangkalan $pangkalan, string $bulan, int $jumlah): void
    {
        PengambilanHistoris::create([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'bulan' => $bulan.'-01',
            'jumlah_tabung' => $jumlah,
            'id_user' => $this->admin->id_user,
        ]);
    }

    private function indeks(Pangkalan $pangkalan, string $bulan, ?string $nilai): IndeksBulanan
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

    public function test_indeks_november_dihitung_dari_pengambilan_agustus_sampai_oktober(): void
    {
        $a = $this->pangkalanUji('PKL-001');
        $b = $this->pangkalanUji('PKL-002');
        $c = $this->pangkalanUji('PKL-003');

        foreach (['2026-08' => 60, '2026-09' => 90, '2026-10' => 150] as $bulan => $jumlah) {
            $this->historis($a, $bulan, $jumlah);
        }
        foreach (['2026-08' => 20, '2026-09' => 30, '2026-10' => 50] as $bulan => $jumlah) {
            $this->historis($b, $bulan, $jumlah);
        }

        $hasil = $this->service->hitung('2026-11', $this->admin);

        $this->assertFalse($hasil['dilewati']);
        $this->assertSame(400, $hasil['total_pengambilan']);
        $this->assertSame('historis', $hasil['sumber_data']);
        $this->assertSame('2026-08-01', $hasil['periode_dari']);
        $this->assertSame('2026-10-31', $hasil['periode_sampai']);
        $this->assertSame(2, $hasil['berubah']);
        $this->assertSame(1, $hasil['tanpa_data']);

        $this->assertDatabaseHas('indeks_bulanan', [
            'id_pangkalan' => $a->id_pangkalan,
            'bulan' => '2026-11-01 00:00:00',
            'indeks' => 0.75,
            'pengambilan' => 300,
            'total_pengambilan' => 400,
            'sumber_data' => 'historis',
        ]);
        $this->assertDatabaseHas('indeks_bulanan', [
            'id_pangkalan' => $b->id_pangkalan,
            'bulan' => '2026-11-01 00:00:00',
            'indeks' => 0.25,
            'pengambilan' => 100,
        ]);
        $this->assertDatabaseHas('indeks_bulanan', [
            'id_pangkalan' => $c->id_pangkalan,
            'bulan' => '2026-11-01 00:00:00',
            'indeks' => null,
            'pengambilan' => 0,
        ]);

        $this->assertSame('0.750000', (string) $a->fresh()->indeks);
        $this->assertSame('0.250000', (string) $b->fresh()->indeks);
        $this->assertNull($c->fresh()->indeks);

        $audit = DB::table('audit_logs')
            ->where('tabel_terkait', 'indeks_bulanan')
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $audit);
        $this->assertStringContainsString('Indeks otomatis November 2026', (string) $audit[0]->alasan);
        $this->assertStringContainsString('Agt–Okt 2026', (string) $audit[0]->alasan);
        $this->assertSame('tambah', $audit[0]->aksi);
    }

    public function test_realisasi_sistem_mengalahkan_historis_dan_pengalihan_masuk_dihitung(): void
    {
        $a = $this->pangkalanUji('PKL-001');
        $b = $this->pangkalanUji('PKL-002');

        // Agustus dan September hanya punya data historis.
        foreach (['2026-08' => 100, '2026-09' => 100] as $bulan => $jumlah) {
            $this->historis($a, $bulan, $jumlah);
            $this->historis($b, $bulan, $jumlah);
        }

        // Oktober punya realisasi sistem, sehingga data historis Oktober diabaikan.
        $this->historis($a, '2026-10', 9999);
        $this->historis($b, '2026-10', 9999);

        $realisasiA = $this->realisasiKpi($a, '2026-10-05', 600, 500);
        $this->realisasiKpi($b, '2026-10-05', 600, 100);
        $this->pengalihanKpi($realisasiA, $b, 50, '2026-10-05');

        $this->assertSame('sistem', $this->service->sumberBulan('2026-10'));
        $this->assertSame(500, $this->service->pengambilanBulan('2026-10')[$a->id_pangkalan]);
        $this->assertSame(150, $this->service->pengambilanBulan('2026-10')[$b->id_pangkalan]);

        $hasil = $this->service->hitung('2026-11', $this->admin);

        $this->assertSame('campuran', $hasil['sumber_data']);
        $this->assertSame(1050, $hasil['total_pengambilan']);
        $this->assertDatabaseHas('indeks_bulanan', [
            'id_pangkalan' => $a->id_pangkalan,
            'bulan' => '2026-11-01 00:00:00',
            'indeks' => 0.666667,
            'pengambilan' => 700,
            'total_pengambilan' => 1050,
            'sumber_data' => 'campuran',
        ]);
        $this->assertDatabaseHas('indeks_bulanan', [
            'id_pangkalan' => $b->id_pangkalan,
            'bulan' => '2026-11-01 00:00:00',
            'indeks' => 0.333333,
            'pengambilan' => 350,
        ]);
    }

    public function test_total_nol_tidak_mengubah_indeks_atau_menulis_audit(): void
    {
        $pangkalan = $this->pangkalanUji('PKL-001');
        $pangkalan->indeks = '0.123456';
        $pangkalan->save();

        $hasil = $this->service->hitung('2026-11', $this->admin);

        $this->assertTrue($hasil['dilewati']);
        $this->assertStringContainsString('Tidak ada data yang diubah', $hasil['pesan']);
        $this->assertSame('0.123456', (string) $pangkalan->fresh()->indeks);
        $this->assertDatabaseCount('indeks_bulanan', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_indeks_bulanan_null_tidak_jatuh_ke_indeks_pangkalan(): void
    {
        $pangkalan = $this->pangkalanUji('PKL-001');
        $pangkalan->indeks = '0.500000';
        $pangkalan->save();

        $this->indeks($pangkalan, '2026-11', null);

        $this->assertNull($this->service->indeksUntuk($pangkalan, '2026-11-10'));
        $this->assertNull($this->service->petaIndeks([$pangkalan], '2026-11-10')[$pangkalan->id_pangkalan]);
    }

    public function test_hitung_ulang_idempoten_dan_tanpa_ulang_dilewati(): void
    {
        $a = $this->pangkalanUji('PKL-001');
        $b = $this->pangkalanUji('PKL-002');
        foreach (['2026-08', '2026-09', '2026-10'] as $bulan) {
            $this->historis($a, $bulan, 100);
            $this->historis($b, $bulan, 100);
        }

        $pertama = $this->service->hitung('2026-11', $this->admin);
        $this->assertSame(2, $pertama['audit']);

        $kedua = $this->service->hitung('2026-11', $this->admin);
        $this->assertTrue($kedua['dilewati']);
        $this->assertDatabaseCount('indeks_bulanan', 2);
        $this->assertDatabaseCount('audit_logs', 2);

        $ulang = $this->service->hitung('2026-11', $this->admin, true);
        $this->assertFalse($ulang['dilewati']);
        $this->assertSame(0, $ulang['berubah']);
        $this->assertSame(0, $ulang['audit']);
        $this->assertDatabaseCount('indeks_bulanan', 2);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_hitung_ulang_mencatat_indeks_lama_dan_baru_di_audit(): void
    {
        $a = $this->pangkalanUji('PKL-001');
        $b = $this->pangkalanUji('PKL-002');
        foreach (['2026-08', '2026-09', '2026-10'] as $bulan) {
            $this->historis($a, $bulan, 100);
            $this->historis($b, $bulan, 100);
        }

        $this->service->hitung('2026-11', $this->admin);
        PengambilanHistoris::query()
            ->where('id_pangkalan', $a->id_pangkalan)
            ->whereDate('bulan', '2026-10-01')
            ->update(['jumlah_tabung' => 300]);

        $this->service->hitung('2026-11', $this->admin, true);

        $auditA = DB::table('audit_logs')
            ->where('tabel_terkait', 'indeks_bulanan')
            ->where('aksi', 'ubah')
            ->orderBy('id')
            ->get()
            ->first(static function ($baris) use ($a): bool {
                return (int) (json_decode((string) $baris->data_baru, true)['id_pangkalan'] ?? 0)
                    === (int) $a->id_pangkalan;
            });

        $this->assertNotNull($auditA);
        $this->assertSame('0.500000', json_decode((string) $auditA->data_lama, true)['indeks']);
        $this->assertSame('0.625000', json_decode((string) $auditA->data_baru, true)['indeks']);
    }

    public function test_rbr_memakai_indeks_bulanan_bukan_indeks_pangkalan(): void
    {
        $pangkalan = $this->pangkalanUji('PKL-001');
        $pangkalan->indeks = '0.900000';
        $pangkalan->save();
        $this->indeks($pangkalan, '2026-10', '0.500000');

        $sa = SuratAlokasi::create([
            'nomor_sa' => 'SA-INDEKS-1',
            'jenis_sa' => 'Reguler',
            'periode_awal' => '2026-10-05',
            'periode_akhir' => '2026-10-05',
            'total_alokasi' => 1000,
            'tanggal_terima' => '2026-10-05',
            'id_user' => $this->admin->id_user,
            'status' => 'aktif',
        ]);
        $saHarian = SaHarian::create([
            'id_sa' => $sa->id_sa,
            'tanggal' => '2026-10-05',
            'jumlah_tabung' => 1000,
        ]);

        $hasil = app(KuotaRuleEngine::class)->hitungKuota(
            $saHarian,
            [$pangkalan->id_pangkalan]
        );

        $this->assertSame(500, $hasil->baris[0]->jatah);
        $this->assertSame(80, $hasil->baris[0]->usulan);
    }

    public function test_pengambilan_historis_menolak_bulan_berjalan_dan_menerima_nol(): void
    {
        $pangkalan = $this->pangkalanUji('PKL-001');

        $this->expectException(\InvalidArgumentException::class);
        $this->service->simpanPengambilan($this->admin, '2026-11', [$pangkalan->id_pangkalan => 10]);
    }

    public function test_pengambilan_historis_menyimpan_nol_dan_audit(): void
    {
        $pangkalan = $this->pangkalanUji('PKL-001');

        $hasil = $this->service->simpanPengambilan(
            $this->admin,
            '2026-10',
            [$pangkalan->id_pangkalan => 0]
        );

        $this->assertSame(1, $hasil['jumlah']);
        $this->assertDatabaseHas('pengambilan_historis', [
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'bulan' => '2026-10-01 00:00:00',
            'jumlah_tabung' => 0,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'tabel_terkait' => 'pengambilan_historis',
            'aksi' => 'tambah',
        ]);
    }

    public function test_csv_valid_menyimpan_semua_baris_dan_tidak_valid_batal_semua(): void
    {
        $a = $this->pangkalanUji('PKL-001');
        $b = $this->pangkalanUji('PKL-002');

        $valid = "kode_pangkalan;bulan;jumlah_tabung\nPKL-001;2026-08;100\nPKL-002;2026-08;200\n";
        $pathValid = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($pathValid, $valid);

        $hasil = $this->service->imporCsvPengambilan($this->admin, $pathValid);
        $this->assertSame([], $hasil['errors']);
        $this->assertSame(2, $hasil['jumlah']);
        $this->assertDatabaseHas('pengambilan_historis', [
            'id_pangkalan' => $a->id_pangkalan,
            'bulan' => '2026-08-01 00:00:00',
            'jumlah_tabung' => 100,
        ]);
        $this->assertDatabaseHas('pengambilan_historis', [
            'id_pangkalan' => $b->id_pangkalan,
            'bulan' => '2026-08-01 00:00:00',
            'jumlah_tabung' => 200,
        ]);

        $tidakValid = "kode_pangkalan;bulan;jumlah_tabung\nPKL-001;2026-09;50\nPKL-999;2026-09;10\nPKL-002;2026-09;-1\n";
        $pathTidakValid = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($pathTidakValid, $tidakValid);

        $gagal = $this->service->imporCsvPengambilan($this->admin, $pathTidakValid);
        $this->assertSame(0, $gagal['jumlah']);
        $this->assertNotEmpty($gagal['errors']);
        $this->assertStringContainsString('Baris 3', $gagal['errors'][0]);
        $this->assertStringContainsString('Baris 4', $gagal['errors'][1]);
        $this->assertDatabaseMissing('pengambilan_historis', ['bulan' => '2026-09-01']);
    }

    public function test_admin_bisa_membuka_tab_pengambilan_dan_unggah_csv_melalui_rute(): void
    {
        $pangkalan = $this->pangkalanUji('PKL-001');

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'pengambilan']))
            ->assertOk()
            ->assertSee('Pengambilan Awal')
            ->assertSee('Simpan Pengambilan')
            ->assertSee('Unduh templat CSV')
            ->assertSee($pangkalan->kode_pangkalan);

        $berkas = UploadedFile::fake()->createWithContent(
            'pengambilan.csv',
            "kode_pangkalan;bulan;jumlah_tabung\nPKL-001;2026-08;125\n"
        );

        $response = $this->actingAs($this->admin)->post(route('admin.pengambilan.csv'), [
            'bulan' => '2026-08',
            'csv' => $berkas,
        ]);

        $response->assertRedirect(route('admin.pangkalan.index', ['tab' => 'pengambilan', 'bulan' => '2026-08']));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pengambilan_historis', [
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'bulan' => '2026-08-01 00:00:00',
            'jumlah_tabung' => 125,
        ]);
    }

    public function test_csv_tidak_valid_menampilkan_nomor_baris_dan_tidak_menyimpan(): void
    {
        $this->pangkalanUji('PKL-001');

        $berkas = UploadedFile::fake()->createWithContent(
            'pengambilan.csv',
            "kode_pangkalan;bulan;jumlah_tabung\nPKL-001;2026-11;10\n"
        );

        $response = $this->actingAs($this->admin)
            ->from(route('admin.pangkalan.index', ['tab' => 'pengambilan']))
            ->post(route('admin.pengambilan.csv'), [
                'bulan' => '2026-11',
                'csv' => $berkas,
            ]);

        $response->assertSessionHasErrors('csv');
        $response->assertSessionHas('csv_errors');
        $this->assertDatabaseCount('pengambilan_historis', 0);
    }

    public function test_tombol_hitung_indeks_dari_data_master_memakai_bulan_berjalan(): void
    {
        $a = $this->pangkalanUji('PKL-001');
        $b = $this->pangkalanUji('PKL-002');
        foreach (['2026-08', '2026-09', '2026-10'] as $bulan) {
            $this->historis($a, $bulan, 100);
            $this->historis($b, $bulan, 300);
        }

        $response = $this->actingAs($this->admin)
            ->post(route('admin.pengambilan.hitung'));

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('indeks_bulanan', [
            'id_pangkalan' => $a->id_pangkalan,
            'bulan' => '2026-11-01 00:00:00',
            'indeks' => 0.25,
        ]);
        $this->assertDatabaseHas('indeks_bulanan', [
            'id_pangkalan' => $b->id_pangkalan,
            'bulan' => '2026-11-01 00:00:00',
            'indeks' => 0.75,
        ]);
    }

    public function test_peran_selain_admin_ditolak_untuk_pengambilan_dan_hitung_indeks(): void
    {
        foreach ([$this->pemilik, $this->supir] as $pengguna) {
            $this->actingAs($pengguna)
                ->get(route('admin.pangkalan.index', ['tab' => 'pengambilan']))
                ->assertForbidden();
            $this->actingAs($pengguna)
                ->post(route('admin.pengambilan.simpan'), ['bulan' => '2026-10'])
                ->assertForbidden();
            $this->actingAs($pengguna)
                ->post(route('admin.pengambilan.hitung'))
                ->assertForbidden();
        }
    }

    public function test_perintah_memakai_pemilik_pertama_dan_mendukung_ulang(): void
    {
        $pemilikKedua = \App\Models\User::factory()->pemilik()->create(['status' => 'aktif']);
        $a = $this->pangkalanUji('PKL-001');
        foreach (['2026-08', '2026-09', '2026-10'] as $bulan) {
            $this->historis($a, $bulan, 10);
        }

        $this->artisan('indeks:hitung-bulanan', ['--bulan' => '2026-11'])
            ->assertExitCode(0);

        $this->assertDatabaseHas('audit_logs', [
            'tabel_terkait' => 'indeks_bulanan',
            'id_user' => $this->pemilik->id_user,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'tabel_terkait' => 'indeks_bulanan',
            'id_user' => $pemilikKedua->id_user,
        ]);

        $this->artisan('indeks:hitung-bulanan', ['--bulan' => '2026-11'])
            ->expectsOutputToContain('sudah pernah dihitung')
            ->assertExitCode(0);
    }
}
