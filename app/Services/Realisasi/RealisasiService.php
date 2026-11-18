<?php

namespace App\Services\Realisasi;

use App\Models\JadwalRute;
use App\Models\Realisasi;
use App\Models\User;
use App\Notifications\SisaKuotaTersedia;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Konfirmasi realisasi supir (R7, docs/03-aturan-bisnis.md bagian 5).
 *
 * Semua pemeriksaan bisnis diulang di server. Baris jadwal dikunci agar dua
 * permintaan bersamaan tidak dapat membuat dua realisasi untuk jadwal yang sama.
 */
class RealisasiService
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function konfirmasi(User $supir, JadwalRute $jadwal, bool $ttdSuratJalan, int $tabungTerkirim): Realisasi
    {
        $hasil = DB::transaction(function () use ($supir, $jadwal, $ttdSuratJalan, $tabungTerkirim) {
            /** @var JadwalRute $terkunci */
            $terkunci = JadwalRute::query()
                ->whereKey($jadwal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $terkunci->load(['armada', 'kuotaHarian.pangkalan', 'realisasi']);

            if ((int) ($terkunci->armada?->id_supir ?? 0) !== (int) $supir->id_user) {
                throw new AuthorizationException('Jadwal ini bukan milik Anda.');
            }

            if (! $terkunci->tanggal->isToday()) {
                throw new AuthorizationException('Jadwal hanya dapat dikonfirmasi pada hari jadwal.');
            }

            if (! $ttdSuratJalan) {
                throw new InvalidArgumentException('Tanda tangan surat jalan wajib dikonfirmasi.');
            }

            if ($tabungTerkirim < 0) {
                throw new InvalidArgumentException('Tabung terkirim tidak boleh kurang dari 0.');
            }

            if ($terkunci->realisasi !== null) {
                throw new InvalidArgumentException('Jadwal ini sudah dikonfirmasi dan tidak dapat dikonfirmasi ulang.');
            }

            $kuota = (int) ($terkunci->kuotaHarian?->kuota_tabung ?? 0);

            if ($tabungTerkirim > $kuota) {
                throw new InvalidArgumentException('Tabung terkirim tidak boleh melebihi kuota terjadwal.');
            }

            $sisa = $kuota - $tabungTerkirim;
            $waktu = Carbon::now()->startOfSecond();

            $realisasi = Realisasi::create([
                'id_jadwal' => $terkunci->id_jadwal,
                'tabung_terkirim' => $tabungTerkirim,
                'sisa_kuota' => $sisa,
                'ttd_surat_jalan' => true,
                'waktu_konfirmasi' => $waktu,
                'id_user' => $supir->id_user,
                'status' => 'dikonfirmasi',
            ]);

            $this->auditLogger->catat(
                $supir,
                'realisasi',
                (int) $realisasi->id_realisasi,
                'tambah',
                null,
                [
                    'id_jadwal' => (int) $terkunci->id_jadwal,
                    'tabung_terkirim' => $tabungTerkirim,
                    'sisa_kuota' => $sisa,
                    'ttd_surat_jalan' => true,
                    'waktu_konfirmasi' => $waktu->format('Y-m-d H:i:s'),
                    'id_user' => (int) $supir->id_user,
                    'status' => 'dikonfirmasi',
                ],
                'Konfirmasi realisasi oleh supir'
            );

            return ['realisasi' => $realisasi, 'jadwal' => $terkunci];
        });

        $this->kirimNotifikasiSisa($hasil['realisasi'], $hasil['jadwal']);

        return $hasil['realisasi'];
    }

    /**
     * Tanggal yang sudah memiliki realisasi, terbaru lebih dulu.
     *
     * @return Collection<int, string>
     */
    public function tanggalTersedia(): Collection
    {
        return JadwalRute::query()
            ->whereHas('realisasi')
            ->selectRaw('DATE(tanggal) as tanggal')
            ->distinct()
            ->orderByDesc('tanggal')
            ->pluck('tanggal')
            ->map(static fn ($tanggal) => Carbon::parse((string) $tanggal)->toDateString())
            ->unique()
            ->values();
    }

    /**
     * Daftar realisasi pada satu tanggal untuk halaman admin.
     *
     * @return Collection<int, Realisasi>
     */
    public function daftarTanggal(string $tanggal): Collection
    {
        $tgl = Carbon::parse($tanggal)->toDateString();

        return Realisasi::query()
            ->with([
                'jadwalRute.kuotaHarian.pangkalan',
                'jadwalRute.armada.supir',
                'pengalihan',
            ])
            ->whereHas('jadwalRute', static fn ($query) => $query->whereDate('tanggal', $tgl))
            ->get()
            ->sortBy(static fn (Realisasi $realisasi) => (string) (
                $realisasi->jadwalRute?->kuotaHarian?->pangkalan?->kode_pangkalan ?? ''
            ))
            ->values();
    }

    /**
     * Koreksi jumlah terkirim oleh admin (US-08, docs/03 bagian 5).
     *
     * Sisa dihitung ulang dan tidak boleh lebih kecil dari jumlah yang sudah
     * dialihkan. Semua perubahan dicatat pada audit log dalam transaksi yang
     * sama.
     *
     * @throws InvalidArgumentException
     */
    public function koreksi(User $admin, Realisasi $realisasi, int $tabungTerkirim, string $alasan): Realisasi
    {
        return DB::transaction(function () use ($admin, $realisasi, $tabungTerkirim, $alasan) {
            /** @var Realisasi $terkunci */
            $terkunci = Realisasi::query()
                ->whereKey($realisasi->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $terkunci->load(['jadwalRute.kuotaHarian.pangkalan', 'pengalihan']);

            $alasan = trim($alasan);
            if ($alasan === '') {
                throw new InvalidArgumentException('Alasan koreksi wajib diisi.');
            }

            if ($tabungTerkirim < 0) {
                throw new InvalidArgumentException('Tabung terkirim tidak boleh kurang dari 0.');
            }

            $kuota = (int) ($terkunci->jadwalRute?->kuotaHarian?->kuota_tabung ?? 0);

            if ($tabungTerkirim > $kuota) {
                throw new InvalidArgumentException('Tabung terkirim tidak boleh melebihi kuota terjadwal.');
            }

            $sisa = $kuota - $tabungTerkirim;
            $sudahDialihkan = (int) $terkunci->pengalihan()->sum('jumlah_dialihkan');

            if ($sisa < $sudahDialihkan) {
                throw new InvalidArgumentException(
                    'Sisa kuota tidak boleh lebih kecil dari '.$sudahDialihkan.
                    ' tabung yang sudah dialihkan.'
                );
            }

            $lama = [
                'id_jadwal' => (int) $terkunci->id_jadwal,
                'tabung_terkirim' => (int) $terkunci->tabung_terkirim,
                'sisa_kuota' => (int) $terkunci->sisa_kuota,
                'id_user' => (int) $terkunci->id_user,
                'status' => (string) $terkunci->status,
            ];

            $terkunci->forceFill([
                'tabung_terkirim' => $tabungTerkirim,
                'sisa_kuota' => $sisa,
                'id_user' => $admin->id_user,
                'status' => 'dikoreksi',
            ])->save();

            $baru = [
                'id_jadwal' => (int) $terkunci->id_jadwal,
                'tabung_terkirim' => $tabungTerkirim,
                'sisa_kuota' => $sisa,
                'id_user' => (int) $admin->id_user,
                'status' => 'dikoreksi',
            ];

            $this->auditLogger->catat(
                $admin,
                'realisasi',
                (int) $terkunci->id_realisasi,
                'ubah',
                $lama,
                $baru,
                $alasan
            );

            return $terkunci->fresh([
                'jadwalRute.kuotaHarian.pangkalan',
                'jadwalRute.armada.supir',
                'pengalihan',
            ]);
        });
    }

    private function kirimNotifikasiSisa(Realisasi $realisasi, JadwalRute $jadwal): void
    {
        $sisa = (int) $realisasi->sisa_kuota;

        if ($sisa <= 0) {
            return;
        }

        $kodePangkalan = (string) ($jadwal->kuotaHarian?->pangkalan?->kode_pangkalan ?? '');

        if ($kodePangkalan === '') {
            return;
        }

        $adminAktif = User::query()
            ->where('role', 'admin')
            ->where('status', 'aktif')
            ->get();

        if ($adminAktif->isEmpty()) {
            return;
        }

        Notification::send(
            $adminAktif,
            new SisaKuotaTersedia(
                $kodePangkalan,
                $sisa,
                (int) $jadwal->id_jadwal,
                $jadwal->tanggal->toDateString()
            )
        );
    }
}
