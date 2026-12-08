<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DataOperasionalLimaBulanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Seeder riwayat operasional untuk hosting (docs/03 aturan RBR, docs/04 seeder).
 *
 * Fokus uji: data yang dibuat konsisten (kuota = terkirim + dialihkan),
 * mematuhi batas 125/hari, tidak menulis audit, aman dijalankan ulang, dan
 * berhenti tanpa mengubah data bila data master belum siap.
 */
class DataOperasionalLimaBulanSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_membuat_kuota_realisasi_dan_pengalihan_konsisten(): void
    {
        $this->siapkanMaster();

        $seeder = new DataOperasionalLimaBulanSeeder;
        $seeder->awal = '2026-08-01';
        $seeder->akhir = '2026-08-08';
        $seeder->run();

        // 1 Agustus (Sabtu) sampai 8 Agustus (Sabtu), Minggu 2 Agustus dilewati.
        $this->assertSame(1, DB::table('surat_alokasi')->count());
        $this->assertSame(7, DB::table('sa_harian')->count());
        $this->assertGreaterThan(0, DB::table('kuota_harian')->count());
        $this->assertSame(
            DB::table('jadwal_rute')->count(),
            DB::table('realisasi')->count(),
            'Setiap jadwal harus punya satu realisasi.'
        );

        $batasHarian = (int) config('kuota.batas_harian');

        foreach (DB::table('kuota_harian')->get(['kuota_tabung', 'tanggal']) as $kuota) {
            $this->assertLessThanOrEqual(
                $batasHarian,
                (int) $kuota->kuota_tabung,
                'Kuota reguler tidak boleh melebihi batas harian pada '.$kuota->tanggal.'.'
            );
        }

        // Setiap realisasi: terkirim + sisa = kuota tanggal itu.
        $barisRealisasi = DB::table('realisasi as r')
            ->join('jadwal_rute as j', 'r.id_jadwal', '=', 'j.id_jadwal')
            ->join('kuota_harian as k', 'j.id_kuota', '=', 'k.id_kuota')
            ->get(['r.tabung_terkirim', 'r.sisa_kuota', 'k.kuota_tabung']);

        foreach ($barisRealisasi as $baris) {
            $this->assertSame(
                (int) $baris->kuota_tabung,
                (int) $baris->tabung_terkirim + (int) $baris->sisa_kuota,
                'Realisasi harus menutup seluruh kuota (terkirim + sisa).'
            );
        }

        $totalKuota = (int) DB::table('kuota_harian')->sum('kuota_tabung');
        $totalTerkirim = (int) DB::table('realisasi')->sum('tabung_terkirim');
        $totalSisa = (int) DB::table('realisasi')->sum('sisa_kuota');
        $totalDialihkan = (int) DB::table('pengalihan')->sum('jumlah_dialihkan');

        $this->assertSame(
            $totalKuota,
            $totalTerkirim + $totalSisa,
            'Total kuota harus sama dengan tabung terkirim ditambah sisa realisasi.'
        );

        // Seluruh sisa harus dialihkan; bila tidak tertampung, sisa diambil
        // pangkalan asal (masuk tabung_terkirim, sisa menjadi 0).
        $this->assertSame(
            $totalSisa,
            $totalDialihkan,
            'Seluruh sisa realisasi harus tercatat pada pengalihan.'
        );

        // Notifikasi: satu per jadwal dan satu per pengalihan.
        $this->assertSame(
            DB::table('realisasi')->count(),
            DB::table('notifikasi_wa')->where('jenis_notif', 'jadwal')->count()
        );
        $this->assertSame(
            DB::table('pengalihan')->count(),
            DB::table('notifikasi_wa')->where('jenis_notif', 'tambahan_kuota')->count()
        );

        // Seeder tidak boleh menulis audit log.
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_aman_dijalankan_ulang_tanpa_data_ganda(): void
    {
        $this->siapkanMaster();

        $seeder = new DataOperasionalLimaBulanSeeder;
        $seeder->awal = '2026-08-01';
        $seeder->akhir = '2026-08-08';
        $seeder->run();

        $jumlah = [
            'sa' => DB::table('surat_alokasi')->count(),
            'sa_harian' => DB::table('sa_harian')->count(),
            'kuota' => DB::table('kuota_harian')->count(),
            'jadwal' => DB::table('jadwal_rute')->count(),
            'realisasi' => DB::table('realisasi')->count(),
            'pengalihan' => DB::table('pengalihan')->count(),
            'notifikasi' => DB::table('notifikasi_wa')->count(),
        ];

        $ulang = new DataOperasionalLimaBulanSeeder;
        $ulang->awal = '2026-08-01';
        $ulang->akhir = '2026-08-08';
        $ulang->run();

        $this->assertSame($jumlah['sa'], DB::table('surat_alokasi')->count());
        $this->assertSame($jumlah['sa_harian'], DB::table('sa_harian')->count());
        $this->assertSame($jumlah['kuota'], DB::table('kuota_harian')->count());
        $this->assertSame($jumlah['jadwal'], DB::table('jadwal_rute')->count());
        $this->assertSame($jumlah['realisasi'], DB::table('realisasi')->count());
        $this->assertSame($jumlah['pengalihan'], DB::table('pengalihan')->count());
        $this->assertSame($jumlah['notifikasi'], DB::table('notifikasi_wa')->count());
    }

    public function test_berhenti_tanpa_mengubah_data_bila_pangkalan_belum_ada(): void
    {
        User::factory()->admin()->create(['status' => 'aktif']);

        $seeder = new DataOperasionalLimaBulanSeeder;
        $seeder->awal = '2026-08-01';
        $seeder->akhir = '2026-08-08';
        $seeder->run();

        $this->assertSame(0, DB::table('surat_alokasi')->count());
        $this->assertSame(0, DB::table('kuota_harian')->count());
    }

    public function test_berhenti_tanpa_mengubah_data_bila_armada_bersupir_belum_ada(): void
    {
        User::factory()->admin()->create(['status' => 'aktif']);
        $this->buatPangkalan();

        $seeder = new DataOperasionalLimaBulanSeeder;
        $seeder->awal = '2026-08-01';
        $seeder->akhir = '2026-08-08';
        $seeder->run();

        $this->assertSame(0, DB::table('surat_alokasi')->count());
        $this->assertSame(0, DB::table('kuota_harian')->count());
    }

    public function test_rentang_default_lima_bulan_sampai_7_desember(): void
    {
        $this->siapkanMaster();

        $seeder = new DataOperasionalLimaBulanSeeder;
        $seeder->run();

        // Setiap bulan Juli–Desember punya kuota (lima bulan terakhir).
        foreach (['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'] as $bulan) {
            $this->assertTrue(
                DB::table('kuota_harian')->where('tanggal', 'like', $bulan.'-%')->exists(),
                'Bulan '.$bulan.' harus punya data kuota.'
            );
        }

        // Desember hanya sampai tanggal 7 dan Minggu 6 Desember tidak dibuat.
        $tanggalDesember = DB::table('kuota_harian')
            ->whereBetween('tanggal', ['2026-12-01', '2026-12-08'])
            ->distinct()
            ->orderBy('tanggal')
            ->pluck('tanggal')
            ->map(static fn ($t) => (string) $t)
            ->all();

        $this->assertSame(
            ['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-07'],
            $tanggalDesember
        );

        $this->assertFalse(
            DB::table('kuota_harian')->where('tanggal', '>', '2026-12-07')->exists(),
            'Seeder tidak boleh membuat data setelah 7 Desember 2026.'
        );

        // Rentang lima bulan dimulai 8 Juli 2026.
        $this->assertFalse(
            DB::table('kuota_harian')->where('tanggal', '<', '2026-07-08')->exists(),
            'Seeder tidak boleh membuat data sebelum 8 Juli 2026.'
        );
        $this->assertTrue(
            DB::table('kuota_harian')->where('tanggal', '2026-07-08')->exists(),
            'Kuota 8 Juli 2026 harus dibuat sebagai hari pertama.'
        );

        $this->assertSame(
            (int) DB::table('kuota_harian')->sum('kuota_tabung'),
            (int) DB::table('realisasi')->sum('tabung_terkirim')
                + (int) DB::table('realisasi')->sum('sisa_kuota')
        );
    }

    private function siapkanMaster(): void
    {
        User::factory()->admin()->create(['status' => 'aktif']);

        foreach ([1 => 'Area 1', 2 => 'Area 2'] as $i => $area) {
            $supir = User::factory()->supir()->create([
                'username' => 'supir'.$i,
                'status' => 'aktif',
            ]);

            DB::table('armada')->insert([
                'nama_armada' => 'Armada '.$i,
                'nopol' => 'B 100'.$i.' A',
                'area' => $area,
                'kapasitas' => 3000,
                'id_supir' => $supir->id_user,
                'status' => 'aktif',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->buatPangkalan();
    }

    private function buatPangkalan(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            DB::table('pangkalan')->insert([
                'kode_pangkalan' => sprintf('PKL-%03d', $i),
                'nama_pangkalan' => 'Pangkalan '.$i,
                'alamat' => 'Jl. Uji No. '.$i,
                'area' => $i % 2 === 0 ? 'Area 2' : 'Area 1',
                'no_wa' => '62812000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'kontrak_bulanan' => null,
                'indeks' => '0.050000',
                'frekuensi_kirim' => 3,
                'pangkalan_besar' => false,
                'status' => 'aktif',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
