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
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Models\User;
use App\Services\WhatsApp\FonnteGateway;
use App\Services\WhatsApp\LogGateway;
use App\Services\WhatsApp\NotifikasiWaService;
use App\Services\WhatsApp\PemicuAntreanWa;
use App\Services\WhatsApp\PesanTemplate;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Notifikasi WhatsApp jadwal (docs/08-notifikasi-whatsapp.md).
 */
class NotifikasiWaTest extends TestCase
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

        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
    }

    public function test_binding_gateway_mengikuti_config_driver(): void
    {
        Config::set('whatsapp.driver', 'fonnte');
        $this->app->forgetInstance(WhatsAppGateway::class);
        $this->assertInstanceOf(FonnteGateway::class, app(WhatsAppGateway::class));

        Config::set('whatsapp.driver', 'log');
        $this->app->forgetInstance(WhatsAppGateway::class);
        $this->assertInstanceOf(LogGateway::class, app(WhatsAppGateway::class));
    }

    public function test_pesan_template_jadwal_persis_docs(): void
    {
        $supir = User::factory()->create([
            'nama' => 'Budi Santoso',
            'role' => 'supir',
            'status' => 'aktif',
        ]);

        $r = $this->buatRute([
            'kode' => 'PKL-001',
            'nama_pangkalan' => 'Pangkalan Satu',
            'kuota' => 125,
            'nopol' => 'B 9001 UJI',
            'supir' => $supir,
        ]);

        $pesan = PesanTemplate::jadwalKirim($r['jadwal']);

        $this->assertSame(
            "Yth. Pangkalan PKL-001 - Pangkalan Satu,\n".
            "Jadwal pengiriman LPG 3 kg dari PT. Awal Sejahtera Mandiri:\n".
            "Tanggal : Rabu, 18 November 2026\n".
            "Jumlah  : 125 tabung\n".
            "Armada  : B 9001 UJI (Supir: Budi Santoso)\n".
            'Mohon siapkan tabung kosong dan surat jalan. Terima kasih.',
            $pesan
        );
    }

    public function test_pesan_template_tambahan_kuota_persis_docs(): void
    {
        $r = $this->buatRute(['kode' => 'PKL-001', 'kuota' => 125]);

        $realisasi = Realisasi::create([
            'id_jadwal' => $r['jadwal']->id_jadwal,
            'tabung_terkirim' => 120,
            'sisa_kuota' => 5,
            'ttd_surat_jalan' => true,
            'waktu_konfirmasi' => '2026-11-18 10:00:00',
            'id_user' => $this->admin->id_user,
            'status' => 'dikonfirmasi',
        ]);

        $penerima = Pangkalan::create([
            'kode_pangkalan' => 'PKL-002',
            'nama_pangkalan' => 'Pangkalan Dua',
            'alamat' => 'Alamat PKL-002',
            'area' => 'Area 1',
            'no_wa' => '6281234567802',
            'kontrak_bulanan' => null,
            'indeks' => null,
            'frekuensi_kirim' => 3,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ]);

        $pengalihan = Pengalihan::create([
            'id_realisasi' => $realisasi->id_realisasi,
            'id_pangkalan_tujuan' => $penerima->id_pangkalan,
            'jumlah_dialihkan' => 5,
            'tanggal' => '2026-11-18',
            'keterangan' => 'Uji template.',
            'id_user' => $this->admin->id_user,
        ]);

        $this->assertSame(
            "Yth. Pangkalan PKL-002 - Pangkalan Dua,\n".
            "Ada tambahan kuota LPG 3 kg pada Rabu, 18 November 2026 sebanyak 5 tabung.\n".
            'Informasi waktu pengantaran akan disampaikan oleh admin. Terima kasih.',
            PesanTemplate::tambahanKuota($pengalihan)
        );
    }

    public function test_fonnte_sukses_menyimpan_status_dan_tidak_membocorkan_token(): void
    {
        Config::set('whatsapp.driver', 'fonnte');
        Config::set('whatsapp.fonnte_token', 'token-rahasia-xyz');

        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => true,
                'id' => ['80367170'],
                'process' => 'pending',
                'detail' => 'success! message in queue',
            ], 200),
        ]);

        Queue::fake();

        $r = $this->buatRute(['no_wa' => '081234567890']);
        $hasil = app(NotifikasiWaService::class)->kirim(
            $this->admin,
            '2026-11-18',
            (int) $r['armada']->id_armada
        );

        $this->assertSame(1, $hasil['jumlah']);

        $notif = NotifikasiWa::query()->firstOrFail();
        $this->assertSame('6281234567890', $notif->nomor_tujuan);

        (new KirimNotifikasiWa((int) $notif->id_notif))
            ->handle(app(WhatsAppGateway::class));

        $notif->refresh();
        $this->assertSame('terkirim', $notif->status_kirim);
        $this->assertSame('80367170', $notif->id_pesan_gateway);
        $this->assertSame(1, (int) $notif->percobaan);
        $this->assertNotNull($notif->waktu_kirim);
        $this->assertStringContainsString('"status":true', (string) $notif->respons_gateway);

        Http::assertSent(static function ($request) {
            return $request->url() === 'https://api.fonnte.com/send'
                && $request->hasHeader('Authorization', 'token-rahasia-xyz')
                && $request['target'] === '6281234567890'
                && $request['countryCode'] === '62';
        });
        Http::assertSentCount(1);

        $tersimpan = json_encode([
            NotifikasiWa::query()->get()->toArray(),
            AuditLog::query()->get()->toArray(),
        ]);

        $this->assertIsString($tersimpan);
        $this->assertStringNotContainsString('token-rahasia-xyz', $tersimpan);
    }

    public function test_kirim_menjalankan_worker_latar_belakang(): void
    {
        Queue::fake();

        $this->mock(PemicuAntreanWa::class, static function ($mock): void {
            $mock->shouldReceive('jalankan')->once()->andReturn(true);
        });

        $r = $this->buatRute(['no_wa' => '081234567890']);

        $hasil = app(NotifikasiWaService::class)->kirim(
            $this->admin,
            '2026-11-18',
            (int) $r['armada']->id_armada
        );

        $this->assertSame(1, $hasil['jumlah']);
    }

    public function test_tombol_kirim_tetap_menjalankan_worker_saat_semua_masih_menunggu(): void
    {
        Queue::fake();

        $r = $this->buatRute(['no_wa' => '081234567890']);
        $this->buatNotifikasi($r['jadwal'], 'menunggu');

        $this->mock(PemicuAntreanWa::class, static function ($mock): void {
            $mock->shouldReceive('jalankan')->once()->andReturn(true);
        });

        $hasil = app(NotifikasiWaService::class)->kirim(
            $this->admin,
            '2026-11-18',
            (int) $r['armada']->id_armada
        );

        $this->assertSame(0, $hasil['jumlah']);
        $this->assertSame(1, $hasil['dilewati']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function alasanPermanen(): array
    {
        return [
            'target invalid' => ['target invalid'],
            'token invalid' => ['token invalid'],
            'insufficient quota' => ['insufficient quota'],
        ];
    }

    #[DataProvider('alasanPermanen')]
    public function test_gagal_permanen_langsung_gagal_tanpa_retry(string $alasan): void
    {
        Config::set('whatsapp.driver', 'fonnte');
        Config::set('whatsapp.fonnte_token', 'token-uji');

        Http::fake([
            'https://api.fonnte.com/send' => Http::response([
                'status' => false,
                'reason' => $alasan,
            ], 200),
        ]);

        $r = $this->buatRute();
        $notif = $this->buatNotifikasi($r['jadwal']);
        $job = new KirimNotifikasiWa((int) $notif->id_notif);

        $job->handle(app(WhatsAppGateway::class));

        $notif->refresh();
        $this->assertSame('gagal', $notif->status_kirim);
        $this->assertSame(1, (int) $notif->percobaan);
        $this->assertStringContainsString($alasan, (string) $notif->respons_gateway);
        Http::assertSentCount(1);
    }

    public function test_timeout_dilempar_untuk_retry_dan_failed_menandai_gagal(): void
    {
        Config::set('whatsapp.driver', 'fonnte');
        Config::set('whatsapp.fonnte_token', 'token-uji');

        Http::fake(static function () {
            throw new ConnectionException('Operation timed out');
        });

        $r = $this->buatRute();
        $notif = $this->buatNotifikasi($r['jadwal']);
        $job = new KirimNotifikasiWa((int) $notif->id_notif);

        $this->assertSame(3, $job->tries);
        $this->assertSame([30, 120], $job->backoff);

        try {
            $job->handle(app(WhatsAppGateway::class));
            $this->fail('Timeout seharusnya dilempar agar job di-retry.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Koneksi ke gateway WhatsApp', $e->getMessage());
        }

        $notif->refresh();
        $this->assertSame('menunggu', $notif->status_kirim);
        $this->assertSame(1, (int) $notif->percobaan);

        $job->failed(new RuntimeException('Percobaan habis.'));

        $notif->refresh();
        $this->assertSame('gagal', $notif->status_kirim);
    }

    public function test_kirim_ulang_mengubah_gagal_menjadi_menunggu_lalu_terkirim(): void
    {
        $r = $this->buatRute();
        $notif = $this->buatNotifikasi($r['jadwal'], 'gagal', null, 2);

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.notifikasi.ulang', [
                'tanggal' => '2026-11-18',
                'notif' => $notif->id_notif,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.jadwal.index', [
                'tanggal' => '2026-11-18',
                'armada' => $r['armada']->id_armada,
            ]));

        $notif->refresh();
        $this->assertSame('terkirim', $notif->status_kirim);
        $this->assertSame(1, (int) $notif->percobaan);
        $this->assertNotNull($notif->id_pesan_gateway);

        $audit = AuditLog::query()
            ->where('tabel_terkait', 'notifikasi_wa')
            ->where('aksi', 'ubah')
            ->firstOrFail();

        $this->assertSame('gagal', $audit->data_lama['status_kirim']);
        $this->assertSame('menunggu', $audit->data_baru['status_kirim']);
        $this->assertSame('Kirim ulang notifikasi WhatsApp.', $audit->alasan);
    }

    public function test_menunggu_terlalu_lama_bisa_dikirim_ulang_manual(): void
    {
        $r = $this->buatRute();
        $notif = $this->buatNotifikasi($r['jadwal'], 'menunggu', null, 1);

        // Simulasikan worker antrean yang tidak pernah memproses baris ini.
        DB::table('notifikasi_wa')->where('id_notif', $notif->id_notif)->update([
            'updated_at' => now()->subMinutes(NotifikasiWa::MENIT_BATAS_MENUNGGU + 5),
        ]);

        $notif->refresh();
        $this->assertTrue($notif->bisaKirimUlang());

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.notifikasi.ulang', [
                'tanggal' => '2026-11-18',
                'notif' => $notif->id_notif,
            ]))
            ->assertSessionHasNoErrors();

        $notif->refresh();
        $this->assertSame('terkirim', $notif->status_kirim);

        $audit = AuditLog::query()
            ->where('tabel_terkait', 'notifikasi_wa')
            ->where('aksi', 'ubah')
            ->firstOrFail();

        $this->assertSame('menunggu', $audit->data_lama['status_kirim']);
        $this->assertSame('menunggu', $audit->data_baru['status_kirim']);
    }

    public function test_menunggu_baru_belum_bisa_dikirim_ulang(): void
    {
        $r = $this->buatRute();
        $notif = $this->buatNotifikasi($r['jadwal'], 'menunggu', null, 0);

        $this->assertFalse($notif->bisaKirimUlang());

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.notifikasi.ulang', [
                'tanggal' => '2026-11-18',
                'notif' => $notif->id_notif,
            ]))
            ->assertSessionHasErrors('jadwal');

        $notif->refresh();
        $this->assertSame('menunggu', $notif->status_kirim);
        $this->assertSame(0, (int) $notif->percobaan);
    }

    public function test_menekan_tombol_kirim_dua_kali_tidak_membuat_notifikasi_ganda(): void
    {
        Queue::fake();

        $r = $this->buatRute();
        $url = route('admin.jadwal.notifikasi', ['tanggal' => '2026-11-18']);

        $this->actingAs($this->admin)
            ->post($url, ['id_armada' => $r['armada']->id_armada])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin)
            ->post($url, ['id_armada' => $r['armada']->id_armada])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, NotifikasiWa::query()->count());
        $this->assertSame('menunggu', NotifikasiWa::query()->firstOrFail()->status_kirim);
        Queue::assertPushed(KirimNotifikasiWa::class, 1);
    }

    public function test_jeda_kirim_enam_notifikasi_kumulatif_dan_strict_naik(): void
    {
        Queue::fake();
        Carbon::setTestNow(Carbon::parse('2026-11-18 07:00:00'));

        try {
            $armada = null;

            for ($i = 1; $i <= 6; $i++) {
                $r = $this->buatRute([
                    'kode' => 'PKL-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                    'kuota' => 100 + $i,
                    'armada' => $armada,
                    'urutan' => $i,
                    'no_wa' => '62812345678'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                ]);
                $armada = $r['armada'];
            }

            $this->actingAs($this->admin)
                ->post(route('admin.jadwal.notifikasi', ['tanggal' => '2026-11-18']), [
                    'id_armada' => $armada->id_armada,
                ])
                ->assertSessionHasNoErrors();

            $this->assertSame(6, NotifikasiWa::query()->count());

            $pekerjaan = Queue::pushed(KirimNotifikasiWa::class);
            $this->assertCount(6, $pekerjaan);

            $delay = $pekerjaan
                ->map(static fn (KirimNotifikasiWa $job) => $job->delay->getTimestamp())
                ->values();

            $this->assertSame(now()->getTimestamp() + 2, $delay[0]);
            $this->assertCount(6, $delay->unique());

            for ($i = 1; $i < $delay->count(); $i++) {
                $selisih = $delay[$i] - $delay[$i - 1];

                $this->assertGreaterThanOrEqual(2, $selisih);
                $this->assertLessThanOrEqual(5, $selisih);
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_kirim_semua_armada_membuat_notifikasi_untuk_setiap_jadwal(): void
    {
        Queue::fake();

        $r1 = $this->buatRute(['kode' => 'PKL-001', 'kuota' => 100]);
        $r2 = $this->buatRute(['kode' => 'PKL-002', 'kuota' => 200]);

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.notifikasi.semua', ['tanggal' => '2026-11-18']))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, NotifikasiWa::query()->count());
        $this->assertSame(2, NotifikasiWa::query()
            ->whereIn('id_jadwal', [$r1['jadwal']->id_jadwal, $r2['jadwal']->id_jadwal])
            ->count());
        Queue::assertPushed(KirimNotifikasiWa::class, 2);
    }

    public function test_kuota_berubah_setelah_notifikasi_ditandai_dan_dikirim_lagi(): void
    {
        Queue::fake();

        $r = $this->buatRute();
        $notif = $this->buatNotifikasi(
            $r['jadwal'],
            'terkirim',
            '2026-11-18 08:00:00',
            1
        );

        DB::table('kuota_harian')
            ->where('id_kuota', $r['kuota']->id_kuota)
            ->update(['updated_at' => '2026-11-18 09:00:00']);

        $this->actingAs($this->admin)
            ->get(route('admin.jadwal.index', [
                'tanggal' => '2026-11-18',
                'armada' => $r['armada']->id_armada,
            ]))
            ->assertOk()
            ->assertSeeText('Kuota berubah setelah notifikasi');

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.notifikasi', ['tanggal' => '2026-11-18']), [
                'id_armada' => $r['armada']->id_armada,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, NotifikasiWa::query()->count());
        $this->assertDatabaseHas('notifikasi_wa', [
            'id_notif' => $notif->id_notif,
            'status_kirim' => 'terkirim',
        ]);
        $this->assertSame(1, NotifikasiWa::query()
            ->where('id_jadwal', $r['jadwal']->id_jadwal)
            ->where('status_kirim', 'menunggu')
            ->count());
    }

    public function test_status_json_per_tanggal_dan_armada(): void
    {
        $r = $this->buatRute();
        $notif = $this->buatNotifikasi($r['jadwal'], 'gagal', null, 1);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.jadwal.status', [
                'tanggal' => '2026-11-18',
                'armada' => $r['armada']->id_armada,
            ]));

        $response->assertOk()
            ->assertJsonPath('tanggal', '2026-11-18')
            ->assertJsonPath('data.0.id_jadwal', (int) $r['jadwal']->id_jadwal)
            ->assertJsonPath('data.0.id_notif', (int) $notif->id_notif)
            ->assertJsonPath('data.0.status_kirim', 'gagal')
            ->assertJsonPath('data.0.bisa_kirim_ulang', true)
            ->assertJsonPath('data.0.kuota_berubah', false);

        $this->assertArrayNotHasKey('token', $response->json('data.0'));
    }

    public function test_halaman_jadwal_menampilkan_tombol_notifikasi_dan_kirim_ulang(): void
    {
        $r = $this->buatRute();
        $this->buatNotifikasi($r['jadwal'], 'gagal', null, 1);

        $this->actingAs($this->admin)
            ->get(route('admin.jadwal.index', [
                'tanggal' => '2026-11-18',
                'armada' => $r['armada']->id_armada,
            ]))
            ->assertOk()
            ->assertSeeText('Status WhatsApp')
            ->assertSeeText('Kirim Notifikasi')
            ->assertSeeText('Kirim Notifikasi Semua Armada')
            ->assertSeeText('Kirim Ulang');
    }

    public function test_hanya_admin_yang_boleh_mengirim_notifikasi(): void
    {
        $r = $this->buatRute();

        $pemilik = User::factory()->create(['role' => 'pemilik', 'status' => 'aktif']);
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);

        foreach ([$pemilik, $supir] as $pengguna) {
            $this->actingAs($pengguna)
                ->post(route('admin.jadwal.notifikasi', ['tanggal' => '2026-11-18']), [
                    'id_armada' => $r['armada']->id_armada,
                ])
                ->assertForbidden();

            $this->actingAs($pengguna)
                ->post(route('admin.jadwal.notifikasi.semua', ['tanggal' => '2026-11-18']))
                ->assertForbidden();

            $this->actingAs($pengguna)
                ->get(route('admin.jadwal.status', ['tanggal' => '2026-11-18']))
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

        $armada = $opsi['armada'] ?? null;

        if (! $armada instanceof Armada) {
            $this->urutArmada++;
            $armada = Armada::create([
                'nama_armada' => 'Armada '.$this->urutArmada,
                'nopol' => (string) ($opsi['nopol'] ?? ('B '.str_pad((string) $this->urutArmada, 4, '0', STR_PAD_LEFT).' UJI')),
                'area' => $area,
                'kapasitas' => 1000,
                'id_supir' => $opsi['supir']?->id_user ?? null,
                'status' => 'aktif',
            ]);
        }

        $jadwal = JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $kuota->id_kuota,
            'tanggal' => $tanggal,
            'urutan_kunjungan' => (int) ($opsi['urutan'] ?? 1),
        ]);

        $jadwal->load('kuotaHarian.pangkalan', 'armada.supir');

        return compact('saHarian', 'pangkalan', 'kuota', 'armada', 'jadwal');
    }

    private function buatSa(string $tanggal, int $jumlah): SaHarian
    {
        $this->urutSa++;

        $sa = SuratAlokasi::create([
            'nomor_sa' => 'SA-WA-'.$this->urutSa,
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

    private function buatNotifikasi(
        JadwalRute $jadwal,
        string $status = 'menunggu',
        ?string $waktuKirim = null,
        int $percobaan = 0
    ): NotifikasiWa {
        $jadwal->loadMissing('kuotaHarian.pangkalan');
        $pangkalan = $jadwal->kuotaHarian->pangkalan;

        return NotifikasiWa::create([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'jenis_notif' => 'jadwal',
            'pesan' => PesanTemplate::jadwalKirim($jadwal),
            'status_kirim' => $status,
            'waktu_kirim' => $waktuKirim,
            'nomor_tujuan' => (string) $pangkalan->no_wa,
            'id_jadwal' => $jadwal->id_jadwal,
            'id_pengalihan' => null,
            'percobaan' => $percobaan,
        ]);
    }
}
