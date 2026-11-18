<?php

namespace App\Services\Realisasi;

use App\Models\JadwalRute;
use App\Models\Realisasi;
use App\Models\User;
use App\Notifications\SisaKuotaTersedia;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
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
            new SisaKuotaTersedia($kodePangkalan, $sisa, (int) $jadwal->id_jadwal)
        );
    }
}
