<?php

namespace Tests\Feature;

use App\Models\Armada;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\Pangkalan;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JadwalSupirTest extends TestCase
{
    use RefreshDatabase;

    private User $supir;
    private int $pangkalanCounter = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
        $this->pangkalanCounter = 1;
    }

    private function armada(string $nama, string $nopol, ?User $supir = null): Armada
    {
        $user = $supir ?? $this->supir;
        return Armada::create([
            'nama_armada' => $nama,
            'nopol' => $nopol,
            'kapasitas' => 1000,
            'id_supir' => $user->id_user,
            'status' => 'aktif',
        ]);
    }

    private function pangkalan(string $prefix = 'PKL'): Pangkalan
    {
        $kode = $prefix . str_pad($this->pangkalanCounter++, 3, '0', STR_PAD_LEFT);
        $this->pangkalanCounter++;
        return Pangkalan::create([
            'kode_pangkalan' => $kode,
            'nama_pangkalan' => 'Pangkalan '.$kode,
            'alamat' => 'Alamat '.$kode,
            'area' => 'Area 1',
            'no_wa' => '6281234567800',
            'kontrak_bulanan' => null,
            'indeks' => null,
            'frekuensi_kirim' => 3,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ]);
    }

    private function buatKuotaHarian(int $jumlah): KuotaHarian
    {
        $sa = SuratAlokasi::create([
            'nomor_sa' => 'SA-SUPIR-'.rand(100,999),
            'jenis_sa' => 'Reguler',
            'periode_awal' => today()->format('Y-m-d'),
            'periode_akhir' => today()->format('Y-m-d'),
            'total_alokasi' => $jumlah,
            'tanggal_terima' => today()->format('Y-m-d'),
            'id_user' => $this->supir->id_user,
            'status' => 'aktif',
        ]);

        $saHarian = $sa->saHarian()->create([
            'tanggal' => today()->format('Y-m-d'),
            'jumlah_tabung' => $jumlah,
        ]);

        return KuotaHarian::create([
            'id_sa_harian' => $saHarian->id_sa_harian,
            'id_pangkalan' => $this->pangkalan('PKL')->id_pangkalan,
            'tanggal' => today()->format('Y-m-d'),
            'usulan_awal' => $jumlah,
            'kuota_tabung' => $jumlah,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'alasan_ubah' => null,
            'id_user' => $this->supir->id_user,
        ]);
    }

    public function test_supir_menjihat_jadwal_armadanya_hari_ini_urutan_kunjungan()
    {
        $k1 = $this->buatKuotaHarian(100);
        $k2 = $this->buatKuotaHarian(125);
        $k3 = $this->buatKuotaHarian(90);
        $armada = $this->armada('Armada 1', 'B 9001 UJI');

        JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $k1->id_kuota,
            'tanggal' => today(),
            'urutan_kunjungan' => 1,
        ]);
        JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $k2->id_kuota,
            'tanggal' => today(),
            'urutan_kunjungan' => 2,
        ]);
        JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $k3->id_kuota,
            'tanggal' => today(),
            'urutan_kunjungan' => 3,
        ]);

        $response = $this->actingAs($this->supir)->get('/supir/jadwal');

        $response->assertStatus(200);
        $response->assertSee('1.');
        $response->assertSee('2.');
        $response->assertSee('3.');
    }

    public function test_supir_tidak_melihat_jadwal_armada_supir_biasa()
    {
        $supirB = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
        $armadaB = $this->armada('Armada B', 'B 9002 UJI', $supirB);
        $k = $this->buatKuotaHarian(100);
        JadwalRute::create([
            'id_armada' => $armadaB->id_armada,
            'id_kuota' => $k->id_kuota,
            'tanggal' => today(),
            'urutan_kunjungan' => 1,
        ]);

        $response = $this->actingAs($this->supir)->get('/supir/jadwal');

        $response->assertStatus(200);
        $response->assertDontSee('Armada B');
    }

    public function test_supir_buka_detail_jadwal_yang_milik_supir_biasa_403()
    {
        $supirB = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
        $armadaB = $this->armada('Armada B', 'B 9002 UJI', $supirB);
        $k = $this->buatKuotaHarian(100);
        $jadwalB = JadwalRute::create([
            'id_armada' => $armadaB->id_armada,
            'id_kuota' => $k->id_kuota,
            'tanggal' => today(),
            'urutan_kunjungan' => 1,
        ]);

        $response = $this->actingAs($this->supir)->get(route('supir.jadwal.show', $jadwalB->id_jadwal));

        $response->assertForbidden();
    }

    public function test_jadwal_milik_sendiri_tetapi_bukan_hari_ini_200()
    {
        $armada = $this->armada('Armada 1', 'B 9001 UJI');
        $k = $this->buatKuotaHarian(100);
        JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $k->id_kuota,
            'tanggal' => now()->subDay()->toDateString(),
            'urutan_kunjungan' => 1,
        ]);

        $response = $this->actingAs($this->supir)->get('/supir/jadwal');

        $response->assertStatus(200);
    }

    public function test_supir_tanpa_armada_tanpa_jadwal_200_pesan_ramah()
    {
        $response = $this->actingAs($this->supir)->get('/supir/jadwal');

        $response->assertStatus(200);
        $response->assertSee('Belum ada armada');
        $response->assertSee('Belum ada jadwal rute untuk hari ini.');
    }

    public function test_supir_melihat_jadwal_hanya_armada_miliknya()
    {
        // Armada 1 milik supir ini
        $k1 = $this->buatKuotaHarian(100);
        $armada = $this->armada('Armada 1', 'B 9001 UJI');
        JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $k1->id_kuota,
            'tanggal' => today(),
            'urutan_kunjungan' => 1,
        ]);

        // Armada Lain milik supir lain - buat pangkalan dan kuota baru
        $supirLain = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
        $armadaLain = $this->armada('Armada Lain', 'B 9003 UJI', $supirLain);
        $k2 = $this->buatKuotaHarian(125);
        JadwalRute::create([
            'id_armada' => $armadaLain->id_armada,
            'id_kuota' => $k2->id_kuota,
            'tanggal' => today(),
            'urutan_kunjungan' => 1,
        ]);

        $kode1 = $k1->pangkalan->kode_pangkalan;
        $kode2 = $k2->pangkalan->kode_pangkalan;
        $this->assertNotSame($kode1, $kode2);

        $response = $this->actingAs($this->supir)->get('/supir/jadwal');

        $response->assertSee($kode1);
        $response->assertDontSee($kode2);
        $response->assertDontSee('Armada Lain');
    }
}