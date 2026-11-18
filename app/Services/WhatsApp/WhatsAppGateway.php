<?php

namespace App\Services\WhatsApp;

/**
 * Antarmuka gateway WhatsApp (lihat docs/08-notifikasi-whatsapp.md).
 *
 * Penyedia baru cukup membuat implementasi baru; logika bisnis dan job tidak
 * perlu diubah.
 */
interface WhatsAppGateway
{
    /**
     * @param  string  $nomor62  nomor tujuan dalam format 62xxxxxxxxxx
     */
    public function kirim(string $nomor62, string $pesan): HasilKirim;
}
