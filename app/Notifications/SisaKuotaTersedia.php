<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Notifikasi database untuk admin ketika realisasi supir menyisakan kuota
 * (docs/03-aturan-bisnis.md bagian 5).
 */
class SisaKuotaTersedia extends Notification
{
    public function __construct(
        public string $kodePangkalan,
        public int $sisaKuota,
        public ?int $idJadwal = null,
        public ?string $tanggal = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $pesan = $this->kodePangkalan.' sisa '.$this->sisaKuota.' tabung';

        return [
            'judul' => 'Sisa kuota tersedia',
            'pesan' => $pesan,
            'message' => $pesan,
            'kode_pangkalan' => $this->kodePangkalan,
            'sisa_kuota' => $this->sisaKuota,
            'id_jadwal' => $this->idJadwal,
            'tanggal' => $this->tanggal,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
