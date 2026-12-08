<?php

namespace Tests\Feature;

use App\Models\Armada;
use App\Models\IndeksBulanan;
use App\Models\Pangkalan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Tampilan halaman Data Master (US-02, docs/07 bagian 03).
 *
 * Fokus pengujian ada pada tampilan: tab, pencarian/filter, paginasi, form,
 * pesan galat, badge, area layanan armada, dan atribut konfirmasi hapus.
 */
class DataMasterTampilanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $pemilik;

    private User $supir;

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

        $this->admin = User::factory()->admin()->create(['status' => 'aktif']);
        $this->pemilik = User::factory()->pemilik()->create(['status' => 'aktif']);
        $this->supir = User::factory()->supir()->create(['status' => 'aktif']);
    }

    /**
     * @param  array<string, mixed>  $ubah
     */
    private function buatPangkalan(string $kode, array $ubah = []): Pangkalan
    {
        return Pangkalan::create(array_merge([
            'kode_pangkalan' => $kode,
            'nama_pangkalan' => 'Pangkalan '.$kode,
            'alamat' => 'Alamat '.$kode,
            'area' => 'Area A',
            'no_wa' => '6281234567890',
            'kontrak_bulanan' => 800,
            'indeks' => '0.001000',
            'frekuensi_kirim' => 2,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ], $ubah));
    }

    public function test_admin_membuka_tiap_tab_dan_peran_lain_ditolak(): void
    {
        $this->buatPangkalan('PKL-001');

        foreach ([
            'pangkalan' => 'Data Master',
            'supir' => 'Tambah Supir',
            'armada' => 'Tambah Armada',
            'pengambilan' => 'Pengambilan Awal',
        ] as $tab => $teks) {
            $this->actingAs($this->admin)
                ->get(route('admin.pangkalan.index', ['tab' => $tab]))
                ->assertOk()
                ->assertSee($teks);
        }

        foreach ([$this->pemilik, $this->supir] as $pengguna) {
            foreach (['pangkalan', 'supir', 'armada', 'pengambilan'] as $tab) {
                $this->actingAs($pengguna)
                    ->get(route('admin.pangkalan.index', ['tab' => $tab]))
                    ->assertForbidden();
            }
        }
    }

    public function test_pencarian_kode_nama_dan_filter_area(): void
    {
        $this->buatPangkalan('PKL-005', ['nama_pangkalan' => 'Pangkalan Lima', 'area' => 'Area A']);
        $this->buatPangkalan('PKL-006', ['nama_pangkalan' => 'Pangkalan Enam', 'area' => 'Area B']);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'pangkalan', 'q' => 'PKL-005']))
            ->assertOk()
            ->assertSee('Pangkalan Lima')
            ->assertDontSee('Pangkalan Enam');

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'pangkalan', 'q' => 'Lima']))
            ->assertOk()
            ->assertSee('PKL-005')
            ->assertDontSee('PKL-006');

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'pangkalan', 'area' => 'Area A']))
            ->assertOk()
            ->assertSee('Pangkalan Lima')
            ->assertDontSee('Pangkalan Enam');
    }

    public function test_seratus_enam_belas_pangkalan_menjadi_lima_halaman(): void
    {
        for ($i = 1; $i <= 116; $i++) {
            $this->buatPangkalan(sprintf('PKL-%03d', $i));
        }

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'pangkalan']))
            ->assertOk()
            ->assertSee('Halaman 1 dari 5');

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'pangkalan', 'page' => 5]))
            ->assertOk()
            ->assertSee('Halaman 5 dari 5')
            ->assertSee('PKL-116');
    }

    public function test_validasi_gagal_menampilkan_pesan_dan_isian_lama_serta_form_terbuka(): void
    {
        $response = $this->actingAs($this->admin)
            ->from(route('admin.pangkalan.index', ['tab' => 'pangkalan']))
            ->post(route('admin.pangkalan.store'), [
                '_form' => 'pangkalan',
                'kode_pangkalan' => 'PKL-777',
                'nama_pangkalan' => 'Pangkalan Lama',
                'area' => 'Area A',
                'no_wa' => '12345',
                'frekuensi_kirim' => 2,
            ]);

        $response->assertSessionHasErrors('no_wa');

        // Test client tidak otomatis mengirim ulang cookie sesi; teruskan agar
        // flash error dan old() benar-benar dibaca dari sesi yang sama.
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === config('session.cookie')) {
                $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
            }
        }

        $this->get(route('admin.pangkalan.index', ['tab' => 'pangkalan']))
            ->assertOk()
            ->assertSee('id="form-pangkalan"', false)
            ->assertSee('value="Pangkalan Lama"', false)
            ->assertSee('Nomor WhatsApp harus dinormalisasi');
    }

    public function test_form_ubah_memuat_kolom_alasan_dan_badge_besar(): void
    {
        $biasa = $this->buatPangkalan('PKL-001');
        $besar = $this->buatPangkalan('PKL-002', [
            'nama_pangkalan' => 'Pangkalan Besar',
            'pangkalan_besar' => true,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'pangkalan', 'ubah' => $biasa->id_pangkalan]))
            ->assertOk()
            ->assertSee('id="form-pangkalan"', false)
            ->assertSee('Ubah Pangkalan')
            ->assertSee('name="alasan"', false);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'pangkalan']))
            ->assertOk()
            ->assertSee('Pangkalan Besar')
            ->assertSee('Besar')
            ->assertSee($besar->kode_pangkalan);
    }

    public function test_tab_armada_menampilkan_dan_menyimpan_area_layanan(): void
    {
        $pangkalan = $this->buatPangkalan('PKL-001', ['area' => 'Area A']);

        $supirArmada = User::factory()->supir()->create([
            'status' => 'aktif',
            'nama' => 'Supir Satu',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'armada', 'tambah' => 1]))
            ->assertOk()
            ->assertSee('Area layanan')
            ->assertSee($pangkalan->area)
            ->assertSee('Tambah Armada');

        $response = $this->actingAs($this->admin)->post(route('admin.armada.store'), [
            '_form' => 'armada',
            'nama_armada' => 'Armada Area A',
            'nopol' => 'B 1234 AA',
            'kapasitas' => 560,
            'area' => 'Area A',
            'id_supir' => $supirArmada->id_user,
            'status' => 'aktif',
        ]);

        $response->assertRedirect(route('admin.pangkalan.index', ['tab' => 'armada']));
        $this->assertDatabaseHas('armada', [
            'nama_armada' => 'Armada Area A',
            'area' => 'Area A',
            'id_supir' => $supirArmada->id_user,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'armada']))
            ->assertOk()
            ->assertSee('Armada Area A')
            ->assertSee('Area A');
    }

    public function test_form_ubah_armada_terisi_dan_supir_armada_lain_disembunyikan(): void
    {
        $this->buatPangkalan('PKL-001', ['area' => 'Area A']);
        $this->buatPangkalan('PKL-002', ['area' => 'Area B']);

        $supirSatu = User::factory()->supir()->create(['nama' => 'Supir Satu', 'status' => 'aktif']);
        $supirDua = User::factory()->supir()->create(['nama' => 'Supir Dua', 'status' => 'aktif']);
        $supirBebas = User::factory()->supir()->create(['nama' => 'Supir Bebas', 'status' => 'aktif']);

        $armadaSatu = Armada::create([
            'nama_armada' => 'Armada 1', 'nopol' => 'DD 1001 AA', 'kapasitas' => 560,
            'area' => 'Area B', 'id_supir' => $supirSatu->id_user, 'status' => 'aktif',
        ]);
        Armada::create([
            'nama_armada' => 'Armada 2', 'nopol' => 'DD 1002 AA', 'kapasitas' => 560,
            'area' => 'Area A', 'id_supir' => $supirDua->id_user, 'status' => 'aktif',
        ]);

        // Ubah Armada 1: area dan supir miliknya terpilih, supir Armada 2 tidak ditawarkan.
        $html = $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'armada', 'ubah' => $armadaSatu->id_armada]))
            ->assertOk()
            ->assertSee('Ubah Armada')
            ->assertSee('value="DD 1001 AA"', false)
            ->getContent();

        $form = substr($html, strpos($html, 'id="form-armada"'));
        $this->assertMatchesRegularExpression('/<option value="Area B"\s+selected/', $form);
        $this->assertMatchesRegularExpression('/<option value="'.$supirSatu->id_user.'"\s+selected/', $form);
        $this->assertStringContainsString('Supir Bebas', $form);
        $this->assertStringNotContainsString('Supir Dua', $form);

        // Tab lain dengan ?ubah tidak membuka form armada.
        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'supir', 'ubah' => $supirBebas->id_user]))
            ->assertOk()
            ->assertSee('Ubah Supir')
            ->assertDontSee('id="form-armada"', false)
            ->assertDontSee('id="form-pangkalan"', false);
    }

    public function test_form_pangkalan_tanpa_input_indeks_dan_menampilkan_indeks_otomatis(): void
    {
        $pangkalan = $this->buatPangkalan('PKL-005', ['indeks' => '0.001000']);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', [
                'tab' => 'pangkalan',
                'ubah' => $pangkalan->id_pangkalan,
                'indeks' => '0,004054',
            ]))
            ->assertOk()
            ->assertSee('id="form-pangkalan"', false)
            ->assertSee('Ubah Pangkalan')
            ->assertSee('Belum ada data pengambilan.')
            ->assertDontSee('name="indeks"', false)
            ->assertDontSee('id="p-indeks"', false)
            ->assertDontSee('value="0,004054"', false);

        IndeksBulanan::create([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'bulan' => '2026-10-01',
            'indeks' => '0.004054',
            'pengambilan' => 4,
            'total_pengambilan' => 1000,
            'periode_dari' => '2026-07-01',
            'periode_sampai' => '2026-09-30',
            'sumber_data' => 'historis',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', [
                'tab' => 'pangkalan',
                'ubah' => $pangkalan->id_pangkalan,
            ]))
            ->assertOk()
            ->assertSee('Indeks Oktober 2026:')
            ->assertSee('0,004054')
            ->assertSee('otomatis dari Jul–Sep 2026')
            ->assertDontSee('name="indeks"', false);
    }

    public function test_indeks_dari_form_diabaikan_dan_tidak_mewajibkan_alasan(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.pangkalan.store'), [
            '_form' => 'pangkalan',
            'kode_pangkalan' => 'PKL-778',
            'nama_pangkalan' => 'Pangkalan Indeks Koma',
            'area' => 'Area A',
            'no_wa' => '081234567890',
            'frekuensi_kirim' => 3,
            'indeks' => '0,004054',
            'pangkalan_besar' => '0',
            'status' => 'aktif',
        ]);

        $response->assertSessionHasNoErrors();

        $pangkalan = Pangkalan::query()->where('kode_pangkalan', 'PKL-778')->firstOrFail();
        $this->assertNull($pangkalan->indeks);

        // Mengubah hanya indeks tidak lagi memerlukan alasan karena indeks
        // tidak bisa diubah dari form data master.
        $this->actingAs($this->admin)
            ->put(route('admin.pangkalan.update', $pangkalan), [
                'kode_pangkalan' => 'PKL-778',
                'nama_pangkalan' => $pangkalan->nama_pangkalan,
                'area' => $pangkalan->area,
                'no_wa' => '6281234567890',
                'frekuensi_kirim' => 3,
                'indeks' => '0,500000',
                'pangkalan_besar' => '0',
                'status' => 'aktif',
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_form_hapus_memakai_atribut_data_konfirmasi(): void
    {
        $pangkalan = $this->buatPangkalan('PKL-001', ['nama_pangkalan' => 'Pangkalan Hapus']);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'pangkalan']))
            ->assertOk()
            ->assertSee(
                'data-konfirmasi="Hapus permanen '.$pangkalan->nama_pangkalan.
                '? Seluruh riwayat kuota, jadwal, realisasi, pengalihan, notifikasi, indeks, dan pengambilan historis pangkalan ini ikut terhapus dan tidak bisa dikembalikan."',
                false
            );

        $supir = User::factory()->supir()->create(['nama' => 'Supir Hapus', 'status' => 'aktif']);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'supir']))
            ->assertOk()
            ->assertSee(
                'data-konfirmasi="Hapus '.$supir->nama.
                '? Data yang punya riwayat akan dinonaktifkan."',
                false
            );

        Armada::create([
            'nama_armada' => 'Armada Hapus',
            'nopol' => 'B 9999 ZZ',
            'kapasitas' => 500,
            'status' => 'aktif',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'armada']))
            ->assertOk()
            ->assertSee(
                'data-konfirmasi="Hapus Armada Hapus? Data yang punya riwayat akan dinonaktifkan."',
                false
            );
    }
}
