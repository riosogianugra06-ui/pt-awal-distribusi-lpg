<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Audit\AuditChainVerifier;
use App\Services\Prediksi\SesService;
use Database\Seeders\DataDummyTigaBulanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Data dummy Agustus–Oktober 2026 (database/seeders/DataDummyTigaBulanSeeder.php).
 *
 * Waktu dibekukan pada 17 November 2026 agar periode Agustus–Oktober sudah
 * selesai dan bisa dipakai SesService::deretAktual().
 */
class DataDummyTigaBulanSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $anchorPath;

    private User $admin;

    /** @var array<int, User> */
    private array $supir = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-17 10:00:00'));

        $this->anchorPath = storage_path('framework/testing/audit-anchor-dummy.log');
        File::ensureDirectoryExists(dirname($this->anchorPath));
        File::put($this->anchorPath, "anchor uji\n");
        config(['audit.anchor_path' => $this->anchorPath]);

        $this->admin = User::factory()->create([
            'nama' => 'Admin Uji',
            'username' => 'admin',
            'role' => 'admin',
            'status' => 'aktif',
        ]);

        for ($i = 1; $i <= 4; $i++) {
            $this->supir[$i] = User::factory()->create([
                'nama' => 'Supir '.$i,
                'username' => 'supir'.$i,
                'role' => 'supir',
                'status' => 'aktif',
            ]);
        }
    }

    protected function tearDown(): void
    {
        foreach (File::glob($this->anchorPath.'*') ?: [] as $berkas) {
            File::delete($berkas);
        }

        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_users_tidak_berubah_dan_data_lama_terhapus(): void
    {
        $sebelum = $this->snapshotUsers();

        DB::table('pangkalan')->insert([
            'kode_pangkalan' => 'PKL-LAMA',
            'nama_pangkalan' => 'Pangkalan Lama',
            'alamat' => 'Jl. Lama',
            'area' => 'Area 1',
            'no_wa' => '6281200000000',
            'indeks' => '0.001000',
            'frekuensi_kirim' => 2,
            'pangkalan_besar' => false,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\Uji',
            'notifiable_type' => User::class,
            'notifiable_id' => $this->admin->id_user,
            'data' => '{}',
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'seq' => 1,
            'id_user' => $this->admin->id_user,
            'tabel_terkait' => 'uji',
            'id_record' => 1,
            'aksi' => 'tambah',
            'data_lama' => null,
            'data_baru' => null,
            'alasan' => null,
            'waktu' => now(),
            'ip_address' => null,
            'hash_sebelumnya' => str_repeat('0', 64),
            'hash_sha256' => str_repeat('b', 64),
            'created_at' => now(),
        ]);

        DB::table('audit_chain_head')->where('id', 1)->update([
            'last_seq' => 1,
            'last_hash' => str_repeat('b', 64),
            'updated_at' => now(),
        ]);

        $this->seed(DataDummyTigaBulanSeeder::class);

        // users tidak tersentuh: nama, hash password, peran, status, dan jumlah sama.
        $this->assertSame($sebelum, $this->snapshotUsers());
        $this->assertSame(5, DB::table('users')->count());

        // Data lama hilang.
        $this->assertSame(0, DB::table('pangkalan')->where('kode_pangkalan', 'PKL-LAMA')->count());
        $this->assertSame(0, DB::table('notifications')->count());
        $this->assertSame(0, DB::table('audit_logs')->count());

        // Rantai audit kembali ke awal dan tetap valid.
        $head = DB::table('audit_chain_head')->where('id', 1)->first();
        $this->assertNotNull($head);
        $this->assertSame(0, (int) $head->last_seq);
        $this->assertSame(str_repeat('0', 64), (string) $head->last_hash);
        $this->assertTrue(app(AuditChainVerifier::class)->verifikasi()['valid']);

        // Anchor lama dipindahkan, bukan dihapus.
        $this->assertFileDoesNotExist($this->anchorPath);
        $this->assertCount(1, File::glob($this->anchorPath.'.bak-*') ?: []);
    }

    public function test_seeder_menghasilkan_data_tiga_bulan_yang_konsisten(): void
    {
        $this->seed(DataDummyTigaBulanSeeder::class);
        $jumlahPertama = $this->jumlahBaris();

        // Deterministik: dijalankan dua kali menghasilkan jumlah baris sama.
        $this->seed(DataDummyTigaBulanSeeder::class);
        $this->assertSame($jumlahPertama, $this->jumlahBaris());

        $this->periksaPangkalanDanArmada();
        $this->periksaSuratAlokasi();
        $this->periksaKuota();
        $this->periksaRealisasiDanPengalihan();
        $this->periksaJadwalPerArea();
        $this->periksaPrediksiTigaPeriode();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function snapshotUsers(): array
    {
        return DB::table('users')
            ->orderBy('id_user')
            ->get()
            ->map(static fn ($baris): array => (array) $baris)
            ->all();
    }

    /**
     * @return array<string, int>
     */
    private function jumlahBaris(): array
    {
        $tabel = [
            'notifications',
            'notifikasi_wa',
            'pengalihan',
            'realisasi',
            'jadwal_rute',
            'kuota_harian',
            'sa_harian',
            'surat_alokasi',
            'armada',
            'pangkalan',
            'audit_logs',
        ];

        $hasil = [];
        foreach ($tabel as $nama) {
            $hasil[$nama] = DB::table($nama)->count();
        }

        return $hasil;
    }

    private function periksaPangkalanDanArmada(): void
    {
        $this->assertSame(116, DB::table('pangkalan')->count());
        $this->assertSame(0, DB::table('pangkalan')->where('status', '!=', 'aktif')->count());
        $this->assertCount(4, DB::table('pangkalan')->distinct()->pluck('area'));

        $tetap = [
            'PKL-001' => ['indeks' => 0.004054, 'frekuensi' => 3, 'besar' => false],
            'PKL-002' => ['indeks' => 0.021200, 'frekuensi' => 3, 'besar' => false],
            'PKL-003' => ['indeks' => 0.022800, 'frekuensi' => 3, 'besar' => true],
            'PKL-004' => ['indeks' => 0.016300, 'frekuensi' => 3, 'besar' => false],
            'PKL-005' => ['indeks' => 0.005000, 'frekuensi' => 2, 'besar' => false],
            'PKL-006' => ['indeks' => 0.008000, 'frekuensi' => 3, 'besar' => false],
        ];

        foreach ($tetap as $kode => $harapan) {
            $p = DB::table('pangkalan')->where('kode_pangkalan', $kode)->first();
            $this->assertNotNull($p, "Pangkalan {$kode} harus ada.");
            $this->assertEqualsWithDelta($harapan['indeks'], (float) $p->indeks, 0.0000005, "Indeks {$kode}.");
            $this->assertSame($harapan['frekuensi'], (int) $p->frekuensi_kirim, "Frekuensi {$kode}.");
            $this->assertSame($harapan['besar'], (bool) $p->pangkalan_besar, "Pangkalan besar {$kode}.");
        }

        $totalIndeks = (float) DB::table('pangkalan')->sum('indeks');
        $this->assertEqualsWithDelta(1.0, $totalIndeks, 0.000001, 'Total indeks harus 1,000000.');

        $this->assertSame(4, DB::table('armada')->count());
        for ($i = 1; $i <= 4; $i++) {
            $armada = DB::table('armada')->where('nama_armada', 'Armada '.$i)->first();
            $this->assertNotNull($armada);
            $this->assertSame(
                (int) $this->supir[$i]->id_user,
                (int) $armada->id_supir,
                "Armada {$i} harus terhubung ke supir{$i}."
            );
            $this->assertSame(
                'Area '.$i,
                (string) $armada->area,
                "Armada {$i} harus melayani Area {$i}."
            );
        }
    }

    private function periksaSuratAlokasi(): void
    {
        $this->assertSame(13, DB::table('surat_alokasi')->count());
        $this->assertSame(
            0,
            DB::table('surat_alokasi')->where('jenis_sa', '!=', 'Reguler')->count()
        );

        $tanggalSa = DB::table('sa_harian')
            ->pluck('tanggal')
            ->map(static fn ($t): string => substr((string) $t, 0, 10))
            ->all();

        $this->assertCount(count($tanggalSa), array_unique($tanggalSa), 'Tanggal sa_harian tidak boleh ganda.');

        $peta = array_flip($tanggalSa);
        $kursor = Carbon::create(2026, 8, 1);
        $akhir = Carbon::create(2026, 10, 31);

        while ($kursor->lte($akhir)) {
            $ymd = $kursor->format('Y-m-d');

            if ($kursor->dayOfWeek === Carbon::SUNDAY) {
                $this->assertArrayNotHasKey($ymd, $peta, "Minggu {$ymd} tidak boleh punya SA.");
            } else {
                $this->assertArrayHasKey($ymd, $peta, "Senin–Sabtu {$ymd} harus punya SA.");
            }

            $kursor->addDay();
        }

        $libur = DB::table('sa_harian')->where('tanggal', '2026-08-17')->first();
        $this->assertNotNull($libur);
        $this->assertSame(0, (int) $libur->jumlah_tabung);
        $this->assertSame('Libur nasional', $libur->keterangan);
        $this->assertSame(0, DB::table('kuota_harian')->where('tanggal', '2026-08-17')->count());

        $normal = DB::table('sa_harian')
            ->where('tanggal', '!=', '2026-08-17')
            ->where('jumlah_tabung', '<', 3080)
            ->count();
        $this->assertSame(0, $normal, 'Selain 17 Agustus, SA harian minimal 3.080 (dinaikkan bila R6).');

        // total_alokasi setiap dokumen = jumlah sa_harian dokumen itu.
        foreach (DB::table('surat_alokasi')->get(['id_sa', 'total_alokasi']) as $sa) {
            $total = (int) DB::table('sa_harian')->where('id_sa', $sa->id_sa)->sum('jumlah_tabung');
            $this->assertSame($total, (int) $sa->total_alokasi, "total_alokasi dokumen {$sa->id_sa}.");
        }
    }

    private function periksaKuota(): void
    {
        $kuota = DB::table('kuota_harian')->get(['id_pangkalan', 'tanggal', 'kuota_tabung']);

        $saPerTanggal = [];
        foreach (DB::table('sa_harian')->get(['tanggal', 'jumlah_tabung']) as $sa) {
            $saPerTanggal[substr((string) $sa->tanggal, 0, 10)] = (int) $sa->jumlah_tabung;
        }

        $reguler = DB::table('pangkalan')
            ->where('pangkalan_besar', false)
            ->pluck('id_pangkalan')
            ->map(static fn ($id): int => (int) $id)
            ->flip();

        $perTanggal = [];
        $perBulan = [];
        $bulanPangkalan = [];

        foreach ($kuota as $baris) {
            $ymd = substr((string) $baris->tanggal, 0, 10);
            $bulan = substr($ymd, 0, 7);
            $id = (int) $baris->id_pangkalan;
            $jumlah = (int) $baris->kuota_tabung;

            $perTanggal[$ymd] = ($perTanggal[$ymd] ?? 0) + $jumlah;
            $perBulan[$bulan][$id] = ($perBulan[$bulan][$id] ?? 0) + $jumlah;
            $bulanPangkalan[$bulan][$id] = true;

            if ($reguler->has($id)) {
                $this->assertLessThanOrEqual(125, $jumlah, "Kuota harian reguler {$id} pada {$ymd}.");
            }
        }

        foreach ($perTanggal as $ymd => $total) {
            $this->assertArrayHasKey($ymd, $saPerTanggal, "Kuota pada {$ymd} harus punya SA.");
            $this->assertLessThanOrEqual($saPerTanggal[$ymd], $total, "Σ kuota {$ymd} melebihi SA.");
        }

        $masukBulan = [];
        foreach (DB::table('pengalihan')->get(['id_pangkalan_tujuan', 'tanggal', 'jumlah_dialihkan']) as $p) {
            $bulan = substr((string) $p->tanggal, 0, 7);
            $id = (int) $p->id_pangkalan_tujuan;
            $masukBulan[$bulan][$id] = ($masukBulan[$bulan][$id] ?? 0) + (int) $p->jumlah_dialihkan;
        }

        foreach (['2026-08', '2026-09', '2026-10'] as $bulan) {
            $this->assertArrayHasKey($bulan, $bulanPangkalan);
            $this->assertCount(116, $bulanPangkalan[$bulan], "Semua pangkalan menerima kuota {$bulan}.");

            foreach ($perBulan[$bulan] as $id => $total) {
                if (! $reguler->has($id)) {
                    continue;
                }

                $totalBulan = $total + ($masukBulan[$bulan][$id] ?? 0);
                $this->assertLessThanOrEqual(2900, $totalBulan, "Total bulanan reguler {$id} pada {$bulan}.");
            }
        }
    }

    private function periksaRealisasiDanPengalihan(): void
    {
        $jumlahKuota = DB::table('kuota_harian')->where('kuota_tabung', '>', 0)->count();

        $this->assertSame($jumlahKuota, DB::table('jadwal_rute')->count());
        $this->assertSame($jumlahKuota, DB::table('realisasi')->count());
        $this->assertSame(
            $jumlahKuota,
            DB::table('notifikasi_wa')->where('jenis_notif', 'jadwal')->count()
        );

        $realisasi = DB::table('realisasi')
            ->join('jadwal_rute', 'realisasi.id_jadwal', '=', 'jadwal_rute.id_jadwal')
            ->join('kuota_harian', 'jadwal_rute.id_kuota', '=', 'kuota_harian.id_kuota')
            ->get([
                'realisasi.tabung_terkirim',
                'realisasi.sisa_kuota',
                'kuota_harian.kuota_tabung',
            ]);

        foreach ($realisasi as $baris) {
            $this->assertSame(
                (int) $baris->kuota_tabung,
                (int) $baris->tabung_terkirim + (int) $baris->sisa_kuota,
                'terkirim + sisa harus = kuota.'
            );
        }

        $pengalihan = DB::table('pengalihan')
            ->join('realisasi', 'pengalihan.id_realisasi', '=', 'realisasi.id_realisasi')
            ->join('jadwal_rute', 'realisasi.id_jadwal', '=', 'jadwal_rute.id_jadwal')
            ->join('kuota_harian', 'jadwal_rute.id_kuota', '=', 'kuota_harian.id_kuota')
            ->get([
                'pengalihan.id_pangkalan_tujuan',
                'pengalihan.jumlah_dialihkan',
                'realisasi.sisa_kuota',
                'kuota_harian.id_pangkalan as id_asal',
            ]);

        $this->assertGreaterThan(0, $pengalihan->count(), 'Harus ada contoh pengalihan.');

        foreach ($pengalihan as $baris) {
            $this->assertLessThanOrEqual(
                (int) $baris->sisa_kuota,
                (int) $baris->jumlah_dialihkan,
                'Pengalihan tidak boleh melebihi sisa.'
            );
            $this->assertNotSame(
                (int) $baris->id_asal,
                (int) $baris->id_pangkalan_tujuan,
                'Pengalihan tidak boleh ke pangkalan asal.'
            );
        }

        $this->assertSame(
            $pengalihan->count(),
            DB::table('notifikasi_wa')->where('jenis_notif', 'tambahan_kuota')->count()
        );
    }

    private function periksaJadwalPerArea(): void
    {
        $jadwal = DB::table('jadwal_rute')
            ->join('kuota_harian', 'jadwal_rute.id_kuota', '=', 'kuota_harian.id_kuota')
            ->join('pangkalan', 'kuota_harian.id_pangkalan', '=', 'pangkalan.id_pangkalan')
            ->join('armada', 'jadwal_rute.id_armada', '=', 'armada.id_armada')
            ->orderBy('jadwal_rute.tanggal')
            ->orderBy('jadwal_rute.id_armada')
            ->orderBy('jadwal_rute.urutan_kunjungan')
            ->get([
                'jadwal_rute.tanggal',
                'jadwal_rute.id_armada',
                'jadwal_rute.urutan_kunjungan',
                'pangkalan.kode_pangkalan',
                'pangkalan.area',
                'armada.nama_armada',
            ]);

        $this->assertGreaterThan(0, $jadwal->count());

        $perTanggalArea = [];
        $perArmadaTanggal = [];

        foreach ($jadwal as $baris) {
            $nomorArmada = (int) substr((string) $baris->nama_armada, -1);
            $nomorArea = (int) substr((string) $baris->area, -1);

            $this->assertSame(
                $nomorArea,
                $nomorArmada,
                "Jadwal {$baris->kode_pangkalan} harus dijalankan Armada {$nomorArea}."
            );

            $ymd = substr((string) $baris->tanggal, 0, 10);

            $perTanggalArea[$ymd][$nomorArea][$nomorArmada] = true;
            $perArmadaTanggal[$ymd][(int) $baris->id_armada][] = [
                'urutan' => (int) $baris->urutan_kunjungan,
                'kode' => (string) $baris->kode_pangkalan,
            ];
        }

        // Satu armada per area, dan tiap area dilayani tepat satu armada setiap tanggal kirim.
        foreach ($perTanggalArea as $ymd => $perArea) {
            $this->assertCount(4, $perArea, "Semua area harus dilayani pada {$ymd}.");

            foreach ($perArea as $area => $daftarArmada) {
                $this->assertCount(1, $daftarArmada, "Area {$area} pada {$ymd} harus dilayani tepat satu armada.");
            }
        }

        // urutan_kunjungan 1..n per armada per tanggal, diurutkan berdasarkan kode_pangkalan.
        foreach ($perArmadaTanggal as $ymd => $perArmada) {
            foreach ($perArmada as $idArmada => $daftar) {
                usort($daftar, static fn (array $a, array $b): int => $a['urutan'] <=> $b['urutan']);

                $this->assertSame(
                    range(1, count($daftar)),
                    array_column($daftar, 'urutan'),
                    "Urutan kunjungan armada {$idArmada} pada {$ymd}."
                );

                $kode = array_column($daftar, 'kode');
                $kodeUrut = $kode;
                sort($kodeUrut);

                $this->assertSame($kodeUrut, $kode, "Kunjungan armada {$idArmada} pada {$ymd} harus urut kode.");
            }
        }
    }

    private function periksaPrediksiTigaPeriode(): void
    {
        $idPangkalan = (int) DB::table('pangkalan')->where('kode_pangkalan', 'PKL-001')->value('id_pangkalan');

        $deret = app(SesService::class)->deretAktual($idPangkalan, 'bulanan');

        $this->assertCount(3, $deret);
        $this->assertSame(
            ['Agustus 2026', 'September 2026', 'Oktober 2026'],
            array_column($deret, 'label')
        );
    }
}
