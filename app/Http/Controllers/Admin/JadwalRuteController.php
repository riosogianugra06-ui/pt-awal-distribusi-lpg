<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\JadwalManualRequest;
use App\Http\Requests\Admin\JadwalRuteRequest;
use App\Models\Armada;
use App\Models\JadwalRute;
use App\Services\Jadwal\JadwalRuteService;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Penjadwalan rute harian (US-05, docs/07-antarmuka.md bagian 06).
 *
 * Pengiriman WhatsApp belum diaktifkan pada langkah ini; halaman hanya
 * menampilkan status notifikasi yang sudah ada.
 */
class JadwalRuteController extends Controller
{
    public function __construct(private JadwalRuteService $service) {}

    public function index(Request $request, ?string $tanggal = null): View
    {
        $opsiTanggal = $this->service->tanggalTersedia();
        $inputTanggal = $tanggal ?? $request->query('tanggal');
        $tanggal = (is_string($inputTanggal) ? $this->tanggalValid($inputTanggal) : null)
            ?? $opsiTanggal->first()
            ?? now()->toDateString();

        if (! $opsiTanggal->contains($tanggal)) {
            $opsiTanggal = $opsiTanggal->prepend($tanggal)->values();
        }

        $daftarArmada = Armada::query()
            ->with('supir')
            ->where('status', 'aktif')
            ->orderBy('nama_armada')
            ->get();

        $idArmada = (int) $request->query('armada', 0);
        $pilihanArmada = $idArmada > 0
            ? $daftarArmada->firstWhere('id_armada', $idArmada)
            : null;
        $pilihanArmada ??= $daftarArmada->first();

        $rute = $pilihanArmada === null
            ? collect()
            : $this->service->rute($tanggal, (int) $pilihanArmada->id_armada);

        $belumTerjadwal = $this->service
            ->belumTerjadwal($tanggal)
            ->groupBy(static fn ($kuota) => (string) ($kuota->pangkalan?->area ?? ''));

        return view('admin.jadwal.index', compact(
            'opsiTanggal',
            'tanggal',
            'daftarArmada',
            'pilihanArmada',
            'rute',
            'belumTerjadwal'
        ));
    }

    public function simpan(JadwalRuteRequest $request, string $tanggal): RedirectResponse
    {
        $tgl = $this->tanggalValid($tanggal);

        if ($tgl === null) {
            abort(404);
        }

        $data = $request->validated();

        try {
            $ringkasan = $this->service->simpan(
                $request->user(),
                $tgl,
                (int) $data['id_armada'],
                array_key_exists('kuota', $data)
                    ? array_map('intval', $data['kuota'] ?? [])
                    : null,
                array_map('intval', $data['tambah'] ?? [])
            );
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['jadwal' => $e->getMessage()])
                ->withInput();
        }

        $pesan = 'Urutan rute tersimpan';
        if ($ringkasan['ubah'] > 0) {
            $pesan .= ': '.$ringkasan['ubah'].' urutan diperbarui';
        }
        $pesan .= '. Perubahan dicatat pada audit log.';

        return redirect()
            ->route('admin.jadwal.index', [
                'tanggal' => $tgl,
                'armada' => $data['id_armada'],
            ])
            ->with('status', $pesan);
    }

    /**
     * Tugaskan kuota yang belum terjadwal ke armada aktif pilihan admin.
     */
    public function manual(JadwalManualRequest $request, string $tanggal): RedirectResponse
    {
        $tgl = $this->tanggalValid($tanggal);

        if ($tgl === null) {
            abort(404);
        }

        $data = $request->validated();

        try {
            $jadwal = $this->service->tugaskanManual(
                $request->user(),
                $tgl,
                (int) $data['id_kuota'],
                (int) $data['id_armada']
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['jadwal' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('admin.jadwal.index', [
                'tanggal' => $tgl,
                'armada' => $jadwal->id_armada,
            ])
            ->with('status', 'Kuota berhasil ditugaskan ke armada dan dicatat pada audit log.');
    }

    public function hapus(Request $request, string $tanggal, JadwalRute $jadwal): RedirectResponse
    {
        $tgl = $this->tanggalValid($tanggal);

        if ($tgl === null || $jadwal->tanggal->toDateString() !== $tgl) {
            abort(404);
        }

        try {
            $ringkasan = $this->service->hapus($request->user(), (int) $jadwal->id_jadwal);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['jadwal' => $e->getMessage()]);
        }

        $pesan = 'Jadwal dihapus dari rute';
        if ($ringkasan['dirapikan'] > 0) {
            $pesan .= ', '.$ringkasan['dirapikan'].' urutan dirapikan';
        }
        $pesan .= '. Kuota kembali tersedia dan perubahan dicatat pada audit log.';

        return redirect()
            ->route('admin.jadwal.index', [
                'tanggal' => $tgl,
                'armada' => $jadwal->id_armada,
            ])
            ->with('status', $pesan);
    }

    private function tanggalValid(?string $tanggal): ?string
    {
        if ($tanggal === null || $tanggal === '') {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);

        if ($parsed === false || $parsed->format('Y-m-d') !== $tanggal) {
            return null;
        }

        // Pastikan tanggal benar-benar ada (mis. 2026-02-31 ditolak).
        return Carbon::parse($parsed->format('Y-m-d'))->format('Y-m-d') === $parsed->format('Y-m-d')
            ? $parsed->format('Y-m-d')
            : null;
    }
}
