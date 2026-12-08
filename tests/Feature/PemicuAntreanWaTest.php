<?php

namespace Tests\Feature;

use App\Services\WhatsApp\PemicuAntreanWa;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * Pemicu worker antrean yang dijalankan saat admin menekan tombol kirim.
 */
class PemicuAntreanWaTest extends TestCase
{
    public function test_perintah_worker_memakai_queue_work_dan_batas_waktu(): void
    {
        $perintah = (new PemicuAntreanWa())->perintah(120);

        $this->assertSame(PHP_BINARY, $perintah[0]);
        $this->assertStringEndsWith('artisan', str_replace('\\', '/', $perintah[1]));
        $this->assertContains('queue:work', $perintah);
        $this->assertContains('--tries=3', $perintah);
        $this->assertContains('--sleep=1', $perintah);
        $this->assertContains('--max-time=120', $perintah);
    }

    public function test_batas_waktu_dijepit_antara_10_dan_300_detik(): void
    {
        $pemicu = new PemicuAntreanWa();

        $this->assertContains('--max-time=10', $pemicu->perintah(1));
        $this->assertContains('--max-time=300', $pemicu->perintah(9999));
    }

    public function test_tidak_menjalankan_worker_bila_driver_bukan_database(): void
    {
        Config::set('queue.default', 'sync');

        $this->assertFalse((new PemicuAntreanWa())->jalankan());
    }
}
