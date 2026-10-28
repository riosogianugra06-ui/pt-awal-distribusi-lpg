<?php

use App\Http\Controllers\Admin\PangkalanController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BerandaController;
use App\Http\Controllers\KpiController;
use App\Http\Controllers\Pemilik\AuditLogController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\Supir\JadwalSayaController;
use Illuminate\Support\Facades\Route;

// ===== Tamu =====
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// ===== Semua peran yang login =====
Route::middleware('auth')->group(function () {
    Route::get('/', [BerandaController::class, 'index'])->name('beranda');

    Route::get('/profil/kata-sandi', [ProfilController::class, 'edit'])->name('profil.kata-sandi');
    Route::put('/profil/kata-sandi', [ProfilController::class, 'update']);

    // Admin
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/pangkalan', [PangkalanController::class, 'index'])->name('pangkalan.index');
    });

    // Supir
    Route::middleware('role:supir')->prefix('supir')->name('supir.')->group(function () {
        Route::get('/jadwal', [JadwalSayaController::class, 'index'])->name('jadwal');
    });

    // Pemilik
    Route::middleware('role:pemilik')->prefix('pemilik')->name('pemilik.')->group(function () {
        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');
    });

    // Admin + Pemilik
    Route::middleware('role:admin,pemilik')->group(function () {
        Route::get('/kpi', [KpiController::class, 'index'])->name('kpi.index');
    });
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
