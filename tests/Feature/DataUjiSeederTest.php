<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DataUjiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * DataUjiSeeder untuk STQA lokal: data tiga bulan, PKL-009 baru, dan indeks
 * November 2026 yang dihitung lewat IndeksBulananService.
 */
class DataUjiSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $anchorPath;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-19 10:00:00'));

        $this->anchorPath = storage_path('framework/testing/audit-anchor-data-uji.log');
        File::ensureDirectoryExists(dirname($this->anchorPath));
        File::put($this->anchorPath, "anchor lama\n");
        config([
            'audit.hmac_key' => '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
            'audit.anchor_path' => $this->anchorPath,
        ]);
    }

    protected function tearDown(): void
    {
        foreach (File::glob($this->anchorPath.'*') ?: [] as $berkas) {
            File::delete($berkas);
        }

        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_data_uji_menghasilkan_akun_pangkalan_baru_dan_indeks_november(): void
    {
        $this->seed(DataUjiSeeder::class);

        $this->periksaAkun();
        $this->periksaPangkalanDanArmada();
        $this->periksaPkl009Baru();
        $this->periksaKuotaDanPengalihan();
        $this->periksaIndeksNovember();
        $this->periksaAuditBersihDanAnchorBaru();
    }

    private function periksaAkun(): void
    {
        $harapan = [
            'admin' => ['role' => 'admin', 'status' => 'aktif', 'sandi' => 'admin123!'],
            'admin2' => ['role' => 'admin', 'status' => 'nonaktif', 'sandi' => 'admin2123!'],
            'pemilik' => ['role' => 'pemilik', 'status' => 'aktif', 'sandi' => 'pemilik123!'],
            'supir1' => ['role' => 'supir', 'status' => 'aktif', 'sandi' => 'supir123!'],
            'supir2' => ['role' => 'supir', 'status' => 'aktif', 'sandi' => 'supir123!'],
            'supir3' => ['role' => 'supir', 'status' => 'aktif', 'sandi' => 'supir123!'],
            'supir4' => ['role' => 'supir', 'status' => 'aktif', 'sandi' => 'supir123!'],
        ];

        $this->assertSame(7, DB::table('users')->count(), 'Seeder harus menyisakan tepat 7 akun.');

        foreach ($harapan as $username => $nilai) {
            $user = User::query()->where('username', $username)->first();
            $this->assertNotNull($user, "Akun {$username} harus dibuat.");
            $this->assertSame($nilai['role'], $user->role, "Peran {$username}.");
            $this->assertSame($nilai['status'], $user->status, "Status {$username}.");
            $this->assertTrue(Hash::check($nilai['sandi'], $user->password), "Sandi {$username}.");
        }

        foreach ($harapan as $username => $nilai) {
            if ($nilai['status'] !== 'aktif') {
                continue;
            }

            $this->post(route('login'), [
                'username' => $username,
                'password' => $nilai['sandi'],
            ])->assertRedirect(route('beranda'));

            $this->assertAuthenticatedAs(
                User::query()->where('username', $username)->firstOrFail(),
                'web'
            );

            Auth::guard('web')->logout();
        }

        $this->post(route('login'), [
            'username' => 'admin2',
            'password' => 'admin2123!',
        ])->assertSessionHasErrors('username');

        $this->assertGuest('web');
    }

    private function periksaPangkalanDanArmada(): void
    {
        $this->assertSame(116, DB::table('pangkalan')->count());
        $this->assertSame(116, DB::table('pangkalan')->where('status', 'aktif')->count());

        $perArea = DB::table('pangkalan')
            ->select('area', DB::raw('COUNT(*) as jumlah'))
            ->groupBy('area')
            ->orderBy('area')
            ->pluck('jumlah', 'area');

        $this->assertCount(4, $perArea);
        foreach ($perArea as $jumlah) {
            $this->assertSame(29, (int) $jumlah);
        }

        for ($i = 1; $i <= 4; $i++) {
            $supir = User::query()->where('username', 'supir'.$i)->firstOrFail();
            $armada = DB::table('armada')->where('nama_armada', 'Armada '.$i)->first();

            $this->assertNotNull($armada, "Armada {$i} harus ada.");
            $this->assertSame((int) $supir->id_user, (int) $armada->id_supir);
            $this->assertSame('Area '.$i, (string) $armada->area);
        }
    }

    private function periksaPkl009Baru(): void
    {
        $pkl = DB::table('pangkalan')->where('kode_pangkalan', 'PKL-009')->first();
        $this->assertNotNull($pkl);
        $this->assertSame('2026-11-19', Carbon::parse((string) $pkl->created_at)->toDateString());

        $id = (int) $pkl->id_pangkalan;

        $this->assertSame(0, DB::table('kuota_harian')->where('id_pangkalan', $id)->count());
        $this->assertSame(0, DB::table('pengambilan_historis')->where('id_pangkalan', $id)->count());
        $this->assertSame(0, DB::table('pengalihan')->where('id_pangkalan_tujuan', $id)->count());

        $this->assertSame(
            0,
            DB::table('realisasi')
                ->join('jadwal_rute', 'jadwal_rute.id_jadwal', '=', 'realisasi.id_jadwal')
                ->join('kuota_harian', 'kuota_harian.id_kuota', '=', 'jadwal_rute.id_kuota')
                ->where('kuota_harian.id_pangkalan', $id)
                ->count()
        );

        $indeks = DB::table('indeks_bulanan')
            ->where('id_pangkalan', $id)
            ->whereDate('bulan', '2026-11-01')
            ->first();
        $this->assertNotNull($indeks);
        $this->assertNull($indeks->indeks, 'PKL-009 tanpa pengambilan harus berindeks null.');
        $this->assertSame(0, (int) $indeks->pengambilan);
    }

    private function periksaKuotaDanPengalihan(): void
    {
        $saPerTanggal = [];
        foreach (DB::table('sa_harian')->get(['tanggal', 'jumlah_tabung']) as $baris) {
            $ymd = Carbon::parse((string) $baris->tanggal)->toDateString();
            $saPerTanggal[$ymd] = ($saPerTanggal[$ymd] ?? 0) + (int) $baris->jumlah_tabung;
        }

        $kuotaPerTanggal = [];
        foreach (DB::table('kuota_harian')->get(['tanggal', 'kuota_tabung']) as $baris) {
            $ymd = Carbon::parse((string) $baris->tanggal)->toDateString();
            $kuotaPerTanggal[$ymd] = ($kuotaPerTanggal[$ymd] ?? 0) + (int) $baris->kuota_tabung;
        }

        $operasionalPerTanggal = [];
        $realisasi = DB::table('realisasi')
            ->join('jadwal_rute', 'jadwal_rute.id_jadwal', '=', 'realisasi.id_jadwal')
            ->get(['jadwal_rute.tanggal', 'realisasi.tabung_terkirim', 'realisasi.sisa_kuota']);
        foreach ($realisasi as $baris) {
            $ymd = Carbon::parse((string) $baris->tanggal)->toDateString();
            $operasionalPerTanggal[$ymd] ??= ['terkirim' => 0, 'sisa' => 0];
            $operasionalPerTanggal[$ymd]['terkirim'] += (int) $baris->tabung_terkirim;
            $operasionalPerTanggal[$ymd]['sisa'] += (int) $baris->sisa_kuota;
        }

        $pengalihanPerTanggal = [];
        foreach (DB::table('pengalihan')->get(['tanggal', 'jumlah_dialihkan']) as $baris) {
            $ymd = Carbon::parse((string) $baris->tanggal)->toDateString();
            $pengalihanPerTanggal[$ymd] = ($pengalihanPerTanggal[$ymd] ?? 0) + (int) $baris->jumlah_dialihkan;
        }

        foreach ($saPerTanggal as $ymd => $sa) {
            $kuota = (int) ($kuotaPerTanggal[$ymd] ?? 0);
            $terkirim = (int) ($operasionalPerTanggal[$ymd]['terkirim'] ?? 0);
            $sisa = (int) ($operasionalPerTanggal[$ymd]['sisa'] ?? 0);
            $dialihkan = (int) ($pengalihanPerTanggal[$ymd] ?? 0);

            $this->assertSame($sa, $kuota, "Σ kuota harus sama dengan SA {$ymd}.");
            $this->assertSame($sisa, $dialihkan, "Σ sisa harus sama dengan pengalihan {$ymd}.");
            $this->assertSame($kuota, $terkirim + $dialihkan, "Terkirim + pengalihan harus sama dengan kuota {$ymd}.");
        }

        $pangkalanBesar = DB::table('pangkalan')
            ->pluck('pangkalan_besar', 'id_pangkalan')
            ->map(static fn ($nilai): bool => (bool) $nilai)
            ->all();

        $harian = [];
        foreach (DB::table('kuota_harian')->get(['id_pangkalan', 'tanggal', 'kuota_tabung']) as $baris) {
            $id = (int) $baris->id_pangkalan;
            $ymd = Carbon::parse((string) $baris->tanggal)->toDateString();
            $harian[$id][$ymd] = ($harian[$id][$ymd] ?? 0) + (int) $baris->kuota_tabung;
        }
        foreach (DB::table('pengalihan')->get(['id_pangkalan_tujuan', 'tanggal', 'jumlah_dialihkan']) as $baris) {
            $id = (int) $baris->id_pangkalan_tujuan;
            $ymd = Carbon::parse((string) $baris->tanggal)->toDateString();
            $harian[$id][$ymd] = ($harian[$id][$ymd] ?? 0) + (int) $baris->jumlah_dialihkan;
        }

        foreach ($harian as $id => $perTanggal) {
            if ($pangkalanBesar[$id] ?? false) {
                continue;
            }

            foreach ($perTanggal as $ymd => $total) {
                $this->assertLessThanOrEqual(125, $total, "Penerima reguler {$id} melewati 125/hari pada {$ymd}.");
            }
        }

        $bulanan = [];
        foreach (DB::table('kuota_harian')->get(['id_pangkalan', 'tanggal', 'kuota_tabung']) as $baris) {
            $id = (int) $baris->id_pangkalan;
            $bulan = Carbon::parse((string) $baris->tanggal)->format('Y-m');
            $bulanan[$id][$bulan] = ($bulanan[$id][$bulan] ?? 0) + (int) $baris->kuota_tabung;
        }
        foreach (DB::table('pengalihan')->get(['id_pangkalan_tujuan', 'tanggal', 'jumlah_dialihkan']) as $baris) {
            $id = (int) $baris->id_pangkalan_tujuan;
            $bulan = Carbon::parse((string) $baris->tanggal)->format('Y-m');
            $bulanan[$id][$bulan] = ($bulanan[$id][$bulan] ?? 0) + (int) $baris->jumlah_dialihkan;
        }

        foreach ($bulanan as $id => $perBulan) {
            if ($pangkalanBesar[$id] ?? false) {
                continue;
            }

            foreach ($perBulan as $bulan => $total) {
                $this->assertLessThanOrEqual(2900, $total, "Penerima reguler {$id} melewati 2.900/bulan pada {$bulan}.");
            }
        }

        $keDiriSendiri = DB::table('pengalihan as t')
            ->join('realisasi as r', 'r.id_realisasi', '=', 't.id_realisasi')
            ->join('jadwal_rute as j', 'j.id_jadwal', '=', 'r.id_jadwal')
            ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
            ->whereColumn('t.id_pangkalan_tujuan', 'k.id_pangkalan')
            ->count();

        $this->assertSame(0, $keDiriSendiri, 'Pengalihan tidak boleh ke pangkalan asal.');

        $jumlahManual = DB::table('kuota_harian')->where('usulan_manual', true)->count();
        $this->assertGreaterThan(0, $jumlahManual, 'Sisa SA harus dihabiskan lewat usulan manual.');
        $this->assertSame(
            $jumlahManual,
            DB::table('kuota_harian')
                ->where('usulan_manual', true)
                ->where('alasan_ubah', 'Menghabiskan sisa SA')
                ->count(),
            'Setiap usulan manual penghabis sisa SA harus punya alasan.'
        );

        $jumlahPengalihan = DB::table('pengalihan')->count();
        $this->assertGreaterThan(0, $jumlahPengalihan, 'Data uji harus punya contoh pengalihan.');
        $this->assertSame(
            $jumlahPengalihan,
            DB::table('notifikasi_wa')
                ->where('jenis_notif', 'tambahan_kuota')
                ->where('status_kirim', 'terkirim')
                ->count(),
            'Setiap pengalihan harus punya notifikasi tambahan_kuota terkirim.'
        );

        $kuotaBerubahSetelahWa = DB::table('notifikasi_wa as n')
            ->join('jadwal_rute as j', 'j.id_jadwal', '=', 'n.id_jadwal')
            ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
            ->where('n.jenis_notif', 'jadwal')
            ->where('n.status_kirim', 'terkirim')
            ->whereColumn('k.updated_at', '>', 'n.waktu_kirim')
            ->count();
        $this->assertSame(0, $kuotaBerubahSetelahWa, 'Kuota data uji tidak boleh tampak berubah setelah WA jadwal terkirim.');

        $pengalihanBukanTanggalnya = DB::table('pengalihan')
            ->get(['tanggal', 'created_at'])
            ->filter(static fn ($baris): bool => substr((string) $baris->created_at, 0, 10) !== substr((string) $baris->tanggal, 0, 10))
            ->count();
        $this->assertSame(0, $pengalihanBukanTanggalnya, 'Waktu pengalihan data uji harus pada tanggal pengalihannya.');

        $totalDialihkan = (int) DB::table('pengalihan')->sum('jumlah_dialihkan');
        $terbesar = (int) DB::table('pengalihan')
            ->selectRaw('SUM(jumlah_dialihkan) as total')
            ->groupBy('id_pangkalan_tujuan')
            ->orderByDesc('total')
            ->value('total');
        $this->assertLessThanOrEqual(
            0.05 * $totalDialihkan,
            $terbesar,
            'Pengalihan harus tersebar: satu penerima maksimal 5% dari total tiga bulan.'
        );
    }

    private function periksaIndeksNovember(): void
    {
        $baris = DB::table('indeks_bulanan')->whereDate('bulan', '2026-11-01')->get();

        $this->assertCount(116, $baris);
        $this->assertSame(115, $baris->whereNotNull('indeks')->count());
        $this->assertEqualsWithDelta(1.0, (float) $baris->sum('indeks'), 0.00001, 'Σ indeks harus mendekati 1.');

        $totalPengambilan = (int) $baris->first()->total_pengambilan;
        $this->assertGreaterThan(0, $totalPengambilan);

        $pkl001 = DB::table('pangkalan')->where('kode_pangkalan', 'PKL-001')->first();
        $indeks = $baris->firstWhere('id_pangkalan', (int) $pkl001->id_pangkalan);
        $this->assertNotNull($indeks);
        $this->assertNotNull($indeks->indeks);
        $this->assertSame((string) $indeks->indeks, (string) $pkl001->indeks);

        $rataRata = 1 / 116;
        $this->assertLessThanOrEqual(
            1.5 * $rataRata,
            (float) $indeks->indeks,
            'Indeks PKL-001 tidak boleh menggelembung karena sisa SA atau pengalihan menumpuk di kode pertama.'
        );
    }

    private function periksaAuditBersihDanAnchorBaru(): void
    {
        $this->assertSame(0, DB::table('audit_logs')->count());

        $head = DB::table('audit_chain_head')->where('id', 1)->first();
        $this->assertNotNull($head);
        $this->assertSame(0, (int) $head->last_seq);
        $this->assertSame(str_repeat('0', 64), (string) $head->last_hash);

        $this->assertFileExists($this->anchorPath);
        $baris = array_values(array_filter(
            preg_split('/\R/', (string) File::get($this->anchorPath)) ?: [],
            static fn (string $isi): bool => trim($isi) !== ''
        ));
        $this->assertNotEmpty($baris);

        $kolom = explode(';', (string) end($baris));
        $this->assertCount(3, $kolom);
        $this->assertSame('0', $kolom[1]);
        $this->assertSame(str_repeat('0', 64), $kolom[2]);
    }
}
