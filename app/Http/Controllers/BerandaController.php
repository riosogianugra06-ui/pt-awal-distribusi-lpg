<?php

namespace App\Http\Controllers;

use App\Models\Pangkalan;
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

        if ($user->role === 'admin') {
            $aktif = Pangkalan::query()->where('status', 'aktif');

            return view('beranda.admin', [
                'jumlahPangkalan' => (clone $aktif)->count(),
                'jumlahArea' => (clone $aktif)->distinct()->count('area'),
            ]);
        }

        return view('beranda.'.$user->role);
    }
}
