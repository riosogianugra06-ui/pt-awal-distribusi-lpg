<?php

namespace Database\Seeders;

use App\Models\SaHarian;
use App\Models\User;
use App\Services\Kuota\KuotaRuleEngine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Data dummy tiga bulan terakhir (Agustus–Oktober 2026) untuk demo dan KPI/SES.
 *
 * Aturan main:
 * - Tabel `users` TIDAK disentuh sama sekali; akun admin dan supir1–supir4 dipakai ulang.
 * - Data lama dihapus dengan DELETE berurutan (tanpa truncate, tanpa mematikan FK).
 * - Seluruh angka acak memakai mt_srand(2026) + mt_rand agar hasil sama setiap dijalankan.
 * - Kuota dihitung dengan KuotaRuleEngine::hitungKuota() (mesin RBR asli), disimpan
 *   kronologis agar batas bulanan R5 melihat kuota hari sebelumnya. Tidak menulis audit log.
 */
class DataDummyTigaBulanSeeder extends Seeder
{
    private const AWAL = '2026-08-01';

    private const AKHIR = '2026-10-31';

    /** Urutan DELETE wajib menghormati foreign key (anak lebih dulu). */
    private const TABEL_KOSONG = [
        'notifications',
        'notifikasi_wa',
        'pengalihan',
        'realisasi',
        'jadwal_rute',
        'kuota_harian',
        'sa_harian',
        'surat_alokasi',
        'indeks_bulanan',
        'pengambilan_historis',
        'armada',
        'pangkalan',
        'audit_logs',
    ];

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
     * Dipakai DataUjiSeeder agar PKL-009 baru dan belum punya data operasional.
     *
     * @var array<int, string>
     */
    public array $kodeTanpaOperasional = [];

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
            $this->command?->error('DataDummyTigaBulanSeeder dilarang dijalankan di lingkungan production.');

            return;
        }

        // Deterministik: hasil sama setiap seeder dijalankan ulang.
        mt_srand(2026);
        $this->resetKeadaan();

        DB::transaction(function (): void {
            $this->bersihkanDataLama();
            $this->admin = $this->cariAdmin();
            $this->buatArmada();
            $this->buatPangkalan();
            $this->buatDokumenSa();
        });

        $this->tampilkanRingkasan();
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

    /**
     * Hapus data lama sesuai urutan FK, lalu kembalikan rantai audit ke awal.
     */
    private function bersihkanDataLama(): void
    {
        foreach (self::TABEL_KOSONG as $tabel) {
            DB::table($tabel)->delete();
        }

        $head = [
            'last_seq' => 0,
            'last_hash' => str_repeat('0', 64),
            'updated_at' => now(),
        ];

        if (DB::table('audit_chain_head')->where('id', 1)->exists()) {
            DB::table('audit_chain_head')->where('id', 1)->update($head);
        } else {
            DB::table('audit_chain_head')->insert(['id' => 1] + $head);
        }

        $this->amankanAnchorAudit();
    }

    /**
     * Anchor audit lama dipindahkan (bukan dihapus) agar tidak menunjuk rantai lama.
     */
    private function amankanAnchorAudit(): void
    {
        $anchor = config('audit.anchor_path');

        if (! is_string($anchor) || $anchor === '' || ! File::exists($anchor)) {
            return;
        }

        $dasar = $anchor.'.bak-'.now()->format('YmdHi');
        $tujuan = $dasar;
        $urut = 1;

        while (File::exists($tujuan)) {
            $urut++;
            $tujuan = $dasar.'-'.$urut;
        }

        File::move($anchor, $tujuan);
    }

    private function cariAdmin(): User
    {
        $admin = User::query()->where('username', 'admin')->where('role', 'admin')->first()
            ?? User::query()->where('role', 'admin')->orderBy('id_user')->first();

        if (! $admin instanceof User) {
            throw new RuntimeException('DataDummyTigaBulanSeeder butuh akun berperan admin (username "admin").');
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

            if (! $supir instanceof User) {
                $this->command?->warn("Akun supir{$i} tidak ditemukan; Armada {$i} dibuat tanpa supir.");

                DB::table('armada')->insert([
                    'nama_armada' => 'Armada '.$i,
                    'nopol' => $nopol[$i - 1],
                    'kapasitas' => 3000,
                    'id_supir' => null,
                    'status' => 'aktif',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                continue;
            }

            $idArmada = DB::table('armada')->insertGetId([
                'nama_armada' => 'Armada '.$i,
                'nopol' => $nopol[$i - 1],
                'area' => 'Area '.$i,
                'kapasitas' => 3000,
                'id_supir' => $supir->id_user,
                'status' => 'aktif',
                'created_at' => now(),
                'updated_at' => now(),
            ], 'id_armada');

            $this->armadaSiap[] = [
                'id_armada' => $idArmada,
                'nopol' => $nopol[$i - 1],
                'id_supir' => (int) $supir->id_user,
                'supir' => (string) $supir->nama,
                'area' => 'Area '.$i,
            ];
        }

        if ($this->armadaSiap === []) {
            $this->command?->warn('Tidak ada armada bersupir; jadwal, realisasi, dan notifikasi tidak dibuat.');

            return;
        }

        // Peringatan bila ada area tanpa armada bersupir (jadwal memakai armada area lain).
        for ($nomorArea = 1; $nomorArea <= 4; $nomorArea++) {
            $area = 'Area '.$nomorArea;
            $punyaArmada = false;
            foreach ($this->armadaSiap as $armada) {
                if ($armada['area'] === $area) {
                    $punyaArmada = true;
                    break;
                }
            }

            if (! $punyaArmada) {
                $this->command?->warn(
                    "{$area} tidak punya armada bersupir; jadwal area itu memakai armada area lain dengan muatan paling sedikit."
                );
            }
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
            $id = $this->simpanPangkalan(
                $p['kode'],
                $p['indeks'],
                $p['frekuensi'],
                $p['besar']
            );

            $this->pangkalan[$id] = [
                'kode' => $p['kode'],
                'nomor' => (int) substr($p['kode'], -3),
                'area' => 'Area '.$this->nomorArea((int) substr($p['kode'], -3)),
                'indeks' => (float) $p['indeks'],
                'frekuensi' => $p['frekuensi'],
                'besar' => $p['besar'],
            ];
        }

        $sisaIndeks = 1.0 - $indeksTetap;

        // Bobot acak untuk PKL-007…PKL-116; nilai terakhir menyerap selisih pembulatan.
        $bobot = [];
        for ($i = 7; $i <= 116; $i++) {
            $bobot[$i] = mt_rand(400, 2000);
        }
        $totalBobot = array_sum($bobot);

        // Tiga pangkalan besar tambahan (PKL-003 sudah besar) → total sekitar 4.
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

            $id = $this->simpanPangkalan(
                sprintf('PKL-%03d', $i),
                number_format($nilai, 6, '.', ''),
                $frekuensi,
                $besar
            );

            $this->pangkalan[$id] = [
                'kode' => sprintf('PKL-%03d', $i),
                'nomor' => $i,
                'area' => 'Area '.$this->nomorArea($i),
                'indeks' => (float) $nilai,
                'frekuensi' => $frekuensi,
                'besar' => $besar,
            ];
        }
    }

    /**
     * Area 1–4 dibagi berurutan berdasarkan nomor pangkalan.
     */
    private function nomorArea(int $nomor): int
    {
        return (($nomor - 1) % 4) + 1;
    }

    private function simpanPangkalan(string $kode, string $indeks, int $frekuensi, bool $besar): int
    {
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
            $kuotaTanggal = [];
            $kuotaId = [];

            foreach ($hasil->baris as $baris) {
                if ($baris->usulan === null || $baris->kuota <= 0) {
                    continue;
                }

                $idKuota = DB::table('kuota_harian')->insertGetId([
                    'id_sa_harian' => $info['id_sa_harian'],
                    'id_pangkalan' => $baris->id_pangkalan,
                    'tanggal' => $ymd,
                    'usulan_awal' => $baris->usulan,
                    'kuota_tabung' => $baris->kuota,
                    'status_batas' => $baris->status,
                    'usulan_manual' => false,
                    'alasan_ubah' => null,
                    'id_user' => $this->admin->id_user,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], 'id_kuota');

                $kuotaTanggal[$baris->id_pangkalan] = $baris->kuota;
                $kuotaId[$baris->id_pangkalan] = $idKuota;
                $this->kuotaBulan[$bulan][$baris->id_pangkalan] =
                    ($this->kuotaBulan[$bulan][$baris->id_pangkalan] ?? 0) + $baris->kuota;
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
     * ±30% realisasi bersisa ≥ 5 dialihkan ke pangkalan lain yang berkuota hari itu.
     *
     * @param  array<int, int>  $kuotaTanggal
     * @param  array<int, array{id: int, asal: int, sisa: int}>  $realisasiTanggal
     */
    private function buatPengalihan(string $ymd, array $kuotaTanggal, array $realisasiTanggal): void
    {
        $bulan = substr($ymd, 0, 7);

        foreach ($realisasiTanggal as $realisasi) {
            if ($realisasi['sisa'] < 5) {
                continue;
            }

            if (mt_rand(1, 100) > 30) {
                continue;
            }

            $tujuan = $this->pilihPenerima(
                $ymd,
                $bulan,
                $realisasi['asal'],
                $realisasi['sisa'],
                $kuotaTanggal
            );

            if ($tujuan === null) {
                continue;
            }

            $idPengalihan = DB::table('pengalihan')->insertGetId([
                'id_realisasi' => $realisasi['id'],
                'id_pangkalan_tujuan' => $tujuan,
                'jumlah_dialihkan' => $realisasi['sisa'],
                'tanggal' => $ymd,
                'keterangan' => 'Pengalihan sisa kuota',
                'id_user' => $this->admin->id_user,
                'created_at' => now(),
                'updated_at' => now(),
            ], 'id_pengalihan');

            $this->masukTanggal[$ymd][$tujuan] = ($this->masukTanggal[$ymd][$tujuan] ?? 0) + $realisasi['sisa'];
            $this->masukBulan[$bulan][$tujuan] = ($this->masukBulan[$bulan][$tujuan] ?? 0) + $realisasi['sisa'];

            $penerima = $this->pangkalan[$tujuan];

            DB::table('notifikasi_wa')->insert([
                'id_pangkalan' => $tujuan,
                'jenis_notif' => 'tambahan_kuota',
                'pesan' => sprintf(
                    'Tambahan kuota %d tabung pada %s untuk %s (Pengalihan sisa kuota).',
                    $realisasi['sisa'],
                    Carbon::parse($ymd)->format('d/m/Y'),
                    $penerima['kode']
                ),
                'status_kirim' => 'terkirim',
                'waktu_kirim' => sprintf('%s %02d:%02d:00', $ymd, mt_rand(8, 9), mt_rand(0, 59)),
                'nomor_tujuan' => $this->nomorWa($tujuan),
                'id_jadwal' => null,
                'id_pengalihan' => $idPengalihan,
                'percobaan' => 1,
                'id_pesan_gateway' => null,
                'respons_gateway' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<int, int>  $kuotaTanggal
     */
    private function pilihPenerima(
        string $ymd,
        string $bulan,
        int $asal,
        int $jumlah,
        array $kuotaTanggal
    ): ?int {
        $batasHarian = (int) config('kuota.batas_harian', 125);
        $batasBulanan = (int) config('kuota.batas_bulanan', 2900);

        $kandidat = [];

        foreach ($kuotaTanggal as $idTujuan => $kuotaHariIni) {
            if ($idTujuan === $asal) {
                continue;
            }

            $penerima = $this->pangkalan[$idTujuan] ?? null;
            if ($penerima === null) {
                continue;
            }

            if (! $penerima['besar']) {
                $harian = $kuotaHariIni
                    + ($this->masukTanggal[$ymd][$idTujuan] ?? 0)
                    + $jumlah;
                if ($harian > $batasHarian) {
                    continue;
                }

                $bulanan = ($this->kuotaBulan[$bulan][$idTujuan] ?? 0)
                    + ($this->masukBulan[$bulan][$idTujuan] ?? 0)
                    + $jumlah;
                if ($bulanan > $batasBulanan) {
                    continue;
                }
            }

            $kandidat[] = $idTujuan;
        }

        if ($kandidat === []) {
            return null;
        }

        return $kandidat[mt_rand(0, count($kandidat) - 1)];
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
        $this->command?->info('Periode | Dok SA | Total SA | Pangkalan | Total kuota | Terkirim | Sisa | Pengalihan');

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

            $pangkalan = DB::table('kuota_harian')
                ->where('tanggal', '>=', $awal)
                ->where('tanggal', '<=', $akhir)
                ->distinct()
                ->count('id_pangkalan');

            $operasional = DB::table('realisasi')
                ->join('jadwal_rute', 'realisasi.id_jadwal', '=', 'jadwal_rute.id_jadwal')
                ->where('jadwal_rute.tanggal', '>=', $awal)
                ->where('jadwal_rute.tanggal', '<=', $akhir)
                ->selectRaw('COALESCE(SUM(realisasi.tabung_terkirim), 0) as terkirim, COALESCE(SUM(realisasi.sisa_kuota), 0) as sisa')
                ->first();

            $pengalihan = DB::table('pengalihan')
                ->where('tanggal', '>=', $awal)
                ->where('tanggal', '<=', $akhir)
                ->sum('jumlah_dialihkan');

            $this->command?->info(sprintf(
                '%s | %d | %d | %d | %d | %d | %d | %d',
                $nama,
                $idSa->count(),
                $totalSa,
                $pangkalan,
                $kuota,
                (int) ($operasional->terkirim ?? 0),
                (int) ($operasional->sisa ?? 0),
                (int) $pengalihan
            ));
        }
    }
}
