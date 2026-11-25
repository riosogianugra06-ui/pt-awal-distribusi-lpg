<?php

namespace App\Services\SuratAlokasi;

use App\Models\KuotaHarian;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Kuota\FrekuensiService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Logika bisnis Surat Alokasi (US-03, docs/03-aturan-bisnis.md bagian 4).
 *
 * Semua operasi yang mengubah data penting dibungkus DB::transaction() dan
 * dicatat ke audit log berantai (docs/06-keamanan.md bagian 3).
 */
class SuratAlokasiService
{
    /** @var array{berubah:int, dihitung:int, dilewati:string|null, pesan:string}|null */
    private ?array $hasilFrekuensi = null;

    public function __construct(
        private AuditLogger $auditLogger,
        private FrekuensiService $frekuensiService,
    ) {}

    /**
     * Ringkasan perhitungan frekuensi otomatis dari pemanggilan simpan() terakhir.
     *
     * @return array{berubah:int, dihitung:int, dilewati:string|null, pesan:string}|null
     */
    public function hasilFrekuensiTerakhir(): ?array
    {
        return $this->hasilFrekuensi;
    }

    /**
     * Simpan header SA + seluruh baris sa_harian dalam satu transaksi.
     *
     * @param array<string, mixed> $data hasil StoreSuratAlokasiRequest::validated()
     */
    public function simpan(User $actor, array $data): SuratAlokasi
    {
        return DB::transaction(function () use ($actor, $data) {
            $sa = SuratAlokasi::create([
                'nomor_sa' => $data['nomor_sa'],
                'jenis_sa' => $data['jenis_sa'],
                'periode_awal' => $data['periode_awal'],
                'periode_akhir' => $data['periode_akhir'],
                'total_alokasi' => (int) $data['total_alokasi'],
                'tanggal_terima' => $data['tanggal_terima'],
                'id_user' => $actor->id_user,
                'status' => 'aktif',
            ]);

            $baris = $this->susunBaris($data['tanggal'], $data['jumlah'], $data['keterangan'] ?? []);
            $sa->saHarian()->createMany($baris);

            $this->auditLogger->catat(
                $actor,
                'surat_alokasi',
                $sa->id_sa,
                'tambah',
                null,
                [
                    'nomor_sa' => $sa->nomor_sa,
                    'jenis_sa' => $sa->jenis_sa,
                    'periode_awal' => $sa->periode_awal->format('Y-m-d'),
                    'periode_akhir' => $sa->periode_akhir->format('Y-m-d'),
                    'total_alokasi' => (int) $sa->total_alokasi,
                    'tanggal_terima' => $sa->tanggal_terima->format('Y-m-d'),
                    'status' => $sa->status,
                    'sa_harian' => $baris,
                ],
                null
            );

            // Frekuensi kirim dihitung ulang setiap SA baru disimpan, dari SA basis
            // (SA terakhir yang sudah selesai). Satu transaksi dengan penyimpanan SA.
            $hasil = $this->frekuensiService->terapkan($sa, $actor);
            $this->hasilFrekuensi = [
                'berubah' => $hasil['berubah'],
                'dihitung' => $hasil['dihitung'],
                'dilewati' => $hasil['dilewati'],
                'pesan' => $hasil['pesan'],
            ];

            return $sa;
        });
    }

    /**
     * Ubah jumlah tabung pada satu tanggal SA.
     *
     * Aturan (docs/03-aturan-bisnis.md bagian 4):
     * - alasan wajib diisi;
     * - total_alokasi ikut berubah sebesar selisihnya;
     * - jumlah baru tidak boleh lebih kecil dari total kuota yang sudah dibagi
     *   pada tanggal tersebut (supaya pembagian yang ada tidak menjadi tidak sah).
     *
     * @throws InvalidArgumentException bila aturan bisnis dilanggar
     */
    public function ubahJumlah(User $actor, SaHarian $saHarian, int $jumlahBaru, string $alasan): SaHarian
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw new InvalidArgumentException('Alasan wajib diisi saat mengubah jumlah SA.');
        }
        if ($jumlahBaru < 0) {
            throw new InvalidArgumentException('Jumlah tabung tidak boleh kurang dari 0.');
        }
        if ($jumlahBaru > $this->maksHarian()) {
            throw new InvalidArgumentException(
                'Jumlah per tanggal maksimal '.number_format($this->maksHarian(), 0, ',', '.').' tabung.'
            );
        }

        return DB::transaction(function () use ($actor, $saHarian, $jumlahBaru, $alasan) {
            // Kunci baris agar dua admin tidak mengubah bersamaan.
            $baris = SaHarian::query()->whereKey($saHarian->getKey())->lockForUpdate()->firstOrFail();
            $sa = SuratAlokasi::query()->whereKey($baris->id_sa)->lockForUpdate()->firstOrFail();

            $jumlahLama = (int) $baris->jumlah_tabung;
            $totalLama = (int) $sa->total_alokasi;

            // Kuota yang sudah dibagi ke pangkalan pada tanggal ini tidak boleh dilampaui.
            $terbagi = (int) KuotaHarian::query()
                ->where('id_sa_harian', $baris->id_sa_harian)
                ->sum('kuota_tabung');

            if ($jumlahBaru < $terbagi) {
                throw new InvalidArgumentException(
                    'Jumlah tidak boleh lebih kecil dari kuota yang sudah dibagi pada tanggal ini ('.
                    number_format($terbagi, 0, ',', '.').' tabung).'
                );
            }

            $totalBaru = $totalLama + ($jumlahBaru - $jumlahLama);
            if ($totalBaru < 0) {
                throw new InvalidArgumentException('Total alokasi SA tidak boleh kurang dari 0.');
            }

            $baris->jumlah_tabung = $jumlahBaru;
            $baris->save();

            $sa->total_alokasi = $totalBaru;
            $sa->save();

            $this->auditLogger->catat(
                $actor,
                'sa_harian',
                $baris->id_sa_harian,
                'ubah',
                [
                    'tanggal' => $baris->tanggal->format('Y-m-d'),
                    'jumlah_tabung' => $jumlahLama,
                    'total_alokasi' => $totalLama,
                ],
                [
                    'tanggal' => $baris->tanggal->format('Y-m-d'),
                    'jumlah_tabung' => $jumlahBaru,
                    'total_alokasi' => $totalBaru,
                ],
                $alasan
            );

            return $baris;
        });
    }

    /**
     * Batas atas jumlah tabung per tanggal (docs/03-aturan-bisnis.md bagian 1).
     */
    private function maksHarian(): int
    {
        return (int) config('kuota.maks_sa_harian', 20000);
    }

    /**
     * Gabungkan array tanggal[], jumlah[], dan keterangan[] menjadi baris sa_harian terurut.
     *
     * @param array<int, mixed> $tanggal
     * @param array<int, mixed> $jumlah
     * @param array<int, mixed> $keterangan
     * @return array<int, array{tanggal: string, jumlah_tabung: int, keterangan: string|null}>
     */
    private function susunBaris(array $tanggal, array $jumlah, array $keterangan = []): array
    {
        $tanggal = array_values($tanggal);
        $jumlah = array_values($jumlah);
        $keterangan = array_values($keterangan);

        $baris = [];
        foreach ($tanggal as $i => $tgl) {
            $catatan = isset($keterangan[$i]) ? trim((string) $keterangan[$i]) : '';
            $baris[] = [
                'tanggal' => Carbon::createFromFormat('Y-m-d', (string) $tgl)->format('Y-m-d'),
                'jumlah_tabung' => (int) ($jumlah[$i] ?? 0),
                'keterangan' => $catatan === '' ? null : $catatan,
            ];
        }

        usort($baris, static fn (array $a, array $b) => strcmp($a['tanggal'], $b['tanggal']));

        return $baris;
    }
}
