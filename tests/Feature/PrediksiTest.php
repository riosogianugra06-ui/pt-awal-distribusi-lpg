<?php

namespace Tests\Feature;

use App\Models\Armada;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\Pangkalan;
use App\Models\Pengalihan;
use App\Models\Realisasi;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Models\User;
use App\Services\Prediksi\SesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * US-11 Prediksi SES (docs/03-aturan-bisnis.md bagian 8, docs/07-antarmuka.md 10).
 *
 * Waktu dibekukan pada 17 November 2026 agar periode selesai = Mei–Oktober 2026
 * dan periode berikutnya = November 2026 (sama dengan contoh dokumentasi).
 */
class PrediksiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pemilik;

    private User $supir;

    /** @var array<int, int> */
    private array $x = [310, 295, 320, 305, 330, 315];

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-17 10:00:00'));

        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $this->pemilik = User::factory()->create(['role' => 'pemilik', 'status' => 'aktif']);
        $this->supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function pangkalan(string $kode = 'PKL-001', string $status = 'aktif'): Pangkalan
    {
        return Pangkalan::create([
            'kode_pangkalan' => $kode,
            'nama_pangkalan' => 'Pangkalan '.$kode,
            'alamat' => 'Alamat '.$kode,
            'area' => 'Area 1',
            'no_wa' => '6281234567800',
            'kontrak_bulanan' => 2900,
            'indeks' => null,
            'frekuensi_kirim' => 6,
            'pangkalan_besar' => false,
            'status' => $status,
        ]);
    }

    /**
     * Membuat satu realisasi lengkap dengan rantai SA → SA harian → kuota → jadwal.
     */
    private function realisasi(Pangkalan $pangkalan, string $tanggal, int $jumlah, string $status = 'dikonfirmasi'): Realisasi
    {
        $this->urut++;

        $armada = Armada::query()->firstOrCreate(
            ['nopol' => 'B 9101 UJI'],
            [
                'nama_armada' => 'Armada Prediksi',
                'kapasitas' => 1000,
                'id_supir' => $this->supir->id_user,
                'status' => 'aktif',
            ]
        );

        $sa = SuratAlokasi::create([
            'nomor_sa' => 'SA-PRED-'.$this->urut,
            'jenis_sa' => 'Reguler',
            'periode_awal' => $tanggal,
            'periode_akhir' => $tanggal,
            'total_alokasi' => $jumlah,
            'tanggal_terima' => $tanggal,
            'id_user' => $this->admin->id_user,
            'status' => 'aktif',
        ]);

        $saHarian = SaHarian::create([
            'id_sa' => $sa->id_sa,
            'tanggal' => $tanggal,
            'jumlah_tabung' => $jumlah,
        ]);

        $kuota = KuotaHarian::create([
            'id_sa_harian' => $saHarian->id_sa_harian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => $tanggal,
            'usulan_awal' => $jumlah,
            'kuota_tabung' => $jumlah,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'alasan_ubah' => null,
            'id_user' => $this->admin->id_user,
        ]);

        $jadwal = JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $kuota->id_kuota,
            'tanggal' => $tanggal,
            'urutan_kunjungan' => 1,
        ]);

        return Realisasi::create([
            'id_jadwal' => $jadwal->id_jadwal,
            'tabung_terkirim' => $jumlah,
            'sisa_kuota' => 0,
            'ttd_surat_jalan' => true,
            'waktu_konfirmasi' => $tanggal.' 12:00:00',
            'id_user' => $this->admin->id_user,
            'status' => $status,
        ]);
    }

    /**
     * Enam bulan selesai (Mei–Oktober 2026) dengan angka fixture docs bagian 8.
     */
    private function isiEnamBulan(Pangkalan $pangkalan): void
    {
        $mulai = Carbon::parse('2026-05-01');

        foreach ($this->x as $i => $nilai) {
            $this->realisasi(
                $pangkalan,
                $mulai->copy()->addMonthsNoOverflow($i)->addDays(4)->toDateString(),
                $nilai
            );
        }
    }

    public function test_admin_dan_pemilik_dapat_membuka_halaman_supir_403_tamu_dialihkan(): void
    {
        $this->pangkalan();

        $this->get('/prediksi')->assertRedirect(route('login'));
        $this->actingAs($this->admin)->get('/prediksi')->assertOk();
        $this->actingAs($this->pemilik)->get('/prediksi')->assertOk();
        $this->actingAs($this->supir)->get('/prediksi')->assertForbidden();
    }

    public function test_halaman_memakai_alpha_terbaik_secara_otomatis(): void
    {
        $pangkalan = $this->pangkalan();
        $this->isiEnamBulan($pangkalan);

        $response = $this->actingAs($this->admin)->get('/prediksi?pangkalan='.$pangkalan->id_pangkalan.'&periode=bulanan');

        $response->assertOk();
        $response->assertViewHas('alpha', fn (float $alpha): bool => abs($alpha - 0.1) < 1e-9);
        $response->assertSee('Prediksi Kebutuhan Kuota Tabung Periode Berikutnya', false);
        $response->assertDontSee('Nilai prediksi:');
        $response->assertSee('&alpha; = 0,1', false);
        // Tampilan MAPE 2 desimal (revisi dosen); angka 4 desimal hanya untuk uji service.
        $response->assertSee('3,54');
        $response->assertDontSee('3,5392');
        $response->assertViewHas('hasil', fn (array $hasil): bool => abs($hasil['prediksi'] - 311.64) < 0.01);
        $response->assertSee('312 tabung');
        $response->assertSee('Sangat baik');
        $response->assertSee('Hitung Prediksi');
        $response->assertDontSee('name="alpha"', false);
        $response->assertDontSee('Pakai &alpha; terbaik', false);
        $response->assertDontSee('Moving Average 3');
        $response->assertDontSee('Galat %');
        $response->assertDontSee('Aktual X(t)');
        $response->assertDontSee('Prediksi F(t)');
        $this->assertSame(1, substr_count((string) $response->getContent(), '<button class="btn" type="submit">Hitung Prediksi</button>'));
        $response->assertDontSee('F(t+1)', false);
        $response->assertSee('<svg', false);
        $response->assertSee('class="legend"', false);
        $response->assertDontSee('>Prediksi</text>', false);
        $this->assertSame(6, substr_count(
            (string) $response->getContent(),
            'stroke-width="1.4"'
        ));
        $response->assertSee('r="6" fill="#d98a00" stroke="#fff"', false);
    }

    public function test_hasil_halaman_sama_dengan_perhitungan_service(): void
    {
        $pangkalan = $this->pangkalan();
        $this->isiEnamBulan($pangkalan);

        $grid = $this->app->make(SesService::class)->gridAlpha($this->x);
        $f = $grid['terbaik']['f'];
        $mape = $grid['terbaik']['mape'];

        // Nilai dari docs/03-aturan-bisnis.md bagian 8.
        $this->assertEqualsWithDelta(0.1, $grid['terbaik']['alpha'], 1e-9);
        $this->assertSame(311.64, round($f[7], 2));
        $this->assertEqualsWithDelta(3.5392, round($mape, 4), 0.0001);

        $response = $this->actingAs($this->admin)->get('/prediksi?pangkalan='.$pangkalan->id_pangkalan.'&periode=bulanan');

        $response->assertOk();
        $response->assertViewHas('alpha', fn (float $alpha): bool => abs($alpha - 0.1) < 1e-9);
        $response->assertViewHas('hasil', function (array $hasil) use ($f, $mape): bool {
            return abs($hasil['prediksi'] - $f[7]) < 1e-9
                && abs($hasil['mape'] - $mape) < 1e-9
                && $hasil['kategori'] === 'Sangat baik';
        });
        $response->assertSee('3,54');
        $response->assertDontSee('3,5392');
        $response->assertDontSee('3,0739');
        $response->assertDontSee('316,67');
        $response->assertSee('Prediksi November 2026');
    }

    public function test_parameter_alpha_diabaikan_hasil_tetap_alpha_terbaik(): void
    {
        $pangkalan = $this->pangkalan();
        $this->isiEnamBulan($pangkalan);

        $response = $this->actingAs($this->admin)
            ->get('/prediksi?pangkalan='.$pangkalan->id_pangkalan.'&periode=bulanan&alpha=0.9');

        $response->assertOk();
        $response->assertViewHas('alpha', fn (float $alpha): bool => abs($alpha - 0.1) < 1e-9);
        $response->assertViewHas('hasil', fn (array $hasil): bool => abs($hasil['prediksi'] - 311.64) < 0.01);
        $response->assertSee('312 tabung');
        $response->assertDontSee('316 tabung');
    }

    public function test_data_kurang_dari_tiga_periode_menampilkan_pesan_tanpa_angka(): void
    {
        $pangkalan = $this->pangkalan();
        $this->realisasi($pangkalan, '2026-05-05', 310);
        $this->realisasi($pangkalan, '2026-06-05', 295);

        $response = $this->actingAs($this->admin)->get('/prediksi?pangkalan='.$pangkalan->id_pangkalan.'&periode=bulanan');

        $response->assertOk();
        $response->assertViewHas('cukup', false);
        $response->assertSee('Data belum cukup untuk prediksi');
        $response->assertDontSee('Prediksi periode berikutnya');
        $response->assertDontSee('Moving Average 3');
        // Grafik tidak tampil (ikon SVG lain di topbar, mis. lonceng, tidak dihitung).
        $response->assertDontSee('Grafik aktual dan prediksi kebutuhan tabung');
    }

    public function test_bulan_berjalan_tidak_dihitung_dan_pengalihan_masuk_dijumlahkan(): void
    {
        $pangkalan = $this->pangkalan('PKL-001');
        $sumber = $this->pangkalan('PKL-002');

        $this->isiEnamBulan($pangkalan);

        // Bulan berjalan (November 2026) tidak boleh dipakai.
        $this->realisasi($pangkalan, '2026-11-05', 9999);

        // Pengalihan masuk Oktober 2026 menambah X(Oktober) pangkalan penerima.
        $realisasiSumber = $this->realisasi($sumber, '2026-10-06', 50);
        Pengalihan::create([
            'id_realisasi' => $realisasiSumber->id_realisasi,
            'id_pangkalan_tujuan' => $pangkalan->id_pangkalan,
            'jumlah_dialihkan' => 50,
            'tanggal' => '2026-10-20',
            'keterangan' => 'Sisa kuota Oktober',
            'id_user' => $this->admin->id_user,
        ]);

        $service = $this->app->make(SesService::class);
        $deret = $service->deretAktual($pangkalan->id_pangkalan, 'bulanan');

        $this->assertCount(6, $deret);
        $this->assertSame('2026-05', $deret[0]['kunci']);
        $this->assertSame('2026-10', $deret[5]['kunci']);
        $this->assertSame(365, $deret[5]['total']);
        $this->assertArrayNotHasKey('2026-11', array_column($deret, 'total', 'kunci'));

        $response = $this->actingAs($this->admin)->get('/prediksi?pangkalan='.$pangkalan->id_pangkalan.'&periode=bulanan');
        $response->assertOk();
        $response->assertViewHas('deret', fn (array $deret): bool => count($deret) === 6 && $deret[5]['total'] === 365);
    }

    public function test_deret_mingguan_mengisi_pekan_kosong_dengan_nol(): void
    {
        $pangkalan = $this->pangkalan();
        $this->realisasi($pangkalan, '2026-10-05', 100); // Senin
        $this->realisasi($pangkalan, '2026-10-19', 200); // Senin, dua pekan kemudian

        $deret = $this->app->make(SesService::class)
            ->deretAktual($pangkalan->id_pangkalan, 'mingguan');

        $this->assertCount(3, $deret);
        $this->assertSame(['2026-10-05', '2026-10-12', '2026-10-19'], array_column($deret, 'kunci'));
        $this->assertSame([100, 0, 200], array_column($deret, 'total'));
        $this->assertSame('Pekan 05.10.2026', $deret[0]['label']);
    }

    public function test_membuka_halaman_tidak_mengubah_kuota_harian_dan_audit_logs(): void
    {
        $pangkalan = $this->pangkalan();
        $this->isiEnamBulan($pangkalan);

        $kuotaSebelum = DB::table('kuota_harian')->count();
        $auditSebelum = DB::table('audit_logs')->count();

        $this->actingAs($this->admin)->get('/prediksi?pangkalan='.$pangkalan->id_pangkalan.'&periode=bulanan')->assertOk();

        $this->assertSame($kuotaSebelum, DB::table('kuota_harian')->count());
        $this->assertSame($auditSebelum, DB::table('audit_logs')->count());
    }

    public function test_input_tidak_valid_ditolak_pesan_validasi(): void
    {
        $pangkalan = $this->pangkalan();
        $id = $pangkalan->id_pangkalan;

        $this->actingAs($this->admin)
            ->from('/prediksi')
            ->get('/prediksi?pangkalan='.$id.'&periode=tahunan')
            ->assertRedirect('/prediksi')
            ->assertSessionHasErrors('periode');

        $this->actingAs($this->admin)
            ->from('/prediksi')
            ->get('/prediksi?pangkalan=999999&periode=bulanan')
            ->assertRedirect('/prediksi')
            ->assertSessionHasErrors('pangkalan');
    }
}
