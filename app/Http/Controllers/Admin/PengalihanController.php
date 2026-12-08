<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CekPengalihanRequest;
use App\Http\Requests\Admin\SimpanPengalihanRequest;
use App\Models\NotifikasiWa;
use App\Models\Pangkalan;
use App\Models\Pengalihan;
use App\Models\Realisasi;
use App\Services\Realisasi\PengalihanService;
use App\Services\Realisasi\RealisasiService;
use App\Services\WhatsApp\NotifikasiWaService;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Realisasi dan pengalihan sisa kuota (US-08, docs/07 bagian 08).
 */
class PengalihanController extends Controller
{
    public function __construct(
        private PengalihanService $service,
        private RealisasiService $realisasi,
        private NotifikasiWaService $notifikasi,
    ) {}

    public function index(Request $request): View
    {
        $opsiTanggal = $this->realisasi->tanggalTersedia();
        $inputTanggal = $request->query('tanggal');
        $tanggal = (is_string($inputTanggal) ? $this->tanggalValid($inputTanggal) : null)
            ?? $opsiTanggal->first()
            ?? now()->toDateString();

        if (! $opsiTanggal->contains($tanggal)) {
            $opsiTanggal = $opsiTanggal->prepend($tanggal)->values();
        }

        $tab = $request->query('tab') === 'realisasi' ? 'realisasi' : 'pengalihan';
        $daftarRealisasi = $this->realisasi->daftarTanggal($tanggal);
        $daftarSisa = $this->service->daftarSisa($tanggal);
        $daftarPengalihan = $this->service->daftarPengalihan($tanggal);
        $penerima = $this->service->pilihanPenerima();

        $sumberAwal = $daftarSisa->first(static fn (array $baris) => $baris['sisa_tersedia'] > 0)
            ?? $daftarSisa->first();
        $tujuanAwal = null;
        $jumlahAwal = 0;
        $cekAwal = null;

        if ($sumberAwal !== null && $sumberAwal['sisa_tersedia'] > 0) {
            $tujuanAwal = $penerima->first(
                static fn (Pangkalan $pangkalan) => (int) $pangkalan->id_pangkalan
                    !== (int) $sumberAwal['pangkalan']->id_pangkalan
            );
            $jumlahAwal = (int) $sumberAwal['sisa_tersedia'];

            if ($tujuanAwal !== null) {
                $cekAwal = $this->service->cekBatas(
                    $sumberAwal['pangkalan'],
                    $tujuanAwal,
                    $tanggal,
                    $jumlahAwal
                );
            }
        }

        $dataHalaman = [
            'cekUrl' => route('admin.pengalihan.cek'),
            'csrfToken' => csrf_token(),
            'batasHarian' => (int) config('kuota.batas_harian'),
            'batasBulanan' => (int) config('kuota.batas_bulanan'),
        ];

        $modeManual = $this->notifikasi->modeManual();

        return view('admin.pengalihan.index', compact(
            'opsiTanggal',
            'tanggal',
            'tab',
            'daftarRealisasi',
            'daftarSisa',
            'daftarPengalihan',
            'penerima',
            'sumberAwal',
            'tujuanAwal',
            'jumlahAwal',
            'cekAwal',
            'dataHalaman',
            'modeManual',
        ));
    }

    /**
     * Endpoint JSON cek batas penerima; tidak menyimpan data.
     */
    public function cek(CekPengalihanRequest $request): JsonResponse
    {
        $data = $request->validated();

        /** @var Realisasi $realisasi */
        $realisasi = Realisasi::query()
            ->with('jadwalRute.kuotaHarian.pangkalan')
            ->findOrFail((int) $data['id_realisasi']);

        /** @var Pangkalan $tujuan */
        $tujuan = Pangkalan::query()->findOrFail((int) $data['id_pangkalan_tujuan']);
        $asal = $realisasi->jadwalRute?->kuotaHarian?->pangkalan;
        $jumlah = (int) $data['jumlah'];
        $sisa = $this->service->sisaTersedia($realisasi);

        if ($asal === null) {
            return response()->json([
                'aman' => false,
                'melampaui' => true,
                'label' => 'Pangkalan asal realisasi tidak ditemukan.',
                'pesan' => 'Pangkalan asal realisasi tidak ditemukan.',
                'jumlah' => $jumlah,
                'sisa_tersedia' => $sisa,
            ]);
        }

        $hasil = $this->service->cekBatas(
            $asal,
            $tujuan,
            $realisasi->jadwalRute->tanggal->toDateString(),
            $jumlah
        );

        $hasil['sisa_tersedia'] = $sisa;

        if ($jumlah > $sisa) {
            $hasil['aman'] = false;
            $hasil['label'] = 'Jumlah pengalihan melebihi sisa yang tersedia ('.$sisa.' tabung).';
            $hasil['pesan'] = $hasil['label'];
        }

        return response()->json($hasil);
    }

    public function simpan(SimpanPengalihanRequest $request): RedirectResponse
    {
        $data = $request->validated();

        /** @var Realisasi $realisasi */
        $realisasi = Realisasi::query()
            ->with('jadwalRute')
            ->findOrFail((int) $data['id_realisasi']);

        /** @var Pangkalan $tujuan */
        $tujuan = Pangkalan::query()->findOrFail((int) $data['id_pangkalan_tujuan']);

        try {
            $pengalihan = $this->service->simpan(
                $request->user(),
                $realisasi,
                $tujuan,
                (int) $data['jumlah'],
                $data['keterangan'] ?? $data['alasan'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['jumlah' => $e->getMessage()])
                ->withInput();
        }

        $tanggal = $pengalihan->tanggal->toDateString();

        $pesan = 'Pengalihan '.$pengalihan->jumlah_dialihkan.' tabung ke '.
            $tujuan->kode_pangkalan.' tersimpan.';
        $pesan .= $this->notifikasi->modeManual()
            ? ' Notifikasi WhatsApp tambahan kuota siap dikirim manual.'
            : ' Notifikasi WhatsApp tambahan kuota diantrekan.';

        return redirect()
            ->route('admin.pengalihan.index', ['tanggal' => $tanggal])
            ->with('status', $pesan);
    }

    public function kirimUlang(Request $request, Pengalihan $pengalihan, NotifikasiWa $notif): RedirectResponse
    {
        if (
            (int) $notif->id_pengalihan !== (int) $pengalihan->id_pengalihan
            || $notif->jenis_notif !== 'tambahan_kuota'
        ) {
            abort(404);
        }

        try {
            $this->notifikasi->kirimUlang($request->user(), $notif);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['notifikasi' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.pengalihan.index', [
                'tanggal' => $pengalihan->tanggal->toDateString(),
            ])
            ->with('status', 'Notifikasi WhatsApp diantrekan ulang dan dicatat pada audit log.');
    }

    /**
     * Tandai notifikasi tambahan kuota sebagai sudah dikirim lewat WhatsApp.
     */
    public function tandaiTerkirim(Request $request, Pengalihan $pengalihan, NotifikasiWa $notif): RedirectResponse
    {
        if (
            (int) $notif->id_pengalihan !== (int) $pengalihan->id_pengalihan
            || $notif->jenis_notif !== 'tambahan_kuota'
        ) {
            abort(404);
        }

        if (! $this->notifikasi->modeManual()) {
            return back()->withErrors([
                'notifikasi' => 'Tandai terkirim hanya tersedia pada mode WhatsApp manual.',
            ]);
        }

        $this->notifikasi->tandaiTerkirim($request->user(), $notif);

        return redirect()
            ->route('admin.pengalihan.index', [
                'tanggal' => $pengalihan->tanggal->toDateString(),
                'tab' => 'pengalihan',
            ])
            ->with('status', 'Notifikasi tambahan kuota ditandai terkirim.');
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

        return Carbon::parse($parsed->format('Y-m-d'))->format('Y-m-d') === $parsed->format('Y-m-d')
            ? $parsed->format('Y-m-d')
            : null;
    }
}
