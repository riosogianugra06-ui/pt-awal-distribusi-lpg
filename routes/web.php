<?php

use App\Http\Controllers\Admin\DataMasterController;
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
        Route::get('/pangkalan', [DataMasterController::class, 'index'])->name('pangkalan.index');
        Route::post('/pangkalan', [DataMasterController::class, 'storePangkalan'])->name('pangkalan.store');
        Route::put('/pangkalan/{pangkalan}', [DataMasterController::class, 'updatePangkalan'])->name('pangkalan.update');
        Route::delete('/pangkalan/{pangkalan}', [DataMasterController::class, 'destroyPangkalan'])->name('pangkalan.destroy');

        Route::post('/supir', [DataMasterController::class, 'storeSupir'])->name('supir.store');
        Route::put('/supir/{supir}', [DataMasterController::class, 'updateSupir'])->name('supir.update');
        Route::delete('/supir/{supir}', [DataMasterController::class, 'destroySupir'])->name('supir.destroy');

        Route::post('/armada', [DataMasterController::class, 'storeArmada'])->name('armada.store');
        Route::put('/armada/{armada}', [DataMasterController::class, 'updateArmada'])->name('armada.update');
        Route::delete('/armada/{armada}', [DataMasterController::class, 'destroyArmada'])->name('armada.destroy');
    });

    // Supir
    Route::middleware('role:supir')->prefix('supir')->name('supir.')->group(function () {
        Route::get('/jadwal', [JadwalSayaController::class, 'index'])->name('jadwal');
    });

    // Pemilik
    Route::middleware('role:pemilik')->prefix('pemilik')->name('pemilik.')->group(function () {
        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('/pengguna', [\App\Http\Controllers\Pemilik\PenggunaController::class, 'index'])->name('pengguna.index');
        Route::get('/pengguna/tambah', [\App\Http\Controllers\Pemilik\PenggunaController::class, 'create'])->name('pengguna.create');
        Route::post('/pengguna', [\App\Http\Controllers\Pemilik\PenggunaController::class, 'store'])->name('pengguna.store');
        Route::post('/pengguna/{pengguna}/aktifkan', [\App\Http\Controllers\Pemilik\PenggunaController::class, 'aktifkan'])->name('pengguna.aktifkan');
        Route::post('/pengguna/{pengguna}/nonaktifkan', [\App\Http\Controllers\Pemilik\PenggunaController::class, 'nonaktifkan'])->name('pengguna.nonaktifkan');
        Route::post('/pengguna/{pengguna}/reset', [\App\Http\Controllers\Pemilik\PenggunaController::class, 'reset'])->name('pengguna.reset');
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
