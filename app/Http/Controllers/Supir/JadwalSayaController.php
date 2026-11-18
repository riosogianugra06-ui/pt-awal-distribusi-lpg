<?php

namespace App\Http\Controllers\Supir;

use App\Http\Controllers\Controller;
use App\Models\JadwalRute;
use Illuminate\Support\Facades\Gate;

class JadwalSayaController extends Controller
{
    public function index()
    {
        $supir = auth()->user();
        $armada = $supir->armada;

        $tanggal = now()->toDateString();

        $rute = collect();
        if ($armada) {
            $rute = JadwalRute::where('id_armada', $armada->id_armada)
                ->with(['kuotaHarian.pangkalan', 'realisasi'])
                ->whereDate('tanggal', $tanggal)
                ->orderBy('urutan_kunjungan')
                ->get();
        }

        return view('supir.jadwal', compact('armada', 'rute', 'tanggal'));
    }

    public function show(JadwalRute $jadwal)
    {
        Gate::authorize('view', $jadwal);

        $jadwal->load(['kuotaHarian.pangkalan', 'realisasi']);

        return view('supir.jadwal_detail', ['jadwal' => $jadwal]);
    }
}