<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Halaman pembanding komponen Blade vs prototipe (lihat docs/07-antarmuka.md).
// Hanya aktif di lingkungan lokal; jangan dibawa ke produksi.
if (app()->environment('local')) {
    Route::get('/dev/ui', function () {
        return view('dev.ui');
    })->name('dev.ui');

    // Contoh pembanding layout vs screenshot (bukan halaman fitur sungguhan).
    Route::get('/dev/ui/login', fn () => view('dev.login-contoh'))->name('dev.ui.login');
    Route::get('/dev/ui/beranda', fn () => view('dev.beranda-contoh'))->name('dev.ui.beranda');
    Route::get('/dev/ui/supir', fn () => view('dev.supir-contoh'))->name('dev.ui.supir');
}
