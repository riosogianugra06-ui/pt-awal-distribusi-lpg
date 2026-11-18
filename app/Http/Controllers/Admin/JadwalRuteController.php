<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\JadwalManualRequest;
use App\Http\Requests\Admin\JadwalRuteRequest;
use App\Http\Requests\Admin\KirimNotifikasiRequest;
use App\Models\Armada;
use App\Models\JadwalRute;
use App\Models\NotifikasiWa;
use App\Services\Jadwal\JadwalRuteService;
use App\Services\WhatsApp\NotifikasiWaService;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Penjadwalan rute harian (US-05, docs/07-antarmuka.md bagian 06).
 *
 * Rute dibentuk otomatis dari pembagian kuota. Pengiriman WhatsApp dilakukan
 * lewat queue dengan membuat baris notifikasi_wa terlebih dahulu.
 */
class JadwalRuteController extends Controller
{
    public function __construct(
        private JadwalRuteService $service,
        private NotifikasiWaService $notifikasi,
    ) {}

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

        $infoNotifikasi = $rute->mapWithKeys(function (JadwalRute $jadwal) {
            /** @var NotifikasiWa|null $notif */
            $notif = $jadwal->notifikasiWa->first();

            return [
                (int) $jadwal->id_jadwal => [
                    'notif' => $notif,
                    'kuota_berubah' => $this->notifikasi->kuotaBerubahSetelah($jadwal, $notif),
                ],
            ];
        })->all();

        $dataHalaman = [
            'statusUrl' => $pilihanArmada === null
                ? null
                : route('admin.jadwal.status', [
                    'tanggal' => $tanggal,
                    'armada' => $pilihanArmada->id_armada,
                ]),
            'adaMenunggu' => $rute->contains(
                static fn (JadwalRute $jadwal) => $jadwal->notifikasiWa->first()?->status_kirim === 'menunggu'
            ),
        ];

        return view('admin.jadwal.index', compact(
            'opsiTanggal',
            'tanggal',
            'daftarArmada',
            'pilihanArmada',
            'rute',
            'belumTerjadwal',
            'infoNotifikasi',
            'dataHalaman',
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

    /**
     * Kirim notifikasi WhatsApp untuk satu armada pada satu tanggal.
     */
    public function kirim(KirimNotifikasiRequest $request, string $tanggal): RedirectResponse
    {
        $tgl = $this->tanggalValid($tanggal);

        if ($tgl === null) {
            abort(404);
        }

        $data = $request->validated();
        $hasil = $this->notifikasi->kirim(
            $request->user(),
            $tgl,
            (int) $data['id_armada']
        );

        return redirect()
            ->route('admin.jadwal.index', [
                'tanggal' => $tgl,
                'armada' => $data['id_armada'],
            ])
            ->with('status', $this->pesanKirim($hasil));
    }

    /**
     * Kirim notifikasi WhatsApp untuk semua armada pada satu tanggal.
     */
    public function kirimSemua(Request $request, string $tanggal): RedirectResponse
    {
        $tgl = $this->tanggalValid($tanggal);

        if ($tgl === null) {
            abort(404);
        }

        $hasil = $this->notifikasi->kirimSemua($request->user(), $tgl);

        return redirect()
            ->route('admin.jadwal.index', ['tanggal' => $tgl])
            ->with('status', $this->pesanKirim($hasil));
    }

    /**
     * Kirim ulang satu notifikasi yang berstatus gagal.
     */
    public function kirimUlang(Request $request, string $tanggal, NotifikasiWa $notif): RedirectResponse
    {
        $tgl = $this->tanggalValid($tanggal);
        $jadwal = $notif->jadwalRute;

        if ($tgl === null || $jadwal === null || $jadwal->tanggal->toDateString() !== $tgl) {
            abort(404);
        }

        try {
            $this->notifikasi->kirimUlang($request->user(), $notif);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['jadwal' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.jadwal.index', [
                'tanggal' => $tgl,
                'armada' => $jadwal->id_armada,
            ])
            ->with('status', 'Notifikasi WhatsApp diantrekan ulang dan dicatat pada audit log.');
    }

    /**
     * Endpoint JSON untuk polling status notifikasi tiap 10 detik.
     */
    public function status(Request $request, string $tanggal): JsonResponse
    {
        $tgl = $this->tanggalValid($tanggal);

        if ($tgl === null) {
            abort(404);
        }

        $idArmada = (int) $request->query('armada', 0);

        return response()->json([
            'tanggal' => $tgl,
            'data' => $this->notifikasi->statusTanggal($tgl, $idArmada > 0 ? $idArmada : null),
        ]);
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

    /**
     * @param  array{jumlah: int, dilewati: int, peringatan: array<int, string>}  $hasil
     */
    private function pesanKirim(array $hasil): string
    {
        $pesan = 'Notifikasi WhatsApp diantrekan untuk '.$hasil['jumlah'].' jadwal';

        if ($hasil['dilewati'] > 0) {
            $pesan .= '; '.$hasil['dilewati'].' dilewati karena sudah terkirim atau sedang menunggu';
        }

        $pesan .= '.';

        if ($hasil['peringatan'] !== []) {
            $pesan .= ' '.implode(' ', $hasil['peringatan']);
        }

        return $pesan;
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
