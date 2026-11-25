<?php

namespace App\Services\Kuota;

use App\Models\Pangkalan;
use App\Models\SuratAlokasi;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Frekuensi kirim otomatis (docs/03-aturan-bisnis.md bagian 2b).
 *
 * Setiap kali SA baru disimpan, frekuensi kirim tiap pangkalan dihitung ulang dari
 * SA basis, yaitu satu dokumen SA terakhir yang periodenya sudah selesai dan berakhir
 * sebelum SA baru dimulai.
 *
 *   hari kirim = jumlah tanggal berbeda pada SA basis dengan realisasi tabung_terkirim > 0
 *   hari kerja = jumlah hari Senin–Sabtu pada periode SA basis
 *   frekuensi  = hari kirim                              bila hari kerja ≤ 7
 *              = round(hari kirim × 6 ÷ hari kerja)      bila hari kerja > 7
 *   dibulatkan ke terdekat (0,5 ke atas), lalu dijepit 1–7.
 *
 * Nilai lama dipertahankan bila: tidak ada SA basis, hari kerja SA basis < 3,
 * pangkalan tidak punya kiriman, atau realisasi pangkalan pada SA basis belum lengkap.
 */
class FrekuensiService
{
    public const HARI_KERJA_SEMINGGU = 6;

    public const HARI_KERJA_MINIMAL = 3;

    public const FREKUENSI_MIN = 1;

    public const FREKUENSI_MAKS = 7;

    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Rumus frekuensi dari hari kirim dan hari kerja SA basis (tanpa pembulatan float).
     */
    public static function hitungFrekuensi(int $hariKirim, int $hariKerja): int
    {
        if ($hariKerja <= 7) {
            $nilai = $hariKirim;
        } else {
            // round half up untuk bilangan positif: ⌊(2·k·6 + h) ÷ (2·h)⌋
            $nilai = intdiv(2 * $hariKirim * self::HARI_KERJA_SEMINGGU + $hariKerja, 2 * $hariKerja);
        }

        return max(self::FREKUENSI_MIN, min(self::FREKUENSI_MAKS, $nilai));
    }

    /**
     * SA basis untuk SA baru: dokumen SA terakhir yang periode_akhir-nya sebelum
     * periode_awal SA baru dan sudah lewat (≤ hari ini).
     */
    public function saBasis(SuratAlokasi $saBaru): ?SuratAlokasi
    {
        $hariIni = now()->toDateString();
        $awalBaru = Carbon::parse($saBaru->periode_awal)->toDateString();

        return SuratAlokasi::query()
            ->whereKeyNot($saBaru->getKey())
            ->whereDate('periode_akhir', '<', $awalBaru)
            ->whereDate('periode_akhir', '<=', $hariIni)
            ->orderByDesc('periode_akhir')
            ->orderByDesc('id_sa')
            ->first();
    }

    /** Jumlah hari Senin–Sabtu pada periode SA. */
    public function hariKerja(SuratAlokasi $sa): int
    {
        $tanggal = Carbon::parse($sa->periode_awal)->startOfDay();
        $akhir = Carbon::parse($sa->periode_akhir)->startOfDay();
        $jumlah = 0;

        while ($tanggal->lte($akhir)) {
            if (! $tanggal->isSunday()) {
                $jumlah++;
            }
            $tanggal = $tanggal->addDay();
        }

        return $jumlah;
    }

    /**
     * Rencana perubahan frekuensi tanpa menyimpan apa pun (dipakai juga oleh command dry-run).
     *
     * @return array{
     *     basis: SuratAlokasi|null,
     *     hari_kerja: int,
     *     dilewati: string|null,
     *     baris: list<array{id_pangkalan:int, kode:string, hari_kirim:int, lama:int, baru:int, keterangan:string}>
     * }
     */
    public function rencana(SuratAlokasi $saBaru): array
    {
        $basis = $this->saBasis($saBaru);

        if ($basis === null) {
            return ['basis' => null, 'hari_kerja' => 0, 'dilewati' => 'Belum ada SA basis yang sudah selesai sebelum SA ini.', 'baris' => []];
        }

        $hariKerja = $this->hariKerja($basis);

        if ($hariKerja < self::HARI_KERJA_MINIMAL) {
            return [
                'basis' => $basis,
                'hari_kerja' => $hariKerja,
                'dilewati' => 'SA basis '.$basis->nomor_sa.' hanya '.$hariKerja.' hari kerja (minimal '.self::HARI_KERJA_MINIMAL.').',
                'baris' => [],
            ];
        }

        // Semua jadwal pada SA basis per pangkalan, beserta status realisasinya.
        $jadwal = DB::table('jadwal_rute as j')
            ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
            ->join('sa_harian as s', 's.id_sa_harian', '=', 'k.id_sa_harian')
            ->leftJoin('realisasi as r', 'r.id_jadwal', '=', 'j.id_jadwal')
            ->where('s.id_sa', $basis->id_sa)
            ->where('k.kuota_tabung', '>', 0)
            ->get(['k.id_pangkalan', 'j.tanggal', 'r.id_realisasi', 'r.tabung_terkirim'])
            ->groupBy('id_pangkalan');

        $pangkalan = Pangkalan::query()
            ->whereIn('id_pangkalan', $jadwal->keys()->all())
            ->orderBy('kode_pangkalan')
            ->get(['id_pangkalan', 'kode_pangkalan', 'frekuensi_kirim']);

        $baris = [];

        foreach ($pangkalan as $p) {
            $daftar = $jadwal->get($p->id_pangkalan);
            $lama = (int) $p->frekuensi_kirim;

            $belumLengkap = $daftar->contains(static fn ($j): bool => $j->id_realisasi === null);
            $hariKirim = $daftar
                ->filter(static fn ($j): bool => $j->id_realisasi !== null && (int) $j->tabung_terkirim > 0)
                ->map(static fn ($j): string => substr((string) $j->tanggal, 0, 10))
                ->unique()
                ->count();

            if ($belumLengkap) {
                $baru = $lama;
                $keterangan = 'Dilewati: realisasi belum lengkap';
            } elseif ($hariKirim === 0) {
                $baru = $lama;
                $keterangan = 'Dilewati: tidak ada kiriman';
            } else {
                $baru = self::hitungFrekuensi($hariKirim, $hariKerja);
                $keterangan = $baru === $lama ? 'Tetap' : 'Berubah';
            }

            $baris[] = [
                'id_pangkalan' => (int) $p->id_pangkalan,
                'kode' => (string) $p->kode_pangkalan,
                'hari_kirim' => $hariKirim,
                'lama' => $lama,
                'baru' => $baru,
                'keterangan' => $keterangan,
            ];
        }

        return ['basis' => $basis, 'hari_kerja' => $hariKerja, 'dilewati' => null, 'baris' => $baris];
    }

    /**
     * Hitung dan simpan frekuensi baru. Audit hanya untuk pangkalan yang berubah.
     * Dipanggil di dalam transaksi SuratAlokasiService::simpan().
     *
     * @return array{berubah:int, dihitung:int, dilewati:string|null, basis:SuratAlokasi|null, pesan:string}
     */
    public function terapkan(SuratAlokasi $saBaru, User $aktor): array
    {
        $rencana = $this->rencana($saBaru);
        $basis = $rencana['basis'];

        if ($rencana['dilewati'] !== null) {
            return [
                'berubah' => 0,
                'dihitung' => 0,
                'dilewati' => $rencana['dilewati'],
                'basis' => $basis,
                'pesan' => 'Frekuensi kirim tidak dihitung ulang: '.$rencana['dilewati'],
            ];
        }

        $alasan = 'Frekuensi otomatis dari SA '.$this->labelPeriode($basis);
        $berubah = 0;

        foreach ($rencana['baris'] as $baris) {
            if ($baris['baru'] === $baris['lama']) {
                continue;
            }

            Pangkalan::query()
                ->whereKey($baris['id_pangkalan'])
                ->update(['frekuensi_kirim' => $baris['baru']]);

            $this->auditLogger->catat(
                $aktor,
                'pangkalan',
                $baris['id_pangkalan'],
                'ubah',
                ['frekuensi_kirim' => $baris['lama']],
                ['frekuensi_kirim' => $baris['baru']],
                $alasan
            );

            $berubah++;
        }

        return [
            'berubah' => $berubah,
            'dihitung' => count($rencana['baris']),
            'dilewati' => null,
            'basis' => $basis,
            'pesan' => 'Frekuensi kirim dihitung dari SA '.$basis->nomor_sa.': '.$berubah.' pangkalan berubah.',
        ];
    }

    /** Contoh: "26–31/10 (2026)", "29/09–03/10 (2026)", "29/12/2025–03/01/2026". */
    public function labelPeriode(SuratAlokasi $sa): string
    {
        $awal = Carbon::parse($sa->periode_awal);
        $akhir = Carbon::parse($sa->periode_akhir);

        if ($awal->year !== $akhir->year) {
            return $awal->format('d/m/Y').'–'.$akhir->format('d/m/Y');
        }

        if ($awal->month === $akhir->month) {
            return $awal->format('d').'–'.$akhir->format('d/m').' ('.$akhir->format('Y').')';
        }

        return $awal->format('d/m').'–'.$akhir->format('d/m').' ('.$akhir->format('Y').')';
    }
}
