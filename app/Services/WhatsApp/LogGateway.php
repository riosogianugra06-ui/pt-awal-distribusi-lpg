<?php

namespace App\Services\WhatsApp;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Gateway lokal/test: pesan hanya ditulis ke log, tidak pernah dikirim.
 *
 * Token tidak pernah dibaca maupun dicatat oleh gateway ini.
 */
class LogGateway implements WhatsAppGateway
{
    public function kirim(string $nomor62, string $pesan): HasilKirim
    {
        Log::info('WhatsApp (driver log): pesan tidak dikirim sungguhan.', [
            'target' => $nomor62,
            'pesan' => $pesan,
        ]);

        return HasilKirim::sukses(
            'log-'.Str::limit((string) Str::uuid(), 40, ''),
            '{"status":true,"driver":"log"}'
        );
    }
}
