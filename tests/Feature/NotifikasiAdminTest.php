<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SisaKuotaTersedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lonceng notifikasi admin di topbar (panel daftar notifikasi terbaru).
 */
class NotifikasiAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['status' => 'aktif']);
    }

    public function test_panel_lonceng_menampilkan_notifikasi_terbaru_dan_jumlah_belum_dibaca(): void
    {
        $this->admin->notify(new SisaKuotaTersedia('PKL-012', 5, null, '2026-11-18'));
        $this->admin->notify(new SisaKuotaTersedia('PKL-047', 12, null, '2026-11-18'));

        $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('aria-label="Notifikasi (2 belum dibaca)"', false)
            ->assertSee('id="panel-notif"', false)
            ->assertSee('PKL-012 sisa 5 tabung')
            ->assertSee('PKL-047 sisa 12 tabung')
            ->assertSee('Tandai semua dibaca')
            ->assertSee('Lihat semua notifikasi')
            ->assertSee('<span class="titik">2</span>', false)
            ->assertDontSee('&#128276;', false);
    }

    public function test_panel_kosong_tanpa_angka(): void
    {
        $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('Belum ada notifikasi.')
            ->assertDontSee('<span class="titik">', false)
            ->assertDontSee('Tandai semua dibaca');
    }

    public function test_panel_hanya_memuat_lima_notifikasi_terbaru(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            $this->admin->notify(new SisaKuotaTersedia(sprintf('PKL-%03d', $i), $i, null, '2026-11-18'));
            $this->travel(1)->minutes();
        }

        $html = $this->actingAs($this->admin)->get(route('beranda'))->assertOk()->getContent();

        $this->assertSame(5, substr_count($html, 'class="panel-notif-item'));
        $this->assertStringContainsString('PKL-007 sisa 7 tabung', $html);
        $this->assertStringNotContainsString('PKL-001 sisa 1 tabung', $html);
    }

    public function test_buka_notifikasi_menandai_dibaca_dan_menuju_pengalihan(): void
    {
        $this->admin->notify(new SisaKuotaTersedia('PKL-012', 5, null, '2026-11-18'));
        $this->admin->notify(new SisaKuotaTersedia('PKL-047', 12, null, '2026-11-18'));
        $notif = $this->admin->notifications()->where('data->kode_pangkalan', 'PKL-012')->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('admin.notifikasi.buka', $notif->id))
            ->assertRedirect(route('admin.pengalihan.index', ['tanggal' => '2026-11-18']));

        $this->assertNotNull($notif->fresh()->read_at);
        // Notifikasi lain tetap belum dibaca.
        $this->assertSame(1, $this->admin->fresh()->unreadNotifications()->count());
    }

    public function test_buka_notifikasi_tanpa_tanggal_menuju_halaman_notifikasi(): void
    {
        $this->admin->notify(new SisaKuotaTersedia('PKL-012', 5));
        $notif = $this->admin->notifications()->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('admin.notifikasi.buka', $notif->id))
            ->assertRedirect(route('admin.notifikasi.index'));
    }

    public function test_tidak_bisa_membuka_notifikasi_milik_admin_lain(): void
    {
        $adminLain = User::factory()->admin()->create(['status' => 'aktif']);
        $adminLain->notify(new SisaKuotaTersedia('PKL-012', 5, null, '2026-11-18'));
        $notif = $adminLain->notifications()->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('admin.notifikasi.buka', $notif->id))
            ->assertNotFound();

        $this->assertNull($notif->fresh()->read_at);
    }

    public function test_tandai_semua_dibaca(): void
    {
        $this->admin->notify(new SisaKuotaTersedia('PKL-012', 5, null, '2026-11-18'));
        $this->admin->notify(new SisaKuotaTersedia('PKL-047', 12, null, '2026-11-18'));

        $this->actingAs($this->admin)
            ->from(route('beranda'))
            ->post(route('admin.notifikasi.baca-semua'))
            ->assertRedirect(route('beranda'));

        $this->assertSame(0, $this->admin->fresh()->unreadNotifications()->count());

        $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertSee('aria-label="Notifikasi (0 belum dibaca)"', false)
            ->assertSee('sudah dibaca');
    }

    public function test_peran_lain_tidak_punya_lonceng_dan_ditolak(): void
    {
        $this->admin->notify(new SisaKuotaTersedia('PKL-012', 5, null, '2026-11-18'));
        $notif = $this->admin->notifications()->firstOrFail();

        foreach ([User::factory()->pemilik()->create(['status' => 'aktif']), User::factory()->supir()->create(['status' => 'aktif'])] as $pengguna) {
            $this->actingAs($pengguna)
                ->post(route('admin.notifikasi.baca-semua'))
                ->assertForbidden();
            $this->actingAs($pengguna)
                ->get(route('admin.notifikasi.buka', $notif->id))
                ->assertForbidden();
        }

        $pemilik = User::factory()->pemilik()->create(['status' => 'aktif']);
        $this->actingAs($pemilik)
            ->get(route('beranda'))
            ->assertOk()
            ->assertDontSee('id="panel-notif"', false);
    }
}
