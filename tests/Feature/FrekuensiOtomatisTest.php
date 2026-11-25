<?php

namespace Tests\Feature;

use App\Models\Armada;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\Pangkalan;
use App\Models\Realisasi;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Services\Kuota\FrekuensiService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\KpiTestCase;

/**
 * Frekuensi kirim otomatis setiap SA baru disimpan (docs/03-aturan-bisnis.md bagian 2b).
 */
class FrekuensiOtomatisTest extends KpiTestCase
{
    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ---------------------------------------------------------------- rumus

    public function test_rumus_sesuai_tabel_normalisasi(): void
    {
        $kasus = [
            [6, 3, 3], [6, 2, 2],   // SA normal: apa adanya
            [7, 3, 3], [7, 2, 2],   // SA 7 hari kerja (mis. 1–8/8): apa adanya
            [7, 7, 7],              // ≤ 7 tidak dinormalisasi
            [12, 6, 3],             // SA 2 minggu: 6 × 6 ÷ 12 = 3
            [12, 9, 5],             // 4,5 → 5 (0,5 ke atas)
            [12, 1, 1],             // 0,5 → 1
            [13, 13, 6],            // 6 → 6
            [24, 30, 7],            // dijepit maksimal 7
            [12, 0, 1],             // dijepit minimal 1 (tidak dipakai: 0 kiriman dilewati)
        ];

        foreach ($kasus as [$hariKerja, $hariKirim, $harapan]) {
            $this->assertSame(
                $harapan,
                FrekuensiService::hitungFrekuensi($hariKirim, $hariKerja),
                "hari kerja {$hariKerja}, hari kirim {$hariKirim}"
            );
        }
    }

    public function test_hari_kerja_menghitung_senin_sampai_sabtu(): void
    {
        $service = app(FrekuensiService::class);

        $this->assertSame(6, $service->hariKerja($this->sa('2026-10-26', '2026-10-31')));
        $this->assertSame(7, $service->hariKerja($this->sa('2026-08-01', '2026-08-08')));
        $this->assertSame(12, $service->hariKerja($this->sa('2026-11-02', '2026-11-14')));
    }

    // ------------------------------------------------- simpan SA (alur nyata)

    public function test_sa_basis_normal_frekuensi_sama_dengan_hari_kirim(): void
    {
        [$a, $b] = [$this->pangkalan('PKL-001', 2), $this->pangkalan('PKL-002', 3)];
        $basis = $this->sa('2026-10-26', '2026-10-31');
        $this->kirim($basis, $a, ['2026-10-26', '2026-10-28', '2026-10-30']);
        $this->kirim($basis, $b, ['2026-10-27', '2026-10-31']);

        $this->simpanSaBaru('2026-11-02', '2026-11-07')
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'Frekuensi kirim diperbarui untuk 2 pangkalan.'));

        $this->assertSame(3, $a->fresh()->frekuensi_kirim);
        $this->assertSame(2, $b->fresh()->frekuensi_kirim);
    }

    public function test_sa_basis_tujuh_hari_kerja_apa_adanya(): void
    {
        $p = $this->pangkalan('PKL-001', 2);
        $basis = $this->sa('2026-08-01', '2026-08-08');
        $this->kirim($basis, $p, ['2026-08-01', '2026-08-04', '2026-08-06']);

        $this->simpanSaBaru('2026-08-10', '2026-08-15');

        $this->assertSame(3, $p->fresh()->frekuensi_kirim);
    }

    public function test_sa_basis_dua_minggu_dinormalisasi(): void
    {
        $enam = $this->pangkalan('PKL-001', 1);
        $sembilan = $this->pangkalan('PKL-002', 1);
        $basis = $this->sa('2026-11-02', '2026-11-14'); // 12 hari kerja

        $this->kirim($basis, $enam, ['2026-11-02', '2026-11-04', '2026-11-06', '2026-11-09', '2026-11-11', '2026-11-13']);
        $this->kirim($basis, $sembilan, [
            '2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06',
            '2026-11-09', '2026-11-10', '2026-11-11', '2026-11-12',
        ]);

        $this->simpanSaBaru('2026-11-16', '2026-11-21');

        $this->assertSame(3, $enam->fresh()->frekuensi_kirim);
        $this->assertSame(5, $sembilan->fresh()->frekuensi_kirim, 'SA basis 12 hari kerja dengan 9 hari kirim tercatat 5.');
    }

    public function test_hanya_kiriman_dengan_tabung_terkirim_lebih_dari_nol_yang_dihitung(): void
    {
        $p = $this->pangkalan('PKL-001', 2);
        $basis = $this->sa('2026-10-26', '2026-10-31');
        $this->kirim($basis, $p, ['2026-10-26', '2026-10-28', '2026-10-30']);
        $this->kirim($basis, $p, ['2026-10-31'], terkirim: 0);

        $this->simpanSaBaru('2026-11-02', '2026-11-07');

        $this->assertSame(3, $p->fresh()->frekuensi_kirim);
    }

    public function test_tanpa_sa_basis_nilai_lama_dipakai(): void
    {
        $p = $this->pangkalan('PKL-001', 4);

        $this->simpanSaBaru('2026-11-02', '2026-11-07')->assertRedirect();

        $this->assertDatabaseHas('surat_alokasi', ['nomor_sa' => 'SA-FREK-1']);
        $this->assertSame(4, $p->fresh()->frekuensi_kirim);
    }

    public function test_sa_basis_kurang_dari_tiga_hari_kerja_dilewati(): void
    {
        $p = $this->pangkalan('PKL-001', 4);
        $basis = $this->sa('2026-10-30', '2026-10-31'); // 2 hari kerja
        $this->kirim($basis, $p, ['2026-10-30', '2026-10-31']);

        $this->simpanSaBaru('2026-11-02', '2026-11-07');

        $this->assertSame(4, $p->fresh()->frekuensi_kirim);
        $this->assertSame(0, $this->auditFrekuensi());
    }

    public function test_tanpa_kiriman_nilai_lama_dipakai(): void
    {
        $dikirim = $this->pangkalan('PKL-001', 4);
        $tanpa = $this->pangkalan('PKL-002', 5);
        $basis = $this->sa('2026-10-26', '2026-10-31');
        $this->kirim($basis, $dikirim, ['2026-10-26', '2026-10-29']);

        $this->simpanSaBaru('2026-11-02', '2026-11-07');

        $this->assertSame(2, $dikirim->fresh()->frekuensi_kirim);
        $this->assertSame(5, $tanpa->fresh()->frekuensi_kirim);
    }

    public function test_realisasi_belum_lengkap_pangkalan_dilewati(): void
    {
        $lengkap = $this->pangkalan('PKL-001', 4);
        $belum = $this->pangkalan('PKL-002', 4);
        $basis = $this->sa('2026-10-26', '2026-10-31');
        $this->kirim($basis, $lengkap, ['2026-10-26', '2026-10-29']);
        $this->kirim($basis, $belum, ['2026-10-26', '2026-10-29']);
        $this->kirim($basis, $belum, ['2026-10-31'], terkirim: null); // jadwal tanpa realisasi

        $this->simpanSaBaru('2026-11-02', '2026-11-07');

        $this->assertSame(2, $lengkap->fresh()->frekuensi_kirim);
        $this->assertSame(4, $belum->fresh()->frekuensi_kirim);
    }

    public function test_sa_basis_adalah_sa_terakhir_yang_sudah_selesai(): void
    {
        $p = $this->pangkalan('PKL-001', 1);
        $lama = $this->sa('2026-10-19', '2026-10-24');
        $this->kirim($lama, $p, ['2026-10-19', '2026-10-21', '2026-10-23', '2026-10-24']);
        $terakhir = $this->sa('2026-10-26', '2026-10-31');
        $this->kirim($terakhir, $p, ['2026-10-27', '2026-10-30']);
        // SA yang periodenya belum selesai (setelah hari ini) tidak dipakai sebagai basis.
        $this->sa('2026-11-23', '2026-11-28');

        $this->simpanSaBaru('2026-11-30', '2026-12-05');

        $this->assertSame(2, $p->fresh()->frekuensi_kirim, 'Basis = SA 26–31/10, bukan SA lama atau SA yang belum selesai.');
    }

    public function test_audit_hanya_bila_berubah_dengan_alasan_baku(): void
    {
        $berubah = $this->pangkalan('PKL-001', 2);
        $tetap = $this->pangkalan('PKL-002', 2);
        $basis = $this->sa('2026-10-26', '2026-10-31');
        $this->kirim($basis, $berubah, ['2026-10-26', '2026-10-28', '2026-10-30']);
        $this->kirim($basis, $tetap, ['2026-10-27', '2026-10-31']);

        $this->simpanSaBaru('2026-11-02', '2026-11-07');

        $audit = DB::table('audit_logs')->where('tabel_terkait', 'pangkalan')->get();
        $this->assertCount(1, $audit);
        $this->assertSame($berubah->id_pangkalan, (int) $audit[0]->id_record);
        $this->assertSame($this->admin->id_user, (int) $audit[0]->id_user);
        $this->assertSame('ubah', $audit[0]->aksi);
        $this->assertSame(['frekuensi_kirim' => 2], json_decode($audit[0]->data_lama, true));
        $this->assertSame(['frekuensi_kirim' => 3], json_decode($audit[0]->data_baru, true));
        $this->assertSame('Frekuensi otomatis dari SA 26–31/10 (2026)', $audit[0]->alasan);
    }

    public function test_label_periode_lintas_bulan_dan_tahun(): void
    {
        $service = app(FrekuensiService::class);

        $this->assertSame('29/09–03/10 (2026)', $service->labelPeriode($this->sa('2026-09-29', '2026-10-03')));
        $this->assertSame('28/12/2026–02/01/2027', $service->labelPeriode($this->sa('2026-12-28', '2027-01-02')));
    }

    public function test_frekuensi_diperbarui_setiap_sa_baru(): void
    {
        $p = $this->pangkalan('PKL-001', 1);
        $minggu1 = $this->sa('2026-10-19', '2026-10-24');
        $this->kirim($minggu1, $p, ['2026-10-19', '2026-10-22']);

        $this->simpanSaBaru('2026-10-26', '2026-10-31', 'SA-FREK-A');
        $this->assertSame(2, $p->fresh()->frekuensi_kirim);

        $minggu2 = SuratAlokasi::where('nomor_sa', 'SA-FREK-A')->firstOrFail();
        $this->kirim($minggu2, $p, ['2026-10-26', '2026-10-28', '2026-10-29', '2026-10-31']);

        $this->simpanSaBaru('2026-11-02', '2026-11-07', 'SA-FREK-B');
        $this->assertSame(4, $p->fresh()->frekuensi_kirim);
    }

    // ------------------------------------------------------------ Data Master

    public function test_data_master_frekuensi_diisi_saat_tambah_dan_tidak_berubah_saat_ubah(): void
    {
        $data = [
            '_form' => 'pangkalan',
            'kode_pangkalan' => 'PKL-050',
            'nama_pangkalan' => 'Pangkalan Baru',
            'alamat' => 'Jl. Uji',
            'area' => 'Area 1',
            'no_wa' => '6281234567000',
            'kontrak_bulanan' => 500,
            'frekuensi_kirim' => 3,
            'pangkalan_besar' => 0,
            'status' => 'aktif',
        ];

        $this->actingAs($this->admin)->post(route('admin.pangkalan.store'), $data)->assertRedirect();
        $p = Pangkalan::where('kode_pangkalan', 'PKL-050')->firstOrFail();
        $this->assertSame(3, $p->frekuensi_kirim);

        $this->actingAs($this->admin)
            ->get(route('admin.pangkalan.index', ['tab' => 'pangkalan', 'ubah' => $p->id_pangkalan]))
            ->assertOk()
            ->assertSee('Frekuensi kirim/minggu (otomatis)')
            ->assertDontSee('name="frekuensi_kirim"', false);

        // Nilai frekuensi yang dipaksa lewat form Ubah diabaikan dan tidak butuh alasan.
        $this->actingAs($this->admin)
            ->put(route('admin.pangkalan.update', $p), array_merge($data, ['nama_pangkalan' => 'Pangkalan Ubah', 'frekuensi_kirim' => 6]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $p->refresh();
        $this->assertSame('Pangkalan Ubah', $p->nama_pangkalan);
        $this->assertSame(3, $p->frekuensi_kirim);
    }

    public function test_tambah_pangkalan_tanpa_frekuensi_ditolak(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pangkalan.store'), [
            '_form' => 'pangkalan',
            'kode_pangkalan' => 'PKL-051',
            'nama_pangkalan' => 'Tanpa Frekuensi',
            'area' => 'Area 1',
            'no_wa' => '6281234567001',
        ])->assertSessionHasErrors('frekuensi_kirim');
    }

    // --------------------------------------------------------------- command

    public function test_command_lihat_dan_hitung_kering_tidak_menyimpan(): void
    {
        $p = $this->pangkalan('PKL-001', 2);
        $basis = $this->sa('2026-10-26', '2026-10-31');
        $this->kirim($basis, $p, ['2026-10-26', '2026-10-28', '2026-10-30']);
        $baru = $this->sa('2026-11-02', '2026-11-07');

        $this->artisan('frekuensi:lihat', ['--sa' => $baru->id_sa])
            ->expectsOutputToContain('6 hari kerja')
            ->expectsTable(['Kode', 'Hari kirim', 'Lama', 'Baru', 'Keterangan'], [['PKL-001', 3, 2, 3, 'Berubah']])
            ->assertSuccessful();

        $this->artisan('frekuensi:hitung', ['--sa' => $baru->id_sa, '--kering' => true])
            ->expectsOutputToContain('Mode kering')
            ->assertSuccessful();

        $this->assertSame(2, $p->fresh()->frekuensi_kirim);
        $this->assertSame(0, $this->auditFrekuensi());

        $this->artisan('frekuensi:hitung', ['--sa' => $baru->id_sa])
            ->expectsOutputToContain('1 pangkalan berubah')
            ->assertSuccessful();

        $this->assertSame(3, $p->fresh()->frekuensi_kirim);
        $this->assertSame(1, $this->auditFrekuensi());

        $this->artisan('frekuensi:lihat', ['--sa' => 99999])->assertFailed();
    }

    // ------------------------------------------------------------- helper

    private function pangkalan(string $kode, int $frekuensi): Pangkalan
    {
        $p = $this->pangkalanKpi($kode, 'Area 1');
        $p->update(['frekuensi_kirim' => $frekuensi]);

        return $p->fresh();
    }

    private function sa(string $awal, string $akhir): SuratAlokasi
    {
        $this->nomor++;

        return SuratAlokasi::create([
            'nomor_sa' => 'SA-BASIS-'.$this->nomor,
            'jenis_sa' => 'Reguler',
            'periode_awal' => $awal,
            'periode_akhir' => $akhir,
            'total_alokasi' => 0,
            'tanggal_terima' => Carbon::parse($awal)->subDay()->toDateString(),
            'id_user' => $this->admin->id_user,
            'status' => 'aktif',
        ]);
    }

    /**
     * Buat kuota + jadwal (+ realisasi bila $terkirim tidak null) untuk setiap tanggal.
     *
     * @param  list<string>  $tanggal
     */
    private function kirim(SuratAlokasi $sa, Pangkalan $pangkalan, array $tanggal, ?int $terkirim = 50): void
    {
        $armada = Armada::query()->firstOrCreate(
            ['nopol' => 'B 9001 FR'],
            ['nama_armada' => 'Armada Frekuensi', 'kapasitas' => 1000, 'id_supir' => $this->supir->id_user, 'status' => 'aktif']
        );

        foreach ($tanggal as $t) {
            $saHarian = SaHarian::query()->where('id_sa', $sa->id_sa)->whereDate('tanggal', $t)->first()
                ?? SaHarian::create(['id_sa' => $sa->id_sa, 'tanggal' => $t, 'jumlah_tabung' => 1000]);

            $kuota = KuotaHarian::create([
                'id_sa_harian' => $saHarian->id_sa_harian,
                'id_pangkalan' => $pangkalan->id_pangkalan,
                'tanggal' => $t,
                'usulan_awal' => 50,
                'kuota_tabung' => 50,
                'status_batas' => 'aman',
                'usulan_manual' => false,
                'alasan_ubah' => null,
                'id_user' => $this->admin->id_user,
            ]);

            $jadwal = JadwalRute::create([
                'id_armada' => $armada->id_armada,
                'id_kuota' => $kuota->id_kuota,
                'tanggal' => $t,
                'urutan_kunjungan' => $kuota->id_kuota,
            ]);

            if ($terkirim !== null) {
                Realisasi::create([
                    'id_jadwal' => $jadwal->id_jadwal,
                    'tabung_terkirim' => $terkirim,
                    'sisa_kuota' => 50 - $terkirim,
                    'ttd_surat_jalan' => true,
                    'waktu_konfirmasi' => $t.' 12:00:00',
                    'id_user' => $this->supir->id_user,
                    'status' => 'dikonfirmasi',
                ]);
            }
        }
    }

    private function simpanSaBaru(string $awal, string $akhir, ?string $nomor = null): \Illuminate\Testing\TestResponse
    {
        $tanggal = [];
        $hari = Carbon::parse($awal);
        while ($hari->lte(Carbon::parse($akhir))) {
            if (! $hari->isSunday()) {
                $tanggal[] = $hari->toDateString();
            }
            $hari = $hari->addDay();
        }

        $nomor ??= 'SA-FREK-1';

        $response = $this->actingAs($this->admin)->post(route('admin.sa.store'), [
            'nomor_sa' => $nomor,
            'jenis_sa' => 'Reguler',
            'periode_awal' => $awal,
            'periode_akhir' => $akhir,
            'tanggal_terima' => Carbon::parse($awal)->subDay()->toDateString(),
            'total_alokasi' => 1000 * count($tanggal),
            'tanggal' => $tanggal,
            'jumlah' => array_fill(0, count($tanggal), 1000),
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('surat_alokasi', ['nomor_sa' => $nomor]);
        $response->assertRedirect(route('admin.sa.show', SuratAlokasi::where('nomor_sa', $nomor)->value('id_sa')));

        return $response;
    }

    private function auditFrekuensi(): int
    {
        return DB::table('audit_logs')
            ->where('tabel_terkait', 'pangkalan')
            ->where('alasan', 'like', 'Frekuensi otomatis%')
            ->count();
    }
}
