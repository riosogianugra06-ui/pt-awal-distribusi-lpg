<?php

namespace App\Providers;

use App\Models\JadwalRute;
use App\Policies\JadwalRutePolicy;
use App\Services\WhatsApp\FonnteGateway;
use App\Services\WhatsApp\LogGateway;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        // Produksi: seluruh URL yang dihasilkan aplikasi memakai https
        // (docs/06-keamanan.md bagian 5). Tes dan lokal tidak terpengaruh.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Proksi tepercaya opsional (Cloudflare/load balancer). Hanya aktif bila
        // TRUSTED_PROXIES diisi, agar IP pengguna dan status HTTPS terbaca benar.
        $proxies = config('app.trusted_proxies');
        if (is_string($proxies) && trim($proxies) !== '') {
            TrustProxies::at(array_values(array_filter(array_map('trim', explode(',', $proxies)))));
        }

        // Pembatas percobaan login (lihat docs/06-keamanan.md bagian 2):
        // - 5 kali per menit per kombinasi username + IP;
        // - 20 kali per menit per IP, agar satu IP tidak bisa mencoba banyak username.
        RateLimiter::for('login', function (Request $request) {
            $kunci = strtolower((string) $request->input('username')).'|'.$request->ip();

            return [
                Limit::perMinute(5)->by($kunci),
                Limit::perMinute(20)->by('ip|'.$request->ip()),
            ];
        });

        Gate::policy(JadwalRute::class, JadwalRutePolicy::class);
    }
}
