<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\KoreksiRealisasiRequest;
use App\Models\Realisasi;
use App\Services\Realisasi\RealisasiService;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Daftar dan koreksi realisasi oleh admin (US-08, docs/07 bagian 08).
 */
class RealisasiController extends Controller
{
    public function __construct(private RealisasiService $service) {}

    public function index(Request $request): View
    {
        $opsiTanggal = $this->service->tanggalTersedia();
        $inputTanggal = $request->query('tanggal');
        $tanggal = (is_string($inputTanggal) ? $this->tanggalValid($inputTanggal) : null)
            ?? $opsiTanggal->first()
            ?? now()->toDateString();

        if (! $opsiTanggal->contains($tanggal)) {
            $opsiTanggal = $opsiTanggal->prepend($tanggal)->values();
        }

        $daftarRealisasi = $this->service->daftarTanggal($tanggal);

        return view('admin.realisasi.index', compact(
            'opsiTanggal',
            'tanggal',
            'daftarRealisasi',
        ));
    }

    public function koreksi(KoreksiRealisasiRequest $request, Realisasi $realisasi): RedirectResponse
    {
        $data = $request->validated();

        try {
            $hasil = $this->service->koreksi(
                $request->user(),
                $realisasi,
                (int) $data['terkirim'],
                (string) $data['alasan']
            );
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['terkirim' => $e->getMessage()])
                ->withInput();
        }

        $tanggal = $hasil->jadwalRute?->tanggal?->toDateString() ?? now()->toDateString();

        return redirect()
            ->route('admin.realisasi.index', ['tanggal' => $tanggal])
            ->with('status', 'Koreksi realisasi tersimpan. Sisa kuota dihitung ulang dan perubahan dicatat pada audit log.');
    }

    private function tanggalValid(?string $tanggal): ?string
    {
        if ($tanggal === null || $tanggal === '') {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);

        if ($parsed === false || $parsed->format('Y-m-d') !== $tanggal) {
            return null;
        }

        return Carbon::parse($parsed->format('Y-m-d'))->format('Y-m-d') === $parsed->format('Y-m-d')
            ? $parsed->format('Y-m-d')
            : null;
    }
}
