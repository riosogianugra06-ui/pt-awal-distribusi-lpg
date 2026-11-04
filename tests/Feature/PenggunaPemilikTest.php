<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PenggunaPemilikTest extends TestCase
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

    public function test_hanya_pemilik_yang_bisa(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $response = $this->actingAs($admin)->get(route('pemilik.pengguna.index'));
        $response->assertStatus(403);
    }

    public function test_pemilik_dapat_tambah_aktifkan_nonaktifkan_reset_dan_dicatat_audit_log(): void
    {
        $pemilik = User::factory()->create(['role' => 'pemilik', 'status' => 'aktif']);

        $response = $this->actingAs($pemilik)->post(route('pemilik.pengguna.store'), [
            'nama' => 'Admin Baru',
            'username' => 'adminbaru',
        ]);
        $response->assertRedirect(route('pemilik.pengguna.index'));
        $response->assertSessionHas('password_sementara');
        $this->assertDatabaseHas('users', ['username' => 'adminbaru', 'role' => 'admin']);
        $this->assertDatabaseHas('audit_logs', ['tabel_terkait' => 'users', 'aksi' => 'tambah']);

        $adminBaru = User::where('username', 'adminbaru')->first();

        $this->actingAs($pemilik)->post(route('pemilik.pengguna.nonaktifkan', $adminBaru), ['alasan' => 'tes']);
        $this->assertDatabaseHas('users', ['id_user' => $adminBaru->id_user, 'status' => 'nonaktif']);
        $this->assertDatabaseHas('audit_logs', ['tabel_terkait' => 'users', 'aksi' => 'ubah']);

        $this->actingAs($pemilik)->post(route('pemilik.pengguna.aktifkan', $adminBaru));
        $this->assertDatabaseHas('users', ['id_user' => $adminBaru->id_user, 'status' => 'aktif']);

        $reset = $this->actingAs($pemilik)->post(route('pemilik.pengguna.reset', $adminBaru));
        $reset->assertSessionHas('password_sementara');
    }

    public function test_admin_nonaktif_tidak_bisa_login(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'nonaktif']);

        $response = $this->post(route('login'), [
            'username' => $admin->username,
            'password' => 'password',
        ]);

        $response->assertStatus(302);
        $this->assertGuest();
    }
}
