<?php

namespace Tests\Feature;

use App\Models\Armada;
use App\Models\Pangkalan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DataMasterTest extends TestCase
{
    use RefreshDatabase;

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
    }

    public function test_admin_dapat_menyimpan_pangkalan_baru_dengan_wa_valid_dan_muncul_di_daftar(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        $response = $this->actingAs($admin)->post(route('admin.pangkalan.store'), [
            'kode_pangkalan' => 'PKL-001',
            'nama_pangkalan' => 'Pangkalan A',
            'area' => 'Area 1',
            'no_wa' => '081234567890',
            'frekuensi_kirim' => 3,
            'indeks' => '0.500000',
            'pangkalan_besar' => false,
        ]);

        $response->assertRedirect(route('admin.pangkalan.index', ['tab' => 'pangkalan']));
        $this->assertDatabaseHas('pangkalan', ['kode_pangkalan' => 'PKL-001', 'nama_pangkalan' => 'Pangkalan A', 'no_wa' => '6281234567890']);
    }

    public function test_nomor_wa_tidak_valid_ditolak(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        $response = $this->actingAs($admin)->from(route('admin.pangkalan.index'))->post(route('admin.pangkalan.store'), [
            'kode_pangkalan' => 'PKL-002',
            'nama_pangkalan' => 'Pangkalan B',
            'area' => 'Area 1',
            'no_wa' => '12345',
            'frekuensi_kirim' => 3,
        ]);

        $response->assertSessionHasErrors('no_wa');
    }

    public function test_perubahan_indeks_frekuensi_kirim_pangkalan_besar_wajib_alasan_dan_dicatat_audit_log(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $pangkalan = Pangkalan::create([
            'kode_pangkalan' => 'PKL-010',
            'nama_pangkalan' => 'Pangkalan X',
            'area' => 'Area 1',
            'no_wa' => '6281234567890',
            'indeks' => '0.100000',
            'frekuensi_kirim' => 2,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.pangkalan.update', $pangkalan), [
            'kode_pangkalan' => 'PKL-010',
            'nama_pangkalan' => $pangkalan->nama_pangkalan,
            'area' => $pangkalan->area,
            'no_wa' => $pangkalan->no_wa,
            'frekuensi_kirim' => 3,
            'indeks' => '0.200000',
            'pangkalan_besar' => true,
        ]);

        $response->assertSessionHasErrors('alasan');

        $response2 = $this->actingAs($admin)->put(route('admin.pangkalan.update', $pangkalan), [
            'kode_pangkalan' => 'PKL-010',
            'nama_pangkalan' => $pangkalan->nama_pangkalan,
            'area' => $pangkalan->area,
            'no_wa' => $pangkalan->no_wa,
            'frekuensi_kirim' => 3,
            'indeks' => '0.200000',
            'pangkalan_besar' => true,
            'alasan' => 'Penyesuaian',
        ]);

        $response2->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['tabel_terkait' => 'pangkalan', 'id_record' => $pangkalan->id_pangkalan, 'aksi' => 'ubah']);
    }

    public function test_hapus_data_yang_sudah_punya_riwayat_mengubah_status_menjadi_nonaktif_bukan_delete(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $pangkalan = Pangkalan::create([
            'kode_pangkalan' => 'PKL-099',
            'nama_pangkalan' => 'Pangkalan Test',
            'area' => 'Area 1',
            'no_wa' => '6281234567890',
            'frekuensi_kirim' => 3,
            'status' => 'aktif',
        ]);
        $idSaMaster = DB::table('surat_alokasi')->insertGetId([
            'nomor_sa' => 'SA-TEST-001',
            'jenis_sa' => 'rutin',
            'periode_awal' => '2026-10-01',
            'periode_akhir' => '2026-10-31',
            'total_alokasi' => 1000,
            'tanggal_terima' => '2026-10-01',
            'id_user' => $admin->id_user,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_sa');
        $idSaHarian = DB::table('sa_harian')->insertGetId([
            'id_sa' => $idSaMaster,
            'tanggal' => '2026-10-28',
            'jumlah_tabung' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_sa_harian');
        DB::table('kuota_harian')->insert([
            'id_sa_harian' => $idSaHarian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => '2026-10-28',
            'kuota_tabung' => 100,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'id_user' => $admin->id_user,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('admin.pangkalan.destroy', $pangkalan));

        $this->assertDatabaseHas('pangkalan', ['id_pangkalan' => $pangkalan->id_pangkalan, 'status' => 'nonaktif']);
        $this->assertDatabaseCount('pangkalan', 1);
    }

    public function test_satu_supir_hanya_satu_armada(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
        Armada::create([
            'nama_armada' => 'Armada A',
            'nopol' => 'B 1111 AA',
            'kapasitas' => 3000,
            'id_supir' => $supir->id_user,
            'status' => 'aktif',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.armada.store'), [
            'nama_armada' => 'Armada B',
            'nopol' => 'B 2222 BB',
            'kapasitas' => 3000,
            'id_supir' => $supir->id_user,
        ]);

        $response->assertSessionHasErrors('id_supir');
    }

    public function test_admin_dapat_membuat_akun_supir_sekaligus_via_data_master(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        $response = $this->actingAs($admin)->post(route('admin.supir.store'), [
            'nama' => 'Supir Satu',
            'username' => 'supir1',
            'password' => 'password123',
            'no_telepon' => '081111111111',
            'status' => 'aktif',
        ]);

        $response->assertRedirect(route('admin.pangkalan.index', ['tab' => 'supir']));
        $this->assertDatabaseHas('users', ['username' => 'supir1', 'role' => 'supir']);
    }

    public function test_endpoint_supir_menolak_akun_pemilik_dan_admin_lain(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        foreach ([['pemilik', 'pemilik.uji'], ['admin', 'admin.lain']] as [$role, $username]) {
            $target = User::factory()->create([
                'role' => $role,
                'username' => $username,
                'status' => 'aktif',
            ]);
            $namaAsli = $target->nama;

            $this->actingAs($admin)->put(route('admin.supir.update', $target), [
                'nama' => 'Nama Diubah',
                'username' => $username,
                'status' => 'nonaktif',
            ])->assertNotFound();

            $this->assertDatabaseHas('users', [
                'id_user' => $target->id_user,
                'nama' => $namaAsli,
                'username' => $username,
                'role' => $role,
                'status' => 'aktif',
            ]);

            $this->actingAs($admin)->delete(route('admin.supir.destroy', $target))->assertNotFound();

            $this->assertDatabaseHas('users', [
                'id_user' => $target->id_user,
                'nama' => $namaAsli,
                'username' => $username,
                'role' => $role,
                'status' => 'aktif',
            ]);
            $this->assertDatabaseMissing('audit_logs', [
                'tabel_terkait' => 'users',
                'id_record' => $target->id_user,
            ]);
        }
    }

    public function test_hapus_supir_tanpa_riwayat_berhasil_bukan_error_500(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);

        $response = $this->actingAs($admin)->delete(route('admin.supir.destroy', $supir));

        $response->assertRedirect(route('admin.pangkalan.index', ['tab' => 'supir']));
        $this->assertDatabaseMissing('users', ['id_user' => $supir->id_user]);
    }

    public function test_armada_hanya_menerima_id_supir_dengan_role_supir(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        $response = $this->actingAs($admin)->from(route('admin.pangkalan.index'))->post(route('admin.armada.store'), [
            'nama_armada' => 'Armada Uji',
            'nopol' => 'B 9999 XX',
            'kapasitas' => 3000,
            'id_supir' => $admin->id_user,
        ]);

        $response->assertSessionHasErrors('id_supir');
        $this->assertDatabaseMissing('armada', ['nama_armada' => 'Armada Uji']);
    }
}
