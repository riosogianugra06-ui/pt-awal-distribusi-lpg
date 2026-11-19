<?php

namespace App\Services\Kpi;

use App\Models\Pangkalan;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Perhitungan penilaian kinerja pangkalan (docs/03-aturan-bisnis.md bagian 7).
 *
 * Sumber angka hanya realisasi berstatus `dikonfirmasi` atau `dikoreksi`.
 * Service ini tidak menyimpan apa pun dan tidak memberi skor/peringkat;
 * tugasnya hanya menyiapkan angka untuk ditampilkan.
 */
class KpiService
{
    /**
     * Semua data yang dibutuhkan halaman penilaian kinerja pangkalan.
     *
     * @return array{
     *     ringkasan: array<string, int>,
     *     per_area: Collection<int, array{area: string, terkirim: int}>,
     *     pangkalan: LengthAwarePaginator,
     *     daftar_area: Collection<int, string>
     * }
     */
    public function dashboard(
        CarbonInterface|string $dari,
        CarbonInterface|string $sampai,
        ?string $area = null,
        ?string $cari = null,
        int $perHalaman = 25,
        ?string $urutkan = null,
        bool $lewatSaja = false
    ): array {
        $dari = $this->tanggal($dari);
        $sampai = $this->tanggal($sampai);

        return [
            'ringkasan' => $this->ringkasan($dari, $sampai, $area),
            'per_area' => $this->realisasiPerArea($dari, $sampai),
            'pangkalan' => $this->barisPangkalan($sampai, $area, $cari, $perHalaman, $urutkan, $lewatSaja),
            'daftar_area' => $this->daftarArea(),
        ];
    }

    /**
     * Ringkasan pada rentang tanggal, opsional difilter area asal realisasi.
     *
     * @return array{kuota_terjadwal: int, terkirim: int, sisa: int, pengalihan_jumlah: int, pengalihan_total: int}
     */
    public function ringkasan(
        CarbonInterface|string $dari,
        CarbonInterface|string $sampai,
        ?string $area = null
    ): array {
        $dari = $this->tanggal($dari);
        $sampai = $this->tanggal($sampai);
        $area = $this->nilaiKosong($area);

        // Kuota terjadwal dihitung dari jadwal, bukan dari realisasi, agar
        // jadwal yang belum dikonfirmasi tetap masuk ringkasan.
        $kuotaTerjadwal = DB::table('kuota_harian as k')
            ->join('jadwal_rute as j', 'j.id_kuota', '=', 'k.id_kuota')
            ->join('pangkalan as p', 'p.id_pangkalan', '=', 'k.id_pangkalan')
            ->whereDate('j.tanggal', '>=', $dari->toDateString())
            ->whereDate('j.tanggal', '<=', $sampai->toDateString())
            ->when($area !== null, fn ($query) => $query->where('p.area', $area))
            ->sum('k.kuota_tabung');

        $realisasi = DB::table('realisasi as r')
            ->join('jadwal_rute as j', 'j.id_jadwal', '=', 'r.id_jadwal')
            ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
            ->join('pangkalan as p', 'p.id_pangkalan', '=', 'k.id_pangkalan')
            ->whereIn('r.status', ['dikonfirmasi', 'dikoreksi'])
            ->whereDate('j.tanggal', '>=', $dari->toDateString())
            ->whereDate('j.tanggal', '<=', $sampai->toDateString())
            ->when($area !== null, fn ($query) => $query->where('p.area', $area))
            ->selectRaw('COALESCE(SUM(r.tabung_terkirim), 0) as terkirim, COALESCE(SUM(r.sisa_kuota), 0) as sisa')
            ->first();

        // Pengalihan dihitung berdasarkan area pangkalan asal (realisasi
        // sumber), supaya konsisten dengan realisasi per area.
        $pengalihan = DB::table('pengalihan as t')
            ->join('realisasi as r', 'r.id_realisasi', '=', 't.id_realisasi')
            ->join('jadwal_rute as j', 'j.id_jadwal', '=', 'r.id_jadwal')
            ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
            ->join('pangkalan as p', 'p.id_pangkalan', '=', 'k.id_pangkalan')
            ->whereIn('r.status', ['dikonfirmasi', 'dikoreksi'])
            ->whereDate('t.tanggal', '>=', $dari->toDateString())
            ->whereDate('t.tanggal', '<=', $sampai->toDateString())
            ->when($area !== null, fn ($query) => $query->where('p.area', $area))
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(t.jumlah_dialihkan), 0) as total')
            ->first();

        return [
            'kuota_terjadwal' => (int) ($kuotaTerjadwal ?? 0),
            'terkirim' => (int) ($realisasi->terkirim ?? 0),
            'sisa' => (int) ($realisasi->sisa ?? 0),
            'pengalihan_jumlah' => (int) ($pengalihan->jumlah ?? 0),
            'pengalihan_total' => (int) ($pengalihan->total ?? 0),
        ];
    }

    /**
     * Realisasi per area pada rentang tanggal. Area tanpa realisasi tetap
     * ditampilkan dengan nilai 0 agar grafik tidak berubah-ubah.
     *
     * @return Collection<int, array{area: string, terkirim: int}>
     */
    public function realisasiPerArea(
        CarbonInterface|string $dari,
        CarbonInterface|string $sampai
    ): Collection {
        $dari = $this->tanggal($dari);
        $sampai = $this->tanggal($sampai);

        $nilai = DB::table('realisasi as r')
            ->join('jadwal_rute as j', 'j.id_jadwal', '=', 'r.id_jadwal')
            ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
            ->join('pangkalan as p', 'p.id_pangkalan', '=', 'k.id_pangkalan')
            ->whereIn('r.status', ['dikonfirmasi', 'dikoreksi'])
            ->whereDate('j.tanggal', '>=', $dari->toDateString())
            ->whereDate('j.tanggal', '<=', $sampai->toDateString())
            ->select('p.area')
            ->selectRaw('COALESCE(SUM(r.tabung_terkirim), 0) as terkirim')
            ->groupBy('p.area')
            ->get()
            ->mapWithKeys(fn ($baris) => [(string) $baris->area => (int) $baris->terkirim]);

        return $this->daftarArea()
            ->map(fn (string $area): array => [
                'area' => $area,
                'terkirim' => (int) ($nilai[$area] ?? 0),
            ])
            ->values();
    }

    /**
     * Baris tabel per pangkalan. Jendela rasio/hari penuh dan indeks dihitung
     * relatif terhadap tanggal akhir yang dipilih.
     *
     * Metrik seluruh pangkalan yang cocok filter dihitung dari satu kali
     * muatData(). Pengurutan/filter status dilakukan di PHP karena bergantung
     * pada metrik, lalu hasilnya dipaginasi dengan LengthAwarePaginator.
     */
    public function barisPangkalan(
        CarbonInterface|string $sampai,
        ?string $area = null,
        ?string $cari = null,
        int $perHalaman = 25,
        ?string $urutkan = null,
        bool $lewatSaja = false
    ): LengthAwarePaginator {
        $sampai = $this->tanggal($sampai);
        $area = $this->nilaiKosong($area);
        $cari = $this->nilaiKosong($cari);
        $perHalaman = max(1, $perHalaman);
        $data = $this->muatData($sampai);

        $baris = Pangkalan::query()
            ->when($area !== null, fn ($query) => $query->where('area', $area))
            ->when($cari !== null, function ($query) use ($cari) {
                $query->where(function ($sub) use ($cari) {
                    $sub->where('kode_pangkalan', 'like', '%'.$cari.'%')
                        ->orWhere('nama_pangkalan', 'like', '%'.$cari.'%');
                });
            })
            ->orderBy('kode_pangkalan')
            ->get()
            ->map(fn (Pangkalan $pangkalan): array => $this->barisDariPangkalan($pangkalan, $data));

        if ($lewatSaja) {
            $baris = $baris
                ->filter(fn (array $item): bool => $item['status'] === 'Lewat')
                ->values();
        }

        $baris = $this->urutkanBaris($baris, $urutkan);
        $halaman = max(1, (int) request()->input('page', 1));
        $total = $baris->count();
        $items = $baris->forPage($halaman, $perHalaman)->values();

        return (new LengthAwarePaginator($items, $total, $perHalaman, $halaman, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]))->withQueryString();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $baris
     * @return Collection<int, array<string, mixed>>
     */
    private function urutkanBaris(Collection $baris, ?string $urutkan): Collection
    {
        $urutkan = $urutkan ?? 'kode';

        if ($urutkan === 'rasio') {
            return $baris
                ->sort(function (array $a, array $b): int {
                    $rasioA = $a['rasio_ambil'];
                    $rasioB = $b['rasio_ambil'];

                    if ($rasioA === null && $rasioB === null) {
                        return strcmp((string) $a['kode_pangkalan'], (string) $b['kode_pangkalan']);
                    }
                    if ($rasioA === null) {
                        return 1;
                    }
                    if ($rasioB === null) {
                        return -1;
                    }

                    return ($rasioA <=> $rasioB)
                        ?: strcmp((string) $a['kode_pangkalan'], (string) $b['kode_pangkalan']);
                })
                ->values();
        }

        if ($urutkan === 'selisih') {
            return $baris
                ->sort(function (array $a, array $b): int {
                    $selisihA = $a['selisih_indeks'];
                    $selisihB = $b['selisih_indeks'];

                    if ($selisihA === null && $selisihB === null) {
                        return strcmp((string) $a['kode_pangkalan'], (string) $b['kode_pangkalan']);
                    }
                    if ($selisihA === null) {
                        return 1;
                    }
                    if ($selisihB === null) {
                        return -1;
                    }

                    return ($selisihB <=> $selisihA)
                        ?: strcmp((string) $a['kode_pangkalan'], (string) $b['kode_pangkalan']);
                })
                ->values();
        }

        return $baris
            ->sort(fn (array $a, array $b): int => strcmp((string) $a['kode_pangkalan'], (string) $b['kode_pangkalan']))
            ->values();
    }

    /**
     * Metrik satu pangkalan untuk pengujian dan pemakaian langsung.
     *
     * @return array<string, mixed>
     */
    public function metrikPangkalan(Pangkalan|int $pangkalan, CarbonInterface|string $sampai): array
    {
        $pangkalan = $pangkalan instanceof Pangkalan
            ? $pangkalan
            : Pangkalan::query()->findOrFail($pangkalan);

        return $this->barisDariPangkalan($pangkalan, $this->muatData($this->tanggal($sampai)));
    }

    /**
     * Data rekap satu bulan kalender per pangkalan.
     *
     * Sumber angkanya sama dengan ringkasan KPI:
     * - total kuota = seluruh kuota yang punya jadwal pada bulan itu;
     * - terkirim, sisa, dan hari kirim = realisasi berstatus
     *   dikonfirmasi/dikoreksi;
     * - pengalihan keluar/masuk = pengalihan pada bulan itu dari realisasi
     *   yang sudah dikonfirmasi/dikoreksi.
     *
     * Hanya pangkalan yang memiliki salah satu data di atas yang dimasukkan,
     * sehingga bulan tanpa data menghasilkan daftar kosong.
     *
     * @return array{
     *     bulan: string,
     *     dari: Carbon,
     *     sampai: Carbon,
     *     ringkasan: array<string, int>,
     *     pangkalan: Collection<int, array<string, mixed>>
     * }
     */
    public function rekapBulanan(CarbonInterface|string $bulan): array
    {
        $awal = $this->tanggal($bulan)->startOfMonth();
        $akhir = $awal->copy()->endOfMonth()->startOfDay();

        $kuota = DB::table('kuota_harian as k')
            ->join('jadwal_rute as j', 'j.id_kuota', '=', 'k.id_kuota')
            ->whereDate('j.tanggal', '>=', $awal->toDateString())
            ->whereDate('j.tanggal', '<=', $akhir->toDateString())
            ->select('k.id_pangkalan')
            ->selectRaw('COALESCE(SUM(k.kuota_tabung), 0) as total_kuota')
            ->groupBy('k.id_pangkalan')
            ->get()
            ->mapWithKeys(static fn ($baris): array => [
                (int) $baris->id_pangkalan => (int) $baris->total_kuota,
            ])
            ->all();

        $realisasi = DB::table('realisasi as r')
            ->join('jadwal_rute as j', 'j.id_jadwal', '=', 'r.id_jadwal')
            ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
            ->whereIn('r.status', ['dikonfirmasi', 'dikoreksi'])
            ->whereDate('j.tanggal', '>=', $awal->toDateString())
            ->whereDate('j.tanggal', '<=', $akhir->toDateString())
            ->select('k.id_pangkalan')
            ->selectRaw('COALESCE(SUM(r.tabung_terkirim), 0) as total_terkirim')
            ->selectRaw('COALESCE(SUM(r.sisa_kuota), 0) as total_sisa')
            ->selectRaw('COUNT(DISTINCT j.tanggal) as hari_kirim')
            ->groupBy('k.id_pangkalan')
            ->get()
            ->mapWithKeys(static fn ($baris): array => [
                (int) $baris->id_pangkalan => [
                    'total_terkirim' => (int) $baris->total_terkirim,
                    'total_sisa' => (int) $baris->total_sisa,
                    'hari_kirim' => (int) $baris->hari_kirim,
                ],
            ])
            ->all();

        $pengalihanKeluar = DB::table('pengalihan as t')
            ->join('realisasi as r', 'r.id_realisasi', '=', 't.id_realisasi')
            ->join('jadwal_rute as j', 'j.id_jadwal', '=', 'r.id_jadwal')
            ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
            ->whereIn('r.status', ['dikonfirmasi', 'dikoreksi'])
            ->whereDate('t.tanggal', '>=', $awal->toDateString())
            ->whereDate('t.tanggal', '<=', $akhir->toDateString())
            ->select('k.id_pangkalan')
            ->selectRaw('COALESCE(SUM(t.jumlah_dialihkan), 0) as jumlah')
            ->groupBy('k.id_pangkalan')
            ->get()
            ->mapWithKeys(static fn ($baris): array => [
                (int) $baris->id_pangkalan => (int) $baris->jumlah,
            ])
            ->all();

        $pengalihanMasuk = DB::table('pengalihan as t')
            ->join('realisasi as r', 'r.id_realisasi', '=', 't.id_realisasi')
            ->whereIn('r.status', ['dikonfirmasi', 'dikoreksi'])
            ->whereDate('t.tanggal', '>=', $awal->toDateString())
            ->whereDate('t.tanggal', '<=', $akhir->toDateString())
            ->select('t.id_pangkalan_tujuan')
            ->selectRaw('COALESCE(SUM(t.jumlah_dialihkan), 0) as jumlah')
            ->groupBy('t.id_pangkalan_tujuan')
            ->get()
            ->mapWithKeys(static fn ($baris): array => [
                (int) $baris->id_pangkalan_tujuan => (int) $baris->jumlah,
            ])
            ->all();

        $idPangkalan = array_values(array_unique(array_merge(
            array_keys($kuota),
            array_keys($realisasi),
            array_keys($pengalihanKeluar),
            array_keys($pengalihanMasuk),
        )));

        $indeks = [];
        $daftar = collect();

        if ($idPangkalan !== []) {
            $indeks = DB::table('indeks_bulanan')
                ->whereDate('bulan', $awal->toDateString())
                ->whereIn('id_pangkalan', $idPangkalan)
                ->pluck('indeks', 'id_pangkalan')
                ->mapWithKeys(static fn ($nilai, $id): array => [(int) $id => $nilai])
                ->all();

            $daftar = Pangkalan::query()
                ->whereIn('id_pangkalan', $idPangkalan)
                ->orderBy('kode_pangkalan')
                ->get()
                ->map(function (Pangkalan $pangkalan) use (
                    $kuota,
                    $realisasi,
                    $pengalihanKeluar,
                    $pengalihanMasuk,
                    $indeks
                ): array {
                    $id = (int) $pangkalan->id_pangkalan;
                    $totalKuota = (int) ($kuota[$id] ?? 0);
                    $totalTerkirim = (int) ($realisasi[$id]['total_terkirim'] ?? 0);
                    $indeksBulan = $indeks[$id] ?? null;

                    return [
                        'id_pangkalan' => $id,
                        'kode_pangkalan' => (string) $pangkalan->kode_pangkalan,
                        'nama_pangkalan' => (string) $pangkalan->nama_pangkalan,
                        'nama' => (string) $pangkalan->nama_pangkalan,
                        'area' => (string) $pangkalan->area,
                        'indeks_bulan' => $indeksBulan === null ? null : (string) $indeksBulan,
                        'hari_kirim' => (int) ($realisasi[$id]['hari_kirim'] ?? 0),
                        'total_kuota' => $totalKuota,
                        'total_terkirim' => $totalTerkirim,
                        'total_sisa' => (int) ($realisasi[$id]['total_sisa'] ?? 0),
                        'pengalihan_keluar' => (int) ($pengalihanKeluar[$id] ?? 0),
                        'pengalihan_masuk' => (int) ($pengalihanMasuk[$id] ?? 0),
                        'rasio_ambil_persen' => $totalKuota > 0
                            ? round(($totalTerkirim / $totalKuota) * 100, 1)
                            : null,
                    ];
                })
                ->values();
        }

        return [
            'bulan' => $awal->format('Y-m'),
            'dari' => $awal,
            'sampai' => $akhir,
            'ringkasan' => $this->ringkasan($awal, $akhir),
            'pangkalan' => $daftar,
        ];
    }

    /**
     * @return Collection<int, string>
     */
    public function daftarArea(): Collection
    {
        return Pangkalan::query()
            ->select('area')
            ->distinct()
            ->orderBy('area')
            ->pluck('area')
            ->map(fn ($area): string => (string) $area)
            ->values();
    }

    /**
     * Memuat realisasi, pengalihan, dan indeks bulanan untuk kebutuhan
     * rasio/hari penuh/status batas serta perbandingan indeks bulan ini
     * dengan bulan lalu. Query agregat dilakukan sekali, bukan per pangkalan.
     *
     * @return array<string, mixed>
     */
    private function muatData(Carbon $sampai): array
    {
        $hari = max(1, (int) config('kuota.hari_rasio_ambil'));
        $batasHarian = (int) config('kuota.batas_harian');
        $batasBulanan = (int) config('kuota.batas_bulanan');

        $mulai30 = $sampai->copy()->subDays($hari - 1)->startOfDay();

        $batasAwal30 = $mulai30->toDateString();
        $batasAkhir = $sampai->toDateString();

        $bulanJendela = [];
        for ($kursor = $mulai30->copy()->startOfMonth(); $kursor->lessThanOrEqualTo($sampai); $kursor->addMonth()) {
            $bulanJendela[] = $kursor->format('Y-m');
        }

        $rows = DB::table('realisasi as r')
            ->join('jadwal_rute as j', 'j.id_jadwal', '=', 'r.id_jadwal')
            ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
            ->join('pangkalan as p', 'p.id_pangkalan', '=', 'k.id_pangkalan')
            ->whereIn('r.status', ['dikonfirmasi', 'dikoreksi'])
            ->whereDate('j.tanggal', '>=', $mulai30->toDateString())
            ->whereDate('j.tanggal', '<=', $batasAkhir)
            ->select([
                'r.tabung_terkirim as terkirim',
                'r.sisa_kuota as sisa',
                'k.kuota_tabung as kuota',
                'j.tanggal as tanggal',
                'p.id_pangkalan',
            ])
            ->get();

        $pengalihan = DB::table('pengalihan as t')
            ->whereDate('t.tanggal', '>=', $mulai30->toDateString())
            ->whereDate('t.tanggal', '<=', $batasAkhir)
            ->select('t.id_pangkalan_tujuan', 't.jumlah_dialihkan', 't.tanggal')
            ->get();

        // Indeks bulan ini dan bulan lalu dimuat sekaligus untuk semua
        // pangkalan. Baris yang tidak ada dibiarkan null.
        $bulanIni = $sampai->copy()->startOfMonth();
        $bulanLalu = $bulanIni->copy()->subMonthNoOverflow();
        $indeksBulanan = [];
        $barisIndeks = DB::table('indeks_bulanan')
            ->where(function ($query) use ($bulanIni, $bulanLalu): void {
                $query->whereDate('bulan', $bulanIni->toDateString())
                    ->orWhereDate('bulan', $bulanLalu->toDateString());
            })
            ->get();
        foreach ($barisIndeks as $baris) {
            $id = (int) $baris->id_pangkalan;
            $kunci = Carbon::parse($baris->bulan)->format('Y-m');
            $indeksBulanan[$id][$kunci] = $baris->indeks === null ? null : (float) $baris->indeks;
        }

        $per30 = [];
        $harian30 = [];
        $sisaHarian = [];
        $tanggalKirim = [];
        $bulanan = [];

        foreach ($rows as $row) {
            $id = (int) $row->id_pangkalan;
            $tanggal = Carbon::parse($row->tanggal)->toDateString();
            $terkirim = (int) $row->terkirim;
            $bulanKey = substr($tanggal, 0, 7);

            $bulanan[$id][$bulanKey] = ($bulanan[$id][$bulanKey] ?? 0) + $terkirim;

            if ($tanggal < $batasAwal30 || $tanggal > $batasAkhir) {
                continue;
            }

            $per30[$id] ??= ['kuota' => 0, 'terkirim' => 0];
            $per30[$id]['kuota'] += (int) $row->kuota;
            $per30[$id]['terkirim'] += $terkirim;

            $harian30[$id][$tanggal] = ($harian30[$id][$tanggal] ?? 0) + $terkirim;
            $sisaHarian[$id][$tanggal] = ($sisaHarian[$id][$tanggal] ?? 0) + (int) $row->sisa;
            $tanggalKirim[$id][$tanggal] = true;
        }

        // Pengalihan masuk ikut dihitung pada batas harian/bulanan
        // (docs/03 bagian 6 dan 7).
        foreach ($pengalihan as $item) {
            $id = (int) $item->id_pangkalan_tujuan;
            $tanggal = Carbon::parse($item->tanggal)->toDateString();
            $jumlah = (int) $item->jumlah_dialihkan;
            $bulanKey = substr($tanggal, 0, 7);

            $bulanan[$id][$bulanKey] = ($bulanan[$id][$bulanKey] ?? 0) + $jumlah;

            if ($tanggal >= $batasAwal30 && $tanggal <= $batasAkhir) {
                $harian30[$id][$tanggal] = ($harian30[$id][$tanggal] ?? 0) + $jumlah;
            }
        }

        return [
            'mulai30' => $mulai30,
            'batasAwal30' => $batasAwal30,
            'batasAkhir' => $batasAkhir,
            'batasHarian' => $batasHarian,
            'batasBulanan' => $batasBulanan,
            'bulanJendela' => $bulanJendela,
            'per30' => $per30,
            'harian30' => $harian30,
            'sisaHarian' => $sisaHarian,
            'tanggalKirim' => $tanggalKirim,
            'bulanan' => $bulanan,
            'bulanIni' => $bulanIni->format('Y-m'),
            'bulanLalu' => $bulanLalu->format('Y-m'),
            'indeksBulanan' => $indeksBulanan,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function barisDariPangkalan(Pangkalan $pangkalan, array $data): array
    {
        $id = (int) $pangkalan->id_pangkalan;
        $metrik = $data['per30'][$id] ?? ['kuota' => 0, 'terkirim' => 0];
        $tanggal = $data['tanggalKirim'][$id] ?? [];

        $hariKirim = count($tanggal);
        $hariPenuh = 0;
        foreach (array_keys($tanggal) as $itemTanggal) {
            if (($data['sisaHarian'][$id][$itemTanggal] ?? 0) === 0) {
                $hariPenuh++;
            }
        }

        $rasio = $metrik['kuota'] > 0
            ? round(($metrik['terkirim'] / $metrik['kuota']) * 100, 1)
            : null;

        $status = 'Normal';
        foreach (($data['harian30'][$id] ?? []) as $totalHarian) {
            if ((int) $totalHarian > $data['batasHarian']) {
                $status = 'Lewat';
                break;
            }
        }

        if ($status === 'Normal') {
            foreach ($data['bulanJendela'] as $bulanKey) {
                if ((int) ($data['bulanan'][$id][$bulanKey] ?? 0) > $data['batasBulanan']) {
                    $status = 'Lewat';
                    break;
                }
            }
        }

        $bulanIni = $data['bulanIni'];
        $bulanLalu = $data['bulanLalu'];
        $petaIndeks = $data['indeksBulanan'][$id] ?? [];

        $indeksBulanIni = array_key_exists($bulanIni, $petaIndeks) ? $petaIndeks[$bulanIni] : null;
        $indeksBulanLalu = array_key_exists($bulanLalu, $petaIndeks) ? $petaIndeks[$bulanLalu] : null;

        $selisihIndeks = $indeksBulanIni !== null && $indeksBulanLalu !== null
            ? abs($indeksBulanIni - $indeksBulanLalu)
            : null;
        $selisihPersen = $indeksBulanIni !== null && $indeksBulanLalu !== null && $indeksBulanLalu > 0
            ? (abs($indeksBulanIni - $indeksBulanLalu) / $indeksBulanLalu) * 100
            : null;

        $ambang = (float) config('kuota.ambang_saran_indeks_persen', 2);
        $arahIndeks = null;
        if ($indeksBulanIni !== null && $indeksBulanLalu !== null) {
            if ($indeksBulanIni === $indeksBulanLalu
                || ($selisihPersen !== null && $selisihPersen < $ambang)) {
                $arahIndeks = 'sama';
            } else {
                $arahIndeks = $indeksBulanIni > $indeksBulanLalu ? 'naik' : 'turun';
            }
        }

        return [
            'id_pangkalan' => $id,
            'kode_pangkalan' => $pangkalan->kode_pangkalan,
            'nama_pangkalan' => $pangkalan->nama_pangkalan,
            'area' => $pangkalan->area,
            'pangkalan_besar' => (bool) $pangkalan->pangkalan_besar,
            'status_pangkalan' => $pangkalan->status,
            'kuota' => (int) $metrik['kuota'],
            'realisasi' => (int) $metrik['terkirim'],
            'rasio_ambil' => $rasio,
            'hari_penuh' => $hariPenuh,
            'hari_kirim' => $hariKirim,
            'teks_hari_penuh' => $hariPenuh.' dari '.$hariKirim.' hari kirim',
            'indeks_bulan_ini' => $indeksBulanIni,
            'indeks_bulan_lalu' => $indeksBulanLalu,
            'selisih_indeks' => $selisihIndeks,
            'selisih_indeks_persen' => $selisihPersen,
            'arah_indeks' => $arahIndeks,
            'status' => $status,
            'status_batas' => $status,
        ];
    }

    private function tanggal(CarbonInterface|string $tanggal): Carbon
    {
        $hasil = $tanggal instanceof CarbonInterface
            ? Carbon::instance($tanggal)
            : Carbon::parse($tanggal);

        return $hasil->startOfDay();
    }

    private function nilaiKosong(?string $nilai): ?string
    {
        return $nilai === null || trim($nilai) === '' ? null : $nilai;
    }
}
