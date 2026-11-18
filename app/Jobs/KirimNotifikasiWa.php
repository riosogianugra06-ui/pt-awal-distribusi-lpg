<?php

namespace App\Jobs;

use App\Models\NotifikasiWa;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

/**
 * Mengirim satu baris notifikasi_wa lewat gateway WhatsApp.
 *
 * Kegagalan jaringan/timeout dilempar agar queue mencoba ulang sesuai
 * $tries/backoff. Kegagalan permanen dari gateway langsung ditandai `gagal`
 * tanpa retry.
 */
class KirimNotifikasiWa implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    public function __construct(public int $idNotif) {}

    public function handle(WhatsAppGateway $gateway): void
    {
        $notif = NotifikasiWa::query()->find($this->idNotif);

        // Baris bisa sudah terkirim/dihapus oleh proses lain; jangan kirim ganda.
        if ($notif === null || $notif->status_kirim !== 'menunggu') {
            return;
        }

        $notif->forceFill([
            'percobaan' => (int) $notif->percobaan + 1,
        ])->save();

        $hasil = $gateway->kirim((string) $notif->nomor_tujuan, (string) $notif->pesan);

        if ($hasil->berhasil) {
            $notif->forceFill([
                'status_kirim' => 'terkirim',
                'waktu_kirim' => now(),
                'id_pesan_gateway' => $hasil->idPesan === null
                    ? null
                    : mb_substr($hasil->idPesan, 0, 50),
                'respons_gateway' => $this->ringkas($hasil->responsRingkas),
            ])->save();

            return;
        }

        $notif->forceFill([
            'respons_gateway' => $this->ringkas($hasil->responsRingkas ?? $hasil->alasan),
        ])->save();

        if ($this->gagalPermanen((string) $hasil->alasan)) {
            $notif->forceFill([
                'status_kirim' => 'gagal',
                'waktu_kirim' => now(),
            ])->save();

            return;
        }

        throw new RuntimeException(
            'Pengiriman WhatsApp gagal sementara: '.($hasil->alasan ?? 'tanpa alasan')
        );
    }

    /**
     * Dipanggil queue setelah semua percobaan habis.
     */
    public function failed(?Throwable $exception): void
    {
        $notif = NotifikasiWa::query()->find($this->idNotif);

        if ($notif === null || $notif->status_kirim === 'terkirim') {
            return;
        }

        $notif->forceFill([
            'status_kirim' => 'gagal',
            'waktu_kirim' => now(),
            'respons_gateway' => $this->ringkas(
                $exception?->getMessage() ?? 'Percobaan pengiriman habis.'
            ),
        ])->save();
    }

    private function gagalPermanen(string $alasan): bool
    {
        $alasan = strtolower(trim($alasan));

        foreach (['target invalid', 'token invalid', 'insufficient quota'] as $permanen) {
            if (str_contains($alasan, $permanen)) {
                return true;
            }
        }

        return false;
    }

    private function ringkas(?string $teks): ?string
    {
        if ($teks === null || trim($teks) === '') {
            return null;
        }

        $token = (string) config('whatsapp.fonnte_token', '');

        if ($token !== '') {
            $teks = str_replace($token, '[disembunyikan]', $teks);
        }

        return mb_substr($teks, 0, 1000);
    }
}
