<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSuratAlokasiRequest;
use App\Http\Requests\Admin\UpdateSaHarianRequest;
use App\Models\KuotaHarian;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Services\SuratAlokasi\SuratAlokasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Input dan detail Surat Alokasi (US-03, halaman 04 docs/07-antarmuka.md).
 */
class SuratAlokasiController extends Controller
{
    /** Batas rentang masa berlaku yang dirender sebagai baris tabel (sekitar 2 bulan). */
    private const MAKS_HARI_FORM = 62;

    private const NAMA_HARI = [
        'Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu',
    ];

    public function __construct(private SuratAlokasiService $service)
    {
    }

    /** Daftar SA yang sudah diinput. */
    public function index(): View
    {
        $daftar = SuratAlokasi::query()
            ->withCount('saHarian')
            ->orderByDesc('tanggal_terima')
            ->orderByDesc('id_sa')
            ->paginate(20);

        return view('admin.sa.index', compact('daftar'));
    }

    /** Form input SA baru. */
    public function create(Request $request): View
    {
        $periodeAwal = ($this->tanggalDari($request->query('periode_awal')))
            ?->format('Y-m-d')
            ?? Carbon::now()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
        $periodeAkhir = ($this->tanggalDari($request->query('periode_akhir')))
            ?->format('Y-m-d')
            ?? Carbon::now()->endOfWeek(Carbon::SUNDAY)->format('Y-m-d');

        $baris = $this->susunBarisForm($periodeAwal, $periodeAkhir);

        return view('admin.sa.create', [
            'periodeAwal' => $periodeAwal,
            'periodeAkhir' => $periodeAkhir,
            'baris' => $baris,
            'maksHarian' => $this->maksHarian(),
            'rentangTerlaluPanjang' => $baris === [] && $periodeAwal !== $periodeAkhir,
        ]);
    }

    /** Simpan header + baris harian. */
    public function store(StoreSuratAlokasiRequest $request): RedirectResponse
    {
        $sa = $this->service->simpan($request->user(), $request->validated());
        $frekuensi = $this->service->hasilFrekuensiTerakhir();

        $pesan = 'SA '.$sa->nomor_sa.' berhasil disimpan dan dicatat pada audit log.';
        if ($frekuensi !== null && $frekuensi['dilewati'] === null) {
            $pesan .= ' Frekuensi kirim diperbarui untuk '.$frekuensi['berubah'].' pangkalan.';
        }

        return redirect()
            ->route('admin.sa.show', $sa)
            ->with('status', $pesan);
    }

    /** Detail SA + aksi tambah jumlah per tanggal. */
    public function show(SuratAlokasi $sa): View
    {
        $sa->load(['user', 'saHarian' => fn ($q) => $q->orderBy('tanggal')]);

        $terbagi = KuotaHarian::query()
            ->whereIn('id_sa_harian', $sa->saHarian->pluck('id_sa_harian'))
            ->selectRaw('id_sa_harian, SUM(kuota_tabung) as total')
            ->groupBy('id_sa_harian')
            ->pluck('total', 'id_sa_harian');

        $totalHarian = (int) $sa->saHarian->sum('jumlah_tabung');
        $totalDokumen = (int) $sa->total_alokasi;

        return view('admin.sa.show', [
            'sa' => $sa,
            'terbagi' => $terbagi,
            'totalHarian' => $totalHarian,
            'selisih' => $totalDokumen - $totalHarian,
            'maksHarian' => $this->maksHarian(),
        ]);
    }

    /** Tambah/ubah jumlah pada satu tanggal (alasan wajib, tercatat audit log). */
    public function updateHarian(UpdateSaHarianRequest $request, SaHarian $saHarian): RedirectResponse
    {
        try {
            $this->service->ubahJumlah(
                $request->user(),
                $saHarian,
                (int) $request->validated()['jumlah_tabung'],
                (string) $request->validated()['alasan']
            );
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['jumlah_tabung' => $e->getMessage()])
                ->withInput();
        }

        return redirect()
            ->route('admin.sa.show', ['sa' => $saHarian->id_sa])
            ->with('status', 'Jumlah SA tanggal '.$saHarian->tanggal->format('d.m.Y').' berhasil diperbarui.');
    }

    /**
     * Baris tabel untuk form input: tanggal dalam masa berlaku, Minggu dilewati.
     * Bila validasi gagal, isian lama (old) dipakai apa adanya.
     *
     * @return array<int, array{tanggal: string, hari: string, jumlah: int, keterangan: string}>
     */
    private function susunBarisForm(string $periodeAwal, string $periodeAkhir): array
    {
        $lamaTanggal = old('tanggal');
        $lamaJumlah = old('jumlah');
        $lamaKeterangan = old('keterangan');

        if (is_array($lamaTanggal) && $lamaTanggal !== []) {
            $baris = [];
            foreach (array_values($lamaTanggal) as $i => $tgl) {
                $tanggal = $this->tanggalDari($tgl);
                $jumlah = is_array($lamaJumlah) && array_key_exists($i, $lamaJumlah)
                    ? max(0, (int) $lamaJumlah[$i])
                    : 0;
                $keterangan = is_array($lamaKeterangan) && array_key_exists($i, $lamaKeterangan)
                    ? (string) $lamaKeterangan[$i]
                    : '';
                $baris[] = [
                    'tanggal' => $tanggal?->format('Y-m-d') ?? (string) $tgl,
                    'hari' => $tanggal !== null ? $this->namaHari($tanggal) : '-',
                    'jumlah' => $jumlah,
                    'keterangan' => $keterangan,
                ];
            }

            return $baris;
        }

        $awal = $this->tanggalDari($periodeAwal);
        $akhir = $this->tanggalDari($periodeAkhir);
        if ($awal === null || $akhir === null || $akhir < $awal) {
            return [];
        }

        if ($awal->diffInDays($akhir) + 1 > self::MAKS_HARI_FORM) {
            return [];
        }

        $baris = [];
        for ($hari = $awal->copy(); $hari <= $akhir; $hari->addDay()) {
            if ((int) $hari->dayOfWeek === Carbon::SUNDAY) {
                continue; // Minggu tidak dicantumkan pada SA
            }
            $baris[] = [
                'tanggal' => $hari->format('Y-m-d'),
                'hari' => $this->namaHari($hari),
                'jumlah' => 0,
                'keterangan' => '',
            ];
        }

        return $baris;
    }

    /** Batas atas jumlah tabung per tanggal (docs/03-aturan-bisnis.md bagian 1). */
    private function maksHarian(): int
    {
        return (int) config('kuota.maks_sa_harian', 20000);
    }

    private function tanggalDari(mixed $nilai): ?Carbon
    {
        if (! is_string($nilai) || ! Carbon::hasFormat($nilai, 'Y-m-d')) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $nilai)->startOfDay();
    }

    private function namaHari(Carbon $tanggal): string
    {
        return self::NAMA_HARI[(int) $tanggal->dayOfWeek];
    }
}
