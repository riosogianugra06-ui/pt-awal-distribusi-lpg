<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Beranda: redirect ke tampilan sesuai peran (US-01).
 * Supir tidak punya sidebar/beranda tersendiri, langsung diarahkan ke jadwal hari ini.
 */
class BerandaController extends Controller
{
    public function index(): View|RedirectResponse
    {
        $user = auth()->user();

        if ($user->role === 'supir') {
            return redirect()->route('supir.jadwal');
        }

        return view('beranda.'.$user->role);
    }
}
