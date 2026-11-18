<?php

namespace Tests\Feature;

use App\Models\Armada;
use App\Models\AuditLog;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\Pangkalan;
use App\Models\Realisasi;
use App\Models\SuratAlokasi;
use App\Models\User;
use App\Notifications\SisaKuotaTersedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * US-07 Konfirmasi realisasi supir (docs/03-aturan-bisnis.md bagian 5).
 */
class RealisasiSupirTest extends TestCase
{
    use RefreshDatabase;

    private User $supir;

    private User $admin;

    private User $adminNonaktif;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('audit.hmac_key', '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef');
        DB::table('audit_chain_head')->where('id', 1)->update([
            'last_seq' => 0,
            'last_hash' => str_repeat('0', 64),
            'updated_at' => now(),
        ]);
        DB::table('audit_logs')->truncate();

        $this->supir = User::factory()->supir()->create(['status' => 'aktif']);
        $this->admin = User::factory()->admin()->create(['status' => 'aktif']);
        $this->adminNonaktif = User::factory()->admin()->create(['status' => 'nonaktif']);
    }

    private function buatJadwal(
        int $kuota = 125,
        ?string $tanggal = null,
        ?User $supir = null,
        string $kodePangkalan = 'PKL-001'
    ): JadwalRute {
        $tanggal ??= today()->toDateString();
        $supir ??= $this->supir;
        $this->urut++;

        $pangkalan = Pangkalan::create([
            'kode_pangkalan' => $kodePangkalan,
            'nama_pangkalan' => 'Pangkalan '.$kodePangkalan,
            'alamat' => 'Alamat '.$kodePangkalan,
            'area' => 'Area A',
            'no_wa' => '6281234567800',
            'kontrak_bulanan' => 800,
            'indeks' => 0.05,
            'frekuensi_kirim' => 2,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ]);

        $sa = SuratAlokasi::create([
            'nomor_sa' => 'SA-REAL-'.$this->urut,
            'jenis_sa' => 'Reguler',
            'periode_awal' => $tanggal,
            'periode_akhir' => $tanggal,
            'total_alokasi' => $kuota,
            'tanggal_terima' => $tanggal,
            'id_user' => $this->admin->id_user,
            'status' => 'aktif',
        ]);

        $saHarian = $sa->saHarian()->create([
            'tanggal' => $tanggal,
            'jumlah_tabung' => $kuota,
        ]);

        $kuotaHarian = KuotaHarian::create([
            'id_sa_harian' => $saHarian->id_sa_harian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => $tanggal,
            'usulan_awal' => $kuota,
            'kuota_tabung' => $kuota,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'alasan_ubah' => null,
            'id_user' => $this->admin->id_user,
        ]);

        $armada = Armada::create([
            'nama_armada' => 'Armada '.$this->urut,
            'nopol' => 'B '.$this->urut.' UJI',
            'area' => 'Area A',
            'kapasitas' => 1000,
            'id_supir' => $supir->id_user,
            'status' => 'aktif',
        ]);

        return JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $kuotaHarian->id_kuota,
            'tanggal' => $tanggal,
            'urutan_kunjungan' => 1,
        ]);
    }

    private function kirim(JadwalRute $jadwal, array $data = [])
    {
        return $this->actingAs($this->supir)->post(
            route('supir.konfirmasi.store', $jadwal),
            array_merge(['ttd_surat_jalan' => '1', 'terkirim' => 120], $data)
        );
    }

    public function test_supir_dapat_konfirmasi_125_terkirim_120_sisa_5_dan_audit_tercatat(): void
    {
        $jadwal = $this->buatJadwal(125);

        $response = $this->kirim($jadwal, ['terkirim' => 120]);

        $response->assertRedirect(route('supir.jadwal.show', $jadwal));
        $response->assertSessionHasNoErrors();

        $realisasi = Realisasi::query()->where('id_jadwal', $jadwal->id_jadwal)->firstOrFail();

        $this->assertSame(120, $realisasi->tabung_terkirim);
        $this->assertSame(5, $realisasi->sisa_kuota);
        $this->assertTrue($realisasi->ttd_surat_jalan);
        $this->assertSame('dikonfirmasi', $realisasi->status);
        $this->assertSame($this->supir->id_user, $realisasi->id_user);
        $this->assertNotNull($realisasi->waktu_konfirmasi);

        $log = AuditLog::query()
            ->where('tabel_terkait', 'realisasi')
            ->where('id_record', $realisasi->id_realisasi)
            ->firstOrFail();

        $this->assertSame('tambah', $log->aksi);
        $this->assertSame($this->supir->id_user, $log->id_user);
        $this->assertSame(120, $log->data_baru['tabung_terkirim']);
        $this->assertSame(5, $log->data_baru['sisa_kuota']);
    }

    public function test_terkirim_melebihi_kuota_ditolak(): void
    {
        $jadwal = $this->buatJadwal(125);

        $response = $this->kirim($jadwal, ['terkirim' => 130]);

        $response->assertSessionHasErrors([
            'terkirim' => 'Tabung terkirim tidak boleh melebihi kuota terjadwal.',
        ]);
        $this->assertDatabaseMissing('realisasi', ['id_jadwal' => $jadwal->id_jadwal]);
    }

    public function test_terkirim_negatif_dan_bukan_angka_ditolak(): void
    {
        $jadwal = $this->buatJadwal(125);

        $this->kirim($jadwal, ['terkirim' => -1])
            ->assertSessionHasErrors([
                'terkirim' => 'Tabung terkirim tidak boleh kurang dari 0.',
            ]);

        $this->kirim($jadwal, ['terkirim' => 'abc'])
            ->assertSessionHasErrors([
                'terkirim' => 'Tabung terkirim harus berupa bilangan bulat.',
            ]);

        $this->assertDatabaseMissing('realisasi', ['id_jadwal' => $jadwal->id_jadwal]);
    }

    public function test_tanpa_tanda_tangan_surat_jalan_ditolak(): void
    {
        $jadwal = $this->buatJadwal(125);

        $response = $this->actingAs($this->supir)->post(
            route('supir.konfirmasi.store', $jadwal),
            ['terkirim' => 120]
        );

        $response->assertSessionHasErrors([
            'ttd_surat_jalan' => 'Tanda tangan surat jalan wajib dikonfirmasi.',
        ]);
        $this->assertDatabaseMissing('realisasi', ['id_jadwal' => $jadwal->id_jadwal]);
    }

    public function test_konfirmasi_kedua_ditolak(): void
    {
        $jadwal = $this->buatJadwal(125);

        $this->kirim($jadwal, ['terkirim' => 120])->assertSessionHasNoErrors();
        $this->kirim($jadwal, ['terkirim' => 100])
            ->assertSessionHasErrors([
                'terkirim' => 'Jadwal ini sudah dikonfirmasi dan tidak dapat dikonfirmasi ulang.',
            ]);

        $this->assertSame(1, Realisasi::query()->where('id_jadwal', $jadwal->id_jadwal)->count());
        $this->assertSame(1, $this->admin->notifications()->count());
    }

    public function test_jadwal_supir_lain_403(): void
    {
        $supirLain = User::factory()->supir()->create(['status' => 'aktif']);
        $jadwal = $this->buatJadwal(125, null, $supirLain, 'PKL-002');

        $this->kirim($jadwal)->assertForbidden();

        $this->assertDatabaseMissing('realisasi', ['id_jadwal' => $jadwal->id_jadwal]);
    }

    public function test_jadwal_bukan_hari_ini_ditolak(): void
    {
        $jadwal = $this->buatJadwal(125, now()->subDay()->toDateString());

        $this->kirim($jadwal)->assertForbidden();

        $this->assertDatabaseMissing('realisasi', ['id_jadwal' => $jadwal->id_jadwal]);
    }

    public function test_notifikasi_admin_terkirim_bila_sisa_lebih_dari_nol(): void
    {
        $jadwal = $this->buatJadwal(125);

        $this->kirim($jadwal, ['terkirim' => 120])->assertSessionHasNoErrors();

        $notifikasi = $this->admin->notifications()->first();

        $this->assertNotNull($notifikasi);
        $this->assertSame(SisaKuotaTersedia::class, $notifikasi->type);
        $this->assertSame('PKL-001 sisa 5 tabung', $notifikasi->data['pesan']);
        $this->assertSame(5, $notifikasi->data['sisa_kuota']);
        $this->assertSame(0, $this->adminNonaktif->notifications()->count());
    }

    public function test_notifikasi_admin_tidak_terkirim_bila_sisa_nol(): void
    {
        $jadwal = $this->buatJadwal(125);

        $this->kirim($jadwal, ['terkirim' => 125])->assertSessionHasNoErrors();

        $this->assertSame(0, $this->admin->notifications()->count());
        $this->assertSame(0, $this->adminNonaktif->notifications()->count());
    }

    public function test_halaman_detail_menampilkan_form_dan_tombol_nonaktif_sebelum_konfirmasi(): void
    {
        $jadwal = $this->buatJadwal(125);

        $response = $this->actingAs($this->supir)->get(route('supir.konfirmasi.create', $jadwal));

        $response->assertOk();
        $response->assertSee('Tanda tangan surat jalan sudah ada');
        $response->assertSee('Tabung terkirim');
        $response->assertSee('Kirim Realisasi');
        $response->assertSee('id="kirim-realisasi" disabled', false);
    }

    public function test_setelah_konfirmasi_halaman_menampilkan_status_tanpa_form(): void
    {
        $jadwal = $this->buatJadwal(125);

        $this->kirim($jadwal, ['terkirim' => 120])->assertSessionHasNoErrors();

        $response = $this->actingAs($this->supir)->get(route('supir.jadwal.show', $jadwal));

        $response->assertOk();
        $response->assertSee('Sudah dikonfirmasi');
        $response->assertSee('Tabung terkirim: 120 tabung');
        $response->assertDontSee('form-konfirmasi-realisasi');
        $response->assertDontSee('Kirim Realisasi');
    }

    public function test_lonceng_admin_menampilkan_jumlah_dan_halaman_notifikasi_menandai_terbaca(): void
    {
        $jadwal = $this->buatJadwal(125);
        $this->kirim($jadwal, ['terkirim' => 120])->assertSessionHasNoErrors();

        $notifikasi = $this->admin->notifications()->firstOrFail();
        $this->assertNull($notifikasi->read_at);

        $this->actingAs($this->admin)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('aria-label="Notifikasi (1 belum dibaca)"', false);

        $this->actingAs($this->admin)
            ->get(route('admin.notifikasi.index'))
            ->assertOk()
            ->assertSee('PKL-001 sisa 5 tabung');

        $this->assertNotNull($notifikasi->fresh()->read_at);
    }
}
