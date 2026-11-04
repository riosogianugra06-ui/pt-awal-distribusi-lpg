<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Menguji seluruh matriks hak akses di docs/06-keamanan.md bagian 1
 * (KPI-08: 100% akses lintas peran ditolak).
 *
 * | Route grup       | Admin | Supir | Pemilik |
 * |-------------------|:-----:|:-----:|:-------:|
 * | /admin/*          |  200  |  403  |   403   |
 * | /supir/*          |  403  |  200  |   403   |
 * | /kpi              |  200  |  403  |   200   |
 * | /pemilik/*        |  403  |  403  |   200   |
 * | Tamu ke semua rute|      redirect /login      |
 */
class AksesPeranTest extends TestCase
{
    use RefreshDatabase;

    private function buatUser(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'aktif']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rutePerGrup(): array
    {
        return [
            'admin' => ['/admin/pangkalan'],
            'supir' => ['/supir/jadwal'],
            'kpi' => ['/kpi'],
            'pemilik' => ['/pemilik/audit-log'],
        ];
    }

    public function test_admin_hanya_boleh_akses_grup_admin_dan_kpi(): void
    {
        $admin = $this->buatUser('admin');

        $this->actingAs($admin)->get('/admin/pangkalan')->assertOk();
        $this->actingAs($admin)->get('/admin/sa')->assertOk();
        $this->actingAs($admin)->get('/supir/jadwal')->assertForbidden();
        $this->actingAs($admin)->get('/kpi')->assertOk();
        $this->actingAs($admin)->get('/pemilik/audit-log')->assertForbidden();
    }

    public function test_supir_hanya_boleh_akses_grup_supir(): void
    {
        $supir = $this->buatUser('supir');

        $this->actingAs($supir)->get('/admin/pangkalan')->assertForbidden();
        $this->actingAs($supir)->get('/admin/sa')->assertForbidden();
        $this->actingAs($supir)->get('/supir/jadwal')->assertOk();
        $this->actingAs($supir)->get('/kpi')->assertForbidden();
        $this->actingAs($supir)->get('/pemilik/audit-log')->assertForbidden();
    }

    public function test_pemilik_hanya_boleh_akses_grup_pemilik_dan_kpi(): void
    {
        $pemilik = $this->buatUser('pemilik');

        $this->actingAs($pemilik)->get('/admin/pangkalan')->assertForbidden();
        $this->actingAs($pemilik)->get('/admin/sa')->assertForbidden();
        $this->actingAs($pemilik)->get('/supir/jadwal')->assertForbidden();
        $this->actingAs($pemilik)->get('/kpi')->assertOk();
        $this->actingAs($pemilik)->get('/pemilik/audit-log')->assertOk();
    }

    public function test_tamu_diarahkan_ke_login_untuk_semua_rute_terproteksi(): void
    {
        $rute = ['/', '/admin/pangkalan', '/admin/sa', '/admin/sa/create', '/supir/jadwal', '/kpi', '/pemilik/audit-log', '/profil/kata-sandi'];

        foreach ($rute as $r) {
            $this->get($r)->assertRedirect('/login');
        }
    }

    public function test_akun_nonaktif_tidak_bisa_mengakses_rute_terproteksi(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'nonaktif']);

        $this->actingAs($admin)->get('/admin/pangkalan')->assertForbidden();
    }
}
