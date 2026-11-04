<?php

namespace Tests\Feature;

use App\Models\Armada;
use App\Models\AuditLog;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\NotifikasiWa;
use App\Models\Pangkalan;
use App\Models\Realisasi;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * US-05 Jadwal Rute (docs/07-antarmuka.md bagian 06).
 */
class JadwalRuteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $urutSa = 0;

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

    public function test_kuota_nol_tidak_bisa_dijadwalkan(): void
    {
        $f = $this->siapkanKuota(['PKL-000' => 0]);
        $armada = $this->armada('Armada 1', 'B 9001 UJI');

        $response = $this->actingAs($this->admin)
            ->post(route('admin.jadwal.simpan', ['tanggal' => '2026-08-24']), [
                'id_armada' => $armada->id_armada,
                'tambah' => [$f['kuota']['PKL-000']->id_kuota],
            ]);

        $response->assertSessionHasErrors('jadwal');
        $this->assertStringContainsString(
            'Kuota 0 tidak bisa dijadwalkan',
            session('errors')->first('jadwal')
        );
        $this->assertDatabaseCount('jadwal_rute', 0);
    }

    public function test_kuota_tidak_bisa_masuk_dua_rute(): void
    {
        $f = $this->siapkanKuota(['PKL-001' => 100]);
        $armada1 = $this->armada('Armada 1', 'B 9001 UJI');
        $armada2 = $this->armada('Armada 2', 'B 9002 UJI');
        $idKuota = $f['kuota']['PKL-001']->id_kuota;

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.simpan', ['tanggal' => '2026-08-24']), [
                'id_armada' => $armada1->id_armada,
                'tambah' => [$idKuota],
            ])
            ->assertSessionHasNoErrors();

        $response = $this->actingAs($this->admin)
            ->post(route('admin.jadwal.simpan', ['tanggal' => '2026-08-24']), [
                'id_armada' => $armada2->id_armada,
                'tambah' => [$idKuota],
            ]);

        $response->assertSessionHasErrors('jadwal');
        $this->assertStringContainsString('sudah masuk rute lain', session('errors')->first('jadwal'));
        $this->assertSame(1, JadwalRute::query()->count());
        $this->assertSame(
            $armada1->id_armada,
            (int) JadwalRute::query()->firstOrFail()->id_armada
        );
    }

    public function test_urutan_unik_per_armada_per_tanggal_dan_bisa_diubah(): void
    {
        $f = $this->siapkanKuota([
            'PKL-001' => 100,
            'PKL-002' => 200,
            'PKL-003' => 90,
        ]);
        $armada1 = $this->armada('Armada 1', 'B 9001 UJI');
        $armada2 = $this->armada('Armada 2', 'B 9002 UJI');

        $q1 = $f['kuota']['PKL-001']->id_kuota;
        $q2 = $f['kuota']['PKL-002']->id_kuota;
        $q3 = $f['kuota']['PKL-003']->id_kuota;

        // Daftar kuota lengkap juga boleh dikirim langsung; urutan mengikuti pilihan.
        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.simpan', ['tanggal' => '2026-08-24']), [
                'id_armada' => $armada1->id_armada,
                'kuota' => [$q2, $q1],
            ])
            ->assertSessionHasNoErrors();

        $rute1 = JadwalRute::query()
            ->where('id_armada', $armada1->id_armada)
            ->orderBy('urutan_kunjungan')
            ->get()
            ->keyBy('id_kuota');

        $this->assertSame(1, (int) $rute1[$q2]->urutan_kunjungan);
        $this->assertSame(2, (int) $rute1[$q1]->urutan_kunjungan);
        $this->assertCount(2, $rute1->pluck('urutan_kunjungan')->unique());

        // Armada lain boleh memakai urutan 1 pada tanggal yang sama.
        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.simpan', ['tanggal' => '2026-08-24']), [
                'id_armada' => $armada2->id_armada,
                'tambah' => [$q3],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, (int) JadwalRute::query()
            ->where('id_armada', $armada2->id_armada)
            ->whereDate('tanggal', '2026-08-24')
            ->value('urutan_kunjungan'));

        // Tukar urutan rute armada 1.
        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.simpan', ['tanggal' => '2026-08-24']), [
                'id_armada' => $armada1->id_armada,
                'kuota' => [$q1, $q2],
            ])
            ->assertSessionHasNoErrors();

        $rute1 = JadwalRute::query()
            ->where('id_armada', $armada1->id_armada)
            ->orderBy('urutan_kunjungan')
            ->get()
            ->keyBy('id_kuota');

        $this->assertSame(1, (int) $rute1[$q1]->urutan_kunjungan);
        $this->assertSame(2, (int) $rute1[$q2]->urutan_kunjungan);
        $this->assertCount(2, $rute1->pluck('urutan_kunjungan')->unique());

        $this->assertSame(3, AuditLog::query()
            ->where('tabel_terkait', 'jadwal_rute')
            ->where('aksi', 'tambah')
            ->count());
        $this->assertSame(2, AuditLog::query()
            ->where('tabel_terkait', 'jadwal_rute')
            ->where('aksi', 'ubah')
            ->count());
    }

    public function test_hapus_jadwal_merapikan_urutan_mengembalikan_kuota_dan_diaudit(): void
    {
        $f = $this->siapkanKuota([
            'PKL-001' => 100,
            'PKL-002' => 200,
            'PKL-003' => 90,
        ]);
        $armada = $this->armada('Armada 1', 'B 9001 UJI');

        $q1 = (int) $f['kuota']['PKL-001']->id_kuota;
        $q2 = (int) $f['kuota']['PKL-002']->id_kuota;
        $q3 = (int) $f['kuota']['PKL-003']->id_kuota;

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.simpan', ['tanggal' => '2026-08-24']), [
                'id_armada' => $armada->id_armada,
                'kuota' => [$q1, $q2, $q3],
            ])
            ->assertSessionHasNoErrors();

        $jadwal2 = JadwalRute::query()->where('id_kuota', $q2)->firstOrFail();
        $jadwal3 = JadwalRute::query()->where('id_kuota', $q3)->firstOrFail();

        // Notifikasi yang belum terkirim tidak menghalangi hapus dan ikut dibersihkan.
        $notif = NotifikasiWa::create([
            'id_pangkalan' => $f['kuota']['PKL-002']->id_pangkalan,
            'jenis_notif' => 'jadwal',
            'pesan' => 'Jadwal uji',
            'status_kirim' => 'gagal',
            'waktu_kirim' => null,
            'nomor_tujuan' => '6281234567890',
            'id_jadwal' => $jadwal2->id_jadwal,
            'id_pengalihan' => null,
            'percobaan' => 1,
        ]);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.jadwal.hapus', [
                'tanggal' => '2026-08-24',
                'jadwal' => $jadwal2->id_jadwal,
            ]));

        $response->assertRedirect(route('admin.jadwal.index', [
            'tanggal' => '2026-08-24',
            'armada' => $armada->id_armada,
        ]));
        $response->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('jadwal_rute', ['id_jadwal' => $jadwal2->id_jadwal]);
        $this->assertDatabaseMissing('notifikasi_wa', ['id_notif' => $notif->id_notif]);

        $sisa = JadwalRute::query()
            ->where('id_armada', $armada->id_armada)
            ->orderBy('urutan_kunjungan')
            ->get();

        $this->assertSame(
            [$q1, $q3],
            $sisa->pluck('id_kuota')->map(static fn ($id) => (int) $id)->all()
        );
        $this->assertSame(
            [1, 2],
            $sisa->pluck('urutan_kunjungan')->map(static fn ($urutan) => (int) $urutan)->all()
        );

        $hapus = AuditLog::query()
            ->where('tabel_terkait', 'jadwal_rute')
            ->where('aksi', 'hapus')
            ->firstOrFail();

        $this->assertSame((int) $jadwal2->id_jadwal, (int) $hapus->id_record);
        $this->assertSame($q2, (int) $hapus->data_lama['id_kuota']);
        $this->assertSame(2, (int) $hapus->data_lama['urutan_kunjungan']);
        $this->assertSame(1, AuditLog::query()
            ->where('tabel_terkait', 'jadwal_rute')
            ->where('aksi', 'ubah')
            ->where('id_record', $jadwal3->id_jadwal)
            ->count());

        // Kuota yang dihapus kembali muncul pada daftar kuota tersedia.
        $this->actingAs($this->admin)
            ->get(route('admin.jadwal.index', [
                'tanggal' => '2026-08-24',
                'armada' => $armada->id_armada,
            ]))
            ->assertOk()
            ->assertSee('PKL-002');
    }

    public function test_hapus_jadwal_ditolak_bila_sudah_punya_realisasi(): void
    {
        $f = $this->siapkanKuota(['PKL-001' => 100]);
        $armada = $this->armada('Armada 1', 'B 9001 UJI');
        $idKuota = (int) $f['kuota']['PKL-001']->id_kuota;

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.simpan', ['tanggal' => '2026-08-24']), [
                'id_armada' => $armada->id_armada,
                'tambah' => [$idKuota],
            ])
            ->assertSessionHasNoErrors();

        $jadwal = JadwalRute::query()->where('id_kuota', $idKuota)->firstOrFail();

        Realisasi::create([
            'id_jadwal' => $jadwal->id_jadwal,
            'tabung_terkirim' => 100,
            'sisa_kuota' => 0,
            'ttd_surat_jalan' => true,
            'waktu_konfirmasi' => '2026-08-24 10:00:00',
            'id_user' => $this->admin->id_user,
            'status' => 'dikonfirmasi',
        ]);

        $response = $this->from(route('admin.jadwal.index', [
            'tanggal' => '2026-08-24',
            'armada' => $armada->id_armada,
        ]))->actingAs($this->admin)
            ->post(route('admin.jadwal.hapus', [
                'tanggal' => '2026-08-24',
                'jadwal' => $jadwal->id_jadwal,
            ]));

        $response->assertSessionHasErrors('jadwal');
        $this->assertStringContainsString(
            'sudah punya realisasi',
            session('errors')->first('jadwal')
        );
        $this->assertDatabaseHas('jadwal_rute', ['id_jadwal' => $jadwal->id_jadwal]);
        $this->assertSame(0, AuditLog::query()
            ->where('tabel_terkait', 'jadwal_rute')
            ->where('aksi', 'hapus')
            ->count());
    }

    public function test_hapus_jadwal_ditolak_bila_notifikasi_wa_sudah_terkirim(): void
    {
        $f = $this->siapkanKuota(['PKL-001' => 100]);
        $armada = $this->armada('Armada 1', 'B 9001 UJI');
        $idKuota = (int) $f['kuota']['PKL-001']->id_kuota;

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.simpan', ['tanggal' => '2026-08-24']), [
                'id_armada' => $armada->id_armada,
                'tambah' => [$idKuota],
            ])
            ->assertSessionHasNoErrors();

        $jadwal = JadwalRute::query()->where('id_kuota', $idKuota)->firstOrFail();

        NotifikasiWa::create([
            'id_pangkalan' => $f['kuota']['PKL-001']->id_pangkalan,
            'jenis_notif' => 'jadwal',
            'pesan' => 'Jadwal uji',
            'status_kirim' => 'terkirim',
            'waktu_kirim' => '2026-08-24 08:00:00',
            'nomor_tujuan' => '6281234567890',
            'id_jadwal' => $jadwal->id_jadwal,
            'id_pengalihan' => null,
            'percobaan' => 1,
        ]);

        $response = $this->from(route('admin.jadwal.index', [
            'tanggal' => '2026-08-24',
            'armada' => $armada->id_armada,
        ]))->actingAs($this->admin)
            ->post(route('admin.jadwal.hapus', [
                'tanggal' => '2026-08-24',
                'jadwal' => $jadwal->id_jadwal,
            ]));

        $response->assertSessionHasErrors('jadwal');
        $this->assertStringContainsString(
            'sudah mengirim WhatsApp',
            session('errors')->first('jadwal')
        );
        $this->assertDatabaseHas('jadwal_rute', ['id_jadwal' => $jadwal->id_jadwal]);
        $this->assertSame(0, AuditLog::query()
            ->where('tabel_terkait', 'jadwal_rute')
            ->where('aksi', 'hapus')
            ->count());
    }

    public function test_halaman_jadwal_hanya_untuk_admin(): void
    {
        $this->siapkanKuota(['PKL-001' => 100]);
        $armada = $this->armada('Armada 1', 'B 9001 UJI');
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
        $pemilik = User::factory()->create(['role' => 'pemilik', 'status' => 'aktif']);

        $this->actingAs($this->admin)
            ->get(route('admin.jadwal.index'))
            ->assertOk()
            ->assertSee('Penjadwalan Rute Harian');

        $this->actingAs($supir)->get(route('admin.jadwal.index'))->assertForbidden();
        $this->actingAs($pemilik)->get(route('admin.jadwal.index'))->assertForbidden();

        $this->actingAs($pemilik)
            ->post(route('admin.jadwal.simpan', ['tanggal' => '2026-08-24']), [
                'id_armada' => $armada->id_armada,
            ])
            ->assertForbidden();
    }

    /**
     * @param  array<string, int>  $kuotaPerKode
     * @return array{saHarian: SaHarian, kuota: array<string, KuotaHarian>}
     */
    private function siapkanKuota(array $kuotaPerKode): array
    {
        $sa = $this->buatSa([
            '2026-08-24' => max(1, array_sum($kuotaPerKode)),
        ]);
        $saHarian = $sa->saHarian()->whereDate('tanggal', '2026-08-24')->firstOrFail();

        $kuota = [];
        $nomor = 0;

        foreach ($kuotaPerKode as $kode => $jumlah) {
            $nomor++;
            $pangkalan = Pangkalan::create([
                'kode_pangkalan' => $kode,
                'nama_pangkalan' => 'Pangkalan '.$kode,
                'alamat' => 'Alamat '.$kode,
                'area' => 'Area 1',
                'no_wa' => '62812345678'.str_pad((string) $nomor, 2, '0', STR_PAD_LEFT),
                'kontrak_bulanan' => null,
                'indeks' => null,
                'frekuensi_kirim' => 3,
                'pangkalan_besar' => false,
                'status' => 'aktif',
            ]);

            $kuota[$kode] = KuotaHarian::create([
                'id_sa_harian' => $saHarian->id_sa_harian,
                'id_pangkalan' => $pangkalan->id_pangkalan,
                'tanggal' => '2026-08-24',
                'usulan_awal' => $jumlah,
                'kuota_tabung' => $jumlah,
                'status_batas' => 'aman',
                'usulan_manual' => false,
                'alasan_ubah' => null,
                'id_user' => $this->admin->id_user,
            ]);
        }

        return ['saHarian' => $saHarian, 'kuota' => $kuota];
    }

    /**
     * @param  array<string, int>  $jumlahPerTanggal
     */
    private function buatSa(array $jumlahPerTanggal): SuratAlokasi
    {
        $this->urutSa++;
        $tanggal = array_keys($jumlahPerTanggal);
        sort($tanggal);

        $sa = SuratAlokasi::create([
            'nomor_sa' => 'SA-JADWAL-'.$this->urutSa,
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

    private function armada(string $nama, string $nopol): Armada
    {
        return Armada::create([
            'nama_armada' => $nama,
            'nopol' => $nopol,
            'kapasitas' => 1000,
            'id_supir' => null,
            'status' => 'aktif',
        ]);
    }
}
