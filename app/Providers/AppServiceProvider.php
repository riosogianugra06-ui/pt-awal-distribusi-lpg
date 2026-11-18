<?php

namespace App\Providers;

use App\Models\JadwalRute;
use App\Policies\JadwalRutePolicy;
use App\Services\WhatsApp\FonnteGateway;
use App\Services\WhatsApp\LogGateway;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Gateway WhatsApp dipilih dari config/whatsapp.php (docs/08).
        $this->app->singleton(WhatsAppGateway::class, static function () {
            return match ((string) config('whatsapp.driver', 'log')) {
                'fonnte' => new FonnteGateway,
                default => new LogGateway,
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Pembatas percobaan login: 5 kali per menit per kombinasi username + IP
        // (lihat docs/06-keamanan.md bagian 2).
        RateLimiter::for('login', function (Request $request) {
            $kunci = strtolower((string) $request->input('username')).'|'.$request->ip();

            return Limit::perMinute(5)->by($kunci);
        });

        Gate::policy(JadwalRute::class, JadwalRutePolicy::class);
    }
}
