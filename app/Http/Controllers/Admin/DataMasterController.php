<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ArmadaRequest;
use App\Http\Requests\Admin\PangkalanRequest;
use App\Http\Requests\Admin\SupirRequest;
use App\Models\Armada;
use App\Models\Pangkalan;
use App\Models\User;
use App\Services\Master\DataMasterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DataMasterController extends Controller
{
    public function __construct(private DataMasterService $service)
    {
    }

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

        return view('admin.pangkalan.index', compact('tab', 'pangkalan', 'areas', 'supir', 'armada'));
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
        $this->service->nonaktifkanPangkalan($request->user(), $pangkalan, $request->input('alasan'));

        return redirect()->route('admin.pangkalan.index', ['tab' => 'pangkalan'])->with('status', 'Data pangkalan dinonaktifkan/dihapus sesuai riwayat.');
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
}
