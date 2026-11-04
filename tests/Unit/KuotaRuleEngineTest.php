<?php

namespace Tests\Unit;

use App\Models\Armada;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\Pangkalan;
use App\Models\Pengalihan;
use App\Models\Realisasi;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Models\User;
use App\Services\Kuota\BatasPangkalanService;
use App\Services\Kuota\KuotaRuleEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Fixture angka dari docs/03-aturan-bisnis.md bagian 1–3 dan US-04.
 *
 * "Contoh lengkap": SA Reguler Minggu IV Agustus 2026, 24–29 Agustus @3.080,
 * W = 18.480, D (24 Agustus) = 3.080.
 *
 * Jangan mengubah angka pada test ini: seluruh angka diambil dari dokumen aturan.
 */
class KuotaRuleEngineTest extends TestCase
{
    use RefreshDatabase;

    private KuotaRuleEngine $engine;

    private User $admin;

    /** Penomoran dokumen SA buatan test agar nomor_sa tetap unik. */
    private int $urutSa = 0;

    /** Penomoran pangkalan sumber/pengalihan buatan test. */
    private int $urutPengalihan = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->engine = $this->app->make(KuotaRuleEngine::class);
        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
    }

    // =====================================================================
    // Tabel "Contoh lengkap"
    // =====================================================================

    public function test_contoh_lengkap_menghasilkan_seluruh_angka_sesuai_dokumen(): void
    {
        $f = $this->siapkanContohLengkap();

        $hasil = $this->engine->hitungKuota(
            $f['saHarian'],
            [
                $f['p1']->id_pangkalan,
                $f['p2']->id_pangkalan,
                $f['p3']->id_pangkalan,
                $f['p4']->id_pangkalan,
                $f['p5']->id_pangkalan,
            ],
            [$f['p5']->id_pangkalan => 50]
        );

        $this->assertSame([
            [$f['p1']->id_pangkalan, 75, 25, 25, 'aman', 0],
            [$f['p2']->id_pangkalan, 392, 130, 125, 'dipotong_harian', 5],
            [$f['p3']->id_pangkalan, 421, 140, 140, 'melampaui_standar', 0],
            [$f['p4']->id_pangkalan, 301, 100, 40, 'dipotong_bulanan', 60],
            [$f['p5']->id_pangkalan, null, 50, 50, 'aman', 0],
        ], $this->ringkasBaris($hasil->baris));

        // Σ kuota = 380, terpotong = 65, belum terbagi = 3.080 − 380 = 2.700.
        $this->assertSame(380, $hasil->total);
        $this->assertSame(65, $hasil->terpotong);
        $this->assertSame(2700, $hasil->belumTerbagi);
        $this->assertTrue($hasil->bolehSimpan);

        // PKL-006 tidak dicentang: tidak dihitung dan tidak dibuat barisnya (kuota 0).
        $this->assertNotContains($f['p6']->id_pangkalan, array_column($this->ringkasBaris($hasil->baris), 0));
    }

    // =====================================================================
    // Kriteria US-04
    // =====================================================================

    public function test_hanya_pangkalan_dicentang_yang_mendapat_usulan(): void
    {
        $f = $this->siapkanContohLengkap();

        $hasil = $this->engine->hitungKuota($f['saHarian'], [$f['p1']->id_pangkalan], []);

        $this->assertCount(1, $hasil->baris);
        $this->assertSame($f['p1']->id_pangkalan, $hasil->baris[0]->id_pangkalan);
        $this->assertSame(25, $hasil->baris[0]->usulan);
        $this->assertSame(25, $hasil->total);
    }

    public function test_tidak_ada_pangkalan_dicentang_menghasilkan_pesan(): void
    {
        $f = $this->siapkanContohLengkap();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Pilih minimal satu pangkalan');

        $this->engine->hitungKuota($f['saHarian'], [], []);
    }

    public function test_rumus_jatah_dan_usulan_awal_mingguan(): void
    {
        $f = $this->siapkanContohLengkap();

        $hasil = $this->engine->hitungKuota($f['saHarian'], [$f['p1']->id_pangkalan], []);

        // W = 18.480; 0,004054 × 18.480 = 74,91792 → ROUND = 75.
        // Usulan = ⌊75 ÷ (3 × 5)⌋ × 5 = 25.
        $this->assertSame(75, $hasil->baris[0]->jatah);
        $this->assertSame(25, $hasil->baris[0]->usulan);
        $this->assertSame(25, $hasil->baris[0]->kuota);
    }

    public function test_pangkalan_besar_tidak_dipotong_dan_ditandai_melampaui_standar(): void
    {
        $f = $this->siapkanContohLengkap();

        $hasil = $this->engine->hitungKuota($f['saHarian'], [$f['p3']->id_pangkalan], []);

        $this->assertSame(140, $hasil->baris[0]->usulan);
        $this->assertSame(140, $hasil->baris[0]->kuota);
        $this->assertSame('melampaui_standar', $hasil->baris[0]->status);
        $this->assertSame(0, $hasil->baris[0]->terpotong);
    }

    public function test_pangkalan_besar_bulan_berjalan_2950_tetap_125_dan_melampaui_standar(): void
    {
        $f = $this->siapkanContohLengkap();
        $besar = $this->pangkalan('PKL-050', '0.020000', 3, true);

        // M = 2.950 pada Agustus 2026 (di luar tanggal yang dihitung).
        $this->catatKuotaBulan($besar, 2950, '2026-08-11');

        $hasil = $this->engine->hitungKuota($f['saHarian'], [$besar->id_pangkalan], [
            $besar->id_pangkalan => 125,
        ]);

        $this->assertSame(125, $hasil->baris[0]->usulan);
        $this->assertSame(125, $hasil->baris[0]->kuota);
        $this->assertSame('melampaui_standar', $hasil->baris[0]->status);
        $this->assertSame(0, $hasil->baris[0]->terpotong);
    }

    public function test_indeks_kosong_usulan_kosong_lalu_diisi_manual(): void
    {
        $f = $this->siapkanContohLengkap();

        $kosong = $this->engine->hitungKuota($f['saHarian'], [$f['p5']->id_pangkalan], []);

        $this->assertNull($kosong->baris[0]->jatah);
        $this->assertNull($kosong->baris[0]->usulan);
        $this->assertSame(0, $kosong->baris[0]->kuota);
        $this->assertSame('kosong', $kosong->baris[0]->status);
        // Usulan belum diisi: hasil belum boleh disimpan.
        $this->assertFalse($kosong->bolehSimpan);

        $manual = $this->engine->hitungKuota($f['saHarian'], [$f['p5']->id_pangkalan], [
            $f['p5']->id_pangkalan => 50,
        ]);

        $this->assertNull($manual->baris[0]->jatah);
        $this->assertSame(50, $manual->baris[0]->usulan);
        $this->assertSame(50, $manual->baris[0]->kuota);
        $this->assertSame('aman', $manual->baris[0]->status);
        $this->assertTrue($manual->bolehSimpan);
    }

    public function test_usulan_130_reguler_dipotong_menjadi_125_dan_sisa_tercatat_terpotong(): void
    {
        $f = $this->siapkanContohLengkap();

        $hasil = $this->engine->hitungKuota($f['saHarian'], [$f['p2']->id_pangkalan], []);

        $this->assertSame(130, $hasil->baris[0]->usulan);
        $this->assertSame(125, $hasil->baris[0]->kuota);
        $this->assertSame('dipotong_harian', $hasil->baris[0]->status);
        $this->assertSame(5, $hasil->baris[0]->terpotong);
        // 5 tabung potongan ikut menjadi bagian yang belum terbagi.
        $this->assertSame(3080 - 125, $hasil->belumTerbagi);
    }

    public function test_kena_potong_harian_lalu_bulanan_status_akhir_dipotong_bulanan(): void
    {
        $f = $this->siapkanContohLengkap();
        $p = $this->pangkalan('PKL-080', '0.021200', 3);

        // M = 2.800 pada Agustus 2026 di luar 24 Agustus.
        $this->catatKuotaBulan($p, 2800, '2026-08-10');

        $hasil = $this->engine->hitungKuota($f['saHarian'], [$p->id_pangkalan], []);

        // R2: jatah 392 → usulan 130. R4: 130 → 125.
        // R5: 2.800 + 125 > 2.900 → kuota = 2.900 − 2.800 = 100.
        // Status akhir mengikuti potongan terakhir: dipotong_bulanan.
        $this->assertSame(130, $hasil->baris[0]->usulan);
        $this->assertSame(100, $hasil->baris[0]->kuota);
        $this->assertSame('dipotong_bulanan', $hasil->baris[0]->status);
        $this->assertSame(30, $hasil->baris[0]->terpotong);
    }

    public function test_pembulatan_setengah_ke_atas_memakai_integer(): void
    {
        $f = $this->siapkanContohLengkap();
        $p = $this->pangkalan('PKL-081', '0.006250', 3);

        $hasil = $this->engine->hitungKuota($f['saHarian'], [$p->id_pangkalan], []);

        // 0,006250 × 18.480 = 115,5 → ROUND setengah ke atas = 116.
        // Usulan = ⌊116 ÷ (3 × 5)⌋ × 5 = 35.
        $this->assertSame(116, $hasil->baris[0]->jatah);
        $this->assertSame(35, $hasil->baris[0]->usulan);
        $this->assertSame(35, $hasil->baris[0]->kuota);
    }

    public function test_tanggal_tidak_ada_di_sa_semua_kuota_nol_dan_tidak_boleh_disimpan(): void
    {
        $f = $this->siapkanContohLengkap();

        // 30 Agustus 2026 (Minggu) tidak ada di SA → direpresentasikan saHarian = null.
        $hasil = $this->engine->hitungKuota(null, [
            $f['p1']->id_pangkalan,
            $f['p4']->id_pangkalan,
        ], []);

        $this->assertCount(2, $hasil->baris);
        foreach ($hasil->baris as $baris) {
            $this->assertSame(0, $baris->kuota);
            $this->assertSame('nol', $baris->status);
        }
        $this->assertSame(0, $hasil->total);
        $this->assertSame(0, $hasil->terpotong);
        $this->assertFalse($hasil->bolehSimpan);
    }

    public function test_sa_harian_nol_hari_libur_semua_kuota_nol(): void
    {
        $sa = $this->buatSa(['2026-08-24' => 0]);
        $saHarian = $this->saHarian($sa, '2026-08-24');
        $p = $this->pangkalan('PKL-060', '0.004054', 3);

        $hasil = $this->engine->hitungKuota($saHarian, [$p->id_pangkalan], []);

        $this->assertSame(0, $hasil->baris[0]->kuota);
        $this->assertSame('nol', $hasil->baris[0]->status);
        $this->assertSame(0, $hasil->total);
        $this->assertSame(0, $hasil->belumTerbagi);
        $this->assertFalse($hasil->bolehSimpan);
    }

    public function test_total_bulan_berjalan_2860_membatasi_usulan_100_menjadi_40(): void
    {
        $f = $this->siapkanContohLengkap();

        $hasil = $this->engine->hitungKuota($f['saHarian'], [$f['p4']->id_pangkalan], []);

        $this->assertSame(100, $hasil->baris[0]->usulan);
        $this->assertSame(40, $hasil->baris[0]->kuota);
        $this->assertSame('dipotong_bulanan', $hasil->baris[0]->status);
        $this->assertSame(60, $hasil->baris[0]->terpotong);
    }

    public function test_pembagian_ditolak_bila_total_kuota_melebihi_sa_tanggal_itu(): void
    {
        // W tetap 18.480 agar usulan sama dengan contoh lengkap, tetapi D = 300.
        $f = $this->siapkanContohLengkap([
            '2026-08-24' => 300,
            '2026-08-25' => 3636,
            '2026-08-26' => 3636,
            '2026-08-27' => 3636,
            '2026-08-28' => 3636,
            '2026-08-29' => 3636,
        ]);

        $hasil = $this->engine->hitungKuota(
            $f['saHarian'],
            [
                $f['p1']->id_pangkalan,
                $f['p2']->id_pangkalan,
                $f['p3']->id_pangkalan,
                $f['p4']->id_pangkalan,
                $f['p5']->id_pangkalan,
            ],
            [$f['p5']->id_pangkalan => 50]
        );

        $this->assertSame(380, $hasil->total);
        $this->assertSame(-80, $hasil->belumTerbagi);
        $this->assertFalse($hasil->bolehSimpan);
    }

    // =====================================================================
    // BatasPangkalanService::totalBulanBerjalan()
    // =====================================================================

    public function test_total_bulan_berjalan_menjumlahkan_kuota_bulan_sama_tanpa_tanggal_dipilih_dan_pengalihan(): void
    {
        $p = $this->pangkalan('PKL-070', '0.010000', 3);

        // Kuota Agustus selain 24 Agustus.
        $this->catatKuotaBulan($p, 1000, '2026-08-05');
        // Tanggal yang sedang dihitung tidak boleh ikut dihitung.
        $this->catatKuotaBulan($p, 500, '2026-08-24');
        // Bulan lain tidak boleh ikut.
        $this->catatKuotaBulan($p, 700, '2026-07-31');
        $this->catatKuotaBulan($p, 800, '2026-09-01');

        // Pengalihan masuk Agustus = 150; Juli = 40 (tidak ikut).
        $this->catatPengalihanMasuk($p, 150, '2026-08-10');
        $this->catatPengalihanMasuk($p, 40, '2026-07-15');

        $batas = $this->app->make(BatasPangkalanService::class);

        // 1.000 (5 Agustus) + 150 (pengalihan) = 1.150.
        $this->assertSame(1150, $batas->totalBulanBerjalan($p->id_pangkalan, '2026-08-24'));
    }

    // =====================================================================
    // Helper data uji
    // =====================================================================

    /**
     * Menyiapkan seluruh pangkalan pada tabel "Contoh lengkap" beserta M PKL-004.
     *
     * @param array<string, int>|null $jumlahHarian
     * @return array{saHarian: SaHarian, p1: Pangkalan, p2: Pangkalan, p3: Pangkalan, p4: Pangkalan, p5: Pangkalan, p6: Pangkalan}
     */
    private function siapkanContohLengkap(?array $jumlahHarian = null): array
    {
        $sa = $this->buatSa($jumlahHarian ?? [
            '2026-08-24' => 3080,
            '2026-08-25' => 3080,
            '2026-08-26' => 3080,
            '2026-08-27' => 3080,
            '2026-08-28' => 3080,
            '2026-08-29' => 3080,
        ]);
        $saHarian = $this->saHarian($sa, '2026-08-24');

        $p1 = $this->pangkalan('PKL-001', '0.004054', 3);
        $p2 = $this->pangkalan('PKL-002', '0.021200', 3);
        $p3 = $this->pangkalan('PKL-003', '0.022800', 3, true);
        $p4 = $this->pangkalan('PKL-004', '0.016300', 3);
        $p5 = $this->pangkalan('PKL-005', null, 2);
        $p6 = $this->pangkalan('PKL-006', '0.008000', 3);

        // M PKL-004 = 2.860 pada Agustus 2026, di luar tanggal 24 Agustus.
        $this->catatKuotaBulan($p4, 2860, '2026-08-10');

        return compact('saHarian', 'p1', 'p2', 'p3', 'p4', 'p5', 'p6');
    }

    /**
     * @param array<string, int> $jumlahPerTanggal
     */
    private function buatSa(array $jumlahPerTanggal): SuratAlokasi
    {
        $this->urutSa++;
        $tanggal = array_keys($jumlahPerTanggal);
        sort($tanggal);

        $sa = SuratAlokasi::create([
            'nomor_sa' => 'SA-UJI-'.$this->urutSa,
            'jenis_sa' => 'Reguler',
            'periode_awal' => $tanggal[0],
            'periode_akhir' => $tanggal[count($tanggal) - 1],
            'total_alokasi' => array_sum($jumlahPerTanggal),
            'tanggal_terima' => $tanggal[0],
            'id_user' => $this->admin->id_user,
            'status' => 'aktif',
        ]);

        foreach ($jumlahPerTanggal as $tgl => $jumlah) {
            $sa->saHarian()->create([
                'tanggal' => $tgl,
                'jumlah_tabung' => $jumlah,
            ]);
        }

        return $sa;
    }

    private function saHarian(SuratAlokasi $sa, string $tanggal): SaHarian
    {
        return $sa->saHarian()->whereDate('tanggal', $tanggal)->firstOrFail();
    }

    private function pangkalan(string $kode, ?string $indeks, int $frekuensi, bool $besar = false): Pangkalan
    {
        return Pangkalan::create([
            'kode_pangkalan' => $kode,
            'nama_pangkalan' => 'Pangkalan '.$kode,
            'alamat' => 'Alamat '.$kode,
            'area' => 'Area 1',
            'no_wa' => '6281234567890',
            'kontrak_bulanan' => null,
            'indeks' => $indeks,
            'frekuensi_kirim' => $frekuensi,
            'pangkalan_besar' => $besar,
            'status' => 'aktif',
        ]);
    }

    /**
     * Membuat satu baris kuota_harian pada bulan tertentu (bukan pada 24 Agustus
     * kecuali diminta) agar bisa diuji sebagai total bulan berjalan.
     */
    private function catatKuotaBulan(Pangkalan $pangkalan, int $kuota, string $tanggal): void
    {
        $sa = $this->buatSa([$tanggal => max($kuota, 1)]);

        KuotaHarian::create([
            'id_sa_harian' => $this->saHarian($sa, $tanggal)->id_sa_harian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => $tanggal,
            'usulan_awal' => $kuota,
            'kuota_tabung' => $kuota,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'alasan_ubah' => null,
            'id_user' => $this->admin->id_user,
        ]);
    }

    /**
     * Mencatat pengalihan masuk ke $tujuan pada $tanggal, lengkap dengan
     * armada → jadwal_rute → realisasi → pengalihan agar foreign key valid.
     */
    private function catatPengalihanMasuk(Pangkalan $tujuan, int $jumlah, string $tanggal): void
    {
        $this->urutPengalihan++;
        $asal = $this->pangkalan(
            'PKL-9'.str_pad((string) $this->urutPengalihan, 2, '0', STR_PAD_LEFT),
            '0.001000',
            3
        );

        $sa = $this->buatSa([$tanggal => 5000]);
        $kuota = KuotaHarian::create([
            'id_sa_harian' => $this->saHarian($sa, $tanggal)->id_sa_harian,
            'id_pangkalan' => $asal->id_pangkalan,
            'tanggal' => $tanggal,
            'usulan_awal' => 100,
            'kuota_tabung' => 100,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'alasan_ubah' => null,
            'id_user' => $this->admin->id_user,
        ]);

        $armada = Armada::create([
            'nama_armada' => 'Armada Uji '.$this->urutPengalihan,
            'nopol' => 'B '.str_pad((string) $this->urutPengalihan, 4, '0', STR_PAD_LEFT).' XY',
            'kapasitas' => 1000,
            'id_supir' => null,
            'status' => 'aktif',
        ]);

        $jadwal = JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $kuota->id_kuota,
            'tanggal' => $tanggal,
            'urutan_kunjungan' => 1,
        ]);

        $realisasi = Realisasi::create([
            'id_jadwal' => $jadwal->id_jadwal,
            'tabung_terkirim' => 90,
            'sisa_kuota' => 10,
            'ttd_surat_jalan' => true,
            'waktu_konfirmasi' => $tanggal.' 10:00:00',
            'id_user' => $this->admin->id_user,
            'status' => 'dikonfirmasi',
        ]);

        Pengalihan::create([
            'id_realisasi' => $realisasi->id_realisasi,
            'id_pangkalan_tujuan' => $tujuan->id_pangkalan,
            'jumlah_dialihkan' => $jumlah,
            'tanggal' => $tanggal,
            'keterangan' => 'Pengalihan uji',
            'id_user' => $this->admin->id_user,
        ]);
    }

    /**
     * @param array<int, object> $baris
     * @return array<int, array{0: int, 1: int|null, 2: int|null, 3: int, 4: string, 5: int}>
     */
    private function ringkasBaris(array $baris): array
    {
        return array_map(static fn ($b) => [
            $b->id_pangkalan,
            $b->jatah,
            $b->usulan,
            $b->kuota,
            $b->status,
            $b->terpotong,
        ], $baris);
    }
}
