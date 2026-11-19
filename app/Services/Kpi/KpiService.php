<?php

namespace App\Services\Kpi;

use App\Models\Pangkalan;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Perhitungan KPI dashboard (docs/03-aturan-bisnis.md bagian 7).
 *
 * Sumber angka hanya realisasi berstatus `dikonfirmasi` atau `dikoreksi`.
 * Service ini tidak menyimpan apa pun dan tidak memberi skor/peringkat;
 * tugasnya hanya menyiapkan angka untuk ditampilkan.
 */
class KpiService
{
    /**
     * Semua data yang dibutuhkan halaman KPI.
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
        int $perHalaman = 25
    ): array {
        $dari = $this->tanggal($dari);
        $sampai = $this->tanggal($sampai);

        return [
            'ringkasan' => $this->ringkasan($dari, $sampai, $area),
            'per_area' => $this->realisasiPerArea($dari, $sampai),
            'pangkalan' => $this->barisPangkalan($sampai, $area, $cari, $perHalaman),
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
     */
    public function barisPangkalan(
        CarbonInterface|string $sampai,
        ?string $area = null,
        ?string $cari = null,
        int $perHalaman = 25
    ): LengthAwarePaginator {
        $sampai = $this->tanggal($sampai);
        $area = $this->nilaiKosong($area);
        $cari = $this->nilaiKosong($cari);
        $data = $this->muatData($sampai);

        return Pangkalan::query()
            ->when($area !== null, fn ($query) => $query->where('area', $area))
            ->when($cari !== null, function ($query) use ($cari) {
                $query->where(function ($sub) use ($cari) {
                    $sub->where('kode_pangkalan', 'like', '%'.$cari.'%')
                        ->orWhere('nama_pangkalan', 'like', '%'.$cari.'%');
                });
            })
            ->orderBy('kode_pangkalan')
            ->paginate(max(1, $perHalaman))
            ->withQueryString()
            ->through(fn (Pangkalan $pangkalan): array => $this->barisDariPangkalan($pangkalan, $data));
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
     * Indeks saran satu pangkalan: porsi realisasinya terhadap seluruh
     * realisasi pangkalan pada jendela indeks.
     */
    public function indeksSaran(Pangkalan|int $pangkalan, CarbonInterface|string $sampai): ?float
    {
        $pangkalan = $pangkalan instanceof Pangkalan
            ? $pangkalan
            : Pangkalan::query()->findOrFail($pangkalan);

        $data = $this->muatData($this->tanggal($sampai));

        return $this->hitungIndeksSaran((int) $pangkalan->id_pangkalan, $data);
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
     * Memuat realisasi dan pengalihan untuk jendela terpanjang yang dipakai
     * (30 hari dan 3 bulan). Dua query ini menjadi sumber semua agregat per
     * pangkalan, sehingga tidak ada query di dalam loop pangkalan.
     *
     * @return array<string, mixed>
     */
    private function muatData(Carbon $sampai): array
    {
        $hari = max(1, (int) config('kuota.hari_rasio_ambil'));
        $bulan = max(1, (int) config('kuota.bulan_indeks'));
        $batasHarian = (int) config('kuota.batas_harian');
        $batasBulanan = (int) config('kuota.batas_bulanan');

        $mulai30 = $sampai->copy()->subDays($hari - 1)->startOfDay();
        $mulaiIndeks = $sampai->copy()->subMonthsNoOverflow($bulan - 1)->startOfMonth();
        $mulaiData = $mulai30->lessThan($mulaiIndeks) ? $mulai30->copy() : $mulaiIndeks->copy();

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
            ->whereDate('j.tanggal', '>=', $mulaiData->toDateString())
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
            ->whereDate('t.tanggal', '>=', $mulaiData->toDateString())
            ->whereDate('t.tanggal', '<=', $batasAkhir)
            ->select('t.id_pangkalan_tujuan', 't.jumlah_dialihkan', 't.tanggal')
            ->get();

        $per30 = [];
        $perIndeks = [];
        $harian30 = [];
        $sisaHarian = [];
        $tanggalKirim = [];
        $bulanan = [];

        foreach ($rows as $row) {
            $id = (int) $row->id_pangkalan;
            $tanggal = Carbon::parse($row->tanggal)->toDateString();
            $terkirim = (int) $row->terkirim;
            $bulanKey = substr($tanggal, 0, 7);

            $perIndeks[$id] = ($perIndeks[$id] ?? 0) + $terkirim;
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
            'mulaiIndeks' => $mulaiIndeks,
            'batasAwal30' => $batasAwal30,
            'batasAkhir' => $batasAkhir,
            'batasHarian' => $batasHarian,
            'batasBulanan' => $batasBulanan,
            'bulanJendela' => $bulanJendela,
            'per30' => $per30,
            'perIndeks' => $perIndeks,
            'harian30' => $harian30,
            'sisaHarian' => $sisaHarian,
            'tanggalKirim' => $tanggalKirim,
            'bulanan' => $bulanan,
            'totalIndeks' => array_sum($perIndeks),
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
            'indeks' => $pangkalan->indeks === null ? null : (float) $pangkalan->indeks,
            'indeks_saran' => $this->hitungIndeksSaran($id, $data),
            'status' => $status,
            'status_batas' => $status,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function hitungIndeksSaran(int $idPangkalan, array $data): ?float
    {
        $total = (float) ($data['totalIndeks'] ?? 0);
        if ($total <= 0) {
            return null;
        }

        return round(((int) ($data['perIndeks'][$idPangkalan] ?? 0)) / $total, 6);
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
