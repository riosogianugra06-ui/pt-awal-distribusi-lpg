<?php

namespace App\Http\Controllers;

use App\Http\Requests\Profil\UbahKataSandiRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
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

        $user = $request->user();
        $user->update([
            'password' => $request->input('kata_sandi_baru'),
        ]);

        // Sesi di perangkat lain berakhir agar sesi yang mungkin dicuri tidak
        // tetap berlaku setelah kata sandi diganti. Sesi ini diberi ID baru.
        DB::table('sessions')
            ->where('user_id', $user->id_user)
            ->where('id', '!=', $request->session()->getId())
            ->delete();
        $request->session()->regenerate(true);

        return redirect()->route('profil.kata-sandi')->with('status', 'Kata sandi berhasil diubah.');
    }
}
