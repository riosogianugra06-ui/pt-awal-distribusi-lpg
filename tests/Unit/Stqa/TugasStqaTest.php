<?php

namespace Tests\Unit\Stqa;

use App\Models\SuratAlokasi;
use App\Services\Audit\AuditLogger;
use App\Services\Kuota\FrekuensiService;
use App\Services\Kuota\KuotaRuleEngine;
use App\Services\Prediksi\SesService;
use App\Services\WhatsApp\PesanTemplate;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TugasStqaTest extends TestCase
{
    /** Fixture SES dari docs/03-aturan-bisnis.md bagian 8. */
    private array $xSes = [310, 295, 320, 305, 330, 315];

    private function frekuensi(): FrekuensiService
    {
        return $this->app->make(FrekuensiService::class);
    }

    private function engine(): KuotaRuleEngine
    {
        return $this->app->make(KuotaRuleEngine::class);
    }

    private function ses(): SesService
    {
        return $this->app->make(SesService::class);
    }

    /**
     * Surat alokasi 2–7 November 2026 (Senin–Sabtu) untuk uji periode.
     * Tidak disimpan ke database.
     */
    private function suratAlokasiContoh(): SuratAlokasi
    {
        $sa = new SuratAlokasi();
        $sa->periode_awal = '2026-11-02';
        $sa->periode_akhir = '2026-11-07';

        return $sa;
    }


    public function test_hitung_frekuensi_membulatkan_setengah_ke_atas(): void
    {
        // 5 hari kirim × 6 ÷ 12 hari kerja = 2,5 → dibulatkan ke atas = 3.
        $this->assertSame(3, FrekuensiService::hitungFrekuensi(6, 12));
    }

    public function test_hari_kerja_menghitung_senin_sampai_sabtu(): void
    {
        // 2–7 November 2026 = Senin, Selasa, Rabu, Kamis, Jumat, Sabtu = 6 hari.
        $this->assertEquals(6, $this->frekuensi()->hariKerja($this->suratAlokasiContoh()));
    }

    public function test_label_periode_frekuensi_format_satu_bulan(): void
    {
        $this->assertStringStartsWith(
            '02–07/11',
            $this->frekuensi()->labelPeriode($this->suratAlokasiContoh())
        );
    }

    public function test_jatah_mingguan_tanpa_indeks_menghasilkan_null(): void
    {
        $this->assertNull($this->engine()->jatahMingguan(null, 18480));
    }

    public function test_usulan_awal_lebih_dari_dua_puluh(): void
    {
        // ⌊75 ÷ (3 × 5)⌋ × 5 = 25, sesuai contoh PKL-001 di dokumen.
        $this->assertGreaterThan(20, $this->engine()->usulanAwal(75, 3));
    }

    public function test_ses_menghasilkan_tujuh_nilai_prediksi(): void
    {
        // F(1) sampai F(n+1) untuk 6 periode = 7 nilai.
        $this->assertCount(7, $this->ses()->ses($this->xSes, 0.9));
    }

    public function test_mape_alpha_0_1_sesuai_contoh_dokumen(): void
    {
        $f = $this->ses()->ses($this->xSes, 0.1);

        $this->assertEqualsWithDelta(0.5392, $this->ses()->mape($this->xSes, $f), 0.0001);
    }

    public function test_kategori_mape_masuk_daftar_kategori_lewis(): void
    {
        $this->assertContains(
            $this->ses()->kategoriMape(10.0),
            ['Sangat baik', 'Baik', 'Cukup', 'Buruk']
        );
    }

    public function test_moving_average_3_memiliki_kunci_prediksi(): void
    {
        $this->assertArrayHasKey('prediksi', $this->ses()->movingAverage3($this->xSes));
    }

    public function test_label_periode_ses_bulanan(): void
    {
        $label = $this->ses()->labelPeriode(Carbon::parse('01-11-2026'), 'bulanan');

        $this->assertStringContainsString('November', $label);
    }

    public function test_mulai_periode_berikutnya_mengembalikan_carbon(): void
    {
        $berikutnya = $this->ses()->mulaiPeriodeBerikutnya([['mulai' => '2026-11-01']], 'bulanan');

        $this->assertInstanceOf(Carbon::class, $berikutnya);
    }

    public function test_grid_alpha_menghasilkan_mape_terbaik_terhingga(): void
    {
        $grid = $this->ses()->gridAlpha($this->xSes);

        $this->assertFinite($grid['mape_terbaik']);
    }

    public function test_tautan_whatsapp_diakhiri_pesan_terenkode(): void
    {
        $tautan = PesanTemplate::tautanWhatsApp('+62 812-3456-7890', 'Halo Bapak');

        $this->assertStringEndsWith('Halo%20Bapak', $tautan);
    }

    public function test_normalisasi_data_kosong_menghasilkan_array_kosong(): void
    {
        $this->assertEmpty((new AuditLogger())->normalisasi([]));
    }

    public function test_hitung_hash_menghasilkan_sha256_heksadesimal(): void
    {
        $hash = (new AuditLogger())->hitungHash(
            1,
            1,
            'pangkalan',
            1,
            'ubah',
            null,
            ['nama_pangkalan' => 'Pangkalan Uji'],
            'Uji STQA',
            Carbon::parse('2026-11-01 10:00:00'),
            str_repeat('0', 64),
            str_repeat('ab', 32)
        );

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
    }
}
