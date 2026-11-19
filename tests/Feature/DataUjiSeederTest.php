<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DataUjiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * DataUjiSeeder untuk STQA lokal: data tiga bulan, PKL-009 baru, dan indeks
 * November 2026 yang dihitung lewat IndeksBulananService.
 */
class DataUjiSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $anchorPath;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-19 10:00:00'));

        $this->anchorPath = storage_path('framework/testing/audit-anchor-data-uji.log');
        File::ensureDirectoryExists(dirname($this->anchorPath));
        File::put($this->anchorPath, "anchor lama\n");
        config([
            'audit.hmac_key' => '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
            'audit.anchor_path' => $this->anchorPath,
        ]);
    }

    protected function tearDown(): void
    {
        foreach (File::glob($this->anchorPath.'*') ?: [] as $berkas) {
            File::delete($berkas);
        }

        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_data_uji_menghasilkan_akun_pangkalan_baru_dan_indeks_november(): void
    {
        $this->seed(DataUjiSeeder::class);

        $this->periksaAkun();
        $this->periksaPangkalanDanArmada();
        $this->periksaPkl009Baru();
        $this->periksaIndeksNovember();
        $this->periksaAuditBersihDanAnchorBaru();
    }

    private function periksaAkun(): void
    {
        $harapan = [
            'admin' => ['role' => 'admin', 'status' => 'aktif'],
            'admin2' => ['role' => 'admin', 'status' => 'nonaktif'],
            'pemilik' => ['role' => 'pemilik', 'status' => 'aktif'],
            'supir1' => ['role' => 'supir', 'status' => 'aktif'],
            'supir2' => ['role' => 'supir', 'status' => 'aktif'],
            'supir3' => ['role' => 'supir', 'status' => 'aktif'],
            'supir4' => ['role' => 'supir', 'status' => 'aktif'],
        ];

        foreach ($harapan as $username => $nilai) {
            $user = User::query()->where('username', $username)->first();
            $this->assertNotNull($user, "Akun {$username} harus dibuat.");
            $this->assertSame($nilai['role'], $user->role, "Peran {$username}.");
            $this->assertSame($nilai['status'], $user->status, "Status {$username}.");
            $this->assertTrue(Hash::check('password123', $user->password), "Sandi {$username}.");
        }
    }

    private function periksaPangkalanDanArmada(): void
    {
        $this->assertSame(116, DB::table('pangkalan')->count());
        $this->assertSame(116, DB::table('pangkalan')->where('status', 'aktif')->count());

        $perArea = DB::table('pangkalan')
            ->select('area', DB::raw('COUNT(*) as jumlah'))
            ->groupBy('area')
            ->orderBy('area')
            ->pluck('jumlah', 'area');

        $this->assertCount(4, $perArea);
        foreach ($perArea as $jumlah) {
            $this->assertSame(29, (int) $jumlah);
        }

        for ($i = 1; $i <= 4; $i++) {
            $supir = User::query()->where('username', 'supir'.$i)->firstOrFail();
            $armada = DB::table('armada')->where('nama_armada', 'Armada '.$i)->first();

            $this->assertNotNull($armada, "Armada {$i} harus ada.");
            $this->assertSame((int) $supir->id_user, (int) $armada->id_supir);
            $this->assertSame('Area '.$i, (string) $armada->area);
        }
    }

    private function periksaPkl009Baru(): void
    {
        $pkl = DB::table('pangkalan')->where('kode_pangkalan', 'PKL-009')->first();
        $this->assertNotNull($pkl);
        $this->assertSame('2026-11-19', Carbon::parse((string) $pkl->created_at)->toDateString());

        $id = (int) $pkl->id_pangkalan;

        $this->assertSame(0, DB::table('kuota_harian')->where('id_pangkalan', $id)->count());
        $this->assertSame(0, DB::table('pengambilan_historis')->where('id_pangkalan', $id)->count());
        $this->assertSame(0, DB::table('pengalihan')->where('id_pangkalan_tujuan', $id)->count());

        $this->assertSame(
            0,
            DB::table('realisasi')
                ->join('jadwal_rute', 'jadwal_rute.id_jadwal', '=', 'realisasi.id_jadwal')
                ->join('kuota_harian', 'kuota_harian.id_kuota', '=', 'jadwal_rute.id_kuota')
                ->where('kuota_harian.id_pangkalan', $id)
                ->count()
        );

        $indeks = DB::table('indeks_bulanan')
            ->where('id_pangkalan', $id)
            ->whereDate('bulan', '2026-11-01')
            ->first();
        $this->assertNotNull($indeks);
        $this->assertNull($indeks->indeks, 'PKL-009 tanpa pengambilan harus berindeks null.');
        $this->assertSame(0, (int) $indeks->pengambilan);
    }

    private function periksaIndeksNovember(): void
    {
        $baris = DB::table('indeks_bulanan')->whereDate('bulan', '2026-11-01')->get();

        $this->assertCount(116, $baris);
        $this->assertSame(115, $baris->whereNotNull('indeks')->count());
        $this->assertEqualsWithDelta(1.0, (float) $baris->sum('indeks'), 0.00001, 'Σ indeks harus mendekati 1.');

        $totalPengambilan = (int) $baris->first()->total_pengambilan;
        $this->assertGreaterThan(0, $totalPengambilan);

        $pkl001 = DB::table('pangkalan')->where('kode_pangkalan', 'PKL-001')->first();
        $indeks = $baris->firstWhere('id_pangkalan', (int) $pkl001->id_pangkalan);
        $this->assertNotNull($indeks);
        $this->assertNotNull($indeks->indeks);
        $this->assertSame((string) $indeks->indeks, (string) $pkl001->indeks);
    }

    private function periksaAuditBersihDanAnchorBaru(): void
    {
        $this->assertSame(0, DB::table('audit_logs')->count());

        $head = DB::table('audit_chain_head')->where('id', 1)->first();
        $this->assertNotNull($head);
        $this->assertSame(0, (int) $head->last_seq);
        $this->assertSame(str_repeat('0', 64), (string) $head->last_hash);

        $this->assertFileExists($this->anchorPath);
        $baris = array_values(array_filter(
            preg_split('/\R/', (string) File::get($this->anchorPath)) ?: [],
            static fn (string $isi): bool => trim($isi) !== ''
        ));
        $this->assertNotEmpty($baris);

        $kolom = explode(';', (string) end($baris));
        $this->assertCount(3, $kolom);
        $this->assertSame('0', $kolom[1]);
        $this->assertSame(str_repeat('0', 64), $kolom[2]);
    }
}
