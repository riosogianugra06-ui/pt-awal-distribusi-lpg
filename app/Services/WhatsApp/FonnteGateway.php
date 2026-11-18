<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Gateway Fonnte (docs/08-notifikasi-whatsapp.md).
 *
 * Token hanya dibaca dari config dan dikirim sebagai header Authorization.
 * Token tidak pernah dimasukkan ke hasil, log, atau pesan galat.
 */
class FonnteGateway implements WhatsAppGateway
{
    private const ENDPOINT = 'https://api.fonnte.com/send';

    public function kirim(string $nomor62, string $pesan): HasilKirim
    {
        $token = trim((string) config('whatsapp.fonnte_token'));

        if ($token === '') {
            return HasilKirim::gagal(
                'token invalid',
                '{"status":false,"reason":"token invalid"}'
            );
        }

        try {
            $res = Http::asForm()
                ->timeout(15)
                ->withHeaders(['Authorization' => $token])
                ->post(self::ENDPOINT, [
                    'target' => $nomor62,
                    'message' => $pesan,
                    'countryCode' => (string) config('whatsapp.country_code', '62'),
                ]);
        } catch (ConnectionException) {
            // Jaringan/timeout: lempar agar job di-retry sesuai $tries/backoff.
            throw new RuntimeException('Koneksi ke gateway WhatsApp gagal atau timeout.');
        }

        $json = $res->json();
        $json = is_array($json) ? $json : [];

        $status = $json['status'] ?? $json['Status'] ?? false;
        $berhasil = $res->successful() && $status === true;

        $id = $json['id'] ?? $json['Id'] ?? null;
        if (is_array($id)) {
            $id = reset($id);
        }
        $idPesan = $id === null || $id === '' ? null : (string) $id;

        $alasan = $json['reason'] ?? $json['Reason'] ?? null;
        $alasan = is_scalar($alasan) ? (string) $alasan : null;

        // Jangan pernah menyimpan token bila gateway memantulkannya di respons.
        if ($alasan !== null) {
            $alasan = str_replace($token, '[disembunyikan]', $alasan);
        }

        $ringkas = json_encode(
            array_filter([
                'status' => $status,
                'reason' => $alasan,
                'id' => $idPesan,
            ], static fn ($nilai) => $nilai !== null),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        if ($berhasil) {
            return HasilKirim::sukses($idPesan, $ringkas === false ? null : $ringkas);
        }

        if ($alasan === null || trim($alasan) === '') {
            $alasan = 'HTTP '.$res->status();
        }

        return HasilKirim::gagal($alasan, $ringkas === false ? null : $ringkas);
    }
}
