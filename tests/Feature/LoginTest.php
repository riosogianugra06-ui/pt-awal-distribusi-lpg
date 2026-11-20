<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Kriteria penerimaan US-01 (docs/02-fitur-dan-user-story.md) dan
 * docs/06-keamanan.md bagian 2.
 */
class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_berhasil_dengan_username_dan_kata_sandi_benar(): void
    {
        $user = User::factory()->admin()->create([
            'username' => 'admin1',
            'password' => 'password123',
        ]);

        $response = $this->post('/login', [
            'username' => 'admin1',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('beranda'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_login_ditolak_dengan_pesan_generik_saat_kata_sandi_salah(): void
    {
        User::factory()->admin()->create([
            'username' => 'admin1',
            'password' => 'password123',
        ]);

        $response = $this->post('/login', [
            'username' => 'admin1',
            'password' => 'salahsandi',
        ]);

        $response->assertSessionHasErrors(['username' => 'Username atau kata sandi salah']);
        $this->assertGuest();
    }

    public function test_login_ditolak_untuk_akun_nonaktif_dengan_pesan_yang_sama(): void
    {
        User::factory()->admin()->nonaktif()->create([
            'username' => 'admin2',
            'password' => 'password123',
        ]);

        $response = $this->post('/login', [
            'username' => 'admin2',
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors(['username' => 'Username atau kata sandi salah']);
        $this->assertGuest();
    }

    public function test_percobaan_login_dibatasi_5_kali_per_menit(): void
    {
        RateLimiter::clear('admin3|127.0.0.1');

        User::factory()->admin()->create([
            'username' => 'admin3',
            'password' => 'password123',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'username' => 'admin3',
                'password' => 'salah',
            ]);
        }

        $response = $this->post('/login', [
            'username' => 'admin3',
            'password' => 'salah',
        ]);

        $response->assertStatus(429);
    }

    public function test_satu_ip_dibatasi_20_percobaan_per_menit_walau_username_berbeda(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->post('/login', [
                'username' => 'tebak'.$i,
                'password' => 'salah',
            ])->assertStatus(302);
        }

        $this->post('/login', [
            'username' => 'tebak21',
            'password' => 'salah',
        ])->assertStatus(429);
    }

    public function test_logout_mengakhiri_sesi(): void
    {
        $user = User::factory()->admin()->create();

        $response = $this->actingAs($user)->post('/logout');

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
