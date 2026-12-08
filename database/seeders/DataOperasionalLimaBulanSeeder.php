<?php

namespace Database\Seeders;

use App\Models\SaHarian;
use App\Models\User;
use App\Services\Kuota\KuotaRuleEngine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Riwayat operasional lima bulan (8 Juli - 7 Desember 2026) untuk database hosting.
 *
 * Aturan main:
 * - NON-DESTRUKTIF: tidak menghapus/truncate dan tidak mengubah data yang sudah ada.
 * - Memakai data master yang SUDAH ADA (pangkalan aktif dan armada aktif bersupir);
 *   tidak membuat akun, pangkalan, atau armada contoh.
 * - Tanggal yang sudah punya kuota/jadwal dilewati, jadi seeder aman dijalankan ulang.
 * - Kuota dihitung dengan KuotaRuleEngine (RBR R1–R6 asli), bukan rumus sendiri.
 * - Tidak menulis audit_logs/audit_chain_head; audit hanya untuk aksi pengguna.
 *
 * Pemakaian di server (MySQL produksi):
 *   php artisan db:seed --class=DataOperasionalLimaBulanSeeder --force
 */
class DataOperasionalLimaBulanSeeder extends Seeder
{
    /** Rentang default; dapat diubah sebelum run() (dipakai juga oleh tes). */
    public string $awal = '2026-07-08';

    public string $akhir = '2026-12-07';

    /** Tanggal libur nasional: SA harian 0 dan tanpa kuota. */
    private const LIBUR_NASIONAL = [
        '2026-08-17' => 'Libur nasional',
    ];

    /** Perkiraan tabung per pangkalan per hari kirim, untuk menentukan besar SA harian. */
    private const TABUNG_PER_PANGKALAN = 40;

    /**
     * @var array<int, array{kode: string, nomor: int, area: string, area_norm: string, indeks: float|null, frekuensi: int, besar: bool, no_wa: string}>
     */
    private array $pangkalan = [];

    /**
     * @var array<int, array{id_armada: int, nopol: string, id_supir: int, supir: string, area: string, area_norm: string}>
     */
    private array $armadaSiap = [];

    private ?User $admin = null;

    /** @var array<string, array<int, int>> total kuota per bulan per pangkalan */
    private array $kuotaBulan = [];

    /** @var array<string, array<int, int>> pengalihan masuk per tanggal per pangkalan */
    private array $masukTanggal = [];

    /** @var array<string, array<int, int>> pengalihan masuk per bulan per pangkalan */
    private array $masukBulan = [];

    private int $jumlahSaDibuat = 0;

    private int $jumlahKuota = 0;

    private int $jumlahRealisasi = 0;

    private int $jumlahPengalihan = 0;

    private int $tanggalDiproses = 0;

    private int $tanggalDilewati = 0;

    private int $tabungTerkirim = 0;

    private int $tabungDialihkan = 0;

    public function run(): void
    {
        // Deterministik agar hasil sama saat seeder diulang pada database kosong.
        mt_srand(20261207);
        $this->resetKeadaan();

        $this->informasi('Riwayat operasional '.$this->awal.' s.d. '.$this->akhir.' dimulai.');

        if (! $this->muatPangkalan() || ! $this->muatArmada() || ! $this->cariAdmin()) {
            return;
        }

        $engine = app(KuotaRuleEngine::class);

        DB::transaction(function () use ($engine): void {
            foreach ($this->daftarPeriode() as [$awal, $akhir]) {
                $this->prosesPeriode($awal, $akhir, $engine);
            }
        });

        $this->tampilkanRingkasan();
    }

    private function resetKeadaan(): void
    {
        $this->pangkalan = [];
        $this->armadaSiap = [];
        $this->admin = null;
        $this->kuotaBulan = [];
        $this->masukTanggal = [];
        $this->masukBulan = [];
        $this->jumlahSaDibuat = 0;
        $this->jumlahKuota = 0;
        $this->jumlahRealisasi = 0;
        $this->jumlahPengalihan = 0;
        $this->tanggalDiproses = 0;
        $this->tanggalDilewati = 0;
        $this->tabungTerkirim = 0;
        $this->tabungDialihkan = 0;
    }

    /**
     * Muat pangkalan aktif yang sudah ada di database hosting.
     */
    private function muatPangkalan(): bool
    {
        $baris = DB::table('pangkalan')
            ->where('status', 'aktif')
            ->orderBy('kode_pangkalan')
            ->get();

        if ($baris->isEmpty()) {
            $this->galat('Belum ada pangkalan aktif. Tambahkan pangkalan lewat Data Master lebih dulu; seeder dihentikan tanpa mengubah data.');

            return false;
        }

        $nomor = 0;
        $tanpaIndeks = 0;

        foreach ($baris as $row) {
            $nomor++;
            $indeks = $row->indeks === null ? null : (float) $row->indeks;
            if ($indeks === null) {
                $tanpaIndeks++;
            }

            $area = trim((string) ($row->area ?? ''));

            $this->pangkalan[(int) $row->id_pangkalan] = [
                'kode' => (string) $row->kode_pangkalan,
                'nomor' => $nomor,
                'area' => $area,
                'area_norm' => $this->normalisasiArea($area),
                'indeks' => $indeks,
                'frekuensi' => max(1, (int) $row->frekuensi_kirim),
                'besar' => (bool) $row->pangkalan_besar,
                'no_wa' => (string) $row->no_wa,
            ];
        }

        $this->informasi('Pangkalan aktif: '.count($this->pangkalan).'.');

        if ($tanpaIndeks > 0) {
            $this->peringatan($tanpaIndeks.' pangkalan belum punya indeks; pangkalan itu dilewati (R2 mewajibkan indeks diisi admin). Jalankan hitung indeks lebih dulu bila perlu.');
        }

        return true;
    }

    /**
     * Muat armada aktif yang sudah punya supir aktif.
     */
    private function muatArmada(): bool
    {
        $baris = DB::table('armada as a')
            ->join('users as u', 'a.id_supir', '=', 'u.id_user')
            ->where('a.status', 'aktif')
            ->where('u.role', 'supir')
            ->where('u.status', 'aktif')
            ->orderBy('a.id_armada')
            ->get([
                'a.id_armada',
                'a.nopol',
                'a.area',
                'a.id_supir',
                'u.nama as nama_supir',
            ]);

        foreach ($baris as $row) {
            $area = trim((string) ($row->area ?? ''));

            $this->armadaSiap[(int) $row->id_armada] = [
                'id_armada' => (int) $row->id_armada,
                'nopol' => (string) $row->nopol,
                'id_supir' => (int) $row->id_supir,
                'supir' => (string) $row->nama_supir,
                'area' => $area,
                'area_norm' => $this->normalisasiArea($area),
            ];
        }

        if ($this->armadaSiap === []) {
            $this->galat('Belum ada armada aktif bersupir aktif. Jadwal, realisasi, dan pengalihan tidak bisa dibuat; seeder dihentikan tanpa mengubah data.');

            return false;
        }

        $this->informasi('Armada aktif bersupir: '.count($this->armadaSiap).'.');

        return true;
    }

    private function cariAdmin(): bool
    {
        $admin = User::query()
            ->where('role', 'admin')
            ->where('status', 'aktif')
            ->orderBy('id_user')
            ->first();

        if (! $admin instanceof User) {
            $this->galat('Belum ada akun admin aktif sebagai pencatat SA/kuota/pengalihan. Seeder dihentikan tanpa mengubah data.');

            return false;
        }

        $this->admin = $admin;

        return true;
    }

    /**
     * Pecah rentang menjadi dokumen SA mingguan Senin–Sabtu, seperti data historis.
     * Periode pertama dan terakhir yang terlalu pendek digabung agar jatah
     * mingguan (R2) tetap wajar.
     *
     * @return array<int, array{0: Carbon, 1: Carbon}>
     */
    private function daftarPeriode(): array
    {
        $awal = Carbon::parse($this->awal)->startOfDay();
        $akhir = Carbon::parse($this->akhir)->startOfDay();

        if ($awal->gt($akhir)) {
            throw new RuntimeException('Tanggal awal seeder tidak boleh melewati tanggal akhir.');
        }

        if ($awal->isSunday()) {
            $awal->addDay();
        }

        if ($awal->gt($akhir)) {
            return [];
        }

        $periode = [];

        // Periode pertama: potong pada Sabtu terdekat agar tidak melewati satu
        // pekan. Bila terlalu pendek (< 4 hari kerja), ambil Sabtu berikutnya.
        $penutup = $awal->copy();
        while ($penutup->dayOfWeek !== Carbon::SATURDAY) {
            if ($penutup->gte($akhir)) {
                break;
            }
            $penutup->addDay();
        }

        if ($penutup->lt($akhir) && $this->hariKerja($awal, $penutup) < 4) {
            $penutup->addWeek();
        }

        if ($penutup->gt($akhir)) {
            $penutup = $akhir->copy();
        }

        $periode[] = [$awal->copy(), $penutup->copy()];

        $mulai = $penutup->copy()->next(Carbon::MONDAY);
        while ($mulai->lte($akhir)) {
            $selesai = $mulai->copy()->next(Carbon::SATURDAY);
            if ($selesai->gt($akhir)) {
                $selesai = $akhir->copy();
            }
            $periode[] = [$mulai->copy(), $selesai];
            $mulai = $selesai->copy()->next(Carbon::MONDAY);
        }

        // Gabungkan periode terakhir yang kurang dari empat hari kerja ke periode sebelumnya.
        if (count($periode) >= 2) {
            $terakhir = $periode[count($periode) - 1];
            if ($this->hariKerja($terakhir[0], $terakhir[1]) < 4) {
                array_pop($periode);
                $periode[count($periode) - 1][1] = $terakhir[1];
            }
        }

        return $periode;
    }

    private function hariKerja(Carbon $awal, Carbon $akhir): int
    {
        $jumlah = 0;
        for ($d = $awal->copy(); $d->lte($akhir); $d->addDay()) {
            if (! $d->isSunday()) {
                $jumlah++;
            }
        }

        return $jumlah;
    }

    private function prosesPeriode(Carbon $awal, Carbon $akhir, KuotaRuleEngine $engine): void
    {
        $semuaTanggal = [];
        $tanggalProses = [];

        for ($d = $awal->copy(); $d->lte($akhir); $d->addDay()) {
            if ($d->isSunday()) {
                continue;
            }

            $ymd = $d->toDateString();
            $semuaTanggal[] = $ymd;

            if ($this->sudahAdaOperasional($ymd)) {
                $this->tanggalDilewati++;

                continue;
            }

            $tanggalProses[] = $ymd;
        }

        if ($tanggalProses === []) {
            return;
        }

        $idSa = $this->pilihDokumenSa($semuaTanggal);
        if ($idSa === null) {
            $idSa = $this->buatDokumenSa($awal, $akhir);
        }

        // Semua SA harian periode harus ada dulu agar total mingguan (R2) utuh
        // sebelum kuota tanggal pertama dihitung.
        foreach ($semuaTanggal as $ymd) {
            if (DB::table('sa_harian')->where('tanggal', $ymd)->exists()) {
                continue;
            }

            $keterangan = self::LIBUR_NASIONAL[$ymd] ?? null;
            $jumlah = $keterangan === null ? $this->hitungJumlahSa($ymd) : 0;

            DB::table('sa_harian')->insert([
                'id_sa' => $idSa,
                'tanggal' => $ymd,
                'jumlah_tabung' => $jumlah,
                'keterangan' => $keterangan,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->selaraskanDokumenSa($idSa, $awal, $akhir);

        foreach ($tanggalProses as $ymd) {
            $saHarian = SaHarian::query()->where('tanggal', $ymd)->first();
            if (! $saHarian instanceof SaHarian) {
                continue;
            }

            if ((int) $saHarian->jumlah_tabung <= 0) {
                continue;
            }

            $this->prosesTanggal($ymd, $saHarian, $engine);
            $this->tanggalDiproses++;
        }
    }

    private function sudahAdaOperasional(string $ymd): bool
    {
        return DB::table('kuota_harian')->where('tanggal', $ymd)->exists()
            || DB::table('jadwal_rute')->where('tanggal', $ymd)->exists();
    }

    /**
     * Bila periode sudah punya SA harian (mis. sebagian tanggal sudah pernah
     * diisi), pakai dokumen SA yang sama agar total mingguan tidak terpecah.
     *
     * @param  array<int, string>  $semuaTanggal
     */
    private function pilihDokumenSa(array $semuaTanggal): ?int
    {
        if ($semuaTanggal === []) {
            return null;
        }

        $row = DB::table('sa_harian')
            ->whereIn('tanggal', $semuaTanggal)
            ->orderBy('tanggal')
            ->first(['id_sa']);

        return $row === null ? null : (int) $row->id_sa;
    }

    private function buatDokumenSa(Carbon $awal, Carbon $akhir): int
    {
        $bulan = $awal->format('Y-m');
        $urut = (int) DB::table('surat_alokasi')
            ->where('periode_awal', 'like', $bulan.'%')
            ->count() + 1;

        do {
            $nomor = sprintf('SA-REG-%s-%02d', $bulan, $urut);
            $urut++;
        } while (DB::table('surat_alokasi')->where('nomor_sa', $nomor)->exists());

        $id = DB::table('surat_alokasi')->insertGetId([
            'nomor_sa' => $nomor,
            'jenis_sa' => 'Reguler',
            'periode_awal' => $awal->toDateString(),
            'periode_akhir' => $akhir->toDateString(),
            'total_alokasi' => 0,
            'tanggal_terima' => $awal->copy()->subDays(2)->toDateString(),
            'id_user' => $this->admin->id_user,
            'status' => $akhir->gte(now()->startOfDay()) ? 'aktif' : 'arsip',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_sa');

        $this->jumlahSaDibuat++;

        return (int) $id;
    }

    /**
     * Samakan total alokasi dengan jumlah SA harian dan perluas rentang
     * dokumen bila tanggal baru berada di luar periode semula.
     */
    private function selaraskanDokumenSa(int $idSa, Carbon $awal, Carbon $akhir): void
    {
        $total = (int) DB::table('sa_harian')->where('id_sa', $idSa)->sum('jumlah_tabung');

        $dokumen = DB::table('surat_alokasi')->where('id_sa', $idSa)->first(['periode_awal', 'periode_akhir']);
        if ($dokumen === null) {
            return;
        }

        $awalDokumen = Carbon::parse((string) $dokumen->periode_awal)->startOfDay();
        $akhirDokumen = Carbon::parse((string) $dokumen->periode_akhir)->startOfDay();

        DB::table('surat_alokasi')->where('id_sa', $idSa)->update([
            'total_alokasi' => $total,
            'periode_awal' => ($awal->lt($awalDokumen) ? $awal : $awalDokumen)->toDateString(),
            'periode_akhir' => ($akhir->gt($akhirDokumen) ? $akhir : $akhirDokumen)->toDateString(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Samakan total alokasi setelah koreksi R6 pada satu tanggal.
     */
    private function selaraskanTotalSa(int $idSa): void
    {
        $total = (int) DB::table('sa_harian')->where('id_sa', $idSa)->sum('jumlah_tabung');

        DB::table('surat_alokasi')->where('id_sa', $idSa)->update([
            'total_alokasi' => $total,
            'updated_at' => now(),
        ]);
    }

    /**
     * Besar SA harian mengikuti jumlah pangkalan yang terjadwal hari itu,
     * sehingga kuota rata-rata tetap wajar walau jumlah pangkalan sedikit.
     */
    private function hitungJumlahSa(string $ymd): int
    {
        $hari = (int) Carbon::parse($ymd)->isoWeekday();
        $terjadwal = 0;

        foreach ($this->pangkalan as $p) {
            if ($p['indeks'] === null) {
                continue;
            }

            if (in_array($hari, $this->polaHariKirim($p['nomor'], $p['frekuensi']), true)) {
                $terjadwal++;
            }
        }

        if ($terjadwal === 0) {
            return 0;
        }

        $kelipatan = 5;
        $jumlah = $kelipatan * (int) ceil((self::TABUNG_PER_PANGKALAN * $terjadwal) / $kelipatan);
        $maks = (int) config('kuota.maks_sa_harian', 20000);

        return max(0, min($maks, $jumlah));
    }

    private function prosesTanggal(string $ymd, SaHarian $saHarian, KuotaRuleEngine $engine): void
    {
        $tanggal = Carbon::parse($ymd);
        $hari = (int) $tanggal->isoWeekday();

        $dicentang = [];
        foreach ($this->pangkalan as $id => $p) {
            if (in_array($hari, $this->polaHariKirim($p['nomor'], $p['frekuensi']), true)) {
                $dicentang[] = $id;
            }
        }

        if ($dicentang === []) {
            return;
        }

        $hasil = $engine->hitungKuota($saHarian, $dicentang);

        // R6: total kuota tidak boleh melebihi SA tanggal itu.
        if ($hasil->total > (int) $saHarian->jumlah_tabung) {
            $baru = intdiv($hasil->total, 10) * 10 + 10;

            DB::table('sa_harian')->where('id_sa_harian', $saHarian->id_sa_harian)->update([
                'jumlah_tabung' => $baru,
                'updated_at' => now(),
            ]);
            $saHarian->jumlah_tabung = $baru;

            $this->selaraskanTotalSa((int) $saHarian->id_sa);
        }

        $bulan = substr($ymd, 0, 7);
        $barisKuota = [];

        foreach ($hasil->baris as $baris) {
            if ($baris->usulan === null) {
                continue;
            }

            $barisKuota[(int) $baris->id_pangkalan] = [
                'usulan' => (int) $baris->usulan,
                'kuota' => (int) $baris->kuota,
                'status' => (string) $baris->status,
                'manual' => false,
                'alasan' => null,
            ];
        }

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
                'id_sa_harian' => $saHarian->id_sa_harian,
                'id_pangkalan' => $idPangkalan,
                'tanggal' => $ymd,
                'usulan_awal' => $baris['usulan'],
                'kuota_tabung' => $baris['kuota'],
                'status_batas' => $baris['status'],
                'usulan_manual' => $baris['manual'],
                'alasan_ubah' => $baris['alasan'],
                'id_user' => $this->admin->id_user,
                'created_at' => $waktuBagi,
                'updated_at' => $waktuBagi,
            ], 'id_kuota');

            $kuotaTanggal[$idPangkalan] = $baris['kuota'];
            $kuotaId[$idPangkalan] = (int) $idKuota;
            $this->kuotaBulan[$bulan][$idPangkalan] =
                ($this->kuotaBulan[$bulan][$idPangkalan] ?? 0) + $baris['kuota'];
            $this->jumlahKuota += $baris['kuota'];
        }

        $this->buatJadwalRealisasi($ymd, $kuotaTanggal, $kuotaId);
    }

    /**
     * Habiskan sisa SA pada pangkalan yang dicentang (reguler dulu, pangkalan
     * besar terakhir) tanpa melanggar batas 125/hari dan 2.900/bulan.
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

        if ($belumTerbagi > 0) {
            foreach ($this->pangkalan as $idPangkalan => $pangkalan) {
                if (! $pangkalan['besar'] || isset($barisKuota[$idPangkalan])) {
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
     * @param  array<int, int>  $kuotaTanggal
     * @param  array<int, int>  $kuotaId
     */
    private function buatJadwalRealisasi(string $ymd, array $kuotaTanggal, array $kuotaId): void
    {
        if ($kuotaId === []) {
            return;
        }

        uksort($kuotaId, function (int $a, int $b): int {
            return strcmp($this->pangkalan[$a]['kode'], $this->pangkalan[$b]['kode']);
        });

        $urutan = [];
        $muatan = [];
        $realisasiTanggal = [];

        foreach ($kuotaId as $idPangkalan => $idKuota) {
            $area = $this->pangkalan[$idPangkalan]['area_norm'];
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
                'waktu_konfirmasi' => sprintf(
                    '%s %02d:%02d:00',
                    $ymd,
                    mt_rand(10, 16),
                    mt_rand(0, 59)
                ),
                'id_user' => $armada['id_supir'],
                'status' => mt_rand(1, 100) <= 3 ? 'dikoreksi' : 'dikonfirmasi',
                'created_at' => now(),
                'updated_at' => now(),
            ], 'id_realisasi');

            $this->simpanNotifikasiJadwal($ymd, $idPangkalan, (int) $idJadwal, $kuota, $armada);

            $this->jumlahRealisasi++;
            $this->tabungTerkirim += $terkirim;

            $realisasiTanggal[] = [
                'id' => (int) $idRealisasi,
                'asal' => $idPangkalan,
                'kuota' => $kuota,
                'terkirim' => $terkirim,
                'sisa' => $sisa,
            ];
        }

        $this->buatPengalihan($ymd, $kuotaTanggal, $realisasiTanggal);
    }

    /**
     * @param  array<int, int>  $muatan
     * @return array{id_armada: int, nopol: string, id_supir: int, supir: string, area: string, area_norm: string}|null
     */
    private function armadaUntukArea(string $areaNorm, array $muatan): ?array
    {
        if ($areaNorm !== '') {
            foreach ($this->armadaSiap as $armada) {
                if ($armada['area_norm'] === $areaNorm) {
                    return $armada;
                }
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
                $idTujuan = $this->pilihPenerima($ymd, $bulan, $realisasi['asal'], $kuotaTanggal);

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
                // Tidak ada penerima yang menampung: pangkalan asal dianggap
                // mengambil sisa itu agar tidak ada tabung tersisa.
                DB::table('realisasi')->where('id_realisasi', $realisasi['id'])->update([
                    'tabung_terkirim' => (int) $realisasi['terkirim'] + $sisa,
                    'sisa_kuota' => 0,
                    'updated_at' => now(),
                ]);
                $this->tabungTerkirim += $sisa;
            }
        }
    }

    /**
     * @param  array<int, int>  $kuotaTanggal
     */
    private function pilihPenerima(string $ymd, string $bulan, int $asal, array $kuotaTanggal): ?int
    {
        $areaAsal = $this->pangkalan[$asal]['area_norm'] ?? null;
        $kandidat = [];

        foreach ($this->pangkalan as $id => $pangkalan) {
            if ($id === $asal) {
                continue;
            }

            if ($this->kapasitasPenerima($ymd, $bulan, $id, $kuotaTanggal) <= 0) {
                continue;
            }

            $kandidat[] = [
                'id' => $id,
                'grup' => $pangkalan['besar']
                    ? 2
                    : ($pangkalan['area_norm'] === $areaAsal ? 0 : 1),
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

    private function simpanPengalihan(string $ymd, int $idRealisasi, int $idTujuan, int $jumlah): void
    {
        $bulan = substr($ymd, 0, 7);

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
            'nomor_tujuan' => $penerima['no_wa'],
            'id_jadwal' => null,
            'id_pengalihan' => $idPengalihan,
            'percobaan' => 1,
            'id_pesan_gateway' => null,
            'respons_gateway' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->jumlahPengalihan++;
        $this->tabungDialihkan += $jumlah;
    }

    /**
     * @param  array{id_armada: int, nopol: string, id_supir: int, supir: string, area: string, area_norm: string}  $armada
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
            'nomor_tujuan' => $this->pangkalan[$idPangkalan]['no_wa'],
            'id_jadwal' => $idJadwal,
            'id_pengalihan' => null,
            'percobaan' => 1,
            'id_pesan_gateway' => null,
            'respons_gateway' => $gagal ? 'target invalid' : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Pola hari kirim tetap per pekan (1 = Senin ... 6 = Sabtu).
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

    private function normalisasiArea(string $area): string
    {
        return strtolower(preg_replace('/\s+/', ' ', trim($area)) ?? '');
    }

    /**
     * Ringkasan angka setelah seeder selesai, dihitung dari database.
     */
    private function tampilkanRingkasan(): void
    {
        $this->informasi(sprintf(
            'Selesai: %d tanggal diproses, %d tanggal dilewati (sudah ada data), %d dokumen SA baru.',
            $this->tanggalDiproses,
            $this->tanggalDilewati,
            $this->jumlahSaDibuat
        ));
        $this->informasi(sprintf(
            'Dibuat: %d kuota, %d jadwal+realisasi, %d pengalihan, %d tabung terkirim, %d tabung dialihkan.',
            $this->jumlahKuota,
            $this->jumlahRealisasi,
            $this->jumlahPengalihan,
            $this->tabungTerkirim,
            $this->tabungDialihkan
        ));

        $awal = Carbon::parse($this->awal)->startOfMonth();
        $akhir = Carbon::parse($this->akhir);

        $this->informasi('Bulan | Kuota | Terkirim | Dialihkan');

        while ($awal->lte($akhir)) {
            $bulanAwal = $awal->copy()->startOfMonth()->toDateString();
            $bulanAkhirCarbon = $awal->copy()->endOfMonth();
            if ($bulanAkhirCarbon->gt($akhir)) {
                $bulanAkhirCarbon = $akhir->copy();
            }
            $bulanAkhir = $bulanAkhirCarbon->toDateString();

            $kuota = (int) DB::table('kuota_harian')
                ->whereBetween('tanggal', [$bulanAwal, $bulanAkhir])
                ->sum('kuota_tabung');

            $terkirim = (int) DB::table('realisasi')
                ->join('jadwal_rute', 'realisasi.id_jadwal', '=', 'jadwal_rute.id_jadwal')
                ->whereBetween('jadwal_rute.tanggal', [$bulanAwal, $bulanAkhir])
                ->sum('realisasi.tabung_terkirim');

            $dialihkan = (int) DB::table('pengalihan')
                ->whereBetween('tanggal', [$bulanAwal, $bulanAkhir])
                ->sum('jumlah_dialihkan');

            $this->informasi(sprintf(
                '%s | %d | %d | %d',
                $awal->format('Y-m'),
                $kuota,
                $terkirim,
                $dialihkan
            ));

            $awal->addMonth();
        }

        $this->informasi('Audit log tidak diubah. Jalankan php artisan audit:verify untuk memastikan rantai tetap valid.');
    }

    private function informasi(string $pesan): void
    {
        $this->command?->info($pesan);
    }

    private function peringatan(string $pesan): void
    {
        $this->command?->warn($pesan);
    }

    private function galat(string $pesan): void
    {
        $this->command?->error($pesan);
    }
}
