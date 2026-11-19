<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Kpi\RekapBulananService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Rekap bulanan per pangkalan (F-13, US-13, docs/03 bagian 9).
 *
 * Halaman hanya menampilkan pratinjau ringkas; seluruh angka dan CSV memakai
 * RekapBulananService yang bersumber dari perhitungan KpiService.
 */
class RekapController extends Controller
{
    public function __construct(private RekapBulananService $service) {}

    public function index(Request $request): View
    {
        $bulan = $this->bulanValid($request, false);
        $data = $this->service->rekapBulanan($bulan);

        return view('admin.rekap.index', [
            'bulan' => $bulan,
            'ringkasan' => $data['ringkasan'],
            'pangkalan' => $data['pangkalan'],
            'jumlahPangkalan' => $data['pangkalan']->count(),
        ]);
    }

    public function unduh(Request $request): StreamedResponse
    {
        $bulan = $this->bulanValid($request, true);
        $data = $this->service->rekapBulanan($bulan);

        // Catat sebelum respons streaming dimulai agar kegagalan audit tidak
        // terjadi setelah sebagian berkas terkirim.
        $this->service->catatUnduhan($request->user(), $bulan);

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'wb');
            $this->service->tulisCsv($data, $handle);
            fclose($handle);
        }, $this->service->namaBerkas($bulan), [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function bulanValid(Request $request, bool $wajib): string
    {
        $aturan = $wajib ? 'required' : 'nullable';

        $request->validate([
            'bulan' => [$aturan, 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ], [
            'bulan.required' => 'Bulan wajib dipilih.',
            'bulan.regex' => 'Format bulan harus YYYY-MM.',
        ]);

        $bulan = $request->filled('bulan')
            ? (string) $request->input('bulan')
            : now()->format('Y-m');

        if ($bulan > now()->format('Y-m')) {
            throw ValidationException::withMessages([
                'bulan' => 'Bulan tidak boleh di masa depan.',
            ]);
        }

        return $bulan;
    }
}
