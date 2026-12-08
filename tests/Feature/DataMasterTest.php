<?php

namespace Tests\Feature;

use App\Models\Armada;
use App\Models\Pangkalan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DataMasterTest extends TestCase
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

    public function test_admin_dapat_menyimpan_pangkalan_baru_dengan_wa_valid_dan_muncul_di_daftar(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        $response = $this->actingAs($admin)->post(route('admin.pangkalan.store'), [
            'kode_pangkalan' => 'PKL-001',
            'nama_pangkalan' => 'Pangkalan A',
            'area' => 'Area 1',
            'no_wa' => '081234567890',
            'frekuensi_kirim' => 3,
            'indeks' => '0.500000',
            'pangkalan_besar' => false,
        ]);

        $response->assertRedirect(route('admin.pangkalan.index', ['tab' => 'pangkalan']));
        $this->assertDatabaseHas('pangkalan', ['kode_pangkalan' => 'PKL-001', 'nama_pangkalan' => 'Pangkalan A', 'no_wa' => '6281234567890']);
    }

    public function test_nomor_wa_tidak_valid_ditolak(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        $response = $this->actingAs($admin)->from(route('admin.pangkalan.index'))->post(route('admin.pangkalan.store'), [
            'kode_pangkalan' => 'PKL-002',
            'nama_pangkalan' => 'Pangkalan B',
            'area' => 'Area 1',
            'no_wa' => '12345',
            'frekuensi_kirim' => 3,
        ]);

        $response->assertSessionHasErrors('no_wa');
    }

    public function test_perubahan_indeks_frekuensi_kirim_pangkalan_besar_wajib_alasan_dan_dicatat_audit_log(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $pangkalan = Pangkalan::create([
            'kode_pangkalan' => 'PKL-010',
            'nama_pangkalan' => 'Pangkalan X',
            'area' => 'Area 1',
            'no_wa' => '6281234567890',
            'indeks' => '0.100000',
            'frekuensi_kirim' => 2,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.pangkalan.update', $pangkalan), [
            'kode_pangkalan' => 'PKL-010',
            'nama_pangkalan' => $pangkalan->nama_pangkalan,
            'area' => $pangkalan->area,
            'no_wa' => $pangkalan->no_wa,
            'frekuensi_kirim' => 3,
            'indeks' => '0.200000',
            'pangkalan_besar' => true,
        ]);

        $response->assertSessionHasErrors('alasan');

        $response2 = $this->actingAs($admin)->put(route('admin.pangkalan.update', $pangkalan), [
            'kode_pangkalan' => 'PKL-010',
            'nama_pangkalan' => $pangkalan->nama_pangkalan,
            'area' => $pangkalan->area,
            'no_wa' => $pangkalan->no_wa,
            'frekuensi_kirim' => 3,
            'indeks' => '0.200000',
            'pangkalan_besar' => true,
            'alasan' => 'Penyesuaian',
        ]);

        $response2->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['tabel_terkait' => 'pangkalan', 'id_record' => $pangkalan->id_pangkalan, 'aksi' => 'ubah']);
    }

    public function test_hapus_pangkalan_berriwayat_menghapus_pangkalan_beserta_seluruh_transaksi_terkait(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
        $pangkalan = $this->buatPangkalan('PKL-099');
        $armada = Armada::create([
            'nama_armada' => 'Armada Hapus Riwayat',
            'nopol' => 'B 5000 EE',
            'kapasitas' => 3000,
            'id_supir' => $supir->id_user,
            'status' => 'aktif',
        ]);

        $idSaMaster = DB::table('surat_alokasi')->insertGetId([
            'nomor_sa' => 'SA-TEST-001',
            'jenis_sa' => 'rutin',
            'periode_awal' => '2026-10-01',
            'periode_akhir' => '2026-10-31',
            'total_alokasi' => 1000,
            'tanggal_terima' => '2026-10-01',
            'id_user' => $admin->id_user,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_sa');
        $idSaHarian = DB::table('sa_harian')->insertGetId([
            'id_sa' => $idSaMaster,
            'tanggal' => '2026-10-28',
            'jumlah_tabung' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_sa_harian');
        $idKuota = DB::table('kuota_harian')->insertGetId([
            'id_sa_harian' => $idSaHarian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => '2026-10-28',
            'kuota_tabung' => 100,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'id_user' => $admin->id_user,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_kuota');
        $idJadwal = DB::table('jadwal_rute')->insertGetId([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $idKuota,
            'tanggal' => '2026-10-28',
            'urutan_kunjungan' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_jadwal');
        $idRealisasi = DB::table('realisasi')->insertGetId([
            'id_jadwal' => $idJadwal,
            'tabung_terkirim' => 95,
            'sisa_kuota' => 5,
            'ttd_surat_jalan' => true,
            'waktu_konfirmasi' => '2026-10-28 12:00:00',
            'id_user' => $supir->id_user,
            'status' => 'dikonfirmasi',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_realisasi');
        $idPengalihan = DB::table('pengalihan')->insertGetId([
            'id_realisasi' => $idRealisasi,
            'id_pangkalan_tujuan' => $pangkalan->id_pangkalan,
            'jumlah_dialihkan' => 5,
            'tanggal' => '2026-10-28',
            'id_user' => $admin->id_user,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_pengalihan');
        DB::table('notifikasi_wa')->insert([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'jenis_notif' => 'jadwal',
            'pesan' => 'Uji hapus',
            'status_kirim' => 'terkirim',
            'nomor_tujuan' => '6281234567890',
            'id_jadwal' => $idJadwal,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('admin.pangkalan.destroy', $pangkalan))
            ->assertRedirect(route('admin.pangkalan.index', ['tab' => 'pangkalan']));

        // Pangkalan benar-benar terhapus, bukan sekadar nonaktif.
        $this->assertDatabaseMissing('pangkalan', ['id_pangkalan' => $pangkalan->id_pangkalan]);

        // Seluruh riwayat yang terkait ikut terhapus sesuai urutan FK.
        $this->assertDatabaseMissing('notifikasi_wa', ['id_pangkalan' => $pangkalan->id_pangkalan]);
        $this->assertDatabaseMissing('pengalihan', ['id_pengalihan' => $idPengalihan]);
        $this->assertDatabaseMissing('realisasi', ['id_realisasi' => $idRealisasi]);
        $this->assertDatabaseMissing('jadwal_rute', ['id_jadwal' => $idJadwal]);
        $this->assertDatabaseMissing('kuota_harian', ['id_kuota' => $idKuota]);

        // Jejak hapus tetap ada di audit log.
        foreach (['pangkalan', 'notifikasi_wa', 'pengalihan', 'realisasi', 'jadwal_rute', 'kuota_harian'] as $tabel) {
            $this->assertDatabaseHas('audit_logs', ['tabel_terkait' => $tabel, 'aksi' => 'hapus']);
        }

        // Data yang tidak terkait tidak boleh ikut terhapus.
        $this->assertDatabaseHas('armada', ['id_armada' => $armada->id_armada]);
        $this->assertDatabaseHas('surat_alokasi', ['id_sa' => $idSaMaster]);
    }

    public function test_satu_supir_hanya_satu_armada(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
        Armada::create([
            'nama_armada' => 'Armada A',
            'nopol' => 'B 1111 AA',
            'kapasitas' => 3000,
            'id_supir' => $supir->id_user,
            'status' => 'aktif',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.armada.store'), [
            'nama_armada' => 'Armada B',
            'nopol' => 'B 2222 BB',
            'kapasitas' => 3000,
            'id_supir' => $supir->id_user,
        ]);

        $response->assertSessionHasErrors('id_supir');
    }

    public function test_admin_dapat_membuat_akun_supir_sekaligus_via_data_master(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        $response = $this->actingAs($admin)->post(route('admin.supir.store'), [
            'nama' => 'Supir Satu',
            'username' => 'supir1',
            'password' => 'password123',
            'no_telepon' => '081111111111',
            'status' => 'aktif',
        ]);

        $response->assertRedirect(route('admin.pangkalan.index', ['tab' => 'supir']));
        $this->assertDatabaseHas('users', ['username' => 'supir1', 'role' => 'supir']);
    }

    public function test_ganti_sandi_supir_oleh_admin_mengakhiri_sesi_supir(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif', 'username' => 'supirsesi']);
        $this->buatSesiSupir($supir);
        $this->buatSesiSupir($supir);

        // Ubah nama saja: sesi supir tetap berlaku.
        $this->actingAs($admin)->put(route('admin.supir.update', $supir), [
            'nama' => 'Supir Sesi Baru',
            'username' => 'supirsesi',
            'status' => 'aktif',
        ])->assertRedirect(route('admin.pangkalan.index', ['tab' => 'supir']));
        $this->assertSame(2, DB::table('sessions')->where('user_id', $supir->id_user)->count());

        // Ganti kata sandi: semua sesi supir berakhir.
        $this->actingAs($admin)->put(route('admin.supir.update', $supir), [
            'nama' => 'Supir Sesi Baru',
            'username' => 'supirsesi',
            'password' => 'SandiBaru123',
            'status' => 'aktif',
        ])->assertRedirect(route('admin.pangkalan.index', ['tab' => 'supir']));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $supir->id_user)->count());

        // Nonaktifkan lewat form ubah: sesi yang terbentuk lagi juga berakhir.
        $this->buatSesiSupir($supir);
        $this->actingAs($admin)->put(route('admin.supir.update', $supir), [
            'nama' => 'Supir Sesi Baru',
            'username' => 'supirsesi',
            'status' => 'nonaktif',
        ]);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $supir->id_user)->count());
    }

    /** Menyisipkan satu baris sesi login milik supir. */
    private function buatSesiSupir(User $user): void
    {
        DB::table('sessions')->insert([
            'id' => 'sesi-'.$user->id_user.'-'.uniqid('', true),
            'user_id' => $user->id_user,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);
    }

    public function test_endpoint_supir_menolak_akun_pemilik_dan_admin_lain(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        foreach ([['pemilik', 'pemilik.uji'], ['admin', 'admin.lain']] as [$role, $username]) {
            $target = User::factory()->create([
                'role' => $role,
                'username' => $username,
                'status' => 'aktif',
            ]);
            $namaAsli = $target->nama;

            $this->actingAs($admin)->put(route('admin.supir.update', $target), [
                'nama' => 'Nama Diubah',
                'username' => $username,
                'status' => 'nonaktif',
            ])->assertNotFound();

            $this->assertDatabaseHas('users', [
                'id_user' => $target->id_user,
                'nama' => $namaAsli,
                'username' => $username,
                'role' => $role,
                'status' => 'aktif',
            ]);

            $this->actingAs($admin)->delete(route('admin.supir.destroy', $target))->assertNotFound();

            $this->assertDatabaseHas('users', [
                'id_user' => $target->id_user,
                'nama' => $namaAsli,
                'username' => $username,
                'role' => $role,
                'status' => 'aktif',
            ]);
            $this->assertDatabaseMissing('audit_logs', [
                'tabel_terkait' => 'users',
                'id_record' => $target->id_user,
            ]);
        }
    }

    public function test_hapus_supir_tanpa_riwayat_berhasil_bukan_error_500(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);

        $response = $this->actingAs($admin)->delete(route('admin.supir.destroy', $supir));

        $response->assertRedirect(route('admin.pangkalan.index', ['tab' => 'supir']));
        $this->assertDatabaseMissing('users', ['id_user' => $supir->id_user]);
    }

    public function test_armada_hanya_menerima_id_supir_dengan_role_supir(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        $response = $this->actingAs($admin)->from(route('admin.pangkalan.index'))->post(route('admin.armada.store'), [
            'nama_armada' => 'Armada Uji',
            'nopol' => 'B 9999 XX',
            'kapasitas' => 3000,
            'id_supir' => $admin->id_user,
        ]);

        $response->assertSessionHasErrors('id_supir');
        $this->assertDatabaseMissing('armada', ['nama_armada' => 'Armada Uji']);
    }

    public function test_hapus_pangkalan_dengan_indeks_bulanan_ikut_menghapus_indeks_bukan_error_500(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $pangkalan = $this->buatPangkalan('PKL-201');

        DB::table('indeks_bulanan')->insert([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'bulan' => '2026-11-01',
            'indeks' => '0.500000',
            'pengambilan' => 100,
            'total_pengambilan' => 1000,
            'periode_dari' => '2026-08-01',
            'periode_sampai' => '2026-10-31',
            'sumber_data' => 'sistem',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('admin.pangkalan.destroy', $pangkalan))
            ->assertRedirect(route('admin.pangkalan.index', ['tab' => 'pangkalan']));

        $this->assertDatabaseMissing('pangkalan', ['id_pangkalan' => $pangkalan->id_pangkalan]);
        $this->assertDatabaseMissing('indeks_bulanan', ['id_pangkalan' => $pangkalan->id_pangkalan]);
        $this->assertDatabaseHas('audit_logs', [
            'tabel_terkait' => 'pangkalan',
            'id_record' => $pangkalan->id_pangkalan,
            'aksi' => 'hapus',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'tabel_terkait' => 'indeks_bulanan',
            'aksi' => 'hapus',
        ]);
    }

    public function test_hapus_pangkalan_dengan_pengambilan_historis_ikut_menghapus_historis_bukan_error_500(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $pangkalan = $this->buatPangkalan('PKL-202');

        DB::table('pengambilan_historis')->insert([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'bulan' => '2026-09-01',
            'jumlah_tabung' => 120,
            'id_user' => $admin->id_user,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('admin.pangkalan.destroy', $pangkalan))
            ->assertRedirect(route('admin.pangkalan.index', ['tab' => 'pangkalan']));

        $this->assertDatabaseMissing('pangkalan', ['id_pangkalan' => $pangkalan->id_pangkalan]);
        $this->assertDatabaseMissing('pengambilan_historis', ['id_pangkalan' => $pangkalan->id_pangkalan]);
        $this->assertDatabaseHas('audit_logs', [
            'tabel_terkait' => 'pangkalan',
            'id_record' => $pangkalan->id_pangkalan,
            'aksi' => 'hapus',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'tabel_terkait' => 'pengambilan_historis',
            'aksi' => 'hapus',
        ]);
    }

    public function test_hapus_pangkalan_dengan_notifikasi_wa_ikut_menghapus_notifikasi(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $pangkalan = $this->buatPangkalan('PKL-203');

        DB::table('notifikasi_wa')->insert([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'jenis_notif' => 'tambahan_kuota',
            'pesan' => 'Uji',
            'status_kirim' => 'terkirim',
            'nomor_tujuan' => '6281234567890',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('admin.pangkalan.destroy', $pangkalan))
            ->assertRedirect(route('admin.pangkalan.index', ['tab' => 'pangkalan']));

        $this->assertDatabaseMissing('pangkalan', ['id_pangkalan' => $pangkalan->id_pangkalan]);
        $this->assertDatabaseMissing('notifikasi_wa', ['id_pangkalan' => $pangkalan->id_pangkalan]);
    }

    public function test_hapus_pangkalan_tanpa_riwayat_menghapus_baris_dan_mencatat_audit_hapus(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $pangkalan = $this->buatPangkalan('PKL-301');
        $idPangkalan = $pangkalan->id_pangkalan;

        $this->actingAs($admin)->delete(route('admin.pangkalan.destroy', $pangkalan))
            ->assertRedirect(route('admin.pangkalan.index', ['tab' => 'pangkalan']));

        $this->assertDatabaseMissing('pangkalan', ['id_pangkalan' => $idPangkalan]);

        $log = DB::table('audit_logs')->where([
            'tabel_terkait' => 'pangkalan',
            'id_record' => $idPangkalan,
            'aksi' => 'hapus',
        ])->first();

        $this->assertNotNull($log, 'Hapus permanen pangkalan harus tercatat di audit log.');
        $this->assertNull($log->data_baru);
        $this->assertSame('PKL-301', json_decode($log->data_lama, true)['kode_pangkalan'] ?? null);
    }

    public function test_hapus_supir_tanpa_riwayat_mencatat_audit_hapus(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif', 'username' => 'supirhapus']);
        $idSupir = $supir->id_user;

        $this->actingAs($admin)->delete(route('admin.supir.destroy', $supir))
            ->assertRedirect(route('admin.pangkalan.index', ['tab' => 'supir']));

        $this->assertDatabaseMissing('users', ['id_user' => $idSupir]);

        $log = DB::table('audit_logs')->where([
            'tabel_terkait' => 'users',
            'id_record' => $idSupir,
            'aksi' => 'hapus',
        ])->first();

        $this->assertNotNull($log, 'Hapus permanen supir harus tercatat di audit log.');
        $this->assertSame('supirhapus', json_decode($log->data_lama, true)['username'] ?? null);
    }

    public function test_hapus_armada_tanpa_riwayat_mencatat_audit_hapus(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $armada = Armada::create([
            'nama_armada' => 'Armada Hapus',
            'nopol' => 'B 3000 CC',
            'kapasitas' => 3000,
            'status' => 'aktif',
        ]);
        $idArmada = $armada->id_armada;

        $this->actingAs($admin)->delete(route('admin.armada.destroy', $armada))
            ->assertRedirect(route('admin.pangkalan.index', ['tab' => 'armada']));

        $this->assertDatabaseMissing('armada', ['id_armada' => $idArmada]);

        $log = DB::table('audit_logs')->where([
            'tabel_terkait' => 'armada',
            'id_record' => $idArmada,
            'aksi' => 'hapus',
        ])->first();

        $this->assertNotNull($log, 'Hapus permanen armada harus tercatat di audit log.');
        $this->assertSame('B 3000 CC', json_decode($log->data_lama, true)['nopol'] ?? null);
    }

    public function test_ubah_supir_mencatat_nilai_lama(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $supir = User::factory()->create([
            'role' => 'supir',
            'status' => 'aktif',
            'username' => 'supirlama',
            'nama' => 'Nama Lama',
        ]);

        $this->actingAs($admin)->put(route('admin.supir.update', $supir), [
            'nama' => 'Nama Baru',
            'username' => 'supirlama',
            'status' => 'aktif',
        ])->assertRedirect(route('admin.pangkalan.index', ['tab' => 'supir']));

        $log = DB::table('audit_logs')->where([
            'tabel_terkait' => 'users',
            'id_record' => $supir->id_user,
            'aksi' => 'ubah',
        ])->latest('id_log')->first();

        $this->assertNotNull($log);
        $this->assertSame('Nama Lama', json_decode($log->data_lama, true)['nama'] ?? null);
        $this->assertSame('Nama Baru', json_decode($log->data_baru, true)['nama'] ?? null);
    }

    public function test_nonaktif_armada_mencatat_id_supir_null_sesuai_kondisi_tersimpan(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $supir = User::factory()->create(['role' => 'supir', 'status' => 'aktif']);
        $pangkalan = $this->buatPangkalan('PKL-302');
        $armada = Armada::create([
            'nama_armada' => 'Armada Nonaktif',
            'nopol' => 'B 4000 DD',
            'kapasitas' => 3000,
            'id_supir' => $supir->id_user,
            'status' => 'aktif',
        ]);

        $idSa = DB::table('surat_alokasi')->insertGetId([
            'nomor_sa' => 'SA-ARMADA-001',
            'jenis_sa' => 'rutin',
            'periode_awal' => '2026-10-01',
            'periode_akhir' => '2026-10-31',
            'total_alokasi' => 1000,
            'tanggal_terima' => '2026-10-01',
            'id_user' => $admin->id_user,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_sa');
        $idSaHarian = DB::table('sa_harian')->insertGetId([
            'id_sa' => $idSa,
            'tanggal' => '2026-10-28',
            'jumlah_tabung' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_sa_harian');
        $idKuota = DB::table('kuota_harian')->insertGetId([
            'id_sa_harian' => $idSaHarian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => '2026-10-28',
            'kuota_tabung' => 100,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'id_user' => $admin->id_user,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_kuota');
        DB::table('jadwal_rute')->insert([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $idKuota,
            'tanggal' => '2026-10-28',
            'urutan_kunjungan' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('admin.armada.destroy', $armada))
            ->assertRedirect(route('admin.pangkalan.index', ['tab' => 'armada']));

        $this->assertDatabaseHas('armada', [
            'id_armada' => $armada->id_armada,
            'status' => 'nonaktif',
            'id_supir' => null,
        ]);

        $log = DB::table('audit_logs')->where([
            'tabel_terkait' => 'armada',
            'id_record' => $armada->id_armada,
            'aksi' => 'ubah',
        ])->latest('id_log')->first();

        $this->assertNotNull($log);
        $this->assertSame($supir->id_user, json_decode($log->data_lama, true)['id_supir'] ?? null);
        $this->assertNull(json_decode($log->data_baru, true)['id_supir'] ?? null);
    }

    private function buatPangkalan(string $kode): Pangkalan
    {
        return Pangkalan::create([
            'kode_pangkalan' => $kode,
            'nama_pangkalan' => 'Pangkalan '.$kode,
            'area' => 'Area 1',
            'no_wa' => '6281234567890',
            'indeks' => '0.500000',
            'frekuensi_kirim' => 3,
            'pangkalan_besar' => false,
            'status' => 'aktif',
        ]);
    }
}
