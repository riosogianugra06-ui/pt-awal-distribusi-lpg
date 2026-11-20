<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pemilik\PenggunaRequest;
use App\Models\User;
use App\Services\Pengguna\PenggunaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PenggunaController extends Controller
{
    public function __construct(private PenggunaService $service)
    {
    }

    public function index(Request $request): View
    {
        $pengguna = User::whereIn('role', ['admin', 'pemilik'])->orderBy('role')->orderBy('nama')->paginate(25)->withQueryString();

        return view('pemilik.pengguna.index', compact('pengguna'));
    }

    public function create(): View
    {
        return view('pemilik.pengguna.create');
    }

    public function store(PenggunaRequest $request): RedirectResponse
    {
        $result = $this->service->buatAdmin($request->user(), $request->validated());

        return redirect()->route('pemilik.pengguna.index')->with('status', 'Akun admin berhasil dibuat.')
            ->with('password_sementara', $result['password_sementara']);
    }

    public function aktifkan(Request $request, User $pengguna): RedirectResponse
    {
        $this->pastikanAkunAdmin($pengguna);

        $this->service->ubahStatus($request->user(), $pengguna, 'aktif', $request->input('alasan'));

        return redirect()->route('pemilik.pengguna.index')->with('status', 'Akun diaktifkan.');
    }

    public function nonaktifkan(Request $request, User $pengguna): RedirectResponse
    {
        if ((int) $request->user()->id_user === (int) $pengguna->id_user) {
            abort(403, 'Anda tidak dapat menonaktifkan akun sendiri.');
        }

        $this->pastikanAkunAdmin($pengguna);

        $this->service->ubahStatus($request->user(), $pengguna, 'nonaktif', $request->input('alasan'));

        return redirect()->route('pemilik.pengguna.index')->with('status', 'Akun dinonaktifkan.');
    }

    public function reset(Request $request, User $pengguna): RedirectResponse
    {
        $this->pastikanAkunAdmin($pengguna);

        $pass = $this->service->resetKataSandi($request->user(), $pengguna, $request->input('alasan'));

        return redirect()->route('pemilik.pengguna.index')->with('status', 'Kata sandi berhasil direset.')
            ->with('password_sementara', $pass);
    }

    /**
     * Menu Pengguna hanya mengelola akun admin. Akun pemilik lain dan supir
     * (dikelola admin di Data Master) diperlakukan seolah tidak ada, agar
     * pemilik tidak bisa mereset sandi atau menonaktifkan akun di luar menu ini.
     */
    private function pastikanAkunAdmin(User $pengguna): void
    {
        if ($pengguna->role !== 'admin') {
            abort(404);
        }
    }
}
