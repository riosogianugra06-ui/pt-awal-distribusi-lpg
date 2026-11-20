<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Kpi\RekapBulananService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Rekap bulanan per pangkalan (F-13, US-13, docs/03 bagian 9).
 *
 * Halaman utama menampilkan daftar bulan (riwayat rekap) dengan tombol
 * Lihat dan CSV per bulan. Seluruh angka dan CSV memakai RekapBulananService
 * yang bersumber dari perhitungan KpiService.
 */
class RekapController extends Controller
{
    public function __construct(private RekapBulananService $service) {}

    private const PER_HALAMAN = 25;

    public function index(): View
    {
        return view('admin.rekap.index', [
            'daftarBulan' => $this->service->daftarBulan(),
        ]);
    }

    public function lihat(Request $request): View
    {
        $bulan = $this->bulanValid($request);
        $data = $this->service->rekapBulanan($bulan);
        $semua = $data['pangkalan'];

        $halaman = max(1, (int) $request->query('page', 1));
        $pangkalan = (new LengthAwarePaginator(
            $semua->forPage($halaman, self::PER_HALAMAN)->values(),
            $semua->count(),
            self::PER_HALAMAN,
            $halaman,
            ['path' => $request->url(), 'pageName' => 'page'],
        ))->withQueryString();

        return view('admin.rekap.lihat', [
            'bulan' => $bulan,
            'berjalan' => $bulan === now()->format('Y-m'),
            'pangkalan' => $pangkalan,
            'total' => $this->service->totalBaris($semua),
        ]);
    }

    public function unduh(Request $request): StreamedResponse
    {
        $bulan = $this->bulanValid($request);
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

    private function bulanValid(Request $request): string
    {
        $request->validate([
            'bulan' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ], [
            'bulan.required' => 'Bulan wajib dipilih.',
            'bulan.regex' => 'Format bulan harus YYYY-MM.',
        ]);

        $bulan = (string) $request->input('bulan');

        if ($bulan > now()->format('Y-m')) {
            throw ValidationException::withMessages([
                'bulan' => 'Bulan tidak boleh di masa depan.',
            ]);
        }

        return $bulan;
    }
}
