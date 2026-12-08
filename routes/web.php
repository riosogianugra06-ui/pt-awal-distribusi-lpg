<?php

use App\Http\Controllers\Admin\DataMasterController;
use App\Http\Controllers\Admin\JadwalRuteController;
use App\Http\Controllers\Admin\NotifikasiController;
use App\Http\Controllers\Admin\PembagianKuotaController;
use App\Http\Controllers\Admin\PengalihanController;
use App\Http\Controllers\Admin\RealisasiController;
use App\Http\Controllers\Admin\RekapController;
use App\Http\Controllers\Admin\SuratAlokasiController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BerandaController;
use App\Http\Controllers\KpiController;
use App\Http\Controllers\Pemilik\AuditLogController;
use App\Http\Controllers\Pemilik\PenggunaController;
use App\Http\Controllers\PrediksiController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\Supir\JadwalSayaController;
use App\Http\Controllers\Supir\KonfirmasiRealisasiController;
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

        // Pengambilan historis dan hitung indeks (Prompt 4.6).
        Route::post('/pengambilan', [DataMasterController::class, 'storePengambilan'])->name('pengambilan.simpan');
        Route::post('/pengambilan/csv', [DataMasterController::class, 'unggahPengambilanCsv'])->name('pengambilan.csv');
        Route::get('/pengambilan/template', [DataMasterController::class, 'templatePengambilan'])->name('pengambilan.template');
        Route::post('/pengambilan/hitung', [DataMasterController::class, 'hitungIndeks'])->name('pengambilan.hitung');

        Route::post('/supir', [DataMasterController::class, 'storeSupir'])->name('supir.store');
        Route::put('/supir/{supir}', [DataMasterController::class, 'updateSupir'])->name('supir.update');
        Route::delete('/supir/{supir}', [DataMasterController::class, 'destroySupir'])->name('supir.destroy');

        Route::post('/armada', [DataMasterController::class, 'storeArmada'])->name('armada.store');
        Route::put('/armada/{armada}', [DataMasterController::class, 'updateArmada'])->name('armada.update');
        Route::delete('/armada/{armada}', [DataMasterController::class, 'destroyArmada'])->name('armada.destroy');

        // Input SA (US-03). Urutan penting: /sa/create dan /sa/harian/* sebelum /sa/{sa}.
        Route::get('/sa', [SuratAlokasiController::class, 'index'])->name('sa.index');
        Route::get('/sa/create', [SuratAlokasiController::class, 'create'])->name('sa.create');
        Route::post('/sa', [SuratAlokasiController::class, 'store'])->name('sa.store');
        Route::put('/sa/harian/{saHarian}', [SuratAlokasiController::class, 'updateHarian'])->name('sa.harian.update');
        Route::get('/sa/{sa}', [SuratAlokasiController::class, 'show'])->name('sa.show');

        // Pembagian Kuota (US-04). Endpoint hitung hanya pratinjau; simpan
        // selalu menghitung ulang di server.
        Route::get('/pembagian', [PembagianKuotaController::class, 'index'])->name('pembagian.index');
        Route::post('/pembagian/{saHarian}/hitung', [PembagianKuotaController::class, 'hitung'])->name('pembagian.hitung');
        Route::post('/pembagian/{saHarian}', [PembagianKuotaController::class, 'simpan'])->name('pembagian.simpan');

        // Jadwal Rute (US-05). Rute dibuat otomatis; WhatsApp dikirim lewat queue.
        Route::get('/jadwal/{tanggal?}', [JadwalRuteController::class, 'index'])
            ->where('tanggal', '\d{4}-\d{2}-\d{2}')
            ->name('jadwal.index');
        Route::post('/jadwal/{tanggal}', [JadwalRuteController::class, 'simpan'])
            ->where('tanggal', '\d{4}-\d{2}-\d{2}')
            ->name('jadwal.simpan');
        Route::post('/jadwal/{tanggal}/manual', [JadwalRuteController::class, 'manual'])
            ->where('tanggal', '\d{4}-\d{2}-\d{2}')
            ->name('jadwal.manual');
        Route::post('/jadwal/{tanggal}/notifikasi', [JadwalRuteController::class, 'kirim'])
            ->where('tanggal', '\d{4}-\d{2}-\d{2}')
            ->name('jadwal.notifikasi');
        Route::post('/jadwal/{tanggal}/notifikasi/semua', [JadwalRuteController::class, 'kirimSemua'])
            ->where('tanggal', '\d{4}-\d{2}-\d{2}')
            ->name('jadwal.notifikasi.semua');
        Route::post('/jadwal/{tanggal}/notifikasi/{notif}/ulang', [JadwalRuteController::class, 'kirimUlang'])
            ->where('tanggal', '\d{4}-\d{2}-\d{2}')
            ->where('notif', '[0-9]+')
            ->name('jadwal.notifikasi.ulang');
        // Mode manual: antrian wa.me, tandai terkirim satu per satu atau sekaligus.
        Route::get('/jadwal/{tanggal}/antrian-wa', [JadwalRuteController::class, 'antrianWa'])
            ->where('tanggal', '\d{4}-\d{2}-\d{2}')
            ->name('jadwal.antrian');
        Route::post('/jadwal/{tanggal}/notifikasi/terkirim-semua', [JadwalRuteController::class, 'tandaiSemuaTerkirim'])
            ->where('tanggal', '\d{4}-\d{2}-\d{2}')
            ->name('jadwal.notifikasi.terkirim-semua');
        Route::post('/jadwal/{tanggal}/notifikasi/{notif}/terkirim', [JadwalRuteController::class, 'tandaiTerkirim'])
            ->where('tanggal', '\d{4}-\d{2}-\d{2}')
            ->where('notif', '[0-9]+')
            ->name('jadwal.notifikasi.terkirim');
        Route::get('/jadwal/{tanggal}/status', [JadwalRuteController::class, 'status'])
            ->where('tanggal', '\d{4}-\d{2}-\d{2}')
            ->name('jadwal.status');
        Route::post('/jadwal/{tanggal}/{jadwal}/hapus', [JadwalRuteController::class, 'hapus'])
            ->where('tanggal', '\d{4}-\d{2}-\d{2}')
            ->name('jadwal.hapus');

        // Realisasi dan pengalihan (US-08). Endpoint cek hanya pratinjau;
        // simpan selalu menghitung ulang sisa dan batas di server.
        Route::get('/realisasi', [RealisasiController::class, 'index'])->name('realisasi.index');
        Route::put('/realisasi/{realisasi}', [RealisasiController::class, 'koreksi'])
            ->where('realisasi', '[0-9]+')
            ->name('realisasi.koreksi');

        Route::get('/pengalihan', [PengalihanController::class, 'index'])->name('pengalihan.index');
        Route::post('/pengalihan/cek', [PengalihanController::class, 'cek'])->name('pengalihan.cek');
        Route::post('/pengalihan/{realisasi?}', [PengalihanController::class, 'simpan'])
            ->where('realisasi', '[0-9]+')
            ->name('pengalihan.simpan');
        Route::post('/pengalihan/{pengalihan}/notifikasi/{notif}/ulang', [PengalihanController::class, 'kirimUlang'])
            ->where('pengalihan', '[0-9]+')
            ->where('notif', '[0-9]+')
            ->name('pengalihan.notifikasi.ulang');
        Route::post('/pengalihan/{pengalihan}/notifikasi/{notif}/terkirim', [PengalihanController::class, 'tandaiTerkirim'])
            ->where('pengalihan', '[0-9]+')
            ->where('notif', '[0-9]+')
            ->name('pengalihan.notifikasi.terkirim');

        // Notifikasi database sisa kuota. Membuka daftar sekaligus menandai
        // seluruh notifikasi admin sebagai sudah dibaca.
        Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
        // Panel lonceng: buka satu notifikasi, atau tandai semua dibaca.
        Route::get('/notifikasi/{id}/buka', [NotifikasiController::class, 'buka'])
            ->where('id', '[0-9a-fA-F-]{36}')
            ->name('notifikasi.buka');
        Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');

        // Rekap bulanan (US-13). Unduhan memakai bulan berformat YYYY-MM.
        Route::get('/rekap', [RekapController::class, 'index'])->name('rekap.index');
        Route::get('/rekap/lihat', [RekapController::class, 'lihat'])->name('rekap.lihat');
        Route::get('/rekap/unduh', [RekapController::class, 'unduh'])->name('rekap.unduh');
    });

    // Supir
    Route::middleware('role:supir')->prefix('supir')->name('supir.')->group(function () {
        Route::get('/jadwal', [JadwalSayaController::class, 'index'])->name('jadwal');
        Route::get('/jadwal/{jadwal}', [JadwalSayaController::class, 'show'])->name('jadwal.show')->where('jadwal', '[0-9]+');
        Route::get('/jadwal/{jadwal}/konfirmasi', [KonfirmasiRealisasiController::class, 'create'])
            ->where('jadwal', '[0-9]+')
            ->name('konfirmasi.create');
        Route::post('/jadwal/{jadwal}/konfirmasi', [KonfirmasiRealisasiController::class, 'store'])
            ->where('jadwal', '[0-9]+')
            ->name('konfirmasi.store');
    });

    // Pemilik
    Route::middleware('role:pemilik')->prefix('pemilik')->name('pemilik.')->group(function () {
        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');
        Route::post('/audit-log/verifikasi', [AuditLogController::class, 'verifikasi'])->name('audit.verifikasi');
        Route::get('/pengguna', [PenggunaController::class, 'index'])->name('pengguna.index');
        Route::get('/pengguna/tambah', [PenggunaController::class, 'create'])->name('pengguna.create');
        Route::post('/pengguna', [PenggunaController::class, 'store'])->name('pengguna.store');
        Route::post('/pengguna/{pengguna}/aktifkan', [PenggunaController::class, 'aktifkan'])->name('pengguna.aktifkan');
        Route::post('/pengguna/{pengguna}/nonaktifkan', [PenggunaController::class, 'nonaktifkan'])->name('pengguna.nonaktifkan');
        Route::post('/pengguna/{pengguna}/reset', [PenggunaController::class, 'reset'])->name('pengguna.reset');
    });

    // Admin + Pemilik
    Route::middleware('role:admin,pemilik')->group(function () {
        Route::get('/kpi', [KpiController::class, 'index'])->name('kpi.index');
        Route::get('/prediksi', [PrediksiController::class, 'index'])->name('prediksi.index');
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
