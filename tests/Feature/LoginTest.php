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
        $response->assertSee('429 — Terlalu Banyak Permintaan');
        $response->assertSee('detik sebelum mencoba login kembali');
        $response->assertSee('countdown-timer');
        $response->assertSee('data-detik="61"', false);
        $response->assertSee('Kembali ke Halaman Login');
    }

    public function test_satu_kali_salah_sandi_tidak_menampilkan_hitung_mundur(): void
    {
        $username = 'satu_salah_'.bin2hex(random_bytes(4));

        RateLimiter::clear(md5('login'.$username.'|127.0.0.1'));
        RateLimiter::clear(md5('loginip|127.0.0.1'));

        $this->post('/login', [
            'username' => $username,
            'password' => 'salah',
        ])->assertSessionHasErrors(['username' => 'Username atau kata sandi salah']);

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertDontSee('Terlalu banyak percobaan masuk');
        $response->assertDontSee('countdown-login');
    }

    public function test_lima_kali_salah_belum_menampilkan_hitung_mundur(): void
    {
        $username = 'lima_salah_'.bin2hex(random_bytes(4));

        RateLimiter::clear(md5('login'.$username.'|127.0.0.1'));
        RateLimiter::clear(md5('loginip|127.0.0.1'));

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'username' => $username,
                'password' => 'salah',
            ])->assertSessionHasErrors(['username' => 'Username atau kata sandi salah']);
        }

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertDontSee('Terlalu banyak percobaan masuk');
        $response->assertDontSee('countdown-login');
        $response->assertDontSee('throttle-countdown.js');
    }

    public function test_halaman_login_menampilkan_durasi_saat_terkena_pembatasan(): void
    {
        $response = $this->withCookie('login_throttle_sampai', (string) (time() + 61))
            ->get('/login');

        $response->assertOk();
        $response->assertSee('Terlalu banyak percobaan masuk');
        $response->assertSee('countdown-login');
        $response->assertSee('data-detik="61"', false);
        $response->assertSee('throttle-countdown.js');
    }

    public function test_respons_429_menyertakan_cookie_dan_pesan_durasi(): void
    {
        RateLimiter::clear('admin_test|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'username' => 'admin_test',
                'password' => 'salah',
            ]);
        }

        $res429 = $this->post('/login', [
            'username' => 'admin_test',
            'password' => 'salah',
        ]);

        $res429->assertStatus(429);
        $res429->assertCookie('login_throttle_sampai');
        $res429->assertSee('429 — Terlalu Banyak Permintaan');
        $res429->assertSee('countdown-timer');
        $res429->assertSee('data-detik="61"', false);
        $res429->assertHeader('Retry-After', '61');

        $cookie = $res429->getCookie('login_throttle_sampai');
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(time() + 61, (int) $cookie->getValue(), 1);

        // Buka halaman login dengan membawa cookie yang diberikan respons 429
        $resLogin = $this->withCookie('login_throttle_sampai', $cookie->getValue())
            ->get('/login');
        $resLogin->assertOk();
        $resLogin->assertSee('countdown-login');
        $resLogin->assertSee('data-detik="61"', false);
        $resLogin->assertSee('throttle-countdown.js');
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
