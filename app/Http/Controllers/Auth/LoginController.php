<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Login dan logout (US-01, docs/06-keamanan.md bagian 2).
 */
class LoginController extends Controller
{
    /** Menampilkan form login. */
    public function create(Request $request): View
    {
        // Hitung mundur hanya berasal dari cookie yang dibuat bersama respons 429,
        // yaitu setelah percobaan ke-6 ditolak (TC-003). Kegagalan biasa tidak
        // menulis cookie, jadi satu sampai lima kali salah sandi tetap memakai
        // pesan generik tanpa durasi.
        $throttleSampai = (int) $request->cookie('login_throttle_sampai', 0);
        $detikTersisa = $throttleSampai > time() ? $throttleSampai - time() : 0;

        return view('auth.login', [
            'detikTersisa' => $detikTersisa,
        ]);
    }

    /**
     * Memproses percobaan login. Setelah berhasil: regenerasi sesi,
     * isi last_login_at, lalu arahkan ke beranda sesuai peran.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->autentikasi();

        $request->session()->regenerate();

        $user = Auth::user();
        $user->update(['last_login_at' => now()]);

        return redirect()->intended(route('beranda'));
    }

    /** Logout: hapus sesi dan token CSRF. */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
