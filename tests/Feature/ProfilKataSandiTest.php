<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_ganti_kata_sandi_mengakhiri_sesi_di_perangkat_lain(): void
    {
        $user = User::factory()->admin()->create(['status' => 'aktif']);
        $lain = User::factory()->admin()->create(['status' => 'aktif']);

        foreach ([['sesi-perangkat-lain', $user], ['sesi-pengguna-lain', $lain]] as [$id, $pemilikSesi]) {
            DB::table('sessions')->insert([
                'id' => $id,
                'user_id' => $pemilikSesi->id_user,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode(serialize([])),
                'last_activity' => now()->timestamp,
            ]);
        }

        $this->actingAs($user)->put(route('profil.kata-sandi'), [
            'kata_sandi_lama' => 'password',
            'kata_sandi_baru' => 'sandiBaru123',
            'kata_sandi_baru_confirmation' => 'sandiBaru123',
        ])->assertRedirect(route('profil.kata-sandi'));

        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-perangkat-lain']);
        $this->assertDatabaseHas('sessions', ['id' => 'sesi-pengguna-lain']);
        $this->assertAuthenticatedAs($user);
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
