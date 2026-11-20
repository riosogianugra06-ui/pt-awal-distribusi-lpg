<?php

namespace Tests\Feature;

use App\Models\Armada;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\NotifikasiWa;
use App\Models\Pangkalan;
use App\Models\Realisasi;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Services\Kpi\RekapBulananService;
use App\Services\Ringkasan\RingkasanHariIniService;
use Illuminate\Support\Carbon;
use Tests\Support\KpiTestCase;

/**
 * Halaman "Ringkasan Hari Ini" admin (pengganti Beranda) dan "Ringkasan" pemilik.
 */
class RingkasanHariIniTest extends KpiTestCase
{
    private const HARI_INI = '2026-10-30';

    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::HARI_INI.' 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_nama_menu_berubah_sesuai_peran(): void
    {
        $html = $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('Ringkasan Hari Ini')
            ->getContent();

        $this->assertStringNotContainsString('Beranda', $html);
        $this->assertSame(1, substr_count($html, '<h1'), 'Judul halaman tidak boleh dobel.');

        $html = $this->actingAs($this->pemilik)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('Ringkasan')
            ->assertSee('Pangkalan lewat batas (30 hari)')
            ->getContent();
        $this->assertStringNotContainsString('Beranda', $html);

        $this->actingAs($this->supir)
            ->get(route('beranda'))
            ->assertRedirect(route('supir.jadwal'));
    }

    public function test_tanpa_sa_hari_ini_tidak_error_dan_meminta_input_sa(): void
    {
        $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('bukan hari kirim')
            ->assertSee('SA untuk 7 hari ke depan belum masuk')
            ->assertSee('Belum ada data bulan ini.');

        $status = $this->statusLangkah();
        $this->assertSame(['sekarang', 'menunggu', 'menunggu', 'menunggu', 'info'], $status);
    }

    public function test_sa_ada_hari_ini_tapi_belum_dibagi(): void
    {
        $saHarian = $this->saHarian(self::HARI_INI, 300);
        $this->saHarian('2026-11-02', 300);
        $this->kuota($saHarian, $this->pangkalanKpi('PKL-001'), 100);

        $this->assertSame(['selesai', 'sekarang', 'menunggu', 'menunggu', 'info'], $this->statusLangkah());

        $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('200 belum terbagi')
            ->assertSee('aria-current="step"', false)
            ->assertDontSee('SA untuk 7 hari ke depan belum masuk');
    }

    public function test_wa_gagal_menjadikan_jadwal_langkah_sekarang(): void
    {
        $saHarian = $this->saHarian(self::HARI_INI, 200);
        $this->saHarian('2026-11-02', 200);

        $jadwalA = $this->jadwal($this->kuota($saHarian, $this->pangkalanKpi('PKL-001', 'Area 1'), 100));
        $jadwalB = $this->jadwal($this->kuota($saHarian, $this->pangkalanKpi('PKL-002', 'Area 2'), 100));
        $this->notif($jadwalA, 'terkirim');
        $this->notif($jadwalB, 'gagal');

        $this->assertSame(['selesai', 'selesai', 'sekarang', 'menunggu', 'info'], $this->statusLangkah());

        $data = app(RingkasanHariIniService::class)->hariIni();
        $this->assertSame('merah', $data['perhatian'][0]['warna']);
        $this->assertStringContainsString('1 notifikasi WA gagal', $data['perhatian'][0]['judul']);
        $this->assertStringContainsString('Area 2', $data['perhatian'][0]['keterangan']);

        $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('/ 2 WA terkirim')
            ->assertSee('1 belum terkirim')
            ->assertSee('href="'.e(route('admin.jadwal.index', ['tanggal' => self::HARI_INI])).'"', false);
    }

    public function test_semua_langkah_selesai_bila_realisasi_lengkap_dan_sisa_dialihkan(): void
    {
        $saHarian = $this->saHarian(self::HARI_INI, 200);
        $this->saHarian('2026-11-02', 200);

        $asal = $this->pangkalanKpi('PKL-001');
        $tujuan = $this->pangkalanKpi('PKL-002');
        $jadwalA = $this->jadwal($this->kuota($saHarian, $asal, 100));
        $jadwalB = $this->jadwal($this->kuota($saHarian, $tujuan, 100));
        $this->notif($jadwalA, 'terkirim');
        $this->notif($jadwalB, 'terkirim');

        $realisasiA = $this->realisasi($jadwalA, 90);
        $this->realisasi($jadwalB, 100);

        $this->assertSame(['selesai', 'selesai', 'selesai', 'sekarang', 'info'], $this->statusLangkah());

        $this->pengalihanKpi($realisasiA, $tujuan, 10, self::HARI_INI);

        $this->assertSame(['selesai', 'selesai', 'selesai', 'selesai', 'info'], $this->statusLangkah());

        $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('Tidak ada yang perlu perhatian.');
    }

    public function test_sisa_kemarin_dan_jadwal_belum_dikonfirmasi_muncul_di_perlu_perhatian(): void
    {
        $this->saHarian('2026-11-02', 100);

        $kemarin = $this->saHarian('2026-10-29', 200);
        $jadwalSisa = $this->jadwal($this->kuota($kemarin, $this->pangkalanKpi('PKL-017'), 100));
        $this->realisasi($jadwalSisa, 88);
        $this->jadwal($this->kuota($kemarin, $this->pangkalanKpi('PKL-018'), 100));

        $perhatian = collect(app(RingkasanHariIniService::class)->hariIni()['perhatian']);

        $sisa = $perhatian->first(fn (array $item): bool => str_contains($item['judul'], 'belum dialihkan'));
        $this->assertNotNull($sisa);
        $this->assertSame('kuning', $sisa['warna']);
        $this->assertStringContainsString('PKL-017 sisa 12 tabung', $sisa['keterangan']);
        $this->assertSame(route('admin.pengalihan.index', ['tanggal' => '2026-10-29']), $sisa['url']);

        $belum = $perhatian->first(fn (array $item): bool => str_contains($item['judul'], 'belum dikonfirmasi'));
        $this->assertNotNull($belum);
        $this->assertStringContainsString('1 jadwal', $belum['judul']);
        $this->assertSame(route('admin.realisasi.index', ['tanggal' => '2026-10-29']), $belum['url']);
    }

    public function test_angka_bulan_ini_sama_dengan_rekap_bulanan(): void
    {
        $pangkalan = $this->pangkalanKpi('PKL-001');
        $this->realisasiKpi($pangkalan, '2026-10-05', 500, 480);
        $this->realisasiKpi($pangkalan, '2026-10-12', 300, 300);

        $rekap = app(RekapBulananService::class)->daftarBulan()->firstWhere('bulan', '2026-10');
        $bulanIni = app(RingkasanHariIniService::class)->hariIni()['bulan_ini'];

        $this->assertSame($rekap, $bulanIni);

        $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('Bulan ini (Oktober 2026)')
            ->assertSee('780')
            ->assertSee('97,5%');
    }

    /**
     * @return list<string>
     */
    private function statusLangkah(): array
    {
        return array_column(app(RingkasanHariIniService::class)->hariIni()['langkah'], 'status');
    }

    private function saHarian(string $tanggal, int $jumlah): SaHarian
    {
        $this->nomor++;

        $sa = SuratAlokasi::create([
            'nomor_sa' => 'SA-RINGKAS-'.$this->nomor,
            'jenis_sa' => 'Reguler',
            'periode_awal' => $tanggal,
            'periode_akhir' => $tanggal,
            'total_alokasi' => $jumlah,
            'tanggal_terima' => $tanggal,
            'id_user' => $this->admin->id_user,
            'status' => 'aktif',
        ]);

        return SaHarian::create([
            'id_sa' => $sa->id_sa,
            'tanggal' => $tanggal,
            'jumlah_tabung' => $jumlah,
        ]);
    }

    private function kuota(SaHarian $saHarian, Pangkalan $pangkalan, int $jumlah): KuotaHarian
    {
        return KuotaHarian::create([
            'id_sa_harian' => $saHarian->id_sa_harian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => $saHarian->tanggal->toDateString(),
            'usulan_awal' => $jumlah,
            'kuota_tabung' => $jumlah,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'alasan_ubah' => null,
            'id_user' => $this->admin->id_user,
        ]);
    }

    private function jadwal(KuotaHarian $kuota): JadwalRute
    {
        $this->nomor++;

        $armada = Armada::query()->firstOrCreate(
            ['nopol' => 'B 7001 RH'],
            [
                'nama_armada' => 'Armada Ringkasan',
                'kapasitas' => 1000,
                'id_supir' => $this->supir->id_user,
                'status' => 'aktif',
            ]
        );

        return JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $kuota->id_kuota,
            'tanggal' => $kuota->tanggal->toDateString(),
            'urutan_kunjungan' => $this->nomor,
        ]);
    }

    private function notif(JadwalRute $jadwal, string $status): NotifikasiWa
    {
        return NotifikasiWa::create([
            'id_pangkalan' => $jadwal->kuotaHarian->id_pangkalan,
            'jenis_notif' => 'jadwal',
            'pesan' => 'Uji ringkasan',
            'status_kirim' => $status,
            'waktu_kirim' => now()->addMinutes(5),
            'nomor_tujuan' => '6281234567890',
            'id_jadwal' => $jadwal->id_jadwal,
            'percobaan' => 1,
        ]);
    }

    private function realisasi(JadwalRute $jadwal, int $terkirim): Realisasi
    {
        $kuota = (int) $jadwal->kuotaHarian->kuota_tabung;

        return Realisasi::create([
            'id_jadwal' => $jadwal->id_jadwal,
            'tabung_terkirim' => $terkirim,
            'sisa_kuota' => max(0, $kuota - $terkirim),
            'ttd_surat_jalan' => true,
            'waktu_konfirmasi' => now(),
            'id_user' => $this->supir->id_user,
            'status' => 'dikonfirmasi',
        ]);
    }
}
