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
 * US-04 Pembagian Kuota (docs/03-aturan-bisnis.md bagian 3, docs/07-antarmuka.md 05).
 *
 * Fixture mengikuti tabel "Contoh lengkap": SA 24–29 Agustus 2026 @3.080,
 * W = 18.480, D tanggal 24 Agustus = 3.080.
 */
class PembagianKuotaTest extends TestCase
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

    // =====================================================================
    // Simpan + audit
    // =====================================================================

    public function test_admin_dapat_menyimpan_pembagian_dan_audit_tercatat(): void
    {
        $f = $this->siapkanContohLengkap();

        $response = $this->from(route('admin.pembagian.index', ['sa_harian' => $f['saHarian']->id_sa_harian]))
            ->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [
                    $f['p1']->id_pangkalan,
                    $f['p2']->id_pangkalan,
                    $f['p3']->id_pangkalan,
                    $f['p4']->id_pangkalan,
                    $f['p5']->id_pangkalan,
                ],
                'usulan' => [$f['p5']->id_pangkalan => 50],
                'alasan' => 'Permintaan khusus PKL-005',
            ]);

        $response->assertRedirect(route('admin.pembagian.index', [
            'sa_harian' => $f['saHarian']->id_sa_harian,
        ]));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status');

        $kuota = KuotaHarian::query()
            ->where('id_sa_harian', $f['saHarian']->id_sa_harian)
            ->get()
            ->keyBy('id_pangkalan');

        $this->assertCount(5, $kuota);

        $this->assertSame([25, 25, 'aman', false], $this->ringkasKuota($kuota[$f['p1']->id_pangkalan]));
        $this->assertSame([130, 125, 'dipotong_harian', false], $this->ringkasKuota($kuota[$f['p2']->id_pangkalan]));
        $this->assertSame([140, 140, 'melampaui_standar', false], $this->ringkasKuota($kuota[$f['p3']->id_pangkalan]));
        $this->assertSame([100, 40, 'dipotong_bulanan', false], $this->ringkasKuota($kuota[$f['p4']->id_pangkalan]));
        $this->assertSame([50, 50, 'aman', true], $this->ringkasKuota($kuota[$f['p5']->id_pangkalan]));

        $this->assertSame('Permintaan khusus PKL-005', $kuota[$f['p5']->id_pangkalan]->alasan_ubah);

        $log = AuditLog::query()
            ->where('tabel_terkait', 'kuota_harian')
            ->where('aksi', 'tambah')
            ->orderBy('seq')
            ->get();

        $this->assertCount(5, $log);
        $this->assertSame([1, 2, 3, 4, 5], $log->pluck('seq')->all());
        $this->assertSame($this->admin->id_user, $log[0]->id_user);
        $this->assertSame('Permintaan khusus PKL-005', $log->firstWhere('id_record', $kuota[$f['p5']->id_pangkalan]->id_kuota)->alasan);

        // R3 dicatat sebagai audit tersendiri, bukan menempel pada audit tambah.
        $auditR3 = AuditLog::query()
            ->where('tabel_terkait', 'kuota_harian')
            ->where('aksi', 'ubah')
            ->where('id_record', $kuota[$f['p3']->id_pangkalan]->id_kuota)
            ->where('alasan', 'R3: pangkalan besar melampaui batas standar (usulan 140, total bulan 0)')
            ->firstOrFail();

        $this->assertSame('melampaui_standar', $auditR3->data_baru['status_batas']);
    }

    public function test_hitung_dan_simpan_menolak_tanpa_centang_tetapi_satu_pangkalan_tetap_bisa_disimpan(): void
    {
        $f = $this->siapkanContohLengkap();
        $this->armada('Armada 1', 'Area 1');

        $this->actingAs($this->admin)
            ->postJson(route('admin.pembagian.hitung', $f['saHarian']), [
                'dicentang' => [],
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.dicentang.0', 'Pilih minimal satu pangkalan');

        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [])
            ->assertSessionHasErrors(['dicentang' => 'Pilih minimal satu pangkalan']);

        $this->assertSame(0, KuotaHarian::query()
            ->where('id_sa_harian', $f['saHarian']->id_sa_harian)
            ->count());

        // Satu pangkalan sudah cukup untuk menyimpan dan membuat rute otomatis.
        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p1']->id_pangkalan],
            ])
            ->assertSessionHasNoErrors();

        $kuotaP1 = KuotaHarian::query()
            ->where('id_sa_harian', $f['saHarian']->id_sa_harian)
            ->where('id_pangkalan', $f['p1']->id_pangkalan)
            ->firstOrFail();

        $this->assertDatabaseHas('jadwal_rute', ['id_kuota' => $kuotaP1->id_kuota]);

        // Pembagian tersimpan tetap bisa diubah: tambah lalu kurangi centang,
        // dan sinkronisasi rute ikut menghapus jadwal yang tidak dipilih.
        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [
                    $f['p1']->id_pangkalan,
                    $f['p2']->id_pangkalan,
                ],
            ])
            ->assertSessionHasNoErrors();

        $idKuotaP2 = (int) KuotaHarian::query()
            ->where('id_sa_harian', $f['saHarian']->id_sa_harian)
            ->where('id_pangkalan', $f['p2']->id_pangkalan)
            ->value('id_kuota');

        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p1']->id_pangkalan],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('kuota_harian', ['id_kuota' => $idKuotaP2]);
        $this->assertDatabaseMissing('jadwal_rute', ['id_kuota' => $idKuotaP2]);
        $this->assertDatabaseHas('jadwal_rute', ['id_kuota' => $kuotaP1->id_kuota]);
    }

    public function test_setiap_baris_melampaui_standar_mendapat_audit_tersendiri_saat_disimpan(): void
    {
        $f = $this->siapkanContohLengkap();

        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p3']->id_pangkalan],
            ])
            ->assertSessionHasNoErrors();

        $kuota = KuotaHarian::query()
            ->where('id_sa_harian', $f['saHarian']->id_sa_harian)
            ->where('id_pangkalan', $f['p3']->id_pangkalan)
            ->firstOrFail();

        $this->assertSame('melampaui_standar', $kuota->status_batas);

        $log = AuditLog::query()
            ->where('tabel_terkait', 'kuota_harian')
            ->where('id_record', $kuota->id_kuota)
            ->orderBy('seq')
            ->get();

        $this->assertCount(2, $log);
        $this->assertSame('tambah', $log[0]->aksi);
        $this->assertNull($log[0]->alasan);
        $this->assertSame('ubah', $log[1]->aksi);
        $this->assertSame('R3: pangkalan besar melampaui batas standar (usulan 140, total bulan 0)', $log[1]->alasan);
        $this->assertSame('melampaui_standar', $log[1]->data_baru['status_batas']);

        // Simpan ulang tanpa perubahan tidak boleh menulis audit R3 baru.
        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p3']->id_pangkalan],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, AuditLog::query()
            ->where('tabel_terkait', 'kuota_harian')
            ->where('id_record', $kuota->id_kuota)
            ->count());

        $this->assertSame(1, AuditLog::query()
            ->where('tabel_terkait', 'kuota_harian')
            ->where('id_record', $kuota->id_kuota)
            ->where('alasan', 'R3: pangkalan besar melampaui batas standar (usulan 140, total bulan 0)')
            ->count());
    }

    // =====================================================================
    // R6, alasan, dan usulan wajib
    // =====================================================================

    public function test_pembagian_ditolak_bila_total_kuota_melebihi_sa_tanggal_ini(): void
    {
        $f = $this->siapkanContohLengkap([
            '2026-08-24' => 300,
            '2026-08-25' => 3636,
            '2026-08-26' => 3636,
            '2026-08-27' => 3636,
            '2026-08-28' => 3636,
            '2026-08-29' => 3636,
        ]);

        $response = $this->from(route('admin.pembagian.index'))
            ->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [
                    $f['p1']->id_pangkalan,
                    $f['p2']->id_pangkalan,
                    $f['p3']->id_pangkalan,
                    $f['p4']->id_pangkalan,
                ],
            ]);

        $response->assertSessionHasErrors('kuota');
        $this->assertStringContainsString('melebihi SA tanggal ini', session('errors')->first('kuota'));
        $this->assertSame(0, KuotaHarian::query()->where('id_sa_harian', $f['saHarian']->id_sa_harian)->count());
        $this->assertSame(0, AuditLog::query()->where('tabel_terkait', 'kuota_harian')->count());
    }

    public function test_usulan_manual_wajib_alasan(): void
    {
        $f = $this->siapkanContohLengkap();

        $response = $this->from(route('admin.pembagian.index'))
            ->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p1']->id_pangkalan],
                'usulan' => [$f['p1']->id_pangkalan => 30],
            ]);

        $response->assertSessionHasErrors('kuota');
        $this->assertStringContainsString('Alasan perubahan usulan wajib diisi', session('errors')->first('kuota'));
        $this->assertSame(0, KuotaHarian::query()->where('id_sa_harian', $f['saHarian']->id_sa_harian)->count());

        $this->from(route('admin.pembagian.index'))
            ->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p1']->id_pangkalan],
                'usulan' => [$f['p1']->id_pangkalan => 30],
                'alasan' => 'Permintaan mendadak',
            ])
            ->assertSessionHasNoErrors();

        $baris = KuotaHarian::query()
            ->where('id_sa_harian', $f['saHarian']->id_sa_harian)
            ->where('id_pangkalan', $f['p1']->id_pangkalan)
            ->firstOrFail();

        $this->assertSame(30, (int) $baris->usulan_awal);
        $this->assertSame(30, (int) $baris->kuota_tabung);
        $this->assertTrue((bool) $baris->usulan_manual);
        $this->assertSame('Permintaan mendadak', $baris->alasan_ubah);
    }

    public function test_pangkalan_tanpa_indeks_wajib_diisi_usulan_manual(): void
    {
        $f = $this->siapkanContohLengkap();

        // Pratinjau harus menandai baris ini sebagai `kosong` agar admin tahu wajib diisi.
        $pratinjau = $this->actingAs($this->admin)
            ->postJson(route('admin.pembagian.hitung', $f['saHarian']), [
                'dicentang' => [$f['p5']->id_pangkalan],
            ]);

        $pratinjau->assertOk()
            ->assertJsonPath('ringkasan.boleh_simpan', false);

        $baris = collect($pratinjau->json('baris'))->keyBy('id_pangkalan');
        $this->assertSame('kosong', $baris[$f['p5']->id_pangkalan]['status']);

        $response = $this->from(route('admin.pembagian.index'))
            ->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p5']->id_pangkalan],
            ]);

        $response->assertSessionHasErrors('kuota');
        $this->assertStringContainsString('PKL-005 masih berstatus kosong', session('errors')->first('kuota'));
        $this->assertSame(0, KuotaHarian::query()->where('id_sa_harian', $f['saHarian']->id_sa_harian)->count());
    }

    // =====================================================================
    // Kuota terkunci realisasi + penghapusan teraudit
    // =====================================================================

    public function test_kuota_yang_sudah_direalisasi_tidak_boleh_diubah_atau_dihapus(): void
    {
        $f = $this->siapkanContohLengkap();
        $lama = $this->catatKuota($f['saHarian'], $f['p1'], 25, 25);
        $this->kunciDenganRealisasi($lama);

        $response = $this->from(route('admin.pembagian.index'))
            ->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p1']->id_pangkalan],
                'usulan' => [$f['p1']->id_pangkalan => 30],
                'alasan' => 'Coba ubah kuota terkunci',
            ]);

        $response->assertSessionHasErrors('kuota');
        $this->assertStringContainsString('sudah punya realisasi sehingga tidak boleh diubah', session('errors')->first('kuota'));
        $this->assertSame(25, (int) $lama->fresh()->kuota_tabung);

        // Menghilangkan centang juga harus ditolak (bukan menghapus kuota terkunci).
        $response = $this->from(route('admin.pembagian.index'))
            ->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p2']->id_pangkalan],
            ]);

        $response->assertSessionHasErrors('kuota');
        $this->assertStringContainsString('tidak boleh dihapus', session('errors')->first('kuota'));
        $this->assertNotNull($lama->fresh());
    }

    public function test_kuota_dengan_wa_terkirim_tidak_boleh_dihapus_dari_pembagian(): void
    {
        $f = $this->siapkanContohLengkap();
        $lama = $this->catatKuota($f['saHarian'], $f['p1'], 25, 25);

        $armada = $this->armada('Armada Uji', 'Area 1');

        $jadwal = JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $lama->id_kuota,
            'tanggal' => $lama->tanggal->format('Y-m-d'),
            'urutan_kunjungan' => 1,
        ]);

        NotifikasiWa::create([
            'id_pangkalan' => $f['p1']->id_pangkalan,
            'jenis_notif' => 'jadwal',
            'pesan' => 'Jadwal uji',
            'status_kirim' => 'terkirim',
            'waktu_kirim' => '2026-08-24 08:00:00',
            'nomor_tujuan' => '6281234567890',
            'id_jadwal' => $jadwal->id_jadwal,
            'id_pengalihan' => null,
            'percobaan' => 1,
        ]);

        $response = $this->from(route('admin.pembagian.index', [
            'sa_harian' => $f['saHarian']->id_sa_harian,
        ]))->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p2']->id_pangkalan],
            ]);

        $response->assertSessionHasErrors('kuota');
        $this->assertStringContainsString(
            'notifikasi WhatsApp terkirim',
            session('errors')->first('kuota')
        );
        $this->assertNotNull($lama->fresh());
        $this->assertDatabaseHas('jadwal_rute', ['id_jadwal' => $jadwal->id_jadwal]);
    }

    public function test_pangkalan_tidak_dicentang_dihapus_dan_diaudit(): void
    {
        $f = $this->siapkanContohLengkap();
        $lama = $this->catatKuota($f['saHarian'], $f['p2'], 25, 25);

        $this->from(route('admin.pembagian.index'))
            ->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p1']->id_pangkalan],
            ])
            ->assertSessionHasNoErrors();

        $this->assertNull(KuotaHarian::query()->find($lama->id_kuota));
        $this->assertNotNull(KuotaHarian::query()
            ->where('id_sa_harian', $f['saHarian']->id_sa_harian)
            ->where('id_pangkalan', $f['p1']->id_pangkalan)
            ->first());

        $hapus = AuditLog::query()
            ->where('tabel_terkait', 'kuota_harian')
            ->where('aksi', 'hapus')
            ->firstOrFail();

        $this->assertSame($lama->id_kuota, $hapus->id_record);
        $this->assertSame($f['p2']->id_pangkalan, (int) $hapus->data_lama['id_pangkalan']);
        $this->assertNull($hapus->data_baru);
        $this->assertSame(25, (int) $hapus->data_lama['kuota_tabung']);
    }

    public function test_membatalkan_centang_kuota_menghapus_jadwal_dan_merapikan_urutan(): void
    {
        $f = $this->siapkanContohLengkap();
        $lama = $this->catatKuota($f['saHarian'], $f['p1'], 25, 25);
        $tetap = $this->catatKuota($f['saHarian'], $f['p3'], 25, 25);

        $armada = $this->armada('Armada Uji', 'Area 1');

        JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $lama->id_kuota,
            'tanggal' => $lama->tanggal->format('Y-m-d'),
            'urutan_kunjungan' => 1,
        ]);

        $jadwalTetap = JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $tetap->id_kuota,
            'tanggal' => $tetap->tanggal->format('Y-m-d'),
            'urutan_kunjungan' => 2,
        ]);

        $this->from(route('admin.pembagian.index', [
            'sa_harian' => $f['saHarian']->id_sa_harian,
        ]))->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p3']->id_pangkalan],
            ])
            ->assertSessionHasNoErrors();

        $this->assertNull(KuotaHarian::query()->find($lama->id_kuota));
        $this->assertDatabaseMissing('jadwal_rute', ['id_kuota' => $lama->id_kuota]);
        $this->assertSame(
            1,
            (int) $jadwalTetap->fresh()->urutan_kunjungan
        );

        $hapusJadwal = AuditLog::query()
            ->where('tabel_terkait', 'jadwal_rute')
            ->where('aksi', 'hapus')
            ->where('alasan', 'Rute otomatis dari pembagian kuota')
            ->firstOrFail();

        $this->assertSame($lama->id_kuota, (int) $hapusJadwal->data_lama['id_kuota']);
    }

    public function test_simpan_pembagian_membuat_rute_otomatis_sesuai_area(): void
    {
        $f = $this->siapkanContohLengkap();
        $f['p2']->update(['area' => 'Area 2']);

        $armada1 = $this->armada('Armada 1', 'Area 1');
        $armada2 = $this->armada('Armada 2', 'Area 2');

        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [
                    $f['p1']->id_pangkalan,
                    $f['p2']->id_pangkalan,
                    $f['p3']->id_pangkalan,
                    $f['p4']->id_pangkalan,
                    $f['p5']->id_pangkalan,
                ],
                'usulan' => [$f['p5']->id_pangkalan => 50],
                'alasan' => 'Permintaan khusus PKL-005',
            ])
            ->assertSessionHasNoErrors();

        $kuota = KuotaHarian::query()
            ->where('id_sa_harian', $f['saHarian']->id_sa_harian)
            ->get()
            ->keyBy('id_pangkalan');

        $jadwal = JadwalRute::query()->get()->keyBy('id_kuota');

        $this->assertCount(5, $jadwal);

        $this->assertSame(
            $armada2->id_armada,
            (int) $jadwal[$kuota[$f['p2']->id_pangkalan]->id_kuota]->id_armada
        );

        foreach ([$f['p1'], $f['p3'], $f['p4'], $f['p5']] as $pangkalan) {
            $this->assertSame(
                $armada1->id_armada,
                (int) $jadwal[$kuota[$pangkalan->id_pangkalan]->id_kuota]->id_armada
            );
        }

        $urutanArmada1 = JadwalRute::query()
            ->where('id_armada', $armada1->id_armada)
            ->orderBy('urutan_kunjungan')
            ->pluck('urutan_kunjungan')
            ->map(static fn ($urutan) => (int) $urutan)
            ->all();

        $this->assertSame([1, 2, 3, 4], $urutanArmada1);
        $this->assertSame(1, JadwalRute::query()
            ->where('id_armada', $armada2->id_armada)
            ->count());

        $this->assertSame(5, AuditLog::query()
            ->where('tabel_terkait', 'jadwal_rute')
            ->where('aksi', 'tambah')
            ->where('alasan', 'Rute otomatis dari pembagian kuota')
            ->count());

        // Kuota 0 (tidak dicentang) tidak memiliki jadwal.
        $this->assertDatabaseMissing('kuota_harian', [
            'id_sa_harian' => $f['saHarian']->id_sa_harian,
            'id_pangkalan' => $f['p6']->id_pangkalan,
        ]);
    }

    public function test_simpan_ulang_menghapus_menambah_dan_merapikan_rute(): void
    {
        $f = $this->siapkanContohLengkap();
        $this->armada('Armada 1', 'Area 1');

        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [
                    $f['p1']->id_pangkalan,
                    $f['p2']->id_pangkalan,
                    $f['p3']->id_pangkalan,
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(3, JadwalRute::query()->count());

        $idKuotaP2 = (int) KuotaHarian::query()
            ->where('id_sa_harian', $f['saHarian']->id_sa_harian)
            ->where('id_pangkalan', $f['p2']->id_pangkalan)
            ->value('id_kuota');

        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [
                    $f['p1']->id_pangkalan,
                    $f['p3']->id_pangkalan,
                    $f['p6']->id_pangkalan,
                ],
            ])
            ->assertSessionHasNoErrors();

        $kuota = KuotaHarian::query()
            ->where('id_sa_harian', $f['saHarian']->id_sa_harian)
            ->get()
            ->keyBy('id_pangkalan');

        $this->assertDatabaseMissing('kuota_harian', ['id_kuota' => $idKuotaP2]);
        $this->assertDatabaseMissing('jadwal_rute', ['id_kuota' => $idKuotaP2]);

        $jadwal = JadwalRute::query()
            ->orderBy('urutan_kunjungan')
            ->get();

        $this->assertSame(
            [
                (int) $kuota[$f['p1']->id_pangkalan]->id_kuota,
                (int) $kuota[$f['p3']->id_pangkalan]->id_kuota,
                (int) $kuota[$f['p6']->id_pangkalan]->id_kuota,
            ],
            $jadwal->pluck('id_kuota')->map(static fn ($id) => (int) $id)->all()
        );

        $this->assertSame(
            [1, 2, 3],
            $jadwal->pluck('urutan_kunjungan')->map(static fn ($urutan) => (int) $urutan)->all()
        );
    }

    public function test_pangkalan_area_tanpa_armada_belum_terjadwal_dan_bisa_manual(): void
    {
        $f = $this->siapkanContohLengkap();
        $f['p2']->update(['area' => 'Area 2']);
        $armada = $this->armada('Armada 1', 'Area 1');

        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [
                    $f['p1']->id_pangkalan,
                    $f['p2']->id_pangkalan,
                ],
            ])
            ->assertSessionHasNoErrors();

        $kuota = KuotaHarian::query()
            ->where('id_sa_harian', $f['saHarian']->id_sa_harian)
            ->get()
            ->keyBy('id_pangkalan');

        $this->assertDatabaseMissing('jadwal_rute', [
            'id_kuota' => $kuota[$f['p2']->id_pangkalan]->id_kuota,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.jadwal.index', [
                'tanggal' => '2026-08-24',
                'armada' => $armada->id_armada,
            ]))
            ->assertOk()
            ->assertSeeText('Area 2 belum punya armada')
            ->assertSeeText('PKL-002');

        $this->actingAs($this->admin)
            ->post(route('admin.jadwal.manual', ['tanggal' => '2026-08-24']), [
                'id_armada' => $armada->id_armada,
                'id_kuota' => $kuota[$f['p2']->id_pangkalan]->id_kuota,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('jadwal_rute', [
            'id_kuota' => $kuota[$f['p2']->id_pangkalan]->id_kuota,
            'id_armada' => $armada->id_armada,
        ]);
    }

    public function test_tombol_lanjut_ke_jadwal_membawa_tanggal_dan_aktif_setelah_disimpan(): void
    {
        $f = $this->siapkanContohLengkap();
        $halaman = route('admin.pembagian.index', [
            'sa_harian' => $f['saHarian']->id_sa_harian,
        ]);
        $tautanJadwal = route('admin.jadwal.index', [
            'tanggal' => $f['saHarian']->tanggal->format('Y-m-d'),
        ]);

        // Sebelum tersimpan belum ada kuota, jadi tombol masih nonaktif.
        $this->actingAs($this->admin)
            ->get($halaman)
            ->assertOk()
            ->assertSee('Lanjut ke Jadwal Rute')
            ->assertDontSee($tautanJadwal)
            ->assertSee('Simpan pembagian terlebih dahulu');

        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p1']->id_pangkalan],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin)
            ->get($halaman)
            ->assertOk()
            ->assertSee($tautanJadwal)
            ->assertDontSee('Simpan pembagian terlebih dahulu');
    }

    // =====================================================================
    // Pratinjau JSON + akses
    // =====================================================================

    public function test_endpoint_hitung_mengembalikan_pratinjau_tanpa_menulis(): void
    {
        $f = $this->siapkanContohLengkap();

        $response = $this->actingAs($this->admin)
            ->postJson(route('admin.pembagian.hitung', $f['saHarian']), [
                'dicentang' => [$f['p1']->id_pangkalan, $f['p2']->id_pangkalan],
            ]);

        $response->assertOk()
            ->assertJsonPath('ringkasan.penerima', 2)
            ->assertJsonPath('ringkasan.total_kuota', 150)
            ->assertJsonPath('ringkasan.boleh_simpan', true)
            ->assertJsonPath('ringkasan.jumlah_manual', 0);

        $this->assertSame(0, KuotaHarian::query()->where('id_sa_harian', $f['saHarian']->id_sa_harian)->count());

        $baris = $response->json('baris');
        $peta = collect($baris)->keyBy('id_pangkalan');
        $this->assertTrue($peta[$f['p1']->id_pangkalan]['dicentang']);
        $this->assertSame('aman', $peta[$f['p1']->id_pangkalan]['status']);
        $this->assertSame(25, $peta[$f['p1']->id_pangkalan]['kuota']);
        $this->assertFalse($peta[$f['p6']->id_pangkalan]['dicentang']);
        $this->assertSame('tidak_dicentang', $peta[$f['p6']->id_pangkalan]['status']);

        $manual = $this->actingAs($this->admin)
            ->postJson(route('admin.pembagian.hitung', $f['saHarian']), [
                'dicentang' => [$f['p1']->id_pangkalan],
                'usulan' => [$f['p1']->id_pangkalan => 30],
            ]);

        $manual->assertOk()
            ->assertJsonPath('ringkasan.jumlah_manual', 1)
            ->assertJsonPath('ringkasan.perlu_alasan', true)
            ->assertJsonPath('ringkasan.boleh_simpan', false);

        $this->assertSame(0, KuotaHarian::query()->where('id_sa_harian', $f['saHarian']->id_sa_harian)->count());
    }

    public function test_halaman_dan_aksi_pembagian_hanya_untuk_admin(): void
    {
        $f = $this->siapkanContohLengkap();
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
        $pemilik = User::factory()->create(['role' => 'pemilik', 'status' => 'aktif']);

        $this->actingAs($this->admin)->get(route('admin.pembagian.index'))->assertOk();
        $this->actingAs($supir)->get(route('admin.pembagian.index'))->assertForbidden();
        $this->actingAs($pemilik)->get(route('admin.pembagian.index'))->assertForbidden();

        $this->actingAs($pemilik)
            ->post(route('admin.pembagian.simpan', $f['saHarian']), [
                'dicentang' => [$f['p1']->id_pangkalan],
            ])
            ->assertForbidden();

        $this->actingAs($supir)
            ->post(route('admin.pembagian.hitung', $f['saHarian']), [
                'dicentang' => [$f['p1']->id_pangkalan],
            ])
            ->assertForbidden();
    }

    public function test_tombol_lanjut_dari_detail_sa_membawa_sa_harian_terpilih(): void
    {
        $f = $this->siapkanContohLengkap();
        $sa = SuratAlokasi::findOrFail($f['saHarian']->id_sa);

        $this->actingAs($this->admin)
            ->get(route('admin.sa.show', $sa))
            ->assertOk()
            ->assertSee('Lanjut: Bagi Kuota')
            ->assertSee(route('admin.pembagian.index', [
                'sa_harian' => $f['saHarian']->id_sa_harian,
            ]));
    }

    // =====================================================================
    // Kinerja 116 pangkalan
    // =====================================================================

    public function test_hitung_dan_simpan_116_pangkalan_kurang_dari_10_detik(): void
    {
        $sa = $this->buatSa([
            '2026-08-24' => 3080,
            '2026-08-25' => 3080,
            '2026-08-26' => 3080,
            '2026-08-27' => 3080,
            '2026-08-28' => 3080,
            '2026-08-29' => 3080,
        ]);
        $saHarian = $this->saHarian($sa, '2026-08-24');

        $id = [];
        for ($i = 1; $i <= 116; $i++) {
            $p = Pangkalan::create([
                'kode_pangkalan' => sprintf('PKL-%03d', $i),
                'nama_pangkalan' => 'Pangkalan '.sprintf('%03d', $i),
                'alamat' => null,
                'area' => 'Area '.(($i % 4) + 1),
                'no_wa' => '62812'.str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT),
                'kontrak_bulanan' => null,
                'indeks' => '0.004054',
                'frekuensi_kirim' => 3,
                'pangkalan_besar' => false,
                'status' => 'aktif',
            ]);
            $id[] = $p->id_pangkalan;
        }

        $mulai = microtime(true);

        $this->actingAs($this->admin)
            ->postJson(route('admin.pembagian.hitung', $saHarian), ['dicentang' => $id])
            ->assertOk()
            ->assertJsonPath('ringkasan.penerima', 116)
            ->assertJsonPath('ringkasan.total_kuota', 2900)
            ->assertJsonPath('ringkasan.boleh_simpan', true);

        $this->actingAs($this->admin)
            ->post(route('admin.pembagian.simpan', $saHarian), ['dicentang' => $id])
            ->assertSessionHasNoErrors();

        $selesai = microtime(true);

        $this->assertLessThan(10.0, $selesai - $mulai, 'Hitung + simpan 116 pangkalan harus < 10 detik.');
        $this->assertSame(116, KuotaHarian::query()->where('id_sa_harian', $saHarian->id_sa_harian)->count());
        $this->assertSame(
            2900,
            (int) KuotaHarian::query()->where('id_sa_harian', $saHarian->id_sa_harian)->sum('kuota_tabung')
        );
        $this->assertSame(116, AuditLog::query()->where('tabel_terkait', 'kuota_harian')->where('aksi', 'tambah')->count());
    }

    // =====================================================================
    // Helper data uji
    // =====================================================================

    /**
     * @param  array<string, int>|null  $jumlahHarian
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
     * @param  array<string, int>  $jumlahPerTanggal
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

    private function armada(string $nama, ?string $area = null): Armada
    {
        return Armada::create([
            'nama_armada' => $nama,
            'nopol' => 'B 9'.str_pad((string) (Armada::query()->count() + 1), 3, '0', STR_PAD_LEFT).' UJI',
            'area' => $area,
            'kapasitas' => 1000,
            'id_supir' => null,
            'status' => 'aktif',
        ]);
    }

    private function catatKuotaBulan(Pangkalan $pangkalan, int $kuota, string $tanggal): void
    {
        $sa = $this->buatSa([$tanggal => max($kuota, 1)]);
        $this->catatKuota($this->saHarian($sa, $tanggal), $pangkalan, $kuota, $kuota);
    }

    private function catatKuota(
        SaHarian $saHarian,
        Pangkalan $pangkalan,
        int $usulan,
        int $kuota,
        string $status = 'aman'
    ): KuotaHarian {
        return KuotaHarian::create([
            'id_sa_harian' => $saHarian->id_sa_harian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => $saHarian->tanggal->format('Y-m-d'),
            'usulan_awal' => $usulan,
            'kuota_tabung' => $kuota,
            'status_batas' => $status,
            'usulan_manual' => false,
            'alasan_ubah' => null,
            'id_user' => $this->admin->id_user,
        ]);
    }

    private function kunciDenganRealisasi(KuotaHarian $kuota): void
    {
        $armada = Armada::create([
            'nama_armada' => 'Armada Uji',
            'nopol' => 'B 9999 UJI',
            'kapasitas' => 1000,
            'id_supir' => null,
            'status' => 'aktif',
        ]);

        $jadwal = JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $kuota->id_kuota,
            'tanggal' => $kuota->tanggal->format('Y-m-d'),
            'urutan_kunjungan' => 1,
        ]);

        Realisasi::create([
            'id_jadwal' => $jadwal->id_jadwal,
            'tabung_terkirim' => (int) $kuota->kuota_tabung,
            'sisa_kuota' => 0,
            'ttd_surat_jalan' => true,
            'waktu_konfirmasi' => $kuota->tanggal->format('Y-m-d').' 10:00:00',
            'id_user' => $this->admin->id_user,
            'status' => 'dikonfirmasi',
        ]);
    }

    /**
     * @return array{0: int|null, 1: int, 2: string, 3: bool}
     */
    private function ringkasKuota(KuotaHarian $kuota): array
    {
        return [
            $kuota->usulan_awal === null ? null : (int) $kuota->usulan_awal,
            (int) $kuota->kuota_tabung,
            (string) $kuota->status_batas,
            (bool) $kuota->usulan_manual,
        ];
    }
}
