<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ArmadaRequest;
use App\Http\Requests\Admin\PangkalanRequest;
use App\Http\Requests\Admin\SupirRequest;
use App\Models\Armada;
use App\Models\IndeksBulanan;
use App\Models\Pangkalan;
use App\Models\PengambilanHistoris;
use App\Models\User;
use App\Services\Kuota\IndeksBulananService;
use App\Services\Master\DataMasterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataMasterController extends Controller
{
    public function __construct(
        private DataMasterService $service,
        private IndeksBulananService $indeksBulanan,
    ) {}

    public function index(Request $request): View
    {
        $tab = $request->query('tab', 'pangkalan');

        $pangkalanQuery = Pangkalan::query();
        if ($request->filled('q')) {
            $q = $request->input('q');
            $pangkalanQuery->where(function ($query) use ($q) {
                $query->where('kode_pangkalan', 'like', "%{$q}%")
                    ->orWhere('nama_pangkalan', 'like', "%{$q}%");
            });
        }
        if ($request->filled('area')) {
            $pangkalanQuery->where('area', $request->input('area'));
        }
        $pangkalan = $pangkalanQuery->orderBy('kode_pangkalan')->paginate(25)->withQueryString();
        $areas = Pangkalan::select('area')->distinct()->orderBy('area')->pluck('area');

        $supir = User::where('role', 'supir')->orderBy('nama')->get();
        $armada = Armada::with('supir')->orderBy('nama_armada')->get();

        $bulanPengambilan = $this->bulanHistoris($request->query('bulan'));
        $pangkalanAktif = Pangkalan::query()
            ->where('status', 'aktif')
            ->orderBy('kode_pangkalan')
            ->get();
        $pengambilanHistoris = PengambilanHistoris::query()
            ->whereDate('bulan', $bulanPengambilan.'-01')
            ->pluck('jumlah_tabung', 'id_pangkalan');

        // Indeks terbaru untuk tabel dan form read-only. Satu query untuk
        // seluruh pangkalan, bukan query di dalam loop.
        $indeksPangkalan = IndeksBulanan::query()
            ->orderByDesc('bulan')
            ->orderByDesc('id')
            ->get()
            ->unique('id_pangkalan')
            ->keyBy('id_pangkalan');

        return view('admin.pangkalan.index', compact(
            'tab',
            'pangkalan',
            'areas',
            'supir',
            'armada',
            'pangkalanAktif',
            'pengambilanHistoris',
            'bulanPengambilan',
            'indeksPangkalan',
        ));
    }

    public function storePangkalan(PangkalanRequest $request): RedirectResponse
    {
        try {
            $this->service->simpanPangkalan($request->user(), $request->validated());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['alasan' => $e->getMessage()])->withInput();
        }

        return redirect()->route('admin.pangkalan.index', ['tab' => 'pangkalan'])->with('status', 'Data pangkalan berhasil disimpan.');
    }

    public function updatePangkalan(PangkalanRequest $request, Pangkalan $pangkalan): RedirectResponse
    {
        try {
            $this->service->simpanPangkalan($request->user(), $request->validated(), $pangkalan);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['alasan' => $e->getMessage()])->withInput();
        }

        return redirect()->route('admin.pangkalan.index', ['tab' => 'pangkalan'])->with('status', 'Data pangkalan berhasil diperbarui.');
    }

    public function destroyPangkalan(Request $request, Pangkalan $pangkalan): RedirectResponse
    {
        $this->service->hapusPangkalan($request->user(), $pangkalan, $request->input('alasan'));

        return redirect()->route('admin.pangkalan.index', ['tab' => 'pangkalan'])->with('status', 'Data pangkalan beserta seluruh riwayatnya berhasil dihapus.');
    }

    public function storeSupir(SupirRequest $request): RedirectResponse
    {
        $this->service->simpanSupir($request->user(), $request->validated());

        return redirect()->route('admin.pangkalan.index', ['tab' => 'supir'])->with('status', 'Data supir berhasil disimpan.');
    }

    public function updateSupir(SupirRequest $request, User $supir): RedirectResponse
    {
        $this->pastikanAkunSupir($supir);
        $this->service->simpanSupir($request->user(), $request->validated(), $supir);

        return redirect()->route('admin.pangkalan.index', ['tab' => 'supir'])->with('status', 'Data supir berhasil diperbarui.');
    }

    public function destroySupir(Request $request, User $supir): RedirectResponse
    {
        $this->pastikanAkunSupir($supir);
        $this->service->nonaktifkanSupir($request->user(), $supir, $request->input('alasan'));

        return redirect()->route('admin.pangkalan.index', ['tab' => 'supir'])->with('status', 'Data supir dinonaktifkan/dihapus sesuai riwayat.');
    }

    /**
     * Endpoint data master supir hanya boleh menyentuh akun berperan supir.
     * Akun admin/pemilik yang tidak sengaja tertangkap route binding diperlakukan
     * seolah tidak ada agar tidak bisa diubah atau dinonaktifkan dari sini.
     */
    private function pastikanAkunSupir(User $supir): void
    {
        if ($supir->role !== 'supir') {
            abort(404);
        }
    }

    public function storeArmada(ArmadaRequest $request): RedirectResponse
    {
        $this->service->simpanArmada($request->user(), $request->validated());

        return redirect()->route('admin.pangkalan.index', ['tab' => 'armada'])->with('status', 'Data armada berhasil disimpan.');
    }

    public function updateArmada(ArmadaRequest $request, Armada $armada): RedirectResponse
    {
        $this->service->simpanArmada($request->user(), $request->validated(), $armada);

        return redirect()->route('admin.pangkalan.index', ['tab' => 'armada'])->with('status', 'Data armada berhasil diperbarui.');
    }

    public function destroyArmada(Request $request, Armada $armada): RedirectResponse
    {
        $this->service->nonaktifkanArmada($request->user(), $armada, $request->input('alasan'));

        return redirect()->route('admin.pangkalan.index', ['tab' => 'armada'])->with('status', 'Data armada dinonaktifkan/dihapus sesuai riwayat.');
    }

    /**
     * Simpan pengambilan historis satu bulan untuk semua pangkalan aktif.
     * Form mengirim semua pangkalan aktif; nilai kosong dianggap 0.
     */
    public function storePengambilan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulan' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'jumlah' => ['required', 'array'],
            'jumlah.*' => ['nullable', 'integer', 'min:0'],
        ], [
            'bulan.required' => 'Bulan pengambilan wajib dipilih.',
            'bulan.regex' => 'Format bulan harus YYYY-MM.',
            'jumlah.required' => 'Data jumlah tabung wajib dikirim.',
            'jumlah.*.integer' => 'Jumlah tabung harus bilangan bulat minimal 0.',
            'jumlah.*.min' => 'Jumlah tabung tidak boleh negatif.',
        ]);

        $jumlah = [];
        foreach (Pangkalan::query()->where('status', 'aktif')->pluck('id_pangkalan') as $id) {
            $id = (int) $id;
            $nilai = $data['jumlah'][$id] ?? $data['jumlah'][(string) $id] ?? 0;
            $jumlah[$id] = $nilai === null || $nilai === '' ? 0 : $nilai;
        }

        try {
            $hasil = $this->indeksBulanan->simpanPengambilan(
                $request->user(),
                (string) $data['bulan'],
                $jumlah
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['pengambilan' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('admin.pangkalan.index', ['tab' => 'pengambilan', 'bulan' => $data['bulan']])
            ->with('status', 'Pengambilan awal '.$data['bulan'].' disimpan ('.$hasil['jumlah'].' pangkalan). Klik “Hitung indeks bulan ini” untuk memperbarui indeks.')
            ->with('pengambilan_tersimpan', true);
    }

    /**
     * Impor CSV pengambilan historis. Semua baris divalidasi dahulu dan
     * disimpan all-or-nothing.
     */
    public function unggahPengambilanCsv(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulan' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'csv' => ['required', 'file', 'max:1024'],
        ], [
            'bulan.required' => 'Bulan pengambilan wajib dipilih.',
            'bulan.regex' => 'Format bulan harus YYYY-MM.',
            'csv.required' => 'Berkas CSV wajib dipilih.',
            'csv.file' => 'Berkas CSV tidak valid.',
            'csv.max' => 'Ukuran berkas CSV maksimal 1 MB.',
        ]);

        try {
            $hasil = $this->indeksBulanan->imporCsvPengambilan(
                $request->user(),
                (string) $request->file('csv')->getRealPath()
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['csv' => $e->getMessage()])->withInput();
        }

        if ($hasil['errors'] !== []) {
            return back()
                ->with('csv_errors', $hasil['errors'])
                ->withErrors(['csv' => 'CSV belum disimpan. Perbaiki baris yang ditandai lalu unggah ulang.'])
                ->withInput();
        }

        return redirect()
            ->route('admin.pangkalan.index', ['tab' => 'pengambilan', 'bulan' => $data['bulan']])
            ->with('status', 'CSV pengambilan disimpan ('.$hasil['jumlah'].' baris). Klik “Hitung indeks bulan ini” untuk memperbarui indeks.')
            ->with('pengambilan_tersimpan', true);
    }

    /**
     * Unduh template CSV berisi semua kode pangkalan aktif.
     */
    public function templatePengambilan(Request $request): StreamedResponse
    {
        $bulan = $this->bulanHistoris($request->query('bulan'));
        $daftar = Pangkalan::query()
            ->where('status', 'aktif')
            ->orderBy('kode_pangkalan')
            ->get();

        return response()->streamDownload(function () use ($daftar, $bulan): void {
            $keluaran = fopen('php://output', 'wb');
            if ($keluaran === false) {
                return;
            }

            fwrite($keluaran, "\xEF\xBB\xBF");
            fputcsv($keluaran, ['kode_pangkalan', 'bulan', 'jumlah_tabung'], ';');
            foreach ($daftar as $pangkalan) {
                fputcsv($keluaran, [$pangkalan->kode_pangkalan, $bulan, ''], ';');
            }
            fclose($keluaran);
        }, 'template-pengambilan-'.$bulan.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Hitung ulang indeks bulan berjalan setelah pengambilan historis diisi.
     * Memakai aktor admin yang sedang login; proses simpan tetap di service.
     */
    public function hitungIndeks(Request $request): RedirectResponse
    {
        $bulan = now()->format('Y-m');

        try {
            $hasil = $this->indeksBulanan->hitung($bulan, $request->user(), true);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['indeks' => $e->getMessage()]);
        }

        $pesan = $hasil['dilewati']
            ? $hasil['pesan']
            : 'Indeks '.$bulan.' dihitung: '.$hasil['berubah'].' indeks berubah, '.$hasil['tanpa_data'].' pangkalan tanpa data.';

        return redirect()
            ->route('admin.pangkalan.index', ['tab' => 'pengambilan', 'bulan' => now()->subMonthNoOverflow()->format('Y-m')])
            ->with('status', $pesan);
    }

    /**
     * Bulan valid untuk tab Pengambilan Awal. Bulan berjalan/masa depan
     * dialihkan ke bulan sebelumnya agar form tidak membuka periode terlarang.
     */
    private function bulanHistoris(?string $bulan): string
    {
        if (is_string($bulan) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
            $pilihan = Carbon::createFromFormat('!Y-m-d', $bulan.'-01');
            if ($pilihan !== false && $pilihan->format('Y-m') === $bulan
                && $pilihan->lessThan(now()->startOfMonth())) {
                return $bulan;
            }
        }

        return now()->subMonthNoOverflow()->format('Y-m');
    }
}
