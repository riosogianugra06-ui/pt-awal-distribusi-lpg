<?php

namespace App\Http\Controllers;

use App\Http\Requests\Profil\UbahKataSandiRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Ganti kata sandi sendiri, berlaku untuk semua peran (US-14).
 */
class ProfilController extends Controller
{
    public function edit(): View
    {
        return view('profil.kata-sandi');
    }

    public function update(UbahKataSandiRequest $request): RedirectResponse
    {
        $request->pastikanKataSandiLamaBenar();

        $request->user()->update([
            'password' => $request->input('kata_sandi_baru'),
        ]);

        return redirect()->route('profil.kata-sandi')->with('status', 'Kata sandi berhasil diubah.');
    }
}
