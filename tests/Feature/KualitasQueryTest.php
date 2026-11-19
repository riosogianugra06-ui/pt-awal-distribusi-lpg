<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SisaKuotaTersedia;
use App\Services\Audit\AuditLogger;
use Database\Seeders\DataUjiSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Semua halaman daftar harus bebas lazy loading (N+1). Relasi yang dipakai
 * view wajib di-eager-load di controller/service.
 */
class KualitasQueryTest extends TestCase
{
    use RefreshDatabase;

    private string $anchorPath;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-19 10:00:00'));

        $this->anchorPath = storage_path('framework/testing/audit-anchor-query.log');
        File::ensureDirectoryExists(dirname($this->anchorPath));
        config([
            'audit.hmac_key' => '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
            'audit.anchor_path' => $this->anchorPath,
        ]);
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);

        foreach (File::glob($this->anchorPath.'*') ?: [] as $berkas) {
            File::delete($berkas);
        }

        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_semua_halaman_daftar_tidak_melakukan_lazy_loading(): void
    {
        $this->seed(DataUjiSeeder::class);

        /** @var User $admin */
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        /** @var User $pemilik */
        $pemilik = User::query()->where('username', 'pemilik')->firstOrFail();
        /** @var User $supir */
        $supir = User::query()->where('username', 'supir1')->firstOrFail();

        // Halaman Pembagian Kuota hanya menampilkan SA berstatus aktif.
        DB::table('surat_alokasi')->orderByDesc('periode_akhir')->limit(1)->update(['status' => 'aktif']);

        app(AuditLogger::class)->catat(
            $admin,
            'pangkalan',
            (int) DB::table('pangkalan')->value('id_pangkalan'),
            'ubah',
            ['nama_pangkalan' => 'Lama'],
            ['nama_pangkalan' => 'Baru'],
            'Uji kualitas query'
        );

        $admin->notify(new SisaKuotaTersedia('PKL-001', 5));

        $tanggal = (string) DB::table('jadwal_rute')->orderByDesc('tanggal')->value('tanggal');
        $tanggal = Carbon::parse($tanggal)->toDateString();
        $idSa = (int) DB::table('surat_alokasi')->where('status', 'aktif')->orderByDesc('periode_akhir')->value('id_sa');
        $idPangkalan = (int) DB::table('pangkalan')->where('kode_pangkalan', 'PKL-001')->value('id_pangkalan');

        Model::preventLazyLoading();

        // Model yang diambil sebelum flag aktif belum membawa penanda anti-lazy,
        // jadi ambil ulang agar pengujian benar-benar berlaku pada request.
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $pemilik = User::query()->where('username', 'pemilik')->firstOrFail();
        $supir = User::query()->where('username', 'supir1')->firstOrFail();

        $halamanAdmin = [
            '/',
            '/admin/pangkalan?tab=pangkalan',
            '/admin/pangkalan?tab=supir',
            '/admin/pangkalan?tab=armada',
            '/admin/pangkalan?tab=pengambilan',
            '/admin/sa',
            '/admin/sa/'.$idSa,
            '/admin/pembagian',
            '/admin/jadwal/'.$tanggal,
            '/admin/realisasi?tanggal='.$tanggal,
            '/admin/pengalihan?tanggal='.$tanggal.'&tab=realisasi',
            '/admin/pengalihan?tanggal='.$tanggal.'&tab=pengalihan',
            '/admin/notifikasi',
            '/admin/rekap?bulan=2026-10',
            '/kpi?dari=2026-10-01&sampai=2026-10-31',
            '/prediksi?pangkalan='.$idPangkalan.'&alpha=0.5',
        ];

        foreach ($halamanAdmin as $uri) {
            $this->actingAs($admin)
                ->get($uri)
                ->assertOk("Halaman {$uri} gagal atau melakukan lazy loading.");
        }

        foreach (['/pemilik/audit-log', '/pemilik/pengguna'] as $uri) {
            $this->actingAs($pemilik)
                ->get($uri)
                ->assertOk("Halaman {$uri} gagal atau melakukan lazy loading.");
        }

        $jadwalSupir = DB::table('jadwal_rute')
            ->join('armada', 'armada.id_armada', '=', 'jadwal_rute.id_armada')
            ->where('armada.id_supir', $supir->id_user)
            ->orderByDesc('jadwal_rute.tanggal')
            ->first(['jadwal_rute.id_jadwal', 'jadwal_rute.tanggal']);

        $this->assertNotNull($jadwalSupir, 'Supir 1 harus punya jadwal pada data uji.');
        Carbon::setTestNow(Carbon::parse((string) $jadwalSupir->tanggal)->setTime(10, 0));

        $this->actingAs($supir)->get('/supir/jadwal')->assertOk();
        $this->actingAs($supir)->get('/supir/jadwal/'.$jadwalSupir->id_jadwal)->assertOk();
        $this->actingAs($supir)->get('/supir/jadwal/'.$jadwalSupir->id_jadwal.'/konfirmasi')->assertOk();
    }
}
