<?php

namespace App\Services\WhatsApp;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * Menjalankan satu worker antrean di latar belakang tepat setelah admin
 * menekan tombol kirim notifikasi.
 *
 * Aplikasi tetap memakai antrean database (docs/05-arsitektur.md) dan
 * scheduler di routes/console.php tetap menjadi cadangan. Pemicu ini hanya
 * menghilangkan ketergantungan pada cron: begitu baris notifikasi masuk
 * antrean, worker langsung berjalan sehingga status tidak tertahan di
 * "menunggu".
 */
class PemicuAntreanWa
{
    /** Batas aman agar proses tidak hidup terlalu lama saat antrean kosong. */
    public const DETIK_MAKSIMAL = 300;

    /**
     * Perintah worker yang dijalankan di latar belakang.
     *
     * @return list<string>
     */
    public function perintah(int $detikMaksimal): array
    {
        return [
            $this->biner(),
            base_path('artisan'),
            'queue:work',
            '--tries=3',
            '--sleep=1',
            '--max-time='.max(10, min(self::DETIK_MAKSIMAL, $detikMaksimal)),
        ];
    }

    /**
     * Jalankan worker sekali jalan. Tidak menunggu proses selesai.
     *
     * @return bool true bila proses worker berhasil dijalankan.
     */
    public function jalankan(int $detikMaksimal = 60): bool
    {
        // Driver sync/log tidak memakai worker; hanya antrean database.
        if (config('queue.default') !== 'database') {
            return false;
        }

        try {
            $proses = new Process(
                $this->perintah($detikMaksimal),
                base_path(),
                null,
                null,
                null
            );

            // Tanpa output: worker menulis ke log sendiri, dan pipe yang
            // tertutup tidak boleh membuat proses anak gagal.
            $proses->disableOutput();

            // Console sendiri membuat proses tetap hidup setelah request
            // selesai (Symfony mematikan proses anak pada destructor).
            $proses->setOptions(['create_new_console' => true]);
            $proses->start();
        } catch (Throwable) {
            // Fungsi proses bisa dimatikan di hosting tertentu. Scheduler
            // tetap menjadi cadangan, jadi permintaan admin tidak digagalkan.
            return false;
        }

        return true;
    }

    /**
     * Biner PHP yang bisa menjalankan artisan dari SAPI saat ini.
     */
    private function biner(): string
    {
        if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') {
            return PHP_BINARY;
        }

        return 'php';
    }
}
