<?php

namespace App\Services\WhatsApp;

use App\Models\JadwalRute;
use App\Models\Pengalihan;
use Illuminate\Support\Carbon;

/**
 * Template pesan WhatsApp (docs/08-notifikasi-whatsapp.md bagian Template).
 *
 * Semua template disimpan di satu tempat agar isi pesan konsisten.
 */
class PesanTemplate
{
    /**
     * Pesan "Jadwal kirim" untuk satu jadwal rute.
     */
    public static function jadwalKirim(JadwalRute $jadwal): string
    {
        $jadwal->loadMissing([
            'kuotaHarian.pangkalan',
            'armada.supir',
        ]);

        $pangkalan = $jadwal->kuotaHarian?->pangkalan;
        $kode = (string) ($pangkalan?->kode_pangkalan ?? '-');
        $nama = (string) ($pangkalan?->nama_pangkalan ?? '-');
        $tanggal = self::tanggalIndonesia($jadwal->tanggal);
        $jumlah = number_format((int) ($jadwal->kuotaHarian?->kuota_tabung ?? 0), 0, ',', '.');
        $nopol = (string) ($jadwal->armada?->nopol ?? '-');
        $supir = (string) ($jadwal->armada?->supir?->nama ?? 'Belum ditugaskan');

        return "Yth. Pangkalan {$kode} - {$nama},\n".
            "Jadwal pengiriman LPG 3 kg dari PT. Awal Sejahtera Mandiri:\n".
            "Tanggal : {$tanggal}\n".
            "Jumlah  : {$jumlah} tabung\n".
            "Armada  : {$nopol} (Supir: {$supir})\n".
            'Mohon siapkan tabung kosong dan surat jalan. Terima kasih.';
    }

    /**
     * Pesan "Tambahan kuota" untuk satu pengalihan.
     */
    public static function tambahanKuota(Pengalihan $pengalihan): string
    {
        $pengalihan->loadMissing('pangkalanTujuan');

        $pangkalan = $pengalihan->pangkalanTujuan;
        $kode = (string) ($pangkalan?->kode_pangkalan ?? '-');
        $nama = (string) ($pangkalan?->nama_pangkalan ?? '-');
        $tanggal = self::tanggalIndonesia($pengalihan->tanggal);
        $jumlah = number_format((int) $pengalihan->jumlah_dialihkan, 0, ',', '.');

        return "Yth. Pangkalan {$kode} - {$nama},\n".
            "Ada tambahan kuota LPG 3 kg pada {$tanggal} sebanyak {$jumlah} tabung.\n".
            'Informasi waktu pengantaran akan disampaikan oleh admin. Terima kasih.';
    }

    /**
     * Tautan click-to-chat WhatsApp dengan pesan yang sudah terisi.
     *
     * Nomor wajib format 62xxxxxxxxxx tanpa tanda baca. Pesan di-encode agar
     * baris baru dan spasi tetap terbaca; admin tetap menekan Kirim sendiri.
     */
    public static function tautanWhatsApp(string $nomor62, string $pesan): string
    {
        $nomor = preg_replace('/\D+/', '', $nomor62) ?? '';

        return 'https://wa.me/'.$nomor.'?text='.rawurlencode($pesan);
    }

    private static function tanggalIndonesia(mixed $tanggal): string
    {
        return Carbon::parse($tanggal)
            ->locale('id')
            ->translatedFormat('l, j F Y');
    }
}
