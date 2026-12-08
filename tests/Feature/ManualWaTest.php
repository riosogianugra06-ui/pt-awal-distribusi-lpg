<?php

namespace Tests\Feature;

use App\Models\Armada;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\NotifikasiWa;
use App\Models\Pangkalan;
use App\Models\Pengalihan;
use App\Models\Realisasi;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Models\User;
use App\Services\WhatsApp\NotifikasiWaService;
use App\Services\WhatsApp\PesanTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Mode WhatsApp manual (wa.me): antrian, tandai terkirim, tanpa gateway.
 */
class ManualWaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $urutSa = 0;

    private int $urutArmada = 0;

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

        Config::set('whatsapp.mode', 'manual');

        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
    }

    public function test_mode_manual_membuat_baris_tanpa_dispatch_job(): void
    {
        Queue::fake();

        $r = $this->buatRute();

        $hasil = app(NotifikasiWaService::class)->kirim(
            $this->admin,
            '2026-11-18',
            (int) $r['armada']->id_armada
        );

        $this->assertSame(1, $hasil['jumlah']);

        $notif = NotifikasiWa::query()->firstOrFail();
        $this->assertSame('menunggu', $notif->status_kirim);
        $this->assertNull($notif->waktu_kirim);
        $this->assertSame('6281234567890', $notif->nomor_tujuan);
        $this->assertSame(PesanTemplate::jadwalKirim($r['jadwal']), $notif->pesan);

        Queue::assertNothingPushed();
        $this->assertTrue(app(NotifikasiWaService::class)->modeManual());
    }

    public function test_tombol_siapkan_mengarah_ke_halaman_antrian(): void
    {
        Queue::fake();

        $r = $this->buatRute();

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.notifikasi', ['tanggal' => '2026-11-18']), [
                'id_armada' => $r['armada']->id_armada,
            ])
            ->assertRedirect(route('admin.jadwal.antrian', ['tanggal' => '2026-11-18']))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('notifikasi_wa', 1);
        Queue::assertNothingPushed();
    }

    public function test_halaman_antrian_menampilkan_tautan_wa_me_dengan_pesan_terisi(): void
    {
        Queue::fake();

        $r = $this->buatRute();
        $this->buatNotifikasi($r['jadwal']);

        $this->actingAs($this->admin)
            ->get(route('admin.jadwal.antrian', ['tanggal' => '2026-11-18']))
            ->assertOk()
            ->assertSeeText('Antrian Notifikasi WhatsApp')
            ->assertSeeText('Buka WhatsApp')
            ->assertSeeText('Tandai terkirim')
            ->assertSeeText('Tandai Semua Terkirim')
            ->assertSee('https://wa.me/6281234567890?text=', false);
    }

    public function test_antrian_hanya_menampilkan_pangkalan_pada_tanggal_itu(): void
    {
        Queue::fake();

        $hariIni = $this->buatRute(['kode' => 'PKL-001', 'no_wa' => '6281111111111']);
        $this->buatNotifikasi($hariIni['jadwal']);

        $besok = $this->buatRute([
            'kode' => 'PKL-002',
            'no_wa' => '6282222222222',
            'tanggal' => '2026-11-19',
        ]);
        $this->buatNotifikasi($besok['jadwal']);

        $this->actingAs($this->admin)
            ->get(route('admin.jadwal.antrian', ['tanggal' => '2026-11-18']))
            ->assertOk()
            ->assertSeeText('PKL-001')
            ->assertDontSeeText('PKL-002');
    }

    public function test_tandai_terkirim_mengubah_status_dan_mencatat_audit(): void
    {
        $r = $this->buatRute();
        $notif = $this->buatNotifikasi($r['jadwal']);

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.notifikasi.terkirim', [
                'tanggal' => '2026-11-18',
                'notif' => $notif->id_notif,
            ]))
            ->assertRedirect(route('admin.jadwal.antrian', ['tanggal' => '2026-11-18']));

        $notif->refresh();
        $this->assertSame('terkirim', $notif->status_kirim);
        $this->assertNotNull($notif->waktu_kirim);

        $this->assertDatabaseHas('audit_logs', [
            'tabel_terkait' => 'notifikasi_wa',
            'id_record' => $notif->id_notif,
            'aksi' => 'ubah',
        ]);
    }

    public function test_tandai_terkirim_idempoten_tidak_menambah_audit(): void
    {
        $r = $this->buatRute();
        $notif = $this->buatNotifikasi($r['jadwal']);

        $url = route('admin.jadwal.notifikasi.terkirim', [
            'tanggal' => '2026-11-18',
            'notif' => $notif->id_notif,
        ]);

        $this->actingAs($this->admin)->post($url)->assertRedirect();
        $this->actingAs($this->admin)->post($url)->assertRedirect();

        $jumlahAudit = DB::table('audit_logs')
            ->where('tabel_terkait', 'notifikasi_wa')
            ->where('id_record', $notif->id_notif)
            ->where('aksi', 'ubah')
            ->count();

        $this->assertSame(1, $jumlahAudit);
    }

    public function test_tandai_terkirim_menolak_notifikasi_tanggal_lain(): void
    {
        $r = $this->buatRute();
        $notif = $this->buatNotifikasi($r['jadwal']);

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.notifikasi.terkirim', [
                'tanggal' => '2026-11-17',
                'notif' => $notif->id_notif,
            ]))
            ->assertNotFound();

        $this->assertSame('menunggu', $notif->fresh()->status_kirim);
    }

    public function test_tandai_semua_terkirim_hanya_untuk_tanggal_itu(): void
    {
        Queue::fake();

        $hariIni = $this->buatRute(['kode' => 'PKL-001', 'no_wa' => '6281111111111']);
        $notifHariIni = $this->buatNotifikasi($hariIni['jadwal']);

        $besok = $this->buatRute([
            'kode' => 'PKL-002',
            'no_wa' => '6282222222222',
            'tanggal' => '2026-11-19',
        ]);
        $notifBesok = $this->buatNotifikasi($besok['jadwal']);

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.notifikasi.terkirim-semua', ['tanggal' => '2026-11-18']))
            ->assertRedirect(route('admin.jadwal.antrian', ['tanggal' => '2026-11-18']));

        $this->assertSame('terkirim', $notifHariIni->fresh()->status_kirim);
        $this->assertSame('menunggu', $notifBesok->fresh()->status_kirim);

        $jumlahAudit = DB::table('audit_logs')
            ->where('tabel_terkait', 'notifikasi_wa')
            ->whereIn('id_record', [$notifHariIni->id_notif, $notifBesok->id_notif])
            ->where('aksi', 'ubah')
            ->count();

        $this->assertSame(1, $jumlahAudit);
    }

    public function test_antrian_menampilkan_notifikasi_tambahan_kuota_pengalihan(): void
    {
        Queue::fake();

        $pengalihan = $this->buatPengalihan();

        $notif = app(NotifikasiWaService::class)->kirimTambahanKuota($this->admin, $pengalihan);
        Queue::assertNothingPushed();
        $this->assertSame('menunggu', $notif->status_kirim);

        $this->actingAs($this->admin)
            ->get(route('admin.jadwal.antrian', ['tanggal' => '2026-11-18']))
            ->assertOk()
            ->assertSeeText('Tambahan kuota (pengalihan)')
            ->assertSeeText('PKL-002')
            ->assertSee('https://wa.me/6281234567802?text=', false);

        $this->actingAs($this->admin)
            ->post(route('admin.pengalihan.notifikasi.terkirim', [
                'pengalihan' => $pengalihan->id_pengalihan,
                'notif' => $notif->id_notif,
            ]))
            ->assertRedirect(route('admin.pengalihan.index', [
                'tanggal' => '2026-11-18',
                'tab' => 'pengalihan',
            ]));

        $this->assertSame('terkirim', $notif->fresh()->status_kirim);
    }

    public function test_kirim_ulang_ditolak_pada_mode_manual(): void
    {
        $r = $this->buatRute();
        $notif = $this->buatNotifikasi($r['jadwal'], 'gagal');

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.notifikasi.ulang', [
                'tanggal' => '2026-11-18',
                'notif' => $notif->id_notif,
            ]))
            ->assertSessionHasErrors('jadwal');

        $this->assertSame('gagal', $notif->fresh()->status_kirim);
    }

    public function test_halaman_jadwal_mode_manual_menyembunyikan_kirim_ulang(): void
    {
        $r = $this->buatRute();
        $this->buatNotifikasi($r['jadwal'], 'gagal');

        $this->actingAs($this->admin)
            ->get(route('admin.jadwal.index', [
                'tanggal' => '2026-11-18',
                'armada' => $r['armada']->id_armada,
            ]))
            ->assertOk()
            ->assertSeeText('Siapkan Notifikasi WhatsApp')
            ->assertSeeText('Siapkan Semua Armada')
            ->assertSeeText('Antrian WhatsApp')
            ->assertDontSeeText('Kirim Ulang');
    }

    public function test_halaman_antrian_dialihkan_pada_mode_otomatis(): void
    {
        Config::set('whatsapp.mode', 'otomatis');

        $this->actingAs($this->admin)
            ->get(route('admin.jadwal.antrian', ['tanggal' => '2026-11-18']))
            ->assertRedirect(route('admin.jadwal.index', ['tanggal' => '2026-11-18']));

        $this->assertFalse(app(NotifikasiWaService::class)->modeManual());
    }

    public function test_peran_selain_admin_tidak_bisa_membuka_antrian_atau_menandai(): void
    {
        $r = $this->buatRute();
        $notif = $this->buatNotifikasi($r['jadwal']);

        $pemilik = User::factory()->create(['role' => 'pemilik', 'status' => 'aktif']);
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);

        foreach ([$pemilik, $supir] as $pengguna) {
            $this->actingAs($pengguna)
                ->get(route('admin.jadwal.antrian', ['tanggal' => '2026-11-18']))
                ->assertForbidden();

            $this->actingAs($pengguna)
                ->post(route('admin.jadwal.notifikasi.terkirim', [
                    'tanggal' => '2026-11-18',
                    'notif' => $notif->id_notif,
                ]))
                ->assertForbidden();

            $this->actingAs($pengguna)
                ->post(route('admin.jadwal.notifikasi.terkirim-semua', ['tanggal' => '2026-11-18']))
                ->assertForbidden();
        }
    }

    /**
     * @param  array<string, mixed>  $opsi
     * @return array{saHarian: SaHarian, pangkalan: Pangkalan, kuota: KuotaHarian, armada: Armada, jadwal: JadwalRute}
     */
    private function buatRute(array $opsi = []): array
    {
        $tanggal = (string) ($opsi['tanggal'] ?? '2026-11-18');
        $kode = (string) ($opsi['kode'] ?? 'PKL-001');
        $nama = (string) ($opsi['nama_pangkalan'] ?? 'Pangkalan '.$kode);
        $jumlah = (int) ($opsi['kuota'] ?? 100);
        $area = (string) ($opsi['area'] ?? 'Area 1');
        $noWa = (string) ($opsi['no_wa'] ?? '6281234567890');

        $saHarian = $this->buatSa($tanggal, $jumlah);

        $pangkalan = Pangkalan::create([
            'kode_pangkalan' => $kode,
            'nama_pangkalan' => $nama,
            'alamat' => 'Alamat '.$kode,
            'area' => $area,
            'no_wa' => $noWa,
            'kontrak_bulanan' => null,
            'indeks' => null,
            'frekuensi_kirim' => 3,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ]);

        $kuota = KuotaHarian::create([
            'id_sa_harian' => $saHarian->id_sa_harian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => $tanggal,
            'usulan_awal' => $jumlah,
            'kuota_tabung' => $jumlah,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'alasan_ubah' => null,
            'id_user' => $this->admin->id_user,
        ]);

        $this->urutArmada++;
        $armada = Armada::create([
            'nama_armada' => 'Armada '.$this->urutArmada,
            'nopol' => 'B '.str_pad((string) $this->urutArmada, 4, '0', STR_PAD_LEFT).' UJI',
            'area' => $area,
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

        $jadwal->load('kuotaHarian.pangkalan', 'armada.supir');

        return compact('saHarian', 'pangkalan', 'kuota', 'armada', 'jadwal');
    }

    private function buatPengalihan(): Pengalihan
    {
        $r = $this->buatRute();

        $realisasi = Realisasi::create([
            'id_jadwal' => $r['jadwal']->id_jadwal,
            'tabung_terkirim' => 95,
            'sisa_kuota' => 5,
            'ttd_surat_jalan' => true,
            'waktu_konfirmasi' => '2026-11-18 10:00:00',
            'id_user' => $this->admin->id_user,
            'status' => 'dikonfirmasi',
        ]);

        $tujuan = Pangkalan::create([
            'kode_pangkalan' => 'PKL-002',
            'nama_pangkalan' => 'Pangkalan Tujuan',
            'alamat' => 'Alamat PKL-002',
            'area' => 'Area 1',
            'no_wa' => '6281234567802',
            'kontrak_bulanan' => null,
            'indeks' => null,
            'frekuensi_kirim' => 3,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ]);

        return Pengalihan::create([
            'id_realisasi' => $realisasi->id_realisasi,
            'id_pangkalan_tujuan' => $tujuan->id_pangkalan,
            'jumlah_dialihkan' => 5,
            'tanggal' => '2026-11-18',
            'keterangan' => 'Uji mode manual.',
            'id_user' => $this->admin->id_user,
        ]);
    }

    private function buatSa(string $tanggal, int $jumlah): SaHarian
    {
        $this->urutSa++;

        $sa = SuratAlokasi::create([
            'nomor_sa' => 'SA-MANUAL-'.$this->urutSa,
            'jenis_sa' => 'Reguler',
            'periode_awal' => $tanggal,
            'periode_akhir' => $tanggal,
            'total_alokasi' => $jumlah,
            'tanggal_terima' => $tanggal,
            'id_user' => $this->admin->id_user,
            'status' => 'aktif',
        ]);

        return $sa->saHarian()->create([
            'tanggal' => $tanggal,
            'jumlah_tabung' => $jumlah,
        ]);
    }

    private function buatNotifikasi(JadwalRute $jadwal, string $status = 'menunggu'): NotifikasiWa
    {
        $jadwal->loadMissing('kuotaHarian.pangkalan');
        $pangkalan = $jadwal->kuotaHarian->pangkalan;

        return NotifikasiWa::create([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'jenis_notif' => 'jadwal',
            'pesan' => PesanTemplate::jadwalKirim($jadwal),
            'status_kirim' => $status,
            'waktu_kirim' => null,
            'nomor_tujuan' => (string) $pangkalan->no_wa,
            'id_jadwal' => $jadwal->id_jadwal,
            'id_pengalihan' => null,
            'percobaan' => 0,
        ]);
    }
}
