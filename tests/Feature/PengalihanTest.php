<?php

namespace Tests\Feature;

use App\Jobs\KirimNotifikasiWa;
use App\Models\Armada;
use App\Models\AuditLog;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\NotifikasiWa;
use App\Models\Pangkalan;
use App\Models\Pengalihan;
use App\Models\Realisasi;
use App\Models\SuratAlokasi;
use App\Models\User;
use App\Notifications\SisaKuotaTersedia;
use App\Services\WhatsApp\PesanTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * US-08 Realisasi (admin) dan pengalihan sisa kuota.
 *
 * Angka contoh mengikuti docs/03-aturan-bisnis.md bagian 6.
 */
class PengalihanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $supir;

    private User $pemilik;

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

        $this->admin = User::factory()->admin()->create(['status' => 'aktif']);
        $this->supir = User::factory()->supir()->create(['status' => 'aktif']);
        $this->pemilik = User::factory()->pemilik()->create(['status' => 'aktif']);
    }

    private function pangkalan(
        string $kode = 'PKL-001',
        string $area = 'Area A',
        bool $besar = false,
        string $noWa = '081234567801'
    ): Pangkalan {
        $this->urut++;

        return Pangkalan::create([
            'kode_pangkalan' => $kode,
            'nama_pangkalan' => 'Pangkalan '.$kode,
            'alamat' => 'Alamat '.$kode,
            'area' => $area,
            'no_wa' => $noWa,
            'kontrak_bulanan' => 800,
            'indeks' => 0.05,
            'frekuensi_kirim' => 2,
            'pangkalan_besar' => $besar,
            'status' => 'aktif',
        ]);
    }

    private function kuota(Pangkalan $pangkalan, string $tanggal, int $jumlah): KuotaHarian
    {
        $this->urut++;

        $sa = SuratAlokasi::create([
            'nomor_sa' => 'SA-PENGALIHAN-'.$this->urut,
            'jenis_sa' => 'Reguler',
            'periode_awal' => $tanggal,
            'periode_akhir' => $tanggal,
            'total_alokasi' => $jumlah,
            'tanggal_terima' => $tanggal,
            'id_user' => $this->admin->id_user,
            'status' => 'aktif',
        ]);

        $saHarian = $sa->saHarian()->create([
            'tanggal' => $tanggal,
            'jumlah_tabung' => $jumlah,
        ]);

        return KuotaHarian::create([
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
    }

    private function jadwal(Pangkalan $pangkalan, string $tanggal, int $kuota = 125): JadwalRute
    {
        $this->urut++;
        $kuotaHarian = $this->kuota($pangkalan, $tanggal, $kuota);
        $supirArmada = User::factory()->supir()->create(['status' => 'aktif']);

        $armada = Armada::create([
            'nama_armada' => 'Armada '.$this->urut,
            'nopol' => 'B '.$this->urut.' UJI',
            'area' => $pangkalan->area,
            'kapasitas' => 1000,
            'id_supir' => $supirArmada->id_user,
            'status' => 'aktif',
        ]);

        return JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $kuotaHarian->id_kuota,
            'tanggal' => $tanggal,
            'urutan_kunjungan' => 1,
        ]);
    }

    private function realisasi(JadwalRute $jadwal, int $terkirim = 120): Realisasi
    {
        $kuota = (int) $jadwal->kuotaHarian->kuota_tabung;

        return Realisasi::create([
            'id_jadwal' => $jadwal->id_jadwal,
            'tabung_terkirim' => $terkirim,
            'sisa_kuota' => $kuota - $terkirim,
            'ttd_surat_jalan' => true,
            'waktu_konfirmasi' => now()->startOfSecond(),
            'id_user' => $this->supir->id_user,
            'status' => 'dikonfirmasi',
        ]);
    }

    private function simpan(Realisasi $realisasi, Pangkalan $tujuan, int $jumlah, array $tambahan = [])
    {
        return $this->actingAs($this->admin)->post(
            route('admin.pengalihan.simpan'),
            array_merge([
                'id_realisasi' => $realisasi->id_realisasi,
                'id_pangkalan_tujuan' => $tujuan->id_pangkalan,
                'jumlah' => $jumlah,
            ], $tambahan)
        );
    }

    public function test_halaman_menampilkan_daftar_realisasi_dan_form_pengalihan(): void
    {
        $asal = $this->pangkalan('PKL-001');
        $tujuan = $this->pangkalan('PKL-002', 'Area B', false, '081234567802');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $this->realisasi($jadwal, 120);

        $response = $this->actingAs($this->admin)->get(route('admin.pengalihan.index', [
            'tanggal' => today()->toDateString(),
        ]));

        $response->assertOk();
        $response->assertSee('Realisasi dan Pengalihan Sisa Kuota');
        $response->assertSee('PKL-001');
        $response->assertSee('PKL-002');
        $response->assertSee('Alihkan');
        $response->assertSee('Sisa tersedia');
        $response->assertSee('id="form-pengalihan"', false);

        $this->actingAs($this->admin)
            ->get(route('admin.realisasi.index', ['tanggal' => today()->toDateString()]))
            ->assertOk()
            ->assertSee('Daftar realisasi')
            ->assertSee('Dikonfirmasi')
            ->assertSee('Koreksi');
    }

    public function test_riwayat_pengalihan_tanpa_kolom_aksi(): void
    {
        $asal = $this->pangkalan('PKL-001');
        $tujuan = $this->pangkalan('PKL-002', 'Area B', false, '081234567802');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        Pengalihan::create([
            'id_realisasi' => $realisasi->id_realisasi,
            'id_pangkalan_tujuan' => $tujuan->id_pangkalan,
            'jumlah_dialihkan' => 5,
            'tanggal' => today()->toDateString(),
            'keterangan' => 'Sisa kuota',
            'id_user' => $this->admin->id_user,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.pengalihan.index', [
            'tanggal' => today()->toDateString(),
        ]));

        $response->assertOk();
        $response->assertSee('Riwayat pengalihan');
        $response->assertSee('WhatsApp');
        $response->assertDontSee('>Aksi</th>', false);
        $response->assertDontSee('Kirim Ulang');
    }

    public function test_penerima_120_plus_5_aman_tersimpan_dan_whatsapp_diantrekan(): void
    {
        Queue::fake();

        $asal = $this->pangkalan('PKL-001');
        $tujuan = $this->pangkalan('PKL-002', 'Area B', false, '081234567802');
        $this->kuota($tujuan, today()->toDateString(), 120);

        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $response = $this->simpan($realisasi, $tujuan, 5, ['keterangan' => 'Sisa kuota']);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('admin.pengalihan.index', [
            'tanggal' => today()->toDateString(),
        ]));

        $pengalihan = Pengalihan::query()->firstOrFail();
        $this->assertSame(5, $pengalihan->jumlah_dialihkan);
        $this->assertSame($asal->id_pangkalan, $pengalihan->realisasi->jadwalRute->kuotaHarian->pangkalan->id_pangkalan);

        $notif = NotifikasiWa::query()->firstOrFail();
        $this->assertSame('tambahan_kuota', $notif->jenis_notif);
        $this->assertSame($pengalihan->id_pengalihan, $notif->id_pengalihan);
        $this->assertSame($tujuan->id_pangkalan, $notif->id_pangkalan);
        $this->assertSame('6281234567802', $notif->nomor_tujuan);
        $this->assertSame('menunggu', $notif->status_kirim);
        $this->assertSame(PesanTemplate::tambahanKuota($pengalihan), $notif->pesan);

        Queue::assertPushed(KirimNotifikasiWa::class, function (KirimNotifikasiWa $job) use ($notif) {
            return $job->idNotif === (int) $notif->id_notif;
        });

        $log = AuditLog::query()
            ->where('tabel_terkait', 'pengalihan')
            ->where('id_record', $pengalihan->id_pengalihan)
            ->firstOrFail();
        $this->assertSame('tambah', $log->aksi);
        $this->assertSame($this->admin->id_user, $log->id_user);
        $this->assertSame(5, $log->data_baru['jumlah_dialihkan']);
        $this->assertSame($asal->id_pangkalan, $log->data_lama === null
            ? $pengalihan->realisasi->jadwalRute->kuotaHarian->pangkalan->id_pangkalan
            : $pengalihan->realisasi->jadwalRute->kuotaHarian->pangkalan->id_pangkalan);
    }

    public function test_penerima_122_plus_5_ditolak_dan_tidak_menyimpan(): void
    {
        Queue::fake();

        $asal = $this->pangkalan('PKL-001');
        $tujuan = $this->pangkalan('PKL-002', 'Area B', false, '081234567802');
        $this->kuota($tujuan, today()->toDateString(), 122);

        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $response = $this->simpan($realisasi, $tujuan, 5);

        $response->assertSessionHasErrors([
            'jumlah' => 'Melampaui batas harian penerima.',
        ]);
        $this->assertDatabaseCount('pengalihan', 0);
        $this->assertDatabaseCount('notifikasi_wa', 0);
        Queue::assertNothingPushed();
    }

    public function test_batas_bulanan_2895_plus_5_aman_dan_2896_plus_5_ditolak(): void
    {
        Queue::fake();

        $tanggal = today()->toDateString();
        $lain = today()->copy()->startOfMonth();
        if ($lain->isToday()) {
            $lain->addDay();
        }

        $asalAman = $this->pangkalan('PKL-010');
        $tujuanAman = $this->pangkalan('PKL-011', 'Area B', false, '081234567811');
        $this->kuota($tujuanAman, $lain->toDateString(), 2895);
        $jadwalAman = $this->jadwal($asalAman, $tanggal, 125);
        $realisasiAman = $this->realisasi($jadwalAman, 120);

        $this->simpan($realisasiAman, $tujuanAman, 5)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pengalihan', [
            'id_realisasi' => $realisasiAman->id_realisasi,
            'id_pangkalan_tujuan' => $tujuanAman->id_pangkalan,
            'jumlah_dialihkan' => 5,
        ]);

        $asalTolak = $this->pangkalan('PKL-012');
        $tujuanTolak = $this->pangkalan('PKL-013', 'Area B', false, '081234567813');
        $this->kuota($tujuanTolak, $lain->toDateString(), 2896);
        $jadwalTolak = $this->jadwal($asalTolak, $tanggal, 125);
        $realisasiTolak = $this->realisasi($jadwalTolak, 120);

        $this->simpan($realisasiTolak, $tujuanTolak, 5)
            ->assertSessionHasErrors([
                'jumlah' => 'Melampaui batas bulanan penerima.',
            ]);

        $this->assertDatabaseMissing('pengalihan', [
            'id_realisasi' => $realisasiTolak->id_realisasi,
        ]);
    }

    public function test_realisasi_sumber_boleh_dari_parameter_rute(): void
    {
        Queue::fake();

        $asal = $this->pangkalan('PKL-001');
        $tujuan = $this->pangkalan('PKL-002', 'Area B', false, '081234567802');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $this->actingAs($this->admin)
            ->post(route('admin.pengalihan.simpan', ['realisasi' => $realisasi->id_realisasi]), [
                'id_pangkalan_tujuan' => $tujuan->id_pangkalan,
                'jumlah' => 5,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pengalihan', [
            'id_realisasi' => $realisasi->id_realisasi,
            'jumlah_dialihkan' => 5,
        ]);
    }

    public function test_jumlah_melebihi_sisa_ditolak(): void
    {
        $asal = $this->pangkalan('PKL-001');
        $tujuan = $this->pangkalan('PKL-002', 'Area B', false, '081234567802');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $this->simpan($realisasi, $tujuan, 6)
            ->assertSessionHasErrors([
                'jumlah' => 'Jumlah pengalihan melebihi sisa yang tersedia (5 tabung).',
            ]);

        $this->assertDatabaseCount('pengalihan', 0);
    }

    public function test_jumlah_nol_ditolak(): void
    {
        $asal = $this->pangkalan('PKL-001');
        $tujuan = $this->pangkalan('PKL-002', 'Area B', false, '081234567802');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $this->simpan($realisasi, $tujuan, 0)
            ->assertSessionHasErrors([
                'jumlah' => 'Jumlah pengalihan minimal 1 tabung.',
            ]);

        $this->assertDatabaseCount('pengalihan', 0);
    }

    public function test_penerima_sama_dengan_asal_ditolak(): void
    {
        $asal = $this->pangkalan('PKL-001');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $this->simpan($realisasi, $asal, 5)
            ->assertSessionHasErrors([
                'jumlah' => 'Penerima tidak boleh sama dengan pangkalan asal.',
            ]);

        $this->assertDatabaseCount('pengalihan', 0);
    }

    public function test_lintas_area_boleh(): void
    {
        Queue::fake();

        $asal = $this->pangkalan('PKL-001', 'Area A');
        $tujuan = $this->pangkalan('PKL-002', 'Area B', false, '081234567802');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $this->simpan($realisasi, $tujuan, 5)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pengalihan', [
            'id_realisasi' => $realisasi->id_realisasi,
            'id_pangkalan_tujuan' => $tujuan->id_pangkalan,
        ]);
    }

    public function test_pangkalan_besar_tidak_dibatasi_tetapi_diberi_label_dan_tercatat(): void
    {
        Queue::fake();

        $asal = $this->pangkalan('PKL-001');
        $tujuan = $this->pangkalan('PKL-BESAR', 'Area B', true, '081234567809');
        $this->kuota($tujuan, today()->toDateString(), 125);

        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $this->actingAs($this->admin)
            ->postJson(route('admin.pengalihan.cek'), [
                'id_realisasi' => $realisasi->id_realisasi,
                'id_pangkalan_tujuan' => $tujuan->id_pangkalan,
                'jumlah' => 5,
            ])
            ->assertOk()
            ->assertJson([
                'aman' => true,
                'pangkalan_besar' => true,
                'melampaui' => true,
            ])
            ->assertJsonPath('label', 'Pangkalan besar: melampaui batas standar (tidak dibatasi).');

        $this->simpan($realisasi, $tujuan, 5)->assertSessionHasNoErrors();

        $pengalihan = Pengalihan::query()->firstOrFail();
        $log = AuditLog::query()
            ->where('tabel_terkait', 'pengalihan')
            ->where('id_record', $pengalihan->id_pengalihan)
            ->firstOrFail();

        $this->assertTrue($log->data_baru['pangkalan_besar']);
        $this->assertTrue($log->data_baru['melampaui_batas_standar']);
        $this->assertStringContainsString('melampaui batas standar', (string) $log->alasan);
    }

    public function test_cek_batas_json_mengembalikan_harian_dan_bulanan(): void
    {
        $asal = $this->pangkalan('PKL-001');
        $tujuan = $this->pangkalan('PKL-002', 'Area B', false, '081234567802');
        $this->kuota($tujuan, today()->toDateString(), 120);

        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $this->actingAs($this->admin)
            ->postJson(route('admin.pengalihan.cek'), [
                'id_realisasi' => $realisasi->id_realisasi,
                'id_pangkalan_tujuan' => $tujuan->id_pangkalan,
                'jumlah' => 5,
            ])
            ->assertOk()
            ->assertJson([
                'aman' => true,
                'sisa_tersedia' => 5,
                'jumlah' => 5,
            ])
            ->assertJsonPath('harian.total', 125)
            ->assertJsonPath('harian.batas', 125)
            ->assertJsonPath('bulanan.total', 125)
            ->assertJsonPath('bulanan.batas', 2900);

        $this->actingAs($this->admin)
            ->postJson(route('admin.pengalihan.cek'), [
                'id_realisasi' => $realisasi->id_realisasi,
                'id_pangkalan_tujuan' => $tujuan->id_pangkalan,
                'jumlah' => 6,
            ])
            ->assertOk()
            ->assertJsonPath('aman', false)
            ->assertJsonPath('label', 'Jumlah pengalihan melebihi sisa yang tersedia (5 tabung).');
    }

    public function test_koreksi_wajib_alasan(): void
    {
        $asal = $this->pangkalan('PKL-001');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $this->actingAs($this->admin)
            ->put(route('admin.realisasi.koreksi', $realisasi), ['terkirim' => 119])
            ->assertSessionHasErrors([
                'alasan' => 'Alasan koreksi wajib diisi.',
            ]);

        $this->assertSame(120, $realisasi->fresh()->tabung_terkirim);
    }

    public function test_koreksi_yang_membuat_sisa_lebih_kecil_dari_pengalihan_ditolak_lalu_koreksi_sah_dicatat(): void
    {
        $asal = $this->pangkalan('PKL-001');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $pengalihan = Pengalihan::create([
            'id_realisasi' => $realisasi->id_realisasi,
            'id_pangkalan_tujuan' => $asal->id_pangkalan,
            'jumlah_dialihkan' => 3,
            'tanggal' => today()->toDateString(),
            'keterangan' => 'Sudah dialihkan',
            'id_user' => $this->admin->id_user,
        ]);

        $this->actingAs($this->admin)
            ->put(route('admin.realisasi.koreksi', $realisasi), [
                'terkirim' => 123,
                'alasan' => 'Salah hitung',
            ])
            ->assertSessionHasErrors([
                'terkirim' => 'Sisa kuota tidak boleh lebih kecil dari 3 tabung yang sudah dialihkan.',
            ]);

        $this->assertSame(120, $realisasi->fresh()->tabung_terkirim);

        $this->actingAs($this->admin)
            ->put(route('admin.realisasi.koreksi', $realisasi), [
                'terkirim' => 119,
                'alasan' => 'Salah hitung',
            ])
            ->assertSessionHasNoErrors();

        $baru = $realisasi->fresh();
        $this->assertSame(119, $baru->tabung_terkirim);
        $this->assertSame(6, $baru->sisa_kuota);
        $this->assertSame('dikoreksi', $baru->status);
        $this->assertSame($this->admin->id_user, $baru->id_user);

        $log = AuditLog::query()
            ->where('tabel_terkait', 'realisasi')
            ->where('id_record', $realisasi->id_realisasi)
            ->where('aksi', 'ubah')
            ->firstOrFail();

        $this->assertSame(120, $log->data_lama['tabung_terkirim']);
        $this->assertSame(5, $log->data_lama['sisa_kuota']);
        $this->assertSame(119, $log->data_baru['tabung_terkirim']);
        $this->assertSame(6, $log->data_baru['sisa_kuota']);
        $this->assertSame('Salah hitung', $log->alasan);
    }

    public function test_kirim_ulang_notifikasi_pengalihan_gagal_dan_validasi_kepemilikan(): void
    {
        Queue::fake();

        $asal = $this->pangkalan('PKL-001');
        $tujuan = $this->pangkalan('PKL-002', 'Area B', false, '081234567802');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        $pengalihan = Pengalihan::create([
            'id_realisasi' => $realisasi->id_realisasi,
            'id_pangkalan_tujuan' => $tujuan->id_pangkalan,
            'jumlah_dialihkan' => 5,
            'tanggal' => today()->toDateString(),
            'keterangan' => null,
            'id_user' => $this->admin->id_user,
        ]);

        $notif = NotifikasiWa::create([
            'id_pangkalan' => $tujuan->id_pangkalan,
            'jenis_notif' => 'tambahan_kuota',
            'pesan' => 'Pesan uji',
            'status_kirim' => 'gagal',
            'waktu_kirim' => null,
            'nomor_tujuan' => '6281234567802',
            'id_jadwal' => null,
            'id_pengalihan' => $pengalihan->id_pengalihan,
            'percobaan' => 1,
            'id_pesan_gateway' => null,
            'respons_gateway' => 'gagal',
        ]);

        $pengalihanLain = Pengalihan::create([
            'id_realisasi' => $realisasi->id_realisasi,
            'id_pangkalan_tujuan' => $asal->id_pangkalan,
            'jumlah_dialihkan' => 0,
            'tanggal' => today()->toDateString(),
            'keterangan' => null,
            'id_user' => $this->admin->id_user,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.pengalihan.notifikasi.ulang', [
                'pengalihan' => $pengalihanLain->id_pengalihan,
                'notif' => $notif->id_notif,
            ]))
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->post(route('admin.pengalihan.notifikasi.ulang', [
                'pengalihan' => $pengalihan->id_pengalihan,
                'notif' => $notif->id_notif,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('menunggu', $notif->fresh()->status_kirim);
        Queue::assertPushed(KirimNotifikasiWa::class, function (KirimNotifikasiWa $job) use ($notif) {
            return $job->idNotif === (int) $notif->id_notif;
        });
        $this->assertDatabaseHas('audit_logs', [
            'tabel_terkait' => 'notifikasi_wa',
            'id_record' => $notif->id_notif,
            'aksi' => 'ubah',
        ]);
    }

    public function test_notifikasi_sisa_kuota_menjadi_tautan_ke_halaman_pengalihan(): void
    {
        $asal = $this->pangkalan('PKL-001');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);

        Notification::send(
            $this->admin,
            new SisaKuotaTersedia('PKL-001', 5, $jadwal->id_jadwal, today()->toDateString())
        );

        $this->actingAs($this->admin)
            ->get(route('admin.notifikasi.index'))
            ->assertOk()
            ->assertSee('PKL-001 sisa 5 tabung')
            ->assertSee(route('admin.pengalihan.index', ['tanggal' => today()->toDateString()]), false);
    }

    public function test_hanya_admin_yang_boleh_mengakses_realisasi_dan_pengalihan(): void
    {
        $asal = $this->pangkalan('PKL-001');
        $jadwal = $this->jadwal($asal, today()->toDateString(), 125);
        $realisasi = $this->realisasi($jadwal, 120);

        foreach ([$this->pemilik, $this->supir] as $pengguna) {
            $this->actingAs($pengguna)
                ->get(route('admin.pengalihan.index'))
                ->assertForbidden();

            $this->actingAs($pengguna)
                ->postJson(route('admin.pengalihan.cek'), [
                    'id_realisasi' => $realisasi->id_realisasi,
                    'id_pangkalan_tujuan' => $asal->id_pangkalan,
                    'jumlah' => 5,
                ])
                ->assertForbidden();

            $this->actingAs($pengguna)
                ->put(route('admin.realisasi.koreksi', $realisasi), [
                    'terkirim' => 119,
                    'alasan' => 'Tidak berhak',
                ])
                ->assertForbidden();
        }
    }
}
