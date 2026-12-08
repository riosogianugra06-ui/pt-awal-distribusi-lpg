<?php

namespace Database\Seeders;

use App\Models\SaHarian;
use App\Models\User;
use App\Services\Kuota\IndeksBulananService;
use App\Services\Kuota\KuotaRuleEngine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Data uji baseline untuk menjalankan testcase (non-destruktif).
 *
 * Aturan main:
 * - TIDAK menghapus/truncate data yang sudah ada.
 * - Akun uji, armada, dan 116 pangkalan dibuat jika belum ada (firstOrCreate/updateOrCreate).
 * - Data operasional Agustus-Oktober 2026 hanya dibuat jika belum ada SA periode tersebut.
 * - Angka acak tetap deterministik (mt_srand(2026)) agar hasil konsisten saat DB kosong.
 * - Tidak mengubah audit_logs/audit_chain_head. Tidak menulis audit log operasional.
 */
class DataUjiBaselineSeeder extends Seeder
{
    private const AWAL = '2026-08-01';

    private const AKHIR = '2026-10-31';


    /** Tabel C.1 SRS: enam pangkalan pertama wajib sama persis. */
    private const PANGKALAN_TETAP = [
        ['kode' => 'PKL-001', 'indeks' => '0.004054', 'frekuensi' => 3, 'besar' => false],
        ['kode' => 'PKL-002', 'indeks' => '0.021200', 'frekuensi' => 3, 'besar' => false],
        ['kode' => 'PKL-003', 'indeks' => '0.022800', 'frekuensi' => 3, 'besar' => true],
        ['kode' => 'PKL-004', 'indeks' => '0.016300', 'frekuensi' => 3, 'besar' => false],
        ['kode' => 'PKL-005', 'indeks' => '0.005000', 'frekuensi' => 2, 'besar' => false],
        ['kode' => 'PKL-006', 'indeks' => '0.008000', 'frekuensi' => 3, 'besar' => false],
    ];

    /**
     * Pangkalan yang tetap dibuat, tetapi tidak diberi kuota/realisasi/pengalihan.
     * Dipakai jika ingin menyisakan pangkalan baru tanpa data operasional.
     *
     * @var array<int, string>
     */
    public array $kodeTanpaOperasional = ['PKL-009'];

    /** Akun uji STQA; dibuat jika belum ada. */
    private const AKUN = [
        ['username' => 'pemilik', 'nama' => 'Pemilik Agen', 'role' => 'pemilik', 'status' => 'aktif', 'sandi' => 'pemilik123!', 'telepon' => '6281200000001'],
        ['username' => 'admin', 'nama' => 'Admin Agen', 'role' => 'admin', 'status' => 'aktif', 'sandi' => 'admin123!', 'telepon' => '6281200000002'],
        ['username' => 'admin2', 'nama' => 'Admin Nonaktif', 'role' => 'admin', 'status' => 'nonaktif', 'sandi' => 'admin2123!', 'telepon' => '6281200000003'],
        ['username' => 'supir1', 'nama' => 'Supir 1', 'role' => 'supir', 'status' => 'aktif', 'sandi' => 'supir123!', 'telepon' => '6281200000011'],
        ['username' => 'supir2', 'nama' => 'Supir 2', 'role' => 'supir', 'status' => 'aktif', 'sandi' => 'supir123!', 'telepon' => '6281200000012'],
        ['username' => 'supir3', 'nama' => 'Supir 3', 'role' => 'supir', 'status' => 'aktif', 'sandi' => 'supir123!', 'telepon' => '6281200000013'],
        ['username' => 'supir4', 'nama' => 'Supir 4', 'role' => 'supir', 'status' => 'aktif', 'sandi' => 'supir123!', 'telepon' => '6281200000014'],
    ];

    /** @var array<int, array{kode: string, nomor: int, area: string, indeks: float, frekuensi: int, besar: bool}> */
    private array $pangkalan = [];

    /** @var array<int, array{id_armada: int, nopol: string, id_supir: int, supir: string, area: string}> */
    private array $armadaSiap = [];

    private User $admin;

    /** @var array<string, array<int, int>> total kuota per bulan per pangkalan */
    private array $kuotaBulan = [];

    /** @var array<string, array<int, int>> pengalihan masuk per tanggal per pangkalan */
    private array $masukTanggal = [];

    /** @var array<string, array<int, int>> pengalihan masuk per bulan per pangkalan */
    private array $masukBulan = [];

    public function run(): void
    {
        if (App::environment('production')) {
            $this->command?->error('DataUjiBaselineSeeder dilarang dijalankan di lingkungan production.');

            return;
        }

        // Deterministik: hasil sama setiap seeder dijalankan ulang.
        mt_srand(2026);
        $this->resetKeadaan();

        $this->siapkanAkun();
        $this->admin = $this->cariAdmin();

        DB::transaction(function (): void {
            $this->buatArmada();
            $this->buatPangkalan();
            $this->buatDokumenSa();
        });

        $this->hitungIndeksNovember();

        $this->tampilkanRingkasan();
    }

    /**
     * Hitung indeks November 2026 jika belum ada, agar TC prediksi/KPI yang
     * membutuhkan indeks bulan berikutnya punya data dasar. Tidak menghapus audit.
     */
    private function hitungIndeksNovember(): void
    {
        $bulan = '2026-11-01';
        $sudahAda = DB::table('indeks_bulanan')->where('bulan', $bulan)->exists();
        if ($sudahAda) {
            $this->command?->info('Indeks 2026-11 sudah ada; perhitungan dilewati.');
            return;
        }

        $pemilik = User::query()->where('username', 'pemilik')->where('role', 'pemilik')->first();
        if (! $pemilik instanceof User) {
            $this->command?->warn('Akun pemilik tidak ditemukan; indeks 2026-11 tidak dihitung.');
            return;
        }

        try {
            $hasil = app(IndeksBulananService::class)->hitung('2026-11', $pemilik, true);
            $this->command?->info(sprintf(
                'Indeks 2026-11 dihitung: %d pangkalan, %d berubah.',
                (int) ($hasil['jumlah_pangkalan'] ?? 0),
                (int) ($hasil['berubah'] ?? 0)
            ));
        } catch (\Throwable $e) {
            $this->command?->warn('Indeks 2026-11 gagal dihitung: '.$e->getMessage());
        }
    }

    /**
     * Buat akun uji jika belum ada. Akun yang sudah ada tidak dihapus;
     * password/role/status diselaraskan agar TC bisa login.
     */
    private function siapkanAkun(): void
    {
        foreach (self::AKUN as $baris) {
            $user = User::query()->firstOrNew(['username' => $baris['username']]);
            $user->nama = $baris['nama'];
            $user->password = Hash::make($baris['sandi']);
            $user->role = $baris['role'];
            $user->status = $baris['status'];
            $user->no_telepon = $baris['telepon'];
            $user->save();
        }
    }

    /**
     * Bersihkan keadaan di memori agar seeder aman dipanggil ulang pada objek yang sama.
     */
    private function resetKeadaan(): void
    {
        $this->pangkalan = [];
        $this->armadaSiap = [];
        $this->kuotaBulan = [];
        $this->masukTanggal = [];
        $this->masukBulan = [];
    }

    private function cariAdmin(): User
    {
        $admin = User::query()->where('username', 'admin')->where('role', 'admin')->first()
            ?? User::query()->where('role', 'admin')->orderBy('id_user')->first();

        if (! $admin instanceof User) {
            throw new RuntimeException('DataUjiBaselineSeeder butuh akun berperan admin (username "admin").');
        }

        return $admin;
    }

    /**
     * Empat armada dihubungkan ke akun supir1–supir4 yang sudah ada.
     */
    private function buatArmada(): void
    {
        $nopol = ['B 1001 A', 'B 1002 A', 'B 1003 A', 'B 1004 A'];

        for ($i = 1; $i <= 4; $i++) {
            $supir = User::query()
                ->where('username', 'supir'.$i)
                ->where('role', 'supir')
                ->first();

            $ada = DB::table('armada')->where('nopol', $nopol[$i - 1])->first();
            if ($ada) {
                $idArmada = (int) $ada->id_armada;
                // Pastikan area/supir terisi bila masih kosong.
                $update = [];
                if (empty($ada->area)) {
                    $update['area'] = 'Area '.$i;
                }
                if ($supir instanceof User && empty($ada->id_supir)) {
                    $update['id_supir'] = $supir->id_user;
                }
                if ($update !== []) {
                    $update['updated_at'] = now();
                    DB::table('armada')->where('id_armada', $idArmada)->update($update);
                    $ada = DB::table('armada')->where('id_armada', $idArmada)->first();
                }
            } else {
                $idArmada = DB::table('armada')->insertGetId([
                    'nama_armada' => 'Armada '.$i,
                    'nopol' => $nopol[$i - 1],
                    'area' => 'Area '.$i,
                    'kapasitas' => 3000,
                    'id_supir' => $supir instanceof User ? $supir->id_user : null,
                    'status' => 'aktif',
                    'created_at' => now(),
                    'updated_at' => now(),
                ], 'id_armada');
                $ada = DB::table('armada')->where('id_armada', $idArmada)->first();
            }

            if ($ada && ! empty($ada->id_supir)) {
                $supirNama = $supir instanceof User ? (string) $supir->nama : (string) (DB::table('users')->where('id_user', $ada->id_supir)->value('nama') ?? '');
                $this->armadaSiap[] = [
                    'id_armada' => (int) $ada->id_armada,
                    'nopol' => (string) $ada->nopol,
                    'id_supir' => (int) $ada->id_supir,
                    'supir' => $supirNama,
                    'area' => (string) ($ada->area ?: ('Area '.$i)),
                ];
            }
        }

        if ($this->armadaSiap === []) {
            $this->command?->warn('Tidak ada armada bersupir; jadwal, realisasi, dan notifikasi tidak dibuat.');
        }
    }

    /**
     * 116 pangkalan aktif di 4 area. PKL-001…PKL-006 dari Tabel C.1 SRS,
     * sisanya indeks acak yang dinormalisasi agar total = 1,000000.
     */
    private function buatPangkalan(): void
    {
        $indeksTetap = 0.0;

        foreach (self::PANGKALAN_TETAP as $p) {
            $indeksTetap += (float) $p['indeks'];
            $id = $this->simpanPangkalan($p['kode'], $p['indeks'], $p['frekuensi'], $p['besar']);
            $this->muatPangkalanKeMap($id, $p['kode']);
        }

        $sisaIndeks = 1.0 - $indeksTetap;
        $bobot = [];
        for ($i = 7; $i <= 116; $i++) {
            $bobot[$i] = mt_rand(400, 2000);
        }
        $totalBobot = array_sum($bobot);

        $kandidatBesar = range(7, 116);
        $besarTambahan = [];
        for ($k = 0; $k < 3; $k++) {
            $posisi = mt_rand(0, count($kandidatBesar) - 1);
            $besarTambahan[] = $kandidatBesar[$posisi];
            array_splice($kandidatBesar, $posisi, 1);
        }

        $terpakai = 0.0;
        for ($i = 7; $i <= 116; $i++) {
            if ($i === 116) {
                $nilai = round($sisaIndeks - $terpakai, 6);
            } else {
                $nilai = round($sisaIndeks * $bobot[$i] / $totalBobot, 6);
                $terpakai += $nilai;
            }
            if ($nilai < 0.000001) {
                $nilai = 0.000001;
            }

            $frekuensi = mt_rand(2, 3);
            $besar = in_array($i, $besarTambahan, true);
            $kode = sprintf('PKL-%03d', $i);
            $id = $this->simpanPangkalan($kode, number_format($nilai, 6, '.', ''), $frekuensi, $besar);
            $this->muatPangkalanKeMap($id, $kode);
        }
    }

    /**
     * Muat baris pangkalan dari DB ke peta memori agar proses operasional
     * memakai nilai aktual (penting saat seeder dijalankan non-destruktif).
     */
    private function muatPangkalanKeMap(int $id, string $kode): void
    {
        $row = DB::table('pangkalan')->where('id_pangkalan', $id)->first();
        if (! $row) {
            return;
        }
        $nomor = (int) substr($kode, -3);
        $this->pangkalan[$id] = [
            'kode' => (string) $row->kode_pangkalan,
            'nomor' => $nomor,
            'area' => (string) $row->area,
            'indeks' => (float) $row->indeks,
            'frekuensi' => (int) $row->frekuensi_kirim,
            'besar' => (bool) $row->pangkalan_besar,
        ];
    }

    /**
     * Area 1-4 dibagi berurutan berdasarkan nomor pangkalan.
     */
    private function nomorArea(int $nomor): int
    {
        return (($nomor - 1) % 4) + 1;
    }

    private function simpanPangkalan(string $kode, string $indeks, int $frekuensi, bool $besar): int
    {
        $ada = DB::table('pangkalan')->where('kode_pangkalan', $kode)->first();
        if ($ada) {
            return (int) $ada->id_pangkalan;
        }

        $nomor = (int) substr($kode, -3);
        $area = 'Area '.$this->nomorArea($nomor);

        return DB::table('pangkalan')->insertGetId([
            'kode_pangkalan' => $kode,
            'nama_pangkalan' => 'Pangkalan '.str_pad((string) $nomor, 3, '0', STR_PAD_LEFT),
            'alamat' => 'Jl. Contoh Raya No. '.$nomor.', '.$area,
            'area' => $area,
            'no_wa' => '62812'.str_pad((string) $nomor, 7, '0', STR_PAD_LEFT),
            'kontrak_bulanan' => $besar ? 2900 : null,
            'indeks' => $indeks,
            'frekuensi_kirim' => $frekuensi,
            'pangkalan_besar' => $besar,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_pangkalan');
    }

    /**
     * Buat dokumen SA Reguler lalu kuota dan operasionalnya secara kronologis.
     */
    private function buatDokumenSa(): void
    {
        $sudahAda = DB::table('surat_alokasi')
            ->whereBetween('periode_awal', ['2026-08-01', '2026-10-31'])
            ->exists()
            || DB::table('kuota_harian')
                ->whereBetween('tanggal', ['2026-08-01', '2026-10-31'])
                ->exists();

        if ($sudahAda) {
            $this->command?->info('Data operasional Agustus-Oktober 2026 sudah ada; seeding operasional dilewati (non-destruktif).');
            return;
        }

        $periode = [
            [Carbon::create(2026, 8, 1), Carbon::create(2026, 8, 8)],
        ];

        $mulai = Carbon::create(2026, 8, 10);
        while ($mulai->lte(Carbon::create(2026, 10, 27))) {
            $periode[] = [$mulai->copy(), $mulai->copy()->addDays(5)];
            $mulai->addWeek();
        }

        $urutBulan = [];
        $saPerTanggal = [];

        foreach ($periode as [$awal, $akhir]) {
            $urutBulan[$awal->month] = ($urutBulan[$awal->month] ?? 0) + 1;

            $idSa = DB::table('surat_alokasi')->insertGetId([
                'nomor_sa' => sprintf('SA-REG-%d-%02d-%02d', $awal->year, $awal->month, $urutBulan[$awal->month]),
                'jenis_sa' => 'Reguler',
                'periode_awal' => $awal->toDateString(),
                'periode_akhir' => $akhir->toDateString(),
                'total_alokasi' => 0,
                'tanggal_terima' => $awal->copy()->subDays(2)->toDateString(),
                'id_user' => $this->admin->id_user,
                'status' => 'arsip',
                'created_at' => now(),
                'updated_at' => now(),
            ], 'id_sa');

            $total = 0;

            for ($tgl = $awal->copy(); $tgl->lte($akhir); $tgl->addDay()) {
                if ($tgl->dayOfWeek === Carbon::SUNDAY) {
                    continue;
                }

                $libur = $tgl->format('Y-m-d') === '2026-08-17';
                $jumlah = $libur ? 0 : 3080;
                $total += $jumlah;

                $idSaHarian = DB::table('sa_harian')->insertGetId([
                    'id_sa' => $idSa,
                    'tanggal' => $tgl->format('Y-m-d'),
                    'jumlah_tabung' => $jumlah,
                    'keterangan' => $libur ? 'Libur nasional' : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], 'id_sa_harian');

                $saPerTanggal[$tgl->format('Y-m-d')] = [
                    'id_sa_harian' => $idSaHarian,
                    'id_sa' => $idSa,
                    'jumlah' => $jumlah,
                ];
            }

            DB::table('surat_alokasi')->where('id_sa', $idSa)->update([
                'total_alokasi' => $total,
                'updated_at' => now(),
            ]);
        }

        ksort($saPerTanggal);
        $this->prosesOperasional($saPerTanggal);
    }

    /**
     * Kuota kronologis per tanggal SA, lalu jadwal, realisasi, pengalihan, dan WA.
     *
     * @param  array<string, array{id_sa_harian: int, id_sa: int, jumlah: int}>  $saPerTanggal
     */
    private function prosesOperasional(array $saPerTanggal): void
    {
        $engine = app(KuotaRuleEngine::class);

        $hariKirim = [];
        foreach ($this->pangkalan as $id => $p) {
            if (in_array($p['kode'], $this->kodeTanpaOperasional, true)) {
                continue;
            }

            $hariKirim[$id] = $this->polaHariKirim($p['nomor'], $p['frekuensi']);
        }

        foreach ($saPerTanggal as $ymd => $info) {
            if ($info['jumlah'] <= 0) {
                continue;
            }

            $tanggal = Carbon::parse($ymd);
            $hari = (int) $tanggal->isoWeekday();

            if ($hari < 1 || $hari > 6) {
                continue;
            }

            $dicentang = [];
            foreach ($hariKirim as $idPangkalan => $daftarHari) {
                if (in_array($hari, $daftarHari, true)) {
                    $dicentang[] = $idPangkalan;
                }
            }

            if ($dicentang === []) {
                continue;
            }

            $saHarian = SaHarian::query()->find($info['id_sa_harian']);
            if (! $saHarian instanceof SaHarian) {
                continue;
            }

            $hasil = $engine->hitungKuota($saHarian, $dicentang);

            // R6: bila total kuota melebihi SA tanggal itu, naikkan SA ke kelipatan 10 di atasnya.
            if ($hasil->total > (int) $saHarian->jumlah_tabung) {
                $baru = intdiv($hasil->total, 10) * 10 + 10;

                DB::table('sa_harian')->where('id_sa_harian', $info['id_sa_harian'])->update([
                    'jumlah_tabung' => $baru,
                    'updated_at' => now(),
                ]);
                $saHarian->jumlah_tabung = $baru;

                $totalDokumen = (int) DB::table('sa_harian')->where('id_sa', $info['id_sa'])->sum('jumlah_tabung');
                DB::table('surat_alokasi')->where('id_sa', $info['id_sa'])->update([
                    'total_alokasi' => $totalDokumen,
                    'updated_at' => now(),
                ]);
            }

            $bulan = substr($ymd, 0, 7);
            $barisKuota = [];

            foreach ($hasil->baris as $baris) {
                if ($baris->usulan === null) {
                    continue;
                }

                $barisKuota[$baris->id_pangkalan] = [
                    'usulan' => (int) $baris->usulan,
                    'kuota' => (int) $baris->kuota,
                    'status' => (string) $baris->status,
                    'manual' => false,
                    'alasan' => null,
                ];
            }

            // Sisa SA karena pembulatan kelipatan 5 atau pemotongan R4/R5
            // dihabiskan dengan simulasi usulan manual admin.
            $jumlahSa = (int) $saHarian->jumlah_tabung;
            $belumTerbagi = max(0, $jumlahSa - array_sum(array_column($barisKuota, 'kuota')));
            $barisKuota = $this->habiskanSisaSa($ymd, $bulan, $barisKuota, $belumTerbagi);

            $kuotaTanggal = [];
            $kuotaId = [];
            $waktuBagi = Carbon::parse($ymd)->subDay()->setTime(15, 0)->toDateTimeString();

            foreach ($barisKuota as $idPangkalan => $baris) {
                if ($baris['kuota'] <= 0) {
                    continue;
                }

                $idKuota = DB::table('kuota_harian')->insertGetId([
                    'id_sa_harian' => $info['id_sa_harian'],
                    'id_pangkalan' => $idPangkalan,
                    'tanggal' => $ymd,
                    'usulan_awal' => $baris['usulan'],
                    'kuota_tabung' => $baris['kuota'],
                    'status_batas' => $baris['status'],
                    'usulan_manual' => $baris['manual'],
                    'alasan_ubah' => $baris['alasan'],
                    'id_user' => $this->admin->id_user,
                    // Pembagian disimpan sehari sebelum hari kirim, jadi selalu
                    // lebih awal dari waktu kirim WA jadwal (07.00–08.59).
                    'created_at' => $waktuBagi,
                    'updated_at' => $waktuBagi,
                ], 'id_kuota');

                $kuotaTanggal[$idPangkalan] = $baris['kuota'];
                $kuotaId[$idPangkalan] = $idKuota;
                $this->kuotaBulan[$bulan][$idPangkalan] =
                    ($this->kuotaBulan[$bulan][$idPangkalan] ?? 0) + $baris['kuota'];
            }

            $this->buatJadwalRealisasi($ymd, $kuotaTanggal, $kuotaId);
        }

        // Pastikan total_alokasi = jumlah sa_harian setiap dokumen (termasuk setelah koreksi R6).
        foreach (DB::table('surat_alokasi')->pluck('id_sa') as $idSa) {
            $total = (int) DB::table('sa_harian')->where('id_sa', $idSa)->sum('jumlah_tabung');
            DB::table('surat_alokasi')->where('id_sa', $idSa)->update([
                'total_alokasi' => $total,
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Habiskan sisa SA pada pangkalan yang dicentang. Reguler lebih dulu,
     * pangkalan besar terakhir. Penambahan dicatat sebagai usulan manual
     * agar terlihat seperti koreksi admin pada data uji.
     *
     * Sisa dibagikan bergilir satu tabung per pangkalan agar tidak menumpuk
     * di kode terkecil dan indeks dasar tetap wajar.
     *
     * @param  array<int, array{usulan: int, kuota: int, status: string, manual: bool, alasan: string|null}>  $barisKuota
     * @return array<int, array{usulan: int, kuota: int, status: string, manual: bool, alasan: string|null}>
     */
    private function habiskanSisaSa(
        string $ymd,
        string $bulan,
        array $barisKuota,
        int $belumTerbagi
    ): array {
        if ($belumTerbagi <= 0) {
            return $barisKuota;
        }

        $batasHarian = (int) config('kuota.batas_harian', 125);
        $batasBulanan = (int) config('kuota.batas_bulanan', 2900);

        $reguler = [];
        foreach ($barisKuota as $idPangkalan => $baris) {
            $pangkalan = $this->pangkalan[$idPangkalan] ?? null;
            if ($pangkalan !== null && ! $pangkalan['besar']) {
                $reguler[] = $idPangkalan;
            }
        }

        // Mulai bergilir dari titik berbeda setiap tanggal agar sisa yang
        // tidak habis dalam satu putaran tidak selalu jatuh ke kode terkecil.
        $jumlahReguler = count($reguler);
        $offset = $jumlahReguler > 0
            ? Carbon::parse($ymd)->dayOfYear % $jumlahReguler
            : 0;

        while ($belumTerbagi > 0 && $jumlahReguler > 0) {
            $adaYangDitambah = false;

            for ($k = 0; $k < $jumlahReguler && $belumTerbagi > 0; $k++) {
                $idPangkalan = $reguler[($offset + $k) % $jumlahReguler];
                $baris = $barisKuota[$idPangkalan];

                $bulanan = ($this->kuotaBulan[$bulan][$idPangkalan] ?? 0)
                    + ($this->masukBulan[$bulan][$idPangkalan] ?? 0)
                    + $baris['kuota'];
                $ruang = min(
                    $batasHarian - $baris['kuota'],
                    $batasBulanan - $bulanan
                );

                if ($ruang <= 0) {
                    continue;
                }

                $barisKuota[$idPangkalan]['kuota']++;
                $barisKuota[$idPangkalan]['usulan']++;
                $barisKuota[$idPangkalan]['manual'] = true;
                $barisKuota[$idPangkalan]['alasan'] = 'Menghabiskan sisa SA';
                $belumTerbagi--;
                $adaYangDitambah = true;
            }

            if (! $adaYangDitambah) {
                break;
            }
        }

        // Pangkalan besar menampung sisa terakhir tanpa batas 125/2.900.
        if ($belumTerbagi > 0) {
            foreach ($barisKuota as $idPangkalan => $baris) {
                $pangkalan = $this->pangkalan[$idPangkalan] ?? null;
                if ($pangkalan === null || ! $pangkalan['besar']) {
                    continue;
                }

                $barisKuota[$idPangkalan]['kuota'] += $belumTerbagi;
                $barisKuota[$idPangkalan]['usulan'] += $belumTerbagi;
                $barisKuota[$idPangkalan]['manual'] = true;
                $barisKuota[$idPangkalan]['alasan'] = 'Menghabiskan sisa SA';
                $barisKuota[$idPangkalan]['status'] = 'melampaui_standar';
                $belumTerbagi = 0;
                break;
            }
        }

        // Pengaman: bila tidak ada pangkalan besar yang dicentang, pakai
        // pangkalan besar lain sebagai penampung terakhir.
        if ($belumTerbagi > 0) {
            foreach ($this->pangkalan as $idPangkalan => $pangkalan) {
                if (! $pangkalan['besar'] || isset($barisKuota[$idPangkalan])
                    || in_array($pangkalan['kode'], $this->kodeTanpaOperasional, true)) {
                    continue;
                }

                $barisKuota[$idPangkalan] = [
                    'usulan' => $belumTerbagi,
                    'kuota' => $belumTerbagi,
                    'status' => 'melampaui_standar',
                    'manual' => true,
                    'alasan' => 'Menghabiskan sisa SA',
                ];
                $belumTerbagi = 0;
                break;
            }
        }

        return $barisKuota;
    }

    /**
     * Jadwal masuk ke armada sesuai area pangkalan (satu armada satu area).
     * Bila area tidak punya armada, dipakai armada area lain yang muatannya
     * paling sedikit pada tanggal itu. Tiap jadwal punya satu realisasi dan satu WA.
     *
     * @param  array<int, int>  $kuotaTanggal
     * @param  array<int, int>  $kuotaId
     */
    private function buatJadwalRealisasi(string $ymd, array $kuotaTanggal, array $kuotaId): void
    {
        if ($this->armadaSiap === []) {
            return;
        }

        // Urutkan kunjungan berdasarkan kode_pangkalan.
        uksort($kuotaId, function (int $a, int $b): int {
            return strcmp($this->pangkalan[$a]['kode'], $this->pangkalan[$b]['kode']);
        });

        $urutan = [];
        $muatan = [];
        $realisasiTanggal = [];

        foreach ($kuotaId as $idPangkalan => $idKuota) {
            $area = $this->pangkalan[$idPangkalan]['area'];
            $armada = $this->armadaUntukArea($area, $muatan);

            if ($armada === null) {
                return;
            }

            $muatan[$armada['id_armada']] = ($muatan[$armada['id_armada']] ?? 0) + 1;
            $urutan[$armada['id_armada']] = ($urutan[$armada['id_armada']] ?? 0) + 1;

            $idJadwal = DB::table('jadwal_rute')->insertGetId([
                'id_armada' => $armada['id_armada'],
                'id_kuota' => $idKuota,
                'tanggal' => $ymd,
                'urutan_kunjungan' => $urutan[$armada['id_armada']],
                'created_at' => now(),
                'updated_at' => now(),
            ], 'id_jadwal');

            $kuota = $kuotaTanggal[$idPangkalan];

            // ±85% terkirim penuh, ±15% kurang 1–10 tabung.
            $terkirim = mt_rand(1, 100) <= 85
                ? $kuota
                : max(0, $kuota - mt_rand(1, 10));
            $sisa = $kuota - $terkirim;

            $idRealisasi = DB::table('realisasi')->insertGetId([
                'id_jadwal' => $idJadwal,
                'tabung_terkirim' => $terkirim,
                'sisa_kuota' => $sisa,
                'ttd_surat_jalan' => true,
                'waktu_konfirmasi' => sprintf('%s %02d:%02d:00', $ymd, mt_rand(10, 16), mt_rand(0, 59)),
                'id_user' => $armada['id_supir'],
                'status' => mt_rand(1, 100) <= 3 ? 'dikoreksi' : 'dikonfirmasi',
                'created_at' => now(),
                'updated_at' => now(),
            ], 'id_realisasi');

            $this->simpanNotifikasiJadwal($ymd, $idPangkalan, $idJadwal, $kuota, $armada);

            $realisasiTanggal[] = [
                'id' => $idRealisasi,
                'asal' => $idPangkalan,
                'kuota' => $kuota,
                'terkirim' => $terkirim,
                'sisa' => $sisa,
            ];
        }

        $this->buatPengalihan($ymd, $kuotaTanggal, $realisasiTanggal);
    }

    /**
     * Armada tetap untuk satu area. Bila area itu tidak punya armada bersupir,
     * pilih armada area lain dengan muatan paling sedikit pada tanggal itu.
     *
     * @param  array<int, int>  $muatan  jumlah jadwal per armada pada tanggal itu
     * @return array{id_armada: int, nopol: string, id_supir: int, supir: string, area: string}|null
     */
    private function armadaUntukArea(string $area, array $muatan): ?array
    {
        foreach ($this->armadaSiap as $armada) {
            if ($armada['area'] === $area) {
                return $armada;
            }
        }

        $pilihan = null;
        $palingSedikit = PHP_INT_MAX;

        foreach ($this->armadaSiap as $armada) {
            $beban = $muatan[$armada['id_armada']] ?? 0;

            if ($beban < $palingSedikit) {
                $palingSedikit = $beban;
                $pilihan = $armada;
            }
        }

        return $pilihan;
    }

    /**
     * Alihkan SELURUH sisa realisasi pada tanggal yang sama. Sisa boleh
     * dipecah ke beberapa penerima. Urutan penerima: area yang sama, area
     * lain, lalu pangkalan besar. Bila kapasitas tetap tidak cukup, sisa
     * dikurangi dengan menambah tabung_terkirim pangkalan asal.
     *
     * @param  array<int, int>  $kuotaTanggal
     * @param  array<int, array{id: int, asal: int, kuota: int, terkirim: int, sisa: int}>  $realisasiTanggal
     */
    private function buatPengalihan(string $ymd, array $kuotaTanggal, array $realisasiTanggal): void
    {
        $bulan = substr($ymd, 0, 7);

        foreach ($realisasiTanggal as $realisasi) {
            $sisa = (int) $realisasi['sisa'];
            if ($sisa <= 0) {
                continue;
            }

            while ($sisa > 0) {
                $idTujuan = $this->pilihPenerima(
                    $ymd,
                    $bulan,
                    $realisasi['asal'],
                    $kuotaTanggal
                );

                if ($idTujuan === null) {
                    break;
                }

                $kapasitas = $this->kapasitasPenerima($ymd, $bulan, $idTujuan, $kuotaTanggal);
                if ($kapasitas <= 0) {
                    break;
                }

                $jumlah = min($sisa, $kapasitas);
                $this->simpanPengalihan($ymd, $realisasi['id'], $idTujuan, $jumlah);
                $sisa -= $jumlah;
            }

            if ($sisa > 0) {
                // Tidak ada penerima yang tertampung: anggap pangkalan asal
                // mengambil sisa itu, sehingga tidak ada tabung tersisa.
                DB::table('realisasi')->where('id_realisasi', $realisasi['id'])->update([
                    'tabung_terkirim' => (int) $realisasi['terkirim'] + $sisa,
                    'sisa_kuota' => 0,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Pilih satu penerima yang memenuhi aturan docs/03 bagian 6.
     *
     * Prioritas grup tetap: area yang sama, area lain, lalu pangkalan besar.
     * Di dalam grup, penerima dengan total pengalihan masuk bulan itu paling
     * sedikit dipilih lebih dulu. Tie-break memakai kode pangkalan agar hasil
     * seeder deterministik dan tidak menumpuk di kode terkecil.
     *
     * @param  array<int, int>  $kuotaTanggal
     */
    private function pilihPenerima(
        string $ymd,
        string $bulan,
        int $asal,
        array $kuotaTanggal
    ): ?int {
        $areaAsal = $this->pangkalan[$asal]['area'] ?? null;
        $kandidat = [];

        foreach ($this->pangkalan as $id => $pangkalan) {
            if ($id === $asal
                || in_array($pangkalan['kode'], $this->kodeTanpaOperasional, true)) {
                continue;
            }

            if ($this->kapasitasPenerima($ymd, $bulan, $id, $kuotaTanggal) <= 0) {
                continue;
            }

            $kandidat[] = [
                'id' => $id,
                'grup' => $pangkalan['besar']
                    ? 2
                    : ($pangkalan['area'] === $areaAsal ? 0 : 1),
                'masuk_bulan' => $this->masukBulan[$bulan][$id] ?? 0,
                'kode' => $pangkalan['kode'],
            ];
        }

        if ($kandidat === []) {
            return null;
        }

        usort($kandidat, static function (array $a, array $b): int {
            return ($a['grup'] <=> $b['grup'])
                ?: ($a['masuk_bulan'] <=> $b['masuk_bulan'])
                ?: strcmp($a['kode'], $b['kode']);
        });

        return $kandidat[0]['id'];
    }

    /**
     * Kapasitas pengalihan masuk untuk satu penerima pada tanggal itu.
     * Pangkalan besar tidak dibatasi.
     *
     * @param  array<int, int>  $kuotaTanggal
     */
    private function kapasitasPenerima(string $ymd, string $bulan, int $idPangkalan, array $kuotaTanggal): int
    {
        $pangkalan = $this->pangkalan[$idPangkalan] ?? null;
        if ($pangkalan === null) {
            return 0;
        }

        if ($pangkalan['besar']) {
            return PHP_INT_MAX;
        }

        $batasHarian = (int) config('kuota.batas_harian', 125);
        $batasBulanan = (int) config('kuota.batas_bulanan', 2900);

        $harian = ($kuotaTanggal[$idPangkalan] ?? 0)
            + ($this->masukTanggal[$ymd][$idPangkalan] ?? 0);
        $bulanan = ($this->kuotaBulan[$bulan][$idPangkalan] ?? 0)
            + ($this->masukBulan[$bulan][$idPangkalan] ?? 0);

        return max(0, min($batasHarian - $harian, $batasBulanan - $bulanan));
    }

    /**
     * Simpan satu baris pengalihan beserta notifikasi WhatsApp tambahan kuota.
     */
    private function simpanPengalihan(string $ymd, int $idRealisasi, int $idTujuan, int $jumlah): void
    {
        $bulan = substr($ymd, 0, 7);

        // Pengalihan dicatat sore hari setelah semua realisasi masuk (10.00–16.59),
        // lalu WA tambahan kuota terkirim satu menit kemudian. Dua mt_rand() tetap
        // dipanggil dengan urutan yang sama agar data acak lain tidak bergeser.
        mt_rand(8, 9);
        $waktuAlih = Carbon::parse($ymd)->setTime(17, mt_rand(0, 59));
        $waktuWa = $waktuAlih->copy()->addMinute();

        $idPengalihan = DB::table('pengalihan')->insertGetId([
            'id_realisasi' => $idRealisasi,
            'id_pangkalan_tujuan' => $idTujuan,
            'jumlah_dialihkan' => $jumlah,
            'tanggal' => $ymd,
            'keterangan' => 'Pengalihan sisa kuota',
            'id_user' => $this->admin->id_user,
            'created_at' => $waktuAlih->toDateTimeString(),
            'updated_at' => $waktuAlih->toDateTimeString(),
        ], 'id_pengalihan');

        $this->masukTanggal[$ymd][$idTujuan] = ($this->masukTanggal[$ymd][$idTujuan] ?? 0) + $jumlah;
        $this->masukBulan[$bulan][$idTujuan] = ($this->masukBulan[$bulan][$idTujuan] ?? 0) + $jumlah;

        $penerima = $this->pangkalan[$idTujuan];

        DB::table('notifikasi_wa')->insert([
            'id_pangkalan' => $idTujuan,
            'jenis_notif' => 'tambahan_kuota',
            'pesan' => sprintf(
                'Tambahan kuota %d tabung pada %s untuk %s (Pengalihan sisa kuota).',
                $jumlah,
                Carbon::parse($ymd)->format('d/m/Y'),
                $penerima['kode']
            ),
            'status_kirim' => 'terkirim',
            'waktu_kirim' => $waktuWa->toDateTimeString(),
            'nomor_tujuan' => $this->nomorWa($idTujuan),
            'id_jadwal' => null,
            'id_pengalihan' => $idPengalihan,
            'percobaan' => 1,
            'id_pesan_gateway' => null,
            'respons_gateway' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array{id_armada: int, nopol: string, id_supir: int, supir: string}  $armada
     */
    private function simpanNotifikasiJadwal(
        string $ymd,
        int $idPangkalan,
        int $idJadwal,
        int $kuota,
        array $armada
    ): void {
        $gagal = mt_rand(1, 100) > 97;

        DB::table('notifikasi_wa')->insert([
            'id_pangkalan' => $idPangkalan,
            'jenis_notif' => 'jadwal',
            'pesan' => sprintf(
                'Jadwal pengiriman %s: %d tabung, armada %s, supir %s.',
                Carbon::parse($ymd)->format('d/m/Y'),
                $kuota,
                $armada['nopol'],
                $armada['supir']
            ),
            'status_kirim' => $gagal ? 'gagal' : 'terkirim',
            'waktu_kirim' => sprintf('%s %02d:%02d:00', $ymd, mt_rand(7, 8), mt_rand(0, 59)),
            'nomor_tujuan' => $this->nomorWa($idPangkalan),
            'id_jadwal' => $idJadwal,
            'id_pengalihan' => null,
            'percobaan' => 1,
            'id_pesan_gateway' => null,
            'respons_gateway' => $gagal ? 'target invalid' : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function nomorWa(int $idPangkalan): string
    {
        $kode = $this->pangkalan[$idPangkalan]['kode'];
        $nomor = (int) substr($kode, -3);

        return '62812'.str_pad((string) $nomor, 7, '0', STR_PAD_LEFT);
    }

    /**
     * Hari kirim tetap setiap pekan: frekuensi 3 → Senin/Rabu/Jumat atau
     * Selasa/Kamis/Sabtu; frekuensi 2 dibagi tiga pola agar merata.
     *
     * @return array<int, int>
     */
    private function polaHariKirim(int $nomorPangkalan, int $frekuensi): array
    {
        return match (true) {
            $frekuensi >= 6 => [1, 2, 3, 4, 5, 6],
            $frekuensi === 5 => [1, 2, 3, 4, 5],
            $frekuensi === 4 => $nomorPangkalan % 2 === 0 ? [1, 2, 4, 5] : [2, 3, 5, 6],
            $frekuensi === 3 => $nomorPangkalan % 2 === 0 ? [1, 3, 5] : [2, 4, 6],
            $frekuensi === 2 => [[1, 4], [2, 5], [3, 6]][$nomorPangkalan % 3],
            default => [1],
        };
    }

    /**
     * Ringkasan per bulan untuk operator seeder.
     */
    private function tampilkanRingkasan(): void
    {
        $this->command?->info('Data dummy Agustus–Oktober 2026 selesai.');
        $this->command?->info('Periode | Dok SA | Total SA | Total kuota | Belum terbagi | Terkirim | Tidak diambil | Dialihkan | Belum dialihkan');

        foreach (['08' => 'Agustus', '09' => 'September', '10' => 'Oktober'] as $kode => $nama) {
            $bulan = '2026-'.$kode;
            $awal = $bulan.'-01';
            $akhir = $bulan.'-'.Carbon::createFromFormat('Y-m', $bulan)->endOfMonth()->format('d');

            $idSa = DB::table('surat_alokasi')
                ->where('periode_awal', '>=', $awal)
                ->where('periode_awal', '<=', $akhir)
                ->pluck('id_sa');

            $totalSa = (int) DB::table('sa_harian')
                ->where('tanggal', '>=', $awal)
                ->where('tanggal', '<=', $akhir)
                ->sum('jumlah_tabung');

            $kuota = (int) DB::table('kuota_harian')
                ->where('tanggal', '>=', $awal)
                ->where('tanggal', '<=', $akhir)
                ->sum('kuota_tabung');

            $operasional = DB::table('realisasi')
                ->join('jadwal_rute', 'realisasi.id_jadwal', '=', 'jadwal_rute.id_jadwal')
                ->where('jadwal_rute.tanggal', '>=', $awal)
                ->where('jadwal_rute.tanggal', '<=', $akhir)
                ->selectRaw('COALESCE(SUM(realisasi.tabung_terkirim), 0) as terkirim, COALESCE(SUM(realisasi.sisa_kuota), 0) as sisa')
                ->first();

            $pengalihan = (int) DB::table('pengalihan')
                ->where('tanggal', '>=', $awal)
                ->where('tanggal', '<=', $akhir)
                ->sum('jumlah_dialihkan');

            $belumTerbagi = max(0, $totalSa - $kuota);
            $tidakDiambil = (int) ($operasional->sisa ?? 0);
            $belumDialihkan = max(0, $tidakDiambil - $pengalihan);

            $this->command?->info(sprintf(
                '%s | %d | %d | %d | %d | %d | %d | %d | %d',
                $nama,
                $idSa->count(),
                $totalSa,
                $kuota,
                $belumTerbagi,
                (int) ($operasional->terkirim ?? 0),
                $tidakDiambil,
                $pengalihan,
                $belumDialihkan
            ));
        }

        $penerima = DB::table('pengalihan as t')
            ->join('pangkalan as p', 'p.id_pangkalan', '=', 't.id_pangkalan_tujuan')
            ->whereBetween('t.tanggal', ['2026-08-01', '2026-10-31'])
            ->selectRaw('p.kode_pangkalan, p.area, SUM(t.jumlah_dialihkan) as total_masuk')
            ->groupBy('p.id_pangkalan', 'p.kode_pangkalan', 'p.area')
            ->orderByDesc('total_masuk')
            ->orderBy('p.kode_pangkalan')
            ->limit(5)
            ->get();

        $this->command?->info('5 penerima pengalihan terbesar (Agustus–Oktober 2026):');
        $this->command?->table(
            ['Kode', 'Area', 'Total masuk 3 bulan'],
            $penerima->map(static fn ($baris): array => [
                (string) $baris->kode_pangkalan,
                (string) $baris->area,
                number_format((int) $baris->total_masuk, 0, ',', '.'),
            ])->all()
        );
    }
}
