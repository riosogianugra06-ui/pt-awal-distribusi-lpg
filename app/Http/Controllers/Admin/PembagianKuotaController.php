<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PembagianKuotaRequest;
use App\Models\KuotaHarian;
use App\Models\Pangkalan;
use App\Models\SaHarian;
use App\Services\Kuota\PembagianKuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Pembagian Kuota ke pangkalan (US-04, halaman 05 docs/07-antarmuka.md).
 *
 * Halaman memilih baris `sa_harian` (bukan sekadar tanggal) karena dua SA
 * berbeda dapat memuat tanggal yang sama.
 */
class PembagianKuotaController extends Controller
{
    public function __construct(private PembagianKuotaService $service) {}

    public function index(Request $request): View
    {
        $idTerpilih = (int) $request->query('sa_harian', 0);

        // Tampilkan baris SA aktif; baris arsip tetap bisa dibuka lewat tautan.
        $daftar = SaHarian::query()
            ->with('suratAlokasi')
            ->where(function ($query) use ($idTerpilih) {
                $query->whereHas('suratAlokasi', fn ($sa) => $sa->where('status', 'aktif'));

                if ($idTerpilih > 0) {
                    $query->orWhereKey($idTerpilih);
                }
            })
            ->orderByDesc('tanggal')
            ->orderByDesc('id_sa_harian')
            ->get();

        /** @var SaHarian|null $pilihan */
        if ($idTerpilih > 0) {
            $pilihan = $daftar->firstWhere('id_sa_harian', $idTerpilih) ?? $daftar->first();
        } else {
            // Tanpa pilihan eksplisit, utamakan baris hari ini agar admin tidak
            // langsung membuka tanggal lain di dokumen SA yang sama.
            $pilihan = $daftar->first(static fn (SaHarian $baris) => $baris->tanggal->isToday())
                ?? $daftar->first();
        }
        $pratinjau = null;
        $alasanAwal = null;
        $sudahDisimpan = false;

        if ($pilihan !== null) {
            $eksisting = KuotaHarian::query()
                ->where('id_sa_harian', $pilihan->id_sa_harian)
                ->orderBy('id_pangkalan')
                ->get();

            $sudahDisimpan = $eksisting->isNotEmpty();

            $dicentang = $eksisting
                ->pluck('id_pangkalan')
                ->map(static fn ($id) => (int) $id)
                ->all();

            $usulan = $eksisting
                ->mapWithKeys(static fn (KuotaHarian $kuota) => [
                    (int) $kuota->id_pangkalan => $kuota->usulan_awal,
                ])
                ->all();

            $alasanUnik = $eksisting
                ->where('usulan_manual', true)
                ->pluck('alasan_ubah')
                ->filter()
                ->unique();

            $alasanAwal = $alasanUnik->count() === 1 ? (string) $alasanUnik->first() : null;

            $pratinjau = $this->service->pratinjau($pilihan, $dicentang, $usulan, $alasanAwal);
        }

        $area = Pangkalan::query()
            ->where('status', 'aktif')
            ->select('area')
            ->distinct()
            ->orderBy('area')
            ->pluck('area');

        return view('admin.pembagian.index', compact(
            'daftar',
            'pilihan',
            'pratinjau',
            'alasanAwal',
            'area',
            'sudahDisimpan'
        ));
    }

    /**
     * Pratinjau JSON: hanya menghitung, tidak menulis apa pun.
     */
    public function hitung(PembagianKuotaRequest $request, SaHarian $saHarian): JsonResponse
    {
        $data = $request->validated();

        $pratinjau = $this->service->pratinjau(
            $saHarian,
            $data['dicentang'] ?? [],
            $data['usulan'] ?? [],
            $data['alasan'] ?? null
        );

        return response()->json($pratinjau->keArray());
    }

    public function simpan(PembagianKuotaRequest $request, SaHarian $saHarian): RedirectResponse
    {
        try {
            $ringkasan = $this->service->simpan($request->user(), $saHarian, $request->validated());
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['kuota' => $e->getMessage()])
                ->withInput();
        }

        $pesan = 'Pembagian tersimpan: '.number_format($ringkasan['total'], 0, ',', '.').
            ' tabung untuk '.$ringkasan['jumlah'].' pangkalan. '.
            $ringkasan['rute_tambah'].' pangkalan masuk rute otomatis';

        if ($ringkasan['rute_hapus'] > 0) {
            $pesan .= ', '.$ringkasan['rute_hapus'].' jadwal dihapus';
        }

        $pesan .= '. Belum terbagi '.number_format($ringkasan['belum'], 0, ',', '.').' tabung.';

        if ($ringkasan['belum_terjadwal'] !== []) {
            $pesan .= ' Peringatan: '.count($ringkasan['belum_terjadwal']).
                ' pangkalan belum terjadwal karena areanya belum punya armada aktif.';
        }

        if ($ringkasan['peringatan'] !== []) {
            $pesan .= ' '.count($ringkasan['peringatan']).
                ' jadwal tidak dihapus karena sudah punya realisasi atau WhatsApp terkirim.';
        }

        $pesan .= ' Perubahan dicatat pada audit log.';

        return redirect()
            ->route('admin.pembagian.index', ['sa_harian' => $saHarian->id_sa_harian])
            ->with('status', $pesan);
    }
}
