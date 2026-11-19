<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Pangkalan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Halaman Audit Log dan Verifikasi Rantai (US-12, docs/07 bagian 12).
 *
 * Hanya Pemilik yang boleh membuka halaman. Manipulasi baris dilakukan
 * langsung lewat query builder di test agar rantai HMAC benar-benar terputus.
 */
class AuditLogPemilikTest extends TestCase
{
    use RefreshDatabase;

    private User $pemilik;

    private User $admin;

    private User $supir;

    private ?string $anchorPath = null;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('audit.hmac_key', '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef');
        DB::table('audit_chain_head')->where('id', 1)->update([
            'last_seq' => 0,
            'last_hash' => str_repeat('0', 64),
            'updated_at' => now(),
        ]);
        DB::table('audit_logs')->truncate();

        $this->pemilik = User::factory()->pemilik()->create(['status' => 'aktif']);
        $this->admin = User::factory()->admin()->create(['status' => 'aktif']);
        $this->supir = User::factory()->supir()->create(['status' => 'aktif']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        if ($this->anchorPath !== null) {
            File::delete($this->anchorPath);
        }

        parent::tearDown();
    }

    private function catat(
        User $pengguna,
        string $alasan = 'alasan uji',
        string $tabel = 'kuota_harian',
        string $aksi = 'ubah',
        ?array $lama = ['v' => 100],
        ?array $baru = ['v' => 125]
    ): AuditLog {
        return app(AuditLogger::class)->catat(
            $pengguna,
            $tabel,
            1,
            $aksi,
            $lama,
            $baru,
            $alasan
        );
    }

    /**
     * Test client tidak otomatis mengirim ulang cookie sesi; teruskan agar
     * flash hasil verifikasi dibaca dari sesi yang sama.
     */
    private function teruskanCookieSesi(TestResponse $response): void
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === config('session.cookie')) {
                $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
            }
        }
    }

    public function test_hanya_pemilik_yang_dapat_membuka_dan_memverifikasi(): void
    {
        $this->actingAs($this->pemilik)
            ->get(route('pemilik.audit.index'))
            ->assertOk()
            ->assertSee('Audit Log Perubahan Data')
            ->assertSee('Verifikasi Rantai');

        foreach ([$this->admin, $this->supir] as $pengguna) {
            $this->actingAs($pengguna)
                ->get(route('pemilik.audit.index'))
                ->assertForbidden();

            $this->actingAs($pengguna)
                ->post(route('pemilik.audit.verifikasi'))
                ->assertForbidden();
        }
    }

    public function test_verifikasi_rantai_valid_menampilkan_box_ok(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->catat($this->admin, 'alasan valid '.$i);
        }

        $response = $this->actingAs($this->pemilik)
            ->post(route('pemilik.audit.verifikasi'));

        $response->assertRedirect(route('pemilik.audit.index'));
        $response->assertSessionHas('verifikasi');

        $this->teruskanCookieSesi($response);

        $this->get(route('pemilik.audit.index'))
            ->assertOk()
            ->assertSee('Rantai valid: seluruh 4 catatan cocok.')
            ->assertSee('class="box ok"', false)
            ->assertDontSee('class="box bad"', false);
    }

    public function test_baris_dimanipulasi_menampilkan_box_bad_dan_baris_disorot(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->catat($this->admin, 'alasan baris '.$i);
        }

        DB::table('audit_logs')->where('seq', 5)->update([
            'data_baru' => json_encode(['v' => 999]),
        ]);

        $response = $this->actingAs($this->pemilik)
            ->post(route('pemilik.audit.verifikasi'));

        $response->assertRedirect(route('pemilik.audit.index'));
        $this->teruskanCookieSesi($response);

        $this->get(route('pemilik.audit.index'))
            ->assertOk()
            ->assertSee('Rantai terputus pada baris #5: hash tidak cocok')
            ->assertSee('class="box bad"', false)
            ->assertSee('id="audit-5" class="sel"', false)
            ->assertDontSee('class="box ok"', false);
    }

    public function test_urutan_terbaru_di_atas_dan_kegagalan_diarahkan_ke_halaman_yang_memuat_baris(): void
    {
        for ($i = 1; $i <= 55; $i++) {
            $this->catat($this->admin, 'alasan baris '.$i);
        }

        $this->actingAs($this->pemilik)
            ->get(route('pemilik.audit.index'))
            ->assertOk()
            ->assertSee('Halaman 1 dari 2')
            ->assertSee('terbaru di atas')
            ->assertSeeInOrder([
                'id="audit-55"',
                'id="audit-54"',
                'id="audit-53"',
            ], false)
            ->assertDontSee('id="audit-1"', false);

        $this->actingAs($this->pemilik)
            ->get(route('pemilik.audit.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Halaman 2 dari 2')
            ->assertSee('id="audit-5"', false)
            ->assertSee('id="audit-1"', false)
            ->assertDontSee('id="audit-55"', false);

        // Baris tertua berada di halaman 2 pada urutan menurun.
        DB::table('audit_logs')->where('seq', 5)->update([
            'data_baru' => json_encode(['v' => 999]),
        ]);

        $response = $this->actingAs($this->pemilik)
            ->post(route('pemilik.audit.verifikasi'));

        $response->assertRedirect(route('pemilik.audit.index', ['page' => 2]));
        $this->teruskanCookieSesi($response);

        $this->get(route('pemilik.audit.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Rantai terputus pada baris #5: hash tidak cocok')
            ->assertSee('id="audit-5" class="sel"', false);
    }

    public function test_perubahan_indeks_lewat_admin_tampil_di_audit_dan_alasan_ter_escape(): void
    {
        $pangkalan = Pangkalan::create([
            'kode_pangkalan' => 'PKL-001',
            'nama_pangkalan' => 'Pangkalan Uji',
            'alamat' => 'Jl. Uji No. 1',
            'area' => 'Area 1',
            'no_wa' => '6281234567890',
            'kontrak_bulanan' => 800,
            'indeks' => '0.004054',
            'frekuensi_kirim' => 2,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ]);

        $alasan = 'Koreksi indeks <script>alert(1)</script>';

        $this->actingAs($this->admin)
            ->put(route('admin.pangkalan.update', $pangkalan), [
                'kode_pangkalan' => 'PKL-001',
                'nama_pangkalan' => 'Pangkalan Uji',
                'alamat' => 'Jl. Uji No. 1',
                'area' => 'Area 1',
                'no_wa' => '6281234567890',
                'kontrak_bulanan' => 800,
                'indeks' => '0,005000',
                'frekuensi_kirim' => 2,
                'pangkalan_besar' => 0,
                'status' => 'aktif',
                'alasan' => $alasan,
            ])
            ->assertRedirect(route('admin.pangkalan.index', ['tab' => 'pangkalan']));

        $this->actingAs($this->pemilik)
            ->get(route('pemilik.audit.index'))
            ->assertOk()
            ->assertSee('Pangkalan')
            ->assertSee('Ubah')
            ->assertSee('Indeks: 0,004054 → 0,005000')
            ->assertDontSee('Kode pangkalan:')
            ->assertDontSee('Frekuensi kirim:')
            ->assertSee('Koreksi indeks &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('Koreksi indeks <script>alert(1)</script>', false);
    }

    public function test_filter_tanggal_pengguna_dan_tabel_bekerja(): void
    {
        Carbon::setTestNow('2026-10-12 08:00:00');
        $this->catat($this->admin, 'alasan-satu', 'kuota_harian');

        Carbon::setTestNow('2026-10-13 09:00:00');
        $this->catat($this->pemilik, 'alasan-dua', 'pangkalan');
        $this->catat($this->admin, 'alasan-tiga', 'pangkalan');

        $this->actingAs($this->pemilik)
            ->get(route('pemilik.audit.index', ['tanggal' => '2026-10-12']))
            ->assertOk()
            ->assertSee('alasan-satu')
            ->assertDontSee('alasan-dua')
            ->assertDontSee('alasan-tiga');

        $this->actingAs($this->pemilik)
            ->get(route('pemilik.audit.index', ['pengguna' => $this->pemilik->id_user]))
            ->assertOk()
            ->assertSee('alasan-dua')
            ->assertDontSee('alasan-satu')
            ->assertDontSee('alasan-tiga');

        $this->actingAs($this->pemilik)
            ->get(route('pemilik.audit.index', ['tabel' => 'pangkalan']))
            ->assertOk()
            ->assertSee('alasan-dua')
            ->assertSee('alasan-tiga')
            ->assertDontSee('alasan-satu');
    }

    public function test_baris_terakhir_anchor_ditampilkan_bila_ada(): void
    {
        $this->catat($this->admin);

        $this->anchorPath = storage_path('framework/testing/audit-anchor-'.uniqid().'.log');
        File::ensureDirectoryExists(dirname($this->anchorPath));
        File::put($this->anchorPath, "baris lama\n2026-10-12 23:55:00;1;abc123def456\n");
        Config::set('audit.anchor_path', $this->anchorPath);

        $this->actingAs($this->pemilik)
            ->get(route('pemilik.audit.index'))
            ->assertOk()
            ->assertSee('Anchor terakhir')
            ->assertSee('2026-10-12 23:55:00;1;abc123def456')
            ->assertDontSee('Anchor harian belum dibuat (dijalankan otomatis pukul 23.55).');
    }

    public function test_pesan_anchor_belum_ada_bila_berkas_tidak_ditemukan(): void
    {
        Config::set('audit.anchor_path', storage_path('framework/testing/tidak-ada-'.uniqid().'.log'));

        $this->actingAs($this->pemilik)
            ->get(route('pemilik.audit.index'))
            ->assertOk()
            ->assertSee('Anchor harian belum dibuat (dijalankan otomatis pukul 23.55).')
            ->assertSee('class="note"', false)
            ->assertDontSee('Anchor terakhir');
    }

    public function test_tidak_ada_route_ubah_atau_hapus_audit_log(): void
    {
        $metode = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($rute): bool => str_starts_with($rute->uri(), 'pemilik/audit-log'))
            ->flatMap(fn ($rute): array => $rute->methods())
            ->unique()
            ->values()
            ->all();

        $this->assertContains('GET', $metode);
        $this->assertContains('POST', $metode);
        $this->assertNotContains('PUT', $metode);
        $this->assertNotContains('PATCH', $metode);
        $this->assertNotContains('DELETE', $metode);
        $this->assertFalse(Route::has('pemilik.audit.ubah'));
        $this->assertFalse(Route::has('pemilik.audit.hapus'));
    }
}
