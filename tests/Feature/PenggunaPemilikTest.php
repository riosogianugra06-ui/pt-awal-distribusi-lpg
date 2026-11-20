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

    public function test_reset_kata_sandi_menghapus_sesi_aktif_pengguna(): void
    {
        $pemilik = User::factory()->create(['role' => 'pemilik', 'status' => 'aktif']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $this->buatSesi($admin);

        $response = $this->actingAs($pemilik)->post(route('pemilik.pengguna.reset', $admin));

        $response->assertRedirect(route('pemilik.pengguna.index'));
        $this->assertDatabaseMissing('sessions', ['user_id' => $admin->id_user]);
    }

    public function test_nonaktifkan_menghapus_sesi_aktif_dan_menolak_nonaktifkan_diri_sendiri(): void
    {
        $pemilik = User::factory()->create(['role' => 'pemilik', 'status' => 'aktif']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $this->buatSesi($admin);

        $response = $this->actingAs($pemilik)->post(route('pemilik.pengguna.nonaktifkan', $admin), ['alasan' => 'mutasi']);

        $response->assertRedirect(route('pemilik.pengguna.index'));
        $this->assertDatabaseHas('users', ['id_user' => $admin->id_user, 'status' => 'nonaktif']);
        $this->assertDatabaseMissing('sessions', ['user_id' => $admin->id_user]);

        $this->buatSesi($pemilik);

        $this->actingAs($pemilik)
            ->post(route('pemilik.pengguna.nonaktifkan', $pemilik))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id_user' => $pemilik->id_user, 'status' => 'aktif']);
    }

    public function test_pemilik_tidak_bisa_mengelola_akun_pemilik_lain_atau_supir(): void
    {
        $pemilik = User::factory()->create(['role' => 'pemilik', 'status' => 'aktif']);
        $pemilikLain = User::factory()->create(['role' => 'pemilik', 'status' => 'aktif']);
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
        $hashLama = $pemilikLain->password;

        foreach ([$pemilikLain, $supir] as $target) {
            $this->actingAs($pemilik)
                ->post(route('pemilik.pengguna.reset', $target), ['alasan' => 'uji'])
                ->assertNotFound()
                ->assertSessionMissing('password_sementara');

            $this->actingAs($pemilik)
                ->post(route('pemilik.pengguna.nonaktifkan', $target), ['alasan' => 'uji'])
                ->assertNotFound();

            $this->actingAs($pemilik)
                ->post(route('pemilik.pengguna.aktifkan', $target))
                ->assertNotFound();

            $this->assertDatabaseHas('users', ['id_user' => $target->id_user, 'status' => 'aktif']);
        }

        $this->assertSame($hashLama, $pemilikLain->fresh()->password);
        $this->assertSame(0, DB::table('audit_logs')->where('tabel_terkait', 'users')->count());
    }

    public function test_halaman_pengguna_memuat_konfirmasi_nonaktifkan_dan_reset(): void
    {
        $pemilik = User::factory()->create(['role' => 'pemilik', 'status' => 'aktif']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        $this->actingAs($pemilik)
            ->get(route('pemilik.pengguna.index'))
            ->assertOk()
            ->assertSee('data-konfirmasi="Nonaktifkan akun '.$admin->username.'?"', false)
            ->assertSee('data-konfirmasi="Reset kata sandi akun '.$admin->username.'?"', false);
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

    /** Menyisipkan satu baris sesi login milik pengguna. */
    private function buatSesi(User $user): void
    {
        DB::table('sessions')->insert([
            'id' => 'sesi-'.$user->id_user.'-'.uniqid(),
            'user_id' => $user->id_user,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);
    }
}
