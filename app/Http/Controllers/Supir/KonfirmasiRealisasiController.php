<?php

namespace App\Http\Controllers\Supir;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supir\KonfirmasiRealisasiRequest;
use App\Models\JadwalRute;
use App\Services\Realisasi\RealisasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Konfirmasi realisasi oleh supir (US-07, docs/07-antarmuka.md bagian 07).
 */
class KonfirmasiRealisasiController extends Controller
{
    public function __construct(private RealisasiService $service) {}

    public function create(JadwalRute $jadwal): View
    {
        Gate::authorize('konfirmasi', $jadwal);

        $jadwal->load(['kuotaHarian.pangkalan', 'realisasi']);

        return view('supir.jadwal_detail', ['jadwal' => $jadwal]);
    }

    public function store(KonfirmasiRealisasiRequest $request, JadwalRute $jadwal): RedirectResponse
    {
        Gate::authorize('konfirmasi', $jadwal);

        try {
            $realisasi = $this->service->konfirmasi(
                $request->user(),
                $jadwal,
                $request->boolean('ttd_surat_jalan'),
                (int) $request->validated('terkirim')
            );
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['terkirim' => $e->getMessage()])
                ->withInput();
        }

        $pesan = 'Realisasi berhasil dikirim.';

        if ((int) $realisasi->sisa_kuota > 0) {
            $pesan .= ' Sisa '.$realisasi->sisa_kuota.' tabung diteruskan ke Admin.';
        }

        return redirect()
            ->route('supir.jadwal.show', $jadwal)
            ->with('status', $pesan);
    }
}
