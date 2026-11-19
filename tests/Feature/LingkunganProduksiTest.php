<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DataUjiSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Pagar lingkungan: halaman /dev/ui dan seeder data demo tidak boleh hidup
 * di production.
 */
class LingkunganProduksiTest extends TestCase
{
    use RefreshDatabase;

    public function test_rute_dev_ui_tidak_terdaftar_di_production(): void
    {
        $this->app['env'] = 'production';

        Route::setRoutes(new RouteCollection());
        require base_path('routes/web.php');

        $this->assertFalse(Route::has('dev.ui'));
        $this->assertFalse(Route::has('dev.ui.login'));
        $this->assertFalse(Route::has('dev.ui.beranda'));
        $this->assertFalse(Route::has('dev.ui.supir'));

        $this->get('/dev/ui')->assertNotFound();
        $this->get('/dev/ui/login')->assertNotFound();
    }

    public function test_demo_seeder_menolak_production_tanpa_menulis_data(): void
    {
        $this->app['env'] = 'production';

        $seeder = new DemoSeeder();
        $seeder->setContainer($this->app);
        $seeder->run();

        $this->assertSame(0, DB::table('users')->count());
        $this->assertSame(0, DB::table('pangkalan')->count());
    }

    public function test_data_uji_seeder_menolak_production_tanpa_menulis_data(): void
    {
        $this->app['env'] = 'production';

        $seeder = new DataUjiSeeder();
        $seeder->setContainer($this->app);
        $seeder->run();

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, DB::table('pangkalan')->count());
    }
}
