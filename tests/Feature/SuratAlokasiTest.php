<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\KuotaHarian;
use App\Models\Pangkalan;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * US-03 Input SA (docs/02-fitur-dan-user-story.md, docs/03-aturan-bisnis.md bagian 4).
 *
 * Contoh angka mengikuti dokumen SA mingguan 15.120 tabung:
 * 17.08.2026 libur (0), 18.08 2.800, 19.08 3.360, 20.08 2.800,
 * 21.08 2.800, 22.08 3.360; 23.08 adalah hari Minggu (tidak diinput).
 */
class SuratAlokasiTest extends TestCase
{
    use RefreshDatabase;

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
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
    }

    /**
     * @param array<string, mixed> $ganti
     * @return array<string, mixed>
     */
    private function dataSa(array $ganti = []): array
    {
        return array_merge([
            'nomor_sa' => '2961957',
            'jenis_sa' => 'Reguler',
            'periode_awal' => '2026-08-17',
            'periode_akhir' => '2026-08-23',
            'tanggal_terima' => '2026-08-16',
            'total_alokasi' => 15120,
            'tanggal' => [
                '2026-08-17',
                '2026-08-18',
                '2026-08-19',
                '2026-08-20',
                '2026-08-21',
                '2026-08-22',
            ],
            'jumlah' => [0, 2800, 3360, 2800, 2800, 3360],
            'keterangan' => ['Proklamasi Kemerdekaan', '', '', '', '', ''],
        ], $ganti);
    }

    /**
     * SA tersimpan langsung (melewati form) untuk menguji halaman detail.
     */
    private function buatSa(User $admin, array $jumlah = [0, 2800, 3360, 2800, 2800, 3360], array $keterangan = ['Proklamasi Kemerdekaan', null, null, null, null, null]): SuratAlokasi
    {
        $sa = SuratAlokasi::create([
            'nomor_sa' => '2961957',
            'jenis_sa' => 'Reguler',
            'periode_awal' => '2026-08-17',
            'periode_akhir' => '2026-08-23',
            'total_alokasi' => array_sum($jumlah),
            'tanggal_terima' => '2026-08-16',
            'id_user' => $admin->id_user,
            'status' => 'aktif',
        ]);

        $tanggal = ['2026-08-17', '2026-08-18', '2026-08-19', '2026-08-20', '2026-08-21', '2026-08-22'];
        $baris = [];
        foreach ($tanggal as $i => $tgl) {
            $baris[] = [
                'tanggal' => $tgl,
                'jumlah_tabung' => $jumlah[$i],
                'keterangan' => $keterangan[$i] ?? null,
            ];
        }
        $sa->saHarian()->createMany($baris);

        return $sa->fresh();
    }

    private function baris(SuratAlokasi $sa, string $tanggal): SaHarian
    {
        return SaHarian::where('id_sa', $sa->id_sa)->whereDate('tanggal', $tanggal)->firstOrFail();
    }

    // ===== Kriteria 1: total cocok, tersimpan =====

    public function test_admin_dapat_menyimpan_sa_bila_total_cocok(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa());

        $sa = SuratAlokasi::where('nomor_sa', '2961957')->first();
        $this->assertNotNull($sa);
        $response->assertRedirect(route('admin.sa.show', $sa));

        $this->assertSame(15120, (int) $sa->total_alokasi);
        $this->assertSame(6, $sa->saHarian()->count());
        $this->assertSame(0, (int) $this->baris($sa, '2026-08-17')->jumlah_tabung);
        $this->assertSame(3360, (int) $this->baris($sa, '2026-08-19')->jumlah_tabung);
        // Catatan tersimpan; catatan kosong menjadi NULL.
        $this->assertSame('Proklamasi Kemerdekaan', $this->baris($sa, '2026-08-17')->keterangan);
        $this->assertNull($this->baris($sa, '2026-08-18')->keterangan);
        $this->assertSame($admin->id_user, (int) $sa->id_user);

        $log = AuditLog::where('tabel_terkait', 'surat_alokasi')->where('id_record', $sa->id_sa)->first();
        $this->assertNotNull($log);
        $this->assertSame('tambah', $log->aksi);
        $this->assertSame('2961957', $log->data_baru['nomor_sa']);
        $this->assertCount(6, $log->data_baru['sa_harian']);
        $this->assertSame('Proklamasi Kemerdekaan', $log->data_baru['sa_harian'][0]['keterangan']);
        $this->assertNull($log->data_baru['sa_harian'][1]['keterangan']);
    }

    public function test_halaman_detail_menampilkan_baris_dan_aksi_tambah_jumlah(): void
    {
        $admin = $this->admin();
        $sa = $this->buatSa($admin);

        $response = $this->actingAs($admin)->get(route('admin.sa.show', $sa));

        $response->assertOk();
        $response->assertSee('2961957');
        $response->assertSee('Tambah jumlah');
        $response->assertSee('18.08.2026');
        $response->assertSee('Catatan');
        $response->assertSee('Proklamasi Kemerdekaan');
        // Dialog alasan mengirim ke route penambahan jumlah (PUT) dengan field alasan wajib.
        $response->assertSee('admin/sa/harian/'.$this->baris($sa, '2026-08-18')->id_sa_harian, false);
        $response->assertSee('name="alasan"', false);
        $response->assertSee('data-buka="dlg-sa-', false);
        // Dialog menampilkan nilai lama, nilai baru, dan selisih sebelum disimpan.
        $response->assertSee('Nilai lama');
        $response->assertSee('Nilai baru');
        $response->assertSee('Selisih');
        $response->assertSee('data-lama="2800"', false);
        $response->assertSee('js/sa-detail.js', false);
        $response->assertSee('max="20000"', false);
    }

    // ===== Kriteria 2: total tidak cocok ditolak =====

    public function test_sa_ditolak_bila_total_tidak_sama_dengan_total_dokumen(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)
            ->from(route('admin.sa.create'))
            ->post(route('admin.sa.store'), $this->dataSa([
                'total_alokasi' => 15120,
                'jumlah' => [0, 2900, 3360, 2800, 2800, 3360], // 15.220
            ]));

        $response->assertSessionHasErrors('total_alokasi');
        $this->assertDatabaseMissing('surat_alokasi', ['nomor_sa' => '2961957']);
        $this->assertSame(0, SaHarian::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_sa_ditolak_bila_jumlah_baris_tanggal_dan_jumlah_tidak_sepadan(): void
    {
        $admin = $this->admin();
        $data = $this->dataSa();
        array_pop($data['jumlah']);

        $response = $this->actingAs($admin)->post(route('admin.sa.store'), $data);

        $response->assertSessionHasErrors('jumlah');
        $this->assertDatabaseMissing('surat_alokasi', ['nomor_sa' => '2961957']);
    }

    // ===== Kriteria 3: jumlah bukan angka, negatif, tanggal di luar periode =====

    public function test_jumlah_bukan_angka_ditolak(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'jumlah' => [0, 'dua ribu', 3360, 2800, 2800, 3360],
        ]));

        $response->assertSessionHasErrors('jumlah.1');
        $this->assertDatabaseMissing('surat_alokasi', ['nomor_sa' => '2961957']);
    }

    public function test_jumlah_negatif_ditolak(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'total_alokasi' => 12320,
            'jumlah' => [0, -2800, 3360, 2800, 2800, 3360],
        ]));

        $response->assertSessionHasErrors('jumlah.1');
        $this->assertDatabaseMissing('surat_alokasi', ['nomor_sa' => '2961957']);
    }

    public function test_tanggal_di_luar_masa_berlaku_ditolak(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'tanggal' => [
                '2026-08-17',
                '2026-08-18',
                '2026-08-19',
                '2026-08-20',
                '2026-08-21',
                '2026-08-24', // setelah periode_akhir 23.08.2026
            ],
        ]));

        $response->assertSessionHasErrors('tanggal.5');
        $this->assertDatabaseMissing('surat_alokasi', ['nomor_sa' => '2961957']);
    }

    public function test_tanggal_minggu_ditolak(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'tanggal' => [
                '2026-08-17',
                '2026-08-18',
                '2026-08-19',
                '2026-08-20',
                '2026-08-21',
                '2026-08-23', // Minggu
            ],
        ]));

        $response->assertSessionHasErrors('tanggal.5');
        $this->assertDatabaseMissing('surat_alokasi', ['nomor_sa' => '2961957']);
    }

    public function test_tanggal_ganda_ditolak(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'tanggal' => [
                '2026-08-17',
                '2026-08-18',
                '2026-08-18',
                '2026-08-20',
                '2026-08-21',
                '2026-08-22',
            ],
        ]));

        $response->assertSessionHasErrors('tanggal.2');
        $this->assertDatabaseMissing('surat_alokasi', ['nomor_sa' => '2961957']);
    }

    public function test_nomor_sa_harus_unik(): void
    {
        $admin = $this->admin();
        $this->buatSa($admin);

        $response = $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'periode_awal' => '2026-08-24',
            'periode_akhir' => '2026-08-30',
            'tanggal_terima' => '2026-08-23',
            'tanggal' => ['2026-08-24', '2026-08-25', '2026-08-26', '2026-08-27', '2026-08-28', '2026-08-29'],
            'jumlah' => [0, 2800, 3360, 2800, 2800, 3360],
        ]));

        $response->assertSessionHasErrors('nomor_sa');
        $this->assertSame(1, SuratAlokasi::where('nomor_sa', '2961957')->count());
    }

    public function test_catatan_lebih_dari_100_karakter_ditolak(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'keterangan' => [str_repeat('A', 101), '', '', '', '', ''],
        ]));

        $response->assertSessionHasErrors('keterangan.0');
        $this->assertDatabaseMissing('surat_alokasi', ['nomor_sa' => '2961957']);
    }

    public function test_catatan_opsional_dan_boleh_kosong(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'keterangan' => ['', '', '', '', '', ''],
        ]))->assertRedirect();

        $sa = SuratAlokasi::where('nomor_sa', '2961957')->first();
        $this->assertNotNull($sa);
        $this->assertNull($this->baris($sa, '2026-08-17')->keterangan);
    }

    // ===== Form: tanggal dalam masa berlaku, Minggu tidak ditampilkan =====
    public function test_form_menampilkan_tanggal_dalam_masa_berlaku_tanpa_hari_minggu(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get(route('admin.sa.create', [
            'periode_awal' => '2026-08-17',
            'periode_akhir' => '2026-08-23',
        ]));

        $response->assertOk();
        $isi = $response->getContent();
        // 17.08 s.d. 22.08 = 6 baris; 23.08 (Minggu) tidak menjadi baris tabel.
        // Template baris baru tidak memakai atribut value, jadi hitungan ini hanya baris hasil render.
        $this->assertSame(6, substr_count($isi, 'name="tanggal[]" class="tgl" value='));
        $response->assertSee('2026-08-17');
        $response->assertSee('name="tanggal[]"', false);
        // Kolom Catatan tersedia (6 baris render + 1 template baris baru).
        $this->assertSame(7, substr_count($isi, 'name="keterangan[]"'));
        // Elemen yang dipakai public/js/input-sa.js untuk menghitung total dan mengunci Simpan.
        $response->assertSee('id="total-dokumen"', false);
        $response->assertSee('id="simpan"', false);
        $response->assertSee('js/input-sa.js', false);
        // Jenis SA berupa select dengan tiga pilihan.
        $response->assertSee('name="jenis_sa"', false);
        $response->assertSee('<option value="Reguler"', false);
        $response->assertSee('<option value="Tambahan"', false);
        $response->assertSee('<option value="Lainnya"', false);
        // Batas 20.000 tabung per tanggal dikirim server (atribut max + data JSON untuk JS).
        $response->assertSee('max="20000"', false);
        $response->assertSee('"maks":20000', false);
    }

    public function test_form_menampilkan_isian_lama_setelah_validasi_gagal(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from(route('admin.sa.create'))
            ->post(route('admin.sa.store'), $this->dataSa([
                'nomor_sa' => 'SA-LAMA',
                'total_alokasi' => 99999, // sengaja tidak cocok agar isian lama dikembalikan
            ]));

        $response = $this->actingAs($admin)->get(route('admin.sa.create'));

        $response->assertOk();
        $response->assertSee('value="SA-LAMA"', false);
    }

    // ===== Kriteria 4: penambahan jumlah dengan alasan =====

    public function test_tambah_jumlah_mengubah_total_dan_mencatat_audit_log(): void
    {
        $admin = $this->admin();
        $sa = $this->buatSa($admin);
        $baris = $this->baris($sa, '2026-08-18');

        $response = $this->actingAs($admin)->put(route('admin.sa.harian.update', $baris), [
            'jumlah_tabung' => 3000,
            'alasan' => 'Pertamina menambah 200 tabung pada 18.08.2026.',
        ]);

        $response->assertRedirect(route('admin.sa.show', ['sa' => $sa->id_sa]));

        $this->assertSame(3000, (int) $baris->fresh()->jumlah_tabung);
        // 15.120 + (3.000 - 2.800) = 15.320
        $this->assertSame(15320, (int) $sa->fresh()->total_alokasi);

        $log = AuditLog::where('tabel_terkait', 'sa_harian')->where('id_record', $baris->id_sa_harian)->first();
        $this->assertNotNull($log);
        $this->assertSame('ubah', $log->aksi);
        $this->assertSame(2800, (int) $log->data_lama['jumlah_tabung']);
        $this->assertSame(15120, (int) $log->data_lama['total_alokasi']);
        $this->assertSame(3000, (int) $log->data_baru['jumlah_tabung']);
        $this->assertSame(15320, (int) $log->data_baru['total_alokasi']);
        $this->assertSame('Pertamina menambah 200 tabung pada 18.08.2026.', $log->alasan);
    }

    public function test_tambah_jumlah_tanpa_alasan_ditolak(): void
    {
        $admin = $this->admin();
        $sa = $this->buatSa($admin);
        $baris = $this->baris($sa, '2026-08-18');

        $response = $this->actingAs($admin)
            ->from(route('admin.sa.show', $sa))
            ->put(route('admin.sa.harian.update', $baris), [
                'jumlah_tabung' => 3000,
                'alasan' => '',
            ]);

        $response->assertSessionHasErrors('alasan');
        $this->assertSame(2800, (int) $baris->fresh()->jumlah_tabung);
        $this->assertSame(15120, (int) $sa->fresh()->total_alokasi);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_penurunan_di_bawah_kuota_yang_sudah_dibagi_ditolak(): void
    {
        $admin = $this->admin();
        $sa = $this->buatSa($admin);
        $baris = $this->baris($sa, '2026-08-19'); // 3.360 tabung

        $pangkalan = Pangkalan::create([
            'kode_pangkalan' => 'PKL-001',
            'nama_pangkalan' => 'Pangkalan A',
            'area' => 'Area 1',
            'no_wa' => '6281234567890',
            'frekuensi_kirim' => 3,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ]);

        KuotaHarian::create([
            'id_sa_harian' => $baris->id_sa_harian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => '2026-08-19',
            'usulan_awal' => 3000,
            'kuota_tabung' => 3000,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'id_user' => $admin->id_user,
        ]);

        $response = $this->actingAs($admin)
            ->from(route('admin.sa.show', $sa))
            ->put(route('admin.sa.harian.update', $baris), [
                'jumlah_tabung' => 2999,
                'alasan' => 'Mengurangi jumlah SA.',
            ]);

        $response->assertSessionHasErrors('jumlah_tabung');
        $this->assertSame(3360, (int) $baris->fresh()->jumlah_tabung);
        $this->assertSame(15120, (int) $sa->fresh()->total_alokasi);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_penurunan_sampai_batas_kuota_yang_sudah_dibagi_diizinkan(): void
    {
        $admin = $this->admin();
        $sa = $this->buatSa($admin);
        $baris = $this->baris($sa, '2026-08-19');

        $pangkalan = Pangkalan::create([
            'kode_pangkalan' => 'PKL-002',
            'nama_pangkalan' => 'Pangkalan B',
            'area' => 'Area 1',
            'no_wa' => '6281234567891',
            'frekuensi_kirim' => 3,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ]);

        KuotaHarian::create([
            'id_sa_harian' => $baris->id_sa_harian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => '2026-08-19',
            'usulan_awal' => 3000,
            'kuota_tabung' => 3000,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'id_user' => $admin->id_user,
        ]);

        $this->actingAs($admin)->put(route('admin.sa.harian.update', $baris), [
            'jumlah_tabung' => 3000,
            'alasan' => 'Menyesuaikan dengan kuota yang sudah dibagi.',
        ])->assertRedirect();

        $this->assertSame(3000, (int) $baris->fresh()->jumlah_tabung);
        $this->assertSame(14760, (int) $sa->fresh()->total_alokasi);
    }

    // ===== Batas jumlah per tanggal & pilihan jenis SA =====

    public function test_jumlah_per_tanggal_lebih_dari_20000_ditolak(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'total_alokasi' => 20001,
            'jumlah' => [20001, 0, 0, 0, 0, 0],
        ]));

        $response->assertSessionHasErrors(['jumlah.0' => 'Jumlah per tanggal maksimal 20.000 tabung.']);
        $this->assertDatabaseMissing('surat_alokasi', ['nomor_sa' => '2961957']);
    }

    public function test_jumlah_tepat_20000_diterima(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'total_alokasi' => 20000,
            'jumlah' => [20000, 0, 0, 0, 0, 0],
        ]))->assertRedirect();

        $sa = SuratAlokasi::where('nomor_sa', '2961957')->first();
        $this->assertNotNull($sa);
        $this->assertSame(20000, (int) $this->baris($sa, '2026-08-17')->jumlah_tabung);
    }

    public function test_tambah_jumlah_melebihi_20000_ditolak(): void
    {
        $admin = $this->admin();
        $sa = $this->buatSa($admin);
        $baris = $this->baris($sa, '2026-08-18');

        $response = $this->actingAs($admin)
            ->from(route('admin.sa.show', $sa))
            ->put(route('admin.sa.harian.update', $baris), [
                'jumlah_tabung' => 20001,
                'alasan' => 'Percobaan melebihi batas per tanggal.',
            ]);

        $response->assertSessionHasErrors(['jumlah_tabung' => 'Jumlah per tanggal maksimal 20.000 tabung.']);
        $this->assertSame(2800, (int) $baris->fresh()->jumlah_tabung);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_jenis_sa_di_luar_pilihan_ditolak(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'jenis_sa' => 'rutin',
        ]));

        $response->assertSessionHasErrors('jenis_sa');
        $this->assertDatabaseMissing('surat_alokasi', ['nomor_sa' => '2961957']);
    }

    public function test_jenis_sa_tambahan_diterima(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.sa.store'), $this->dataSa([
            'jenis_sa' => 'Tambahan',
        ]))->assertRedirect();

        $this->assertDatabaseHas('surat_alokasi', [
            'nomor_sa' => '2961957',
            'jenis_sa' => 'Tambahan',
        ]);
    }

    // ===== Akses peran =====

    public function test_peran_selain_admin_tidak_boleh_mengakses_input_sa(): void
    {
        $admin = $this->admin();
        $sa = $this->buatSa($admin);
        $baris = $this->baris($sa, '2026-08-18');

        foreach (['supir', 'pemilik'] as $peran) {
            $user = User::factory()->create(['role' => $peran, 'status' => 'aktif']);

            $this->actingAs($user)->get(route('admin.sa.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.sa.create'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.sa.show', $sa))->assertForbidden();
            $this->actingAs($user)->post(route('admin.sa.store'), $this->dataSa(['nomor_sa' => 'X-'.$peran]))->assertForbidden();
            $this->actingAs($user)->put(route('admin.sa.harian.update', $baris), [
                'jumlah_tabung' => 1,
                'alasan' => 'Percobaan lintas peran.',
            ])->assertForbidden();
        }
    }
}

