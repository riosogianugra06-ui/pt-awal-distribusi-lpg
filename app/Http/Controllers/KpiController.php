<?php

namespace App\Http\Controllers;

use App\Services\Kpi\KpiService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * KPI Dashboard (US-10, docs/03 bagian 7, docs/07 bagian 09).
 * Dapat diakses Admin dan Pemilik; tombol perubahan indeks hanya untuk Admin.
 */
class KpiController extends Controller
{
    public function index(Request $request, KpiService $service): View
    {
        $data = $request->validate([
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
            'area' => ['nullable', 'string', 'max:50'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $sampai = Carbon::parse($data['sampai'] ?? now()->toDateString())->startOfDay();
        $dari = Carbon::parse($data['dari'] ?? $sampai->toDateString())->startOfDay();

        $area = isset($data['area']) && trim((string) $data['area']) !== ''
            ? (string) $data['area']
            : null;
        $cari = isset($data['q']) && trim((string) $data['q']) !== ''
            ? trim((string) $data['q'])
            : null;

        $hasil = $service->dashboard($dari, $sampai, $area, $cari, 25);

        return view('kpi.index', array_merge($hasil, [
            'dari' => $dari,
            'sampai' => $sampai,
            'area' => $area,
            'cari' => $cari,
            'isAdmin' => $request->user()?->role === 'admin',
            'batasHarian' => (int) config('kuota.batas_harian'),
            'batasBulanan' => (int) config('kuota.batas_bulanan'),
            'hariRasio' => (int) config('kuota.hari_rasio_ambil'),
            'bulanIndeks' => (int) config('kuota.bulan_indeks'),
        ]));
    }
}
