<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Pangkalan;
use App\Models\User;
use App\Notifications\SisaKuotaTersedia;
use App\Services\Audit\AuditLogger;
use Database\Seeders\DataUjiSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\KpiTestCase;

/**
 * Keamanan input dan permukaan HTTP (docs/06-keamanan.md):
 * XSS harus ter-escape, injeksi SQL tidak berefek, CSRF 419, route pengubah
 * data tidak dapat dipanggil GET, dan header keamanan selalu ada.
 */
class KeamananInputTest extends KpiTestCase
{
    private const KUNCI_AUDIT = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    private const SKRIP = '<script>alert(1)</script>';

    private string $anchorPath;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-19 10:00:00'));

        $this->anchorPath = storage_path('framework/testing/audit-anchor-keamanan.log');
        File::ensureDirectoryExists(dirname($this->anchorPath));
        File::put($this->anchorPath, "anchor lama\n");
        config([
            'audit.hmac_key' => self::KUNCI_AUDIT,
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

    public function test_nama_pangkalan_supir_alasan_keterangan_dan_notifikasi_ter_escape(): void
    {
        $this->seed(DataUjiSeeder::class);

        // Data dummy menyimpan SA lama sebagai arsip. Untuk halaman Pembagian
        // Kuota, aktifkan dokumen terbaru agar daftar pangkalan benar-benar tampil.
        DB::table('surat_alokasi')->orderByDesc('periode_akhir')->limit(1)->update(['status' => 'aktif']);

        /** @var User $admin */
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        /** @var User $pemilik */
        $pemilik = User::query()->where('username', 'pemilik')->firstOrFail();
        /** @var User $supir */
        $supir = User::query()->where('username', 'supir1')->firstOrFail();

        $pangkalan = Pangkalan::query()->where('kode_pangkalan', 'PKL-001')->firstOrFail();
        $pangkalan->nama_pangkalan = 'Pangkalan '.self::SKRIP;
        $pangkalan->area = 'Area '.self::SKRIP;
        $pangkalan->save();

        $supir->nama = 'Supir '.self::SKRIP;
        $supir->save();

        $tanggal = DB::table('jadwal_rute')
            ->join('kuota_harian', 'kuota_harian.id_kuota', '=', 'jadwal_rute.id_kuota')
            ->where('kuota_harian.id_pangkalan', $pangkalan->id_pangkalan)
            ->orderByDesc('jadwal_rute.tanggal')
            ->value('jadwal_rute.tanggal');

        $this->assertNotNull($tanggal, 'Data uji harus punya jadwal untuk PKL-001.');
        $tanggal = Carbon::parse((string) $tanggal)->toDateString();

        $pengalihan = DB::table('pengalihan')->orderBy('id_pengalihan')->first();
        $this->assertNotNull($pengalihan, 'Data uji harus punya pengalihan.');
        DB::table('pengalihan')->where('id_pengalihan', $pengalihan->id_pengalihan)->update([
            'keterangan' => self::SKRIP,
        ]);
        $tanggalPengalihan = Carbon::parse((string) $pengalihan->tanggal)->toDateString();

        app(AuditLogger::class)->catat(
            $admin,
            'pangkalan',
            (int) $pangkalan->id_pangkalan,
            'ubah',
            ['nama_pangkalan' => 'Nama lama'],
            ['nama_pangkalan' => 'Pangkalan '.self::SKRIP],
            'Alasan '.self::SKRIP
        );

        $admin->notify(new SisaKuotaTersedia(self::SKRIP, 5));

        $namaTerEscape = 'Pangkalan &lt;script&gt;alert(1)&lt;/script&gt;';
        $areaTerEscape = 'Area &lt;script&gt;alert(1)&lt;/script&gt;';
        $supirTerEscape = 'Supir &lt;script&gt;alert(1)&lt;/script&gt;';
        $alasanTerEscape = 'Alasan &lt;script&gt;alert(1)&lt;/script&gt;';
        $notifTerEscape = '&lt;script&gt;alert(1)&lt;/script&gt; sisa 5 tabung';

        $this->actingAs($admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'pangkalan']))
            ->assertOk()
            ->assertSee($namaTerEscape, false)
            ->assertSee($areaTerEscape, false)
            ->assertDontSee(self::SKRIP, false);

        $this->actingAs($admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'supir']))
            ->assertOk()
            ->assertSee($supirTerEscape, false)
            ->assertDontSee(self::SKRIP, false);

        $this->actingAs($admin)
            ->get(route('admin.pembagian.index'))
            ->assertOk()
            ->assertSee($namaTerEscape, false)
            ->assertDontSee(self::SKRIP, false);

        $this->actingAs($admin)
            ->get(route('admin.jadwal.index', ['tanggal' => $tanggal]))
            ->assertOk()
            ->assertSee($namaTerEscape, false)
            ->assertSee($supirTerEscape, false)
            ->assertDontSee(self::SKRIP, false);

        $this->actingAs($admin)
            ->get(route('admin.realisasi.index', ['tanggal' => $tanggal]))
            ->assertOk()
            ->assertSee($namaTerEscape, false)
            ->assertSee($supirTerEscape, false)
            ->assertDontSee(self::SKRIP, false);

        $this->actingAs($admin)
            ->get(route('admin.pengalihan.index', ['tanggal' => $tanggalPengalihan, 'tab' => 'pengalihan']))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee(self::SKRIP, false);

        $this->actingAs($admin)
            ->get(route('kpi.index', [
                'dari' => '2026-10-01',
                'sampai' => '2026-10-31',
                'q' => 'PKL-001',
            ]))
            ->assertOk()
            ->assertSee($namaTerEscape, false)
            ->assertSee($areaTerEscape, false)
            ->assertDontSee(self::SKRIP, false);

        $this->actingAs($pemilik)
            ->get(route('pemilik.audit.index'))
            ->assertOk()
            ->assertSee($alasanTerEscape, false)
            ->assertDontSee(self::SKRIP, false);

        $this->actingAs($admin)
            ->get(route('admin.pangkalan.index'))
            ->assertOk()
            ->assertSee($notifTerEscape, false)
            ->assertDontSee(self::SKRIP, false);
    }

    public function test_string_injeksi_sql_tidak_berefek_pada_pencarian_dan_filter(): void
    {
        $injeksi = "' OR 1=1 --";

        $pangkalan = $this->pangkalanKpi('PKL-AMAN');
        $this->realisasiKpi($pangkalan, '2026-10-02', 100, 90);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['q' => $injeksi]))
            ->assertOk()
            ->assertDontSee('PKL-AMAN');

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['area' => $injeksi]))
            ->assertOk()
            ->assertDontSee('PKL-AMAN');

        $this->actingAs($this->admin)
            ->get(route('kpi.index', [
                'dari' => '2026-10-01',
                'sampai' => '2026-10-31',
                'q' => $injeksi,
                'area' => $injeksi,
                'urut' => $injeksi,
                'batas' => $injeksi,
            ]))
            ->assertOk()
            ->assertDontSee('PKL-AMAN');

        app(AuditLogger::class)->catat(
            $this->admin,
            'pangkalan',
            (int) $pangkalan->id_pangkalan,
            'ubah',
            ['nama_pangkalan' => 'Lama'],
            ['nama_pangkalan' => 'Pangkalan Aman'],
            'Alasan aman'
        );

        $this->actingAs($this->pemilik)
            ->get(route('pemilik.audit.index', ['pengguna' => $injeksi]))
            ->assertOk()
            ->assertDontSee('PKL-AMAN');

        $this->actingAs($this->pemilik)
            ->get(route('pemilik.audit.index', ['tabel' => $injeksi]))
            ->assertOk()
            ->assertDontSee('PKL-AMAN');

        foreach (['tanggal', 'dari', 'sampai'] as $kolom) {
            $this->actingAs($this->pemilik)
                ->get(route('pemilik.audit.index', [$kolom => $injeksi]))
                ->assertRedirect();
        }

        $this->assertSame(1, DB::table('pangkalan')->where('kode_pangkalan', 'PKL-AMAN')->count());
    }

    public function test_post_tanpa_csrf_token_menghasilkan_419(): void
    {
        $this->app['env'] = 'local';

        $this->actingAs($this->admin)
            ->post(route('admin.pangkalan.store'), [
                'kode_pangkalan' => 'PKL-CSRF',
                'nama_pangkalan' => 'Pangkalan CSRF',
                'area' => 'Area 1',
                'no_wa' => '6281234567890',
                'frekuensi_kirim' => 2,
            ])
            ->assertStatus(419);

        $this->assertSame(0, DB::table('pangkalan')->where('kode_pangkalan', 'PKL-CSRF')->count());
    }

    public function test_get_ke_route_pengubah_data_menghasilkan_405(): void
    {
        $getAdmin = [
            '/admin/pangkalan/1',
            '/admin/pengambilan',
            '/admin/pengambilan/csv',
            '/admin/pengambilan/hitung',
            '/admin/supir',
            '/admin/supir/1',
            '/admin/armada',
            '/admin/armada/1',
            '/admin/sa/harian/1',
            '/admin/pembagian/1/hitung',
            '/admin/pembagian/1',
            '/admin/jadwal/2026-10-01/manual',
            '/admin/jadwal/2026-10-01/notifikasi',
            '/admin/jadwal/2026-10-01/notifikasi/semua',
            '/admin/jadwal/2026-10-01/notifikasi/1/ulang',
            '/admin/jadwal/2026-10-01/1/hapus',
            '/admin/realisasi/1',
            '/admin/pengalihan/cek',
            '/admin/pengalihan/1',
            '/admin/pengalihan/1/notifikasi/1/ulang',
            '/admin/notifikasi/baca-semua',
            '/logout',
        ];

        foreach ($getAdmin as $uri) {
            $this->actingAs($this->admin)
                ->get($uri)
                ->assertStatus(405, "GET {$uri} seharusnya 405.");
        }

        $getPemilik = [
            '/pemilik/audit-log/verifikasi',
            '/pemilik/pengguna/1/aktifkan',
            '/pemilik/pengguna/1/nonaktifkan',
            '/pemilik/pengguna/1/reset',
        ];

        foreach ($getPemilik as $uri) {
            $this->actingAs($this->pemilik)
                ->get($uri)
                ->assertStatus(405, "GET {$uri} seharusnya 405.");
        }
    }

    public function test_header_keamanan_dan_csp_tanpa_script_unsafe_inline(): void
    {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
    }

    /**
     * HSTS hanya dikirim di produksi dan saat HTTPS (langsung atau lewat APP_URL
     * https ketika TLS diakhiri proksi). Lihat docs/06-keamanan.md bagian 5.
     */
    public function test_hsts_hanya_di_produksi_dan_https(): void
    {
        $middleware = new SecurityHeaders;
        $request = Request::create('http://localhost/login');
        $kirim = static fn () => response('ok');

        $this->assertFalse(
            $middleware->handle($request, $kirim)->headers->has('Strict-Transport-Security'),
            'HSTS tidak boleh ada di luar produksi.'
        );

        $this->app['env'] = 'production';
        config(['app.url' => 'https://distribusi.contoh.co.id']);

        try {
            $response = $middleware->handle($request, $kirim);

            $this->assertSame(
                'max-age=31536000',
                $response->headers->get('Strict-Transport-Security')
            );
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
