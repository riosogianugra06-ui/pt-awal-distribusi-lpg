<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => \App\Http\Middleware\EnsureRole::class]);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, \Illuminate\Http\Request $request) {
            // TC-003: setelah percobaan ke-6, jeda ditampilkan 61 detik (pembulatan
            // aman di atas batas 60 detik) di halaman 429 dan di halaman login.
            $jedaDetik = 61;
            $headers = $e->getHeaders();
            $headers['Retry-After'] = $jedaDetik;

            $response = response()->view('errors.429', [
                'exception' => $e,
                'detik' => $jedaDetik,
            ], 429, $headers);

            $secure = app()->environment('production') && $request->isSecure();

            return $response->withCookie(cookie(
                'login_throttle_sampai',
                time() + $jedaDetik,
                5,
                null,
                null,
                $secure,
                true,
                false,
                'lax'
            ));
        });
    })->create();
