<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * US-14: semua pengguna dapat mengganti kata sandinya sendiri, wajib
 * memasukkan kata sandi lama dan kata sandi baru minimal 8 karakter.
 */
class ProfilKataSandiTest extends TestCase
{
    use RefreshDatabase;

    public function test_pengguna_dapat_mengganti_kata_sandi_sendiri(): void
    {
        $user = User::factory()->supir()->create(['status' => 'aktif']);

        $response = $this->actingAs($user)->put(route('profil.kata-sandi'), [
            'kata_sandi_lama' => 'password',
            'kata_sandi_baru' => 'sandiBaru123',
            'kata_sandi_baru_confirmation' => 'sandiBaru123',
        ]);

        $response->assertRedirect(route('profil.kata-sandi'))
            ->assertSessionHas('status', 'Kata sandi berhasil diubah.');

        $user->refresh();
        $this->assertTrue(Hash::check('sandiBaru123', $user->password));
        $this->assertFalse(Hash::check('password', $user->password));
    }

    public function test_kata_sandi_lama_salah_dan_sandi_baru_kurang_delapan_ditolak(): void
    {
        $user = User::factory()->admin()->create(['status' => 'aktif']);

        $this->actingAs($user)->put(route('profil.kata-sandi'), [
            'kata_sandi_lama' => 'password',
            'kata_sandi_baru' => 'pendek',
            'kata_sandi_baru_confirmation' => 'pendek',
        ])->assertSessionHasErrors(['kata_sandi_baru']);

        $this->actingAs($user)->put(route('profil.kata-sandi'), [
            'kata_sandi_lama' => 'bukan-sandi-lama',
            'kata_sandi_baru' => 'sandiBaru123',
            'kata_sandi_baru_confirmation' => 'sandiBaru123',
        ])->assertSessionHasErrors(['kata_sandi_lama']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_halaman_ganti_kata_sandi_dapat_dibuka_semua_peran(): void
    {
        foreach (['admin', 'supir', 'pemilik'] as $role) {
            $user = User::factory()->create(['role' => $role, 'status' => 'aktif']);

            $this->actingAs($user)
                ->get(route('profil.kata-sandi'))
                ->assertOk()
                ->assertSee('Ganti Kata Sandi')
                ->assertSee('Kata sandi lama');
        }
    }
}
