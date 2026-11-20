<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Pangkalan;
use App\Services\Kpi\KpiService;
use App\Services\Ringkasan\RingkasanHariIniService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Halaman awal setelah login (US-01), diarahkan sesuai peran.
 *
 * - Admin  : "Ringkasan Hari Ini" — status lima langkah kerja hari ini.
 * - Pemilik: "Ringkasan" — angka ringkas dan menu pemantauan.
 * - Supir  : langsung ke jadwal hari ini.
 */
class BerandaController extends Controller
{
    public function index(RingkasanHariIniService $ringkasan, KpiService $kpi): View|RedirectResponse
    {
        $user = auth()->user();

        if ($user->role === 'supir') {
            return redirect()->route('supir.jadwal');
        }

        if ($user->role === 'admin') {
            $aktif = Pangkalan::query()->where('status', 'aktif');

            return view('beranda.admin', [
                'ringkasan' => $ringkasan->hariIni(),
                'jumlahPangkalanAktif' => (clone $aktif)->count(),
                'jumlahArea' => (clone $aktif)->distinct()->count('area'),
            ]);
        }

        $hariIni = now()->toDateString();

        return view('beranda.pemilik', [
            'realisasiHariIni' => (int) DB::table('realisasi as r')
                ->join('jadwal_rute as j', 'j.id_jadwal', '=', 'r.id_jadwal')
                ->whereIn('r.status', ['dikonfirmasi', 'dikoreksi'])
                ->whereDate('j.tanggal', $hariIni)
                ->sum('r.tabung_terkirim'),
            'tidakDiambilBulanIni' => $kpi->ringkasan(now()->startOfMonth(), now())['sisa'],
            'lewatBatas' => $kpi->barisPangkalan(now(), lewatSaja: true, perHalaman: 1)->total(),
            'jumlahAudit' => AuditLog::query()->count(),
        ]);
    }
}
