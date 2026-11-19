<?php

namespace App\Http\Controllers;

use App\Services\Kpi\KpiService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Penilaian Kinerja Pangkalan (US-10, docs/03 bagian 7, docs/07 bagian 09).
 * Dapat diakses Admin dan Pemilik; indeks berasal dari perhitungan otomatis.
 */
class KpiController extends Controller
{
    public function index(Request $request, KpiService $service): View
    {
        $aturan = [
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
            'area' => ['nullable', 'string', 'max:50'],
            'q' => ['nullable', 'string', 'max:100'],
            'urut' => ['nullable', 'string', 'max:20'],
            'batas' => ['nullable', 'string', 'max:20'],
        ];

        if ($request->filled('dari')) {
            $aturan['sampai'][] = 'after_or_equal:dari';
        }

        $data = $request->validate($aturan);

        $sampai = Carbon::parse($data['sampai'] ?? now()->toDateString())->startOfDay();
        $dari = isset($data['dari']) && trim((string) $data['dari']) !== ''
            ? Carbon::parse($data['dari'])->startOfDay()
            : $sampai->copy()->startOfMonth();

        $area = isset($data['area']) && trim((string) $data['area']) !== ''
            ? (string) $data['area']
            : null;
        $cari = isset($data['q']) && trim((string) $data['q']) !== ''
            ? trim((string) $data['q'])
            : null;
        $urut = match ($data['urut'] ?? 'kode') {
            'rasio', 'rasio_ambil', 'rasio_terendah' => 'rasio',
            'selisih', 'selisih_indeks' => 'selisih',
            default => 'kode',
        };
        $batas = ($data['batas'] ?? 'semua') === 'lewat' ? 'lewat' : 'semua';

        $hasil = $service->dashboard($dari, $sampai, $area, $cari, 25, $urut, $batas === 'lewat');

        return view('kpi.index', array_merge($hasil, [
            'dari' => $dari,
            'sampai' => $sampai,
            'area' => $area,
            'cari' => $cari,
            'urut' => $urut,
            'batas' => $batas,
            'batasHarian' => (int) config('kuota.batas_harian'),
            'batasBulanan' => (int) config('kuota.batas_bulanan'),
            'hariRasio' => (int) config('kuota.hari_rasio_ambil'),
            'bulanIndeks' => (int) config('kuota.bulan_indeks'),
            'ambangSaran' => (float) config('kuota.ambang_saran_indeks_persen', 2),
        ]));
    }
}
