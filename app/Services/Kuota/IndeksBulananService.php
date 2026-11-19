<?php

namespace App\Services\Kuota;

use App\Models\IndeksBulanan;
use App\Models\Pangkalan;
use App\Models\PengambilanHistoris;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Indeks pangkalan otomatis dan data pengambilan historis.
 *
 * Satu pangkalan hanya punya satu indeks per bulan. Indeks bulan M dihitung
 * dari pengambilan pangkalan pada bulan-bulan kalender penuh sebelum M
 * (`kuota.bulan_indeks`, default tiga) dibagi total pengambilan semua
 * pangkalan aktif pada periode yang sama.
 *
 * Sumber data:
 * - bulan yang sudah punya realisasi berstatus dikonfirmasi/dikoreksi memakai
 *   data sistem (tabung terkirim + pengalihan masuk);
 * - bulan yang belum punya realisasi memakai `pengambilan_historis`.
 */
class IndeksBulananService
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Pengambilan per pangkalan pada satu bulan (format YYYY-MM).
     *
     * @return array<int, int>  kunci = id_pangkalan
     */
    public function pengambilanBulan(string $bulan): array
    {
        return $this->dataBulan($bulan)['pengambilan'];
    }

    /**
     * Sumber data satu bulan: `sistem`, atau `historis` bila belum ada
     * realisasi sistem pada bulan itu.
     */
    public function sumberBulan(string $bulan): string
    {
        return $this->dataBulan($bulan)['sumber_data'];
    }

    /**
     * Indeks efektif untuk satu pangkalan pada bulan tanggal yang diberikan.
     * Bila belum ada baris indeks_bulanan, pakai pangkalan.indeks sebagai
     * fallback kompatibilitas data lama.
     */
    public function indeksUntuk(Pangkalan $pangkalan, CarbonInterface|string $tanggal): ?string
    {
        $bulan = $this->tanggal($tanggal)->startOfMonth();
        $baris = IndeksBulanan::query()
            ->where('id_pangkalan', $pangkalan->id_pangkalan)
            ->whereDate('bulan', $bulan->toDateString())
            ->first();

        if ($baris !== null) {
            return $baris->indeks === null ? null : (string) $baris->indeks;
        }

        return $pangkalan->indeks === null ? null : (string) $pangkalan->indeks;
    }

    /**
     * Peta indeks efektif untuk banyak pangkalan dalam satu query.
     * Dipakai RBR agar tidak ada query indeks di dalam loop pangkalan.
     *
     * @param  iterable<int, Pangkalan>  $pangkalan
     * @return array<int, string|null>
     */
    public function petaIndeks(iterable $pangkalan, CarbonInterface|string $tanggal): array
    {
        $daftar = $pangkalan instanceof Collection ? $pangkalan : collect($pangkalan);
        $bulan = $this->tanggal($tanggal)->startOfMonth();
        $ids = $daftar
            ->filter(static fn ($item): bool => $item instanceof Pangkalan)
            ->map(static fn (Pangkalan $item): int => (int) $item->id_pangkalan)
            ->values()
            ->all();

        if ($ids === []) {
            return [];
        }

        $tersimpan = IndeksBulanan::query()
            ->whereIn('id_pangkalan', $ids)
            ->whereDate('bulan', $bulan->toDateString())
            ->get()
            ->keyBy(static fn (IndeksBulanan $baris): int => (int) $baris->id_pangkalan);

        $hasil = [];
        foreach ($daftar as $item) {
            if (! $item instanceof Pangkalan) {
                continue;
            }

            $id = (int) $item->id_pangkalan;
            $baris = $tersimpan->get($id);

            if ($baris !== null) {
                $hasil[$id] = $baris->indeks === null ? null : (string) $baris->indeks;
                continue;
            }

            $hasil[$id] = $item->indeks === null ? null : (string) $item->indeks;
        }

        return $hasil;
    }

    /**
     * Hitung indeks seluruh pangkalan aktif untuk satu bulan.
     *
     * @return array{
     *     bulan: string,
     *     periode_dari: string,
     *     periode_sampai: string,
     *     total_pengambilan: int,
     *     sumber_data: string,
     *     jumlah_pangkalan: int,
     *     berubah: int,
     *     audit: int,
     *     tanpa_data: int,
     *     dilewati: bool,
     *     pesan: string
     * }
     */
    public function hitung(string $bulan, ?User $aktor = null, bool $ulang = false): array
    {
        $mulai = $this->mulaiBulan($bulan);
        $sudahAda = IndeksBulanan::query()
            ->whereDate('bulan', $mulai->toDateString())
            ->exists();

        if ($sudahAda && ! $ulang) {
            return $this->hasilKosong(
                $mulai,
                'Indeks '.$mulai->translatedFormat('F Y').' sudah pernah dihitung. Gunakan --ulang untuk menghitung ulang.'
            );
        }

        $jendela = $this->jendelaBulan();
        $periodeDari = $mulai->copy()->subMonthsNoOverflow($jendela)->startOfMonth();
        $periodeSampai = $mulai->copy()->subDay()->startOfDay();

        $sumberBulan = [];
        $pengambilan = [];
        for ($i = $jendela; $i >= 1; $i--) {
            $key = $mulai->copy()->subMonthsNoOverflow($i)->format('Y-m');
            $data = $this->dataBulan($key);
            $sumberBulan[$data['sumber_data']] = true;

            foreach ($data['pengambilan'] as $id => $jumlah) {
                $id = (int) $id;
                $pengambilan[$id] = ($pengambilan[$id] ?? 0) + (int) $jumlah;
            }
        }

        $sumberData = count($sumberBulan) > 1
            ? 'campuran'
            : (array_key_first($sumberBulan) ?? 'historis');

        $pangkalanAktif = Pangkalan::query()
            ->where('status', 'aktif')
            ->orderBy('kode_pangkalan')
            ->get();

        $total = 0;
        foreach ($pangkalanAktif as $pangkalan) {
            $total += (int) ($pengambilan[(int) $pangkalan->id_pangkalan] ?? 0);
        }

        if ($total <= 0) {
            return $this->hasilKosong(
                $mulai,
                'Total pengambilan periode '.$this->labelPeriode($periodeDari, $periodeSampai).
                ' masih 0. Tidak ada data yang diubah.'
            );
        }

        if ($aktor === null) {
            $aktor = User::query()
                ->where('role', 'pemilik')
                ->where('status', 'aktif')
                ->orderBy('id_user')
                ->first();
        }

        if ($aktor === null) {
            throw new InvalidArgumentException('Tidak ada akun pemilik aktif untuk mencatat audit indeks.');
        }

        $alasan = 'Indeks otomatis '.$mulai->translatedFormat('F Y').
            ' dari '.$this->labelPeriode($periodeDari, $periodeSampai);

        $hasil = DB::transaction(function () use (
            $mulai,
            $periodeDari,
            $periodeSampai,
            $sumberData,
            $pangkalanAktif,
            $pengambilan,
            $total,
            $aktor,
            $alasan
        ): array {
            $jumlahBerubah = 0;
            $jumlahAudit = 0;
            $tanpaData = 0;
            $idAktif = $pangkalanAktif
                ->map(static fn (Pangkalan $item): int => (int) $item->id_pangkalan)
                ->all();

            foreach ($pangkalanAktif as $pangkalan) {
                $id = (int) $pangkalan->id_pangkalan;
                $nilaiPengambilan = (int) ($pengambilan[$id] ?? 0);
                $indeks = $nilaiPengambilan > 0
                    ? round($nilaiPengambilan / $total, 6, PHP_ROUND_HALF_UP)
                    : null;

                if ($indeks === null) {
                    $tanpaData++;
                }

                $data = [
                    'id_pangkalan' => $id,
                    'bulan' => $mulai->toDateString(),
                    'indeks' => $indeks === null ? null : number_format($indeks, 6, '.', ''),
                    'pengambilan' => $nilaiPengambilan,
                    'total_pengambilan' => $total,
                    'periode_dari' => $periodeDari->toDateString(),
                    'periode_sampai' => $periodeSampai->toDateString(),
                    'sumber_data' => $sumberData,
                ];

                /** @var IndeksBulanan|null $lama */
                $lama = IndeksBulanan::query()
                    ->where('id_pangkalan', $id)
                    ->whereDate('bulan', $mulai->toDateString())
                    ->lockForUpdate()
                    ->first();

                $indeksLama = $lama?->indeks;
                $indeksBaru = $data['indeks'];
                $berubah = $indeksLama === null
                    ? $indeksBaru !== null
                    : $indeksBaru === null || (string) $indeksLama !== (string) $indeksBaru;
                $dataLama = $lama === null ? null : $this->dataAudit($lama);

                if ($lama === null) {
                    $baru = IndeksBulanan::create($data);
                } else {
                    $baru = $lama;
                    if ($this->dataBarisBerbeda($lama, $data)) {
                        $lama->fill($data)->save();
                    }
                }

                if ($this->dataBarisBerbeda($baru, $data)) {
                    // Jaga-jaga bila model tidak menandai perubahan setelah create.
                    $baru->fill($data)->save();
                }

                if ($berubah) {
                    $jumlahBerubah++;
                    $jumlahAudit++;
                    $this->auditLogger->catat(
                        $aktor,
                        'indeks_bulanan',
                        (int) $baru->id,
                        $lama === null ? 'tambah' : 'ubah',
                        $dataLama,
                        $this->dataAudit($baru),
                        $alasan
                    );
                }
            }

            // pangkalan.indeks selalu mengikuti baris indeks bulan terbaru.
            $terbaru = IndeksBulanan::query()
                ->whereIn('id_pangkalan', $idAktif)
                ->orderByDesc('bulan')
                ->orderByDesc('id')
                ->get()
                ->keyBy(static fn (IndeksBulanan $baris): int => (int) $baris->id_pangkalan);

            if ($idAktif !== []) {
                foreach ($pangkalanAktif as $pangkalan) {
                    $baris = $terbaru->get((int) $pangkalan->id_pangkalan);
                    $indeksTerbaru = $baris?->indeks;
                    $lama = $pangkalan->indeks;
                    $baru = $indeksTerbaru === null ? null : (string) $indeksTerbaru;

                    if ((string) $lama !== (string) $baru) {
                        $pangkalan->indeks = $baru;
                        $pangkalan->save();
                    }
                }
            }

            return [
                'berubah' => $jumlahBerubah,
                'audit' => $jumlahAudit,
                'tanpa_data' => $tanpaData,
            ];
        });

        return [
            'bulan' => $mulai->format('Y-m'),
            'periode_dari' => $periodeDari->toDateString(),
            'periode_sampai' => $periodeSampai->toDateString(),
            'total_pengambilan' => $total,
            'sumber_data' => $sumberData,
            'jumlah_pangkalan' => $pangkalanAktif->count(),
            'berubah' => $hasil['berubah'],
            'audit' => $hasil['audit'],
            'tanpa_data' => $hasil['tanpa_data'],
            'dilewati' => false,
            'pesan' => 'Indeks '.$mulai->translatedFormat('F Y').' dihitung dari '.
                $this->labelPeriode($periodeDari, $periodeSampai).'.',
        ];
    }

    /**
     * Simpan data pengambilan historis satu bulan. Nilai 0 tetap disimpan
     * agar admin bisa menandai bulan tanpa pengambilan secara eksplisit.
     *
     * @param  array<int|string, int|string|null>  $jumlah
     * @return array{jumlah: int, berubah: int, audit: int}
     */
    public function simpanPengambilan(
        User $aktor,
        string $bulan,
        array $jumlah,
        ?string $alasan = null
    ): array {
        $mulai = $this->mulaiBulan($bulan);

        if ($mulai->greaterThanOrEqualTo(now()->startOfMonth())) {
            throw new InvalidArgumentException('Pengambilan historis hanya untuk bulan sebelum bulan berjalan.');
        }

        $nilai = [];
        $idPangkalan = Pangkalan::query()
            ->whereIn('id_pangkalan', array_map('intval', array_keys($jumlah)))
            ->pluck('id_pangkalan')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        foreach ($jumlah as $id => $data) {
            $id = (int) $id;
            if ($id <= 0 || ! in_array($id, $idPangkalan, true)) {
                throw new InvalidArgumentException('Pangkalan pada baris pengambilan tidak ditemukan.');
            }

            $teks = trim((string) $data);
            if ($teks === '') {
                $teks = '0';
            }

            if (! preg_match('/^\d+$/', $teks)) {
                throw new InvalidArgumentException('Jumlah tabung pengambilan harus bilangan bulat minimal 0.');
            }

            $nilai[$id] = (int) $teks;
        }

        $alasan ??= 'Pengambilan awal '.$mulai->translatedFormat('F Y');

        return DB::transaction(function () use ($aktor, $mulai, $nilai, $alasan): array {
            $jumlah = 0;
            $jumlahAudit = 0;
            $berubah = 0;

            foreach ($nilai as $id => $tabung) {
                $lama = PengambilanHistoris::query()
                    ->where('id_pangkalan', $id)
                    ->whereDate('bulan', $mulai->toDateString())
                    ->lockForUpdate()
                    ->first();

                $baru = [
                    'id_pangkalan' => $id,
                    'bulan' => $mulai->toDateString(),
                    'jumlah_tabung' => $tabung,
                    'id_user' => (int) $aktor->id_user,
                ];

                if ($lama === null) {
                    $baris = PengambilanHistoris::create($baru);
                    $jumlah++;
                    $jumlahAudit++;
                    $this->auditLogger->catat(
                        $aktor,
                        'pengambilan_historis',
                        (int) $baris->id,
                        'tambah',
                        null,
                        $this->dataPengambilanAudit($baris),
                        $alasan
                    );
                    continue;
                }

                $jumlah++;
                if ((int) $lama->jumlah_tabung !== $tabung || (int) $lama->id_user !== (int) $aktor->id_user) {
                    $dataLama = $this->dataPengambilanAudit($lama);
                    $lama->fill($baru)->save();
                    $berubah++;
                    $jumlahAudit++;
                    $this->auditLogger->catat(
                        $aktor,
                        'pengambilan_historis',
                        (int) $lama->id,
                        'ubah',
                        $dataLama,
                        $this->dataPengambilanAudit($lama),
                        $alasan
                    );
                }
            }

            return ['jumlah' => $jumlah, 'berubah' => $berubah, 'audit' => $jumlahAudit];
        });
    }

    /**
     * Impor CSV pengambilan historis. Semua baris harus valid; bila ada satu
     * baris salah, tidak ada baris yang disimpan.
     *
     * Format: kode_pangkalan;bulan(YYYY-MM);jumlah_tabung
     *
     * @return array{jumlah: int, file: int, errors: array<int, string>}
     */
    public function imporCsvPengambilan(User $aktor, string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new InvalidArgumentException('Berkas CSV tidak dapat dibaca.');
        }

        $kodePangkalan = Pangkalan::query()
            ->pluck('id_pangkalan', 'kode_pangkalan')
            ->mapWithKeys(static fn ($id, $kode): array => [(string) $kode => (int) $id])
            ->all();

        $errors = [];
        $barisValid = [];
        $nomorBaris = 0;
        $sudahHeader = false;

        while (($row = fgetcsv($handle, 0, ';', '"', '\\')) !== false) {
            $nomorBaris++;

            if ($this->barisCsvKosong($row)) {
                continue;
            }

            if (! $sudahHeader) {
                $sudahHeader = true;
                $kolomPertama = strtolower(trim((string) ($row[0] ?? '')));
                $kolomPertama = preg_replace('/^\xEF\xBB\xBF/', '', $kolomPertama) ?? $kolomPertama;
                if ($kolomPertama === 'kode_pangkalan') {
                    continue;
                }
            }

            if (count($row) !== 3) {
                $errors[] = 'Baris '.$nomorBaris.': jumlah kolom harus 3 (kode_pangkalan;bulan;jumlah_tabung).';
                continue;
            }

            $kode = trim((string) $row[0]);
            $bulan = trim((string) $row[1]);
            $jumlah = trim((string) $row[2]);

            if (! isset($kodePangkalan[$kode])) {
                $errors[] = 'Baris '.$nomorBaris.': kode pangkalan '.$kode.' tidak ditemukan.';
                continue;
            }

            try {
                $mulai = $this->mulaiBulan($bulan);
            } catch (InvalidArgumentException $e) {
                $errors[] = 'Baris '.$nomorBaris.': '.$e->getMessage();
                continue;
            }

            if ($mulai->greaterThanOrEqualTo(now()->startOfMonth())) {
                $errors[] = 'Baris '.$nomorBaris.': bulan harus sebelum bulan berjalan.';
                continue;
            }

            if (! preg_match('/^\d+$/', $jumlah)) {
                $errors[] = 'Baris '.$nomorBaris.': jumlah tabung harus bilangan bulat minimal 0.';
                continue;
            }

            $kunci = $mulai->format('Y-m').'|'.$kodePangkalan[$kode];
            if (isset($barisValid[$kunci])) {
                $errors[] = 'Baris '.$nomorBaris.': data '.$kode.' untuk '.$bulan.' duplikat.';
                continue;
            }

            $barisValid[$kunci] = [
                'id_pangkalan' => $kodePangkalan[$kode],
                'bulan' => $mulai->format('Y-m'),
                'jumlah' => (int) $jumlah,
                'nomor' => $nomorBaris,
            ];
        }

        fclose($handle);

        if ($errors !== []) {
            return ['jumlah' => 0, 'file' => 0, 'errors' => $errors];
        }

        if ($barisValid === []) {
            return ['jumlah' => 0, 'file' => 0, 'errors' => ['CSV tidak berisi baris pengambilan.']];
        }

        $perBulan = [];
        foreach ($barisValid as $baris) {
            $perBulan[$baris['bulan']][$baris['id_pangkalan']] = $baris['jumlah'];
        }

        $tersimpan = 0;
        DB::transaction(function () use ($aktor, $perBulan, &$tersimpan): void {
            foreach ($perBulan as $bulan => $jumlah) {
                $hasil = $this->simpanPengambilan($aktor, $bulan, $jumlah, 'Pengambilan awal '.$bulan.' (CSV)');
                $tersimpan += $hasil['jumlah'];
            }
        });

        return ['jumlah' => $tersimpan, 'file' => count($barisValid), 'errors' => []];
    }

    /**
     * Label periode singkat, mis. "Agt–Okt 2026".
     */
    public function labelPeriode(CarbonInterface|string $dari, CarbonInterface|string $sampai): string
    {
        $dari = $this->tanggal($dari);
        $sampai = $this->tanggal($sampai);

        if ($dari->year === $sampai->year) {
            return $dari->translatedFormat('M').'–'.$sampai->translatedFormat('M Y');
        }

        return $dari->translatedFormat('M Y').'–'.$sampai->translatedFormat('M Y');
    }

    /**
     * @return array{bulan: Carbon, sumber_data: string, pengambilan: array<int, int>, total: int}
     */
    private function dataBulan(string $bulan): array
    {
        $mulai = $this->mulaiBulan($bulan);
        $selesai = $mulai->copy()->endOfMonth();

        $pangkalanAktif = Pangkalan::query()
            ->where('status', 'aktif')
            ->orderBy('id_pangkalan')
            ->get();

        $pengambilan = [];
        foreach ($pangkalanAktif as $pangkalan) {
            $pengambilan[(int) $pangkalan->id_pangkalan] = 0;
        }

        $adaRealisasiSistem = DB::table('realisasi as r')
            ->join('jadwal_rute as j', 'j.id_jadwal', '=', 'r.id_jadwal')
            ->whereIn('r.status', ['dikonfirmasi', 'dikoreksi'])
            ->whereDate('j.tanggal', '>=', $mulai->toDateString())
            ->whereDate('j.tanggal', '<=', $selesai->toDateString())
            ->exists();

        if ($adaRealisasiSistem) {
            $realisasi = DB::table('realisasi as r')
                ->join('jadwal_rute as j', 'j.id_jadwal', '=', 'r.id_jadwal')
                ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
                ->whereIn('r.status', ['dikonfirmasi', 'dikoreksi'])
                ->whereDate('j.tanggal', '>=', $mulai->toDateString())
                ->whereDate('j.tanggal', '<=', $selesai->toDateString())
                ->select('k.id_pangkalan')
                ->selectRaw('COALESCE(SUM(r.tabung_terkirim), 0) as jumlah')
                ->groupBy('k.id_pangkalan')
                ->get();

            foreach ($realisasi as $baris) {
                $id = (int) $baris->id_pangkalan;
                if (array_key_exists($id, $pengambilan)) {
                    $pengambilan[$id] += (int) $baris->jumlah;
                }
            }

            $pengalihan = DB::table('pengalihan')
                ->whereDate('tanggal', '>=', $mulai->toDateString())
                ->whereDate('tanggal', '<=', $selesai->toDateString())
                ->select('id_pangkalan_tujuan')
                ->selectRaw('COALESCE(SUM(jumlah_dialihkan), 0) as jumlah')
                ->groupBy('id_pangkalan_tujuan')
                ->get();

            foreach ($pengalihan as $baris) {
                $id = (int) $baris->id_pangkalan_tujuan;
                if (array_key_exists($id, $pengambilan)) {
                    $pengambilan[$id] += (int) $baris->jumlah;
                }
            }

            $sumber = 'sistem';
        } else {
            $historis = PengambilanHistoris::query()
                ->whereDate('bulan', $mulai->toDateString())
                ->get();

            foreach ($historis as $baris) {
                $id = (int) $baris->id_pangkalan;
                if (array_key_exists($id, $pengambilan)) {
                    $pengambilan[$id] += (int) $baris->jumlah_tabung;
                }
            }

            $sumber = 'historis';
        }

        return [
            'bulan' => $mulai,
            'sumber_data' => $sumber,
            'pengambilan' => $pengambilan,
            'total' => array_sum($pengambilan),
        ];
    }

    private function mulaiBulan(string $bulan): Carbon
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
            throw new InvalidArgumentException('Format bulan harus YYYY-MM.');
        }

        $tanggal = Carbon::createFromFormat('!Y-m-d', $bulan.'-01');
        if ($tanggal === false || $tanggal->format('Y-m') !== $bulan) {
            throw new InvalidArgumentException('Bulan tidak valid.');
        }

        return $tanggal->startOfDay();
    }

    private function tanggal(CarbonInterface|string $tanggal): Carbon
    {
        return $tanggal instanceof CarbonInterface
            ? Carbon::instance($tanggal)
            : Carbon::parse($tanggal);
    }

    private function jendelaBulan(): int
    {
        return max(1, (int) config('kuota.bulan_indeks', 3));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function dataBarisBerbeda(IndeksBulanan $baris, array $data): bool
    {
        return (int) $baris->pengambilan !== (int) $data['pengambilan']
            || (int) $baris->total_pengambilan !== (int) $data['total_pengambilan']
            || (string) $baris->periode_dari->toDateString() !== (string) $data['periode_dari']
            || (string) $baris->periode_sampai->toDateString() !== (string) $data['periode_sampai']
            || (string) $baris->sumber_data !== (string) $data['sumber_data']
            || (string) $baris->indeks !== (string) ($data['indeks'] ?? '');
    }

    /**
     * @return array<string, mixed>
     */
    private function dataAudit(IndeksBulanan $baris): array
    {
        return [
            'id_pangkalan' => (int) $baris->id_pangkalan,
            'bulan' => $baris->bulan->format('Y-m-d'),
            'indeks' => $baris->indeks === null ? null : (string) $baris->indeks,
            'pengambilan' => (int) $baris->pengambilan,
            'total_pengambilan' => (int) $baris->total_pengambilan,
            'sumber_data' => (string) $baris->sumber_data,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dataPengambilanAudit(PengambilanHistoris $baris): array
    {
        return [
            'id_pangkalan' => (int) $baris->id_pangkalan,
            'bulan' => $baris->bulan->format('Y-m-d'),
            'jumlah_tabung' => (int) $baris->jumlah_tabung,
        ];
    }

    /**
     * @param  array<int, string|null>  $row
     */
    private function barisCsvKosong(array $row): bool
    {
        foreach ($row as $nilai) {
            if (trim((string) $nilai) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{
     *     bulan: string,
     *     periode_dari: string,
     *     periode_sampai: string,
     *     total_pengambilan: int,
     *     sumber_data: string,
     *     jumlah_pangkalan: int,
     *     berubah: int,
     *     audit: int,
     *     tanpa_data: int,
     *     dilewati: bool,
     *     pesan: string
     * }
     */
    private function hasilKosong(Carbon $mulai, string $pesan): array
    {
        $periodeDari = $mulai->copy()->subMonthsNoOverflow($this->jendelaBulan())->startOfMonth();
        $periodeSampai = $mulai->copy()->subDay()->startOfDay();

        return [
            'bulan' => $mulai->format('Y-m'),
            'periode_dari' => $periodeDari->toDateString(),
            'periode_sampai' => $periodeSampai->toDateString(),
            'total_pengambilan' => 0,
            'sumber_data' => 'historis',
            'jumlah_pangkalan' => 0,
            'berubah' => 0,
            'audit' => 0,
            'tanpa_data' => 0,
            'dilewati' => true,
            'pesan' => $pesan,
        ];
    }
}
