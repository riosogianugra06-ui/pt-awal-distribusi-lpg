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
    public function create(): View
    {
        return view('auth.login');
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
