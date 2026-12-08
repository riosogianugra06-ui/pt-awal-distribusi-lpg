<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menambahkan header keamanan pada setiap respons (lihat docs/06-keamanan.md bagian 5).
 * Konsekuensi CSP: tidak ada <script> inline dan tidak ada atribut onclick;
 * semua JavaScript disimpan di public/js/*.js.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; ".
            "img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'"
        );

        // HSTS hanya di produksi. Selain request TLS langsung, APP_URL https
        // dijadikan cadangan agar tetap aktif saat TLS diakhiri proksi.
        $https = $request->isSecure() || str_starts_with((string) config('app.url'), 'https://');

        if (app()->environment('production') && $https) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
