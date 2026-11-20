<?php

namespace App\Services\Ringkasan;

use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\Pangkalan;
use App\Services\Kpi\RekapBulananService;
use App\Services\Realisasi\PengalihanService;
use App\Services\WhatsApp\NotifikasiWaService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data halaman "Ringkasan Hari Ini" (admin).
 *
 * Status lima langkah kerja dihitung dari data tanggal hari ini memakai
 * service yang sudah ada, sehingga angka halaman ini sama dengan halaman
 * Jadwal Rute, Realisasi & Pengalihan, dan Rekap Bulanan.
 */
class RingkasanHariIniService
{
    public const SELESAI = 'selesai';

    public const SEKARANG = 'sekarang';

    public const MENUNGGU = 'menunggu';

    public const INFO = 'info';

    /** Jumlah hari ke belakang yang diperiksa untuk "Perlu perhatian". */
    private const HARI_KE_BELAKANG = 7;

    /** Jumlah hari ke depan yang diperiksa untuk SA berikutnya. */
    private const HARI_KE_DEPAN = 7;

    private const MAKS_PERHATIAN = 5;

    public function __construct(
        private NotifikasiWaService $notifikasi,
        private PengalihanService $pengalihan,
        private RekapBulananService $rekap,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function hariIni(?CarbonInterface $tanggal = null): array
    {
        $hari = Carbon::parse($tanggal ?? now())->startOfDay();
        $tgl = $hari->toDateString();

        $sa = DB::table('sa_harian')
            ->whereDate('tanggal', $tgl)
            ->selectRaw('COALESCE(SUM(jumlah_tabung), 0) as total, COUNT(DISTINCT id_sa) as dokumen')
            ->first();
        $totalSa = (int) ($sa->total ?? 0);

        $kuota = DB::table('kuota_harian')
            ->whereDate('tanggal', $tgl)
            ->selectRaw('COALESCE(SUM(kuota_tabung), 0) as total')
            ->selectRaw('SUM(CASE WHEN kuota_tabung > 0 THEN 1 ELSE 0 END) as pangkalan')
            ->first();
        $totalKuota = (int) ($kuota->total ?? 0);
        $jumlahPangkalan = (int) ($kuota->pangkalan ?? 0);

        $belumTerjadwal = KuotaHarian::query()
            ->whereDate('tanggal', $tgl)
            ->where('kuota_tabung', '>', 0)
            ->whereDoesntHave('jadwalRute')
            ->count();

        $statusWa = collect($this->notifikasi->statusTanggal($tgl));
        $jumlahJadwal = $statusWa->count();
        $waTerkirim = $statusWa
            ->filter(static fn (array $baris): bool => $baris['status_kirim'] === 'terkirim' && ! $baris['kuota_berubah'])
            ->count();
        $waGagal = $statusWa->filter(static fn (array $baris): bool => $baris['status_kirim'] === 'gagal');

        $sudahRealisasi = JadwalRute::query()
            ->whereDate('tanggal', $tgl)
            ->whereHas('realisasi')
            ->count();

        $sisaHariIni = $this->pengalihan->daftarSisa($tgl)
            ->filter(static fn (array $baris): bool => $baris['sisa_tersedia'] > 0);

        $saKeDepan = DB::table('sa_harian')
            ->whereDate('tanggal', '>', $tgl)
            ->whereDate('tanggal', '<=', $hari->copy()->addDays(self::HARI_KE_DEPAN)->toDateString())
            ->exists();

        $daftarBulan = $this->rekap->daftarBulan();
        $bulanIni = $daftarBulan->firstWhere('bulan', $hari->format('Y-m'));
        $bulanLalu = $daftarBulan->firstWhere('bulan', $hari->copy()->subMonthNoOverflow()->format('Y-m'));

        $langkah = $this->langkah(
            hari: $hari,
            totalSa: $totalSa,
            totalKuota: $totalKuota,
            jumlahPangkalan: $jumlahPangkalan,
            belumTerjadwal: $belumTerjadwal,
            jumlahJadwal: $jumlahJadwal,
            waTerkirim: $waTerkirim,
            waGagal: $waGagal->count(),
            sudahRealisasi: $sudahRealisasi,
            sisaHariIni: $sisaHariIni,
            saKeDepan: $saKeDepan,
            bulanLalu: $bulanLalu,
        );

        return [
            'tanggal' => $hari,
            'sa_hari_ini' => $totalSa,
            'dokumen_sa' => (int) ($sa->dokumen ?? 0),
            'jumlah_pangkalan' => $jumlahPangkalan,
            'hari_kirim' => $totalSa > 0,
            'langkah' => $langkah,
            'perhatian' => $this->perhatian($hari, $waGagal, $saKeDepan),
            'bulan_ini' => $bulanIni,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $sisaHariIni
     * @param  array<string, mixed>|null  $bulanLalu
     * @return list<array<string, mixed>>
     */
    private function langkah(
        Carbon $hari,
        int $totalSa,
        int $totalKuota,
        int $jumlahPangkalan,
        int $belumTerjadwal,
        int $jumlahJadwal,
        int $waTerkirim,
        int $waGagal,
        int $sudahRealisasi,
        Collection $sisaHariIni,
        bool $saKeDepan,
        ?array $bulanLalu,
    ): array {
        $tgl = $hari->toDateString();
        $angka = static fn (int $nilai): string => number_format($nilai, 0, ',', '.');

        $langkah = [
            [
                'nomor' => 1,
                'judul' => 'Input SA',
                'url' => route('admin.sa.index'),
            ],
            [
                'nomor' => 2,
                'judul' => 'Pembagian Kuota',
                'url' => route('admin.pembagian.index'),
            ],
            [
                'nomor' => 3,
                'judul' => 'Jadwal Rute',
                'url' => route('admin.jadwal.index', ['tanggal' => $tgl]),
            ],
            [
                'nomor' => 4,
                'judul' => 'Realisasi & Pengalihan',
                'url' => route('admin.pengalihan.index', ['tanggal' => $tgl]),
            ],
            [
                'nomor' => 5,
                'judul' => 'Kinerja & Prediksi',
                'url' => route('kpi.index'),
            ],
        ];

        $namaBulanLalu = $hari->copy()->subMonthNoOverflow()->locale('id')->translatedFormat('M');
        $rasioLalu = $bulanLalu['rasio_ambil_persen'] ?? null;
        $langkah[4] += [
            'status' => self::INFO,
            'keterangan' => 'Pantau kinerja, indeks, dan prediksi pangkalan.',
            'angka' => $rasioLalu === null ? '—' : number_format((float) $rasioLalu, 1, ',', '.').'%',
            'satuan' => 'rasio ambil '.$namaBulanLalu,
            'pill' => null,
        ];

        if ($totalSa === 0) {
            $langkah[0] += $saKeDepan
                ? [
                    'status' => self::INFO,
                    'keterangan' => 'Hari ini tidak ada SA. SA hari kirim berikutnya sudah masuk.',
                    'angka' => '0',
                    'satuan' => 'tabung hari ini',
                    'pill' => ['kelas' => 'abu', 'teks' => 'Bukan hari kirim'],
                ]
                : [
                    'status' => self::SEKARANG,
                    'keterangan' => 'Belum ada SA untuk '.self::HARI_KE_DEPAN.' hari ke depan.',
                    'angka' => '0',
                    'satuan' => 'tabung hari ini',
                    'pill' => ['kelas' => 'warn', 'teks' => 'SA belum masuk'],
                ];

            foreach ([1, 2, 3] as $i) {
                $langkah[$i] += [
                    'status' => self::MENUNGGU,
                    'keterangan' => 'Tidak ada jadwal hari ini.',
                    'angka' => '—',
                    'satuan' => '',
                    'pill' => ['kelas' => 'abu', 'teks' => 'Tidak ada jadwal'],
                ];
            }

            return $langkah;
        }

        $selesai = [
            true,
            $totalKuota === $totalSa,
            $jumlahJadwal > 0 && $belumTerjadwal === 0 && $waTerkirim === $jumlahJadwal,
            $jumlahJadwal > 0 && $sudahRealisasi === $jumlahJadwal && $sisaHariIni->isEmpty(),
        ];

        $sekarang = null;
        foreach ($selesai as $i => $sudah) {
            if (! $sudah) {
                $sekarang = $i;
                break;
            }
        }

        $status = static function (int $i) use ($selesai, $sekarang): string {
            if ($selesai[$i]) {
                return self::SELESAI;
            }

            return $i === $sekarang ? self::SEKARANG : self::MENUNGGU;
        };

        $pillSelesai = ['kelas' => 'ok', 'teks' => 'Selesai'];
        $pillBelum = ['kelas' => 'abu', 'teks' => 'Belum mulai'];

        // 1. Input SA
        $langkah[0] += [
            'status' => self::SELESAI,
            'keterangan' => 'SA untuk hari ini sudah dimasukkan.',
            'angka' => $angka($totalSa),
            'satuan' => 'tabung hari ini',
            'pill' => $pillSelesai,
        ];

        // 2. Pembagian kuota
        $sisaBagi = $totalSa - $totalKuota;
        $langkah[1] += [
            'status' => $status(1),
            'keterangan' => $selesai[1]
                ? 'Kuota sudah dibagi ke '.$angka($jumlahPangkalan).' pangkalan.'
                : 'Usulan RBR belum disimpan untuk seluruh SA.',
            'angka' => $angka($totalKuota),
            'satuan' => '/ '.$angka($totalSa).' terbagi',
            'pill' => $selesai[1]
                ? $pillSelesai
                : ['kelas' => 'warn', 'teks' => $sisaBagi > 0 ? $angka($sisaBagi).' belum terbagi' : 'Melebihi SA'],
        ];

        // 3. Jadwal rute dan notifikasi WA
        if ($selesai[2]) {
            $pill3 = $pillSelesai;
            $ket3 = 'Rute sudah diatur dan semua WA terkirim.';
        } elseif ($jumlahJadwal === 0 || $belumTerjadwal > 0) {
            $pill3 = $status(2) === self::SEKARANG
                ? ['kelas' => 'warn', 'teks' => $angka($belumTerjadwal).' belum terjadwal']
                : $pillBelum;
            $ket3 = 'Sebagian kuota belum masuk rute armada.';
        } else {
            $belumWa = $jumlahJadwal - $waTerkirim;
            $pill3 = $status(2) === self::SEKARANG
                ? ['kelas' => $waGagal > 0 ? 'bad' : 'warn', 'teks' => $angka($belumWa).' belum terkirim']
                : $pillBelum;
            $ket3 = 'Rute sudah diatur, WA belum terkirim semua.';
        }

        $langkah[2] += [
            'status' => $status(2),
            'keterangan' => $ket3,
            'angka' => $angka($waTerkirim),
            'satuan' => '/ '.$angka($jumlahJadwal).' WA terkirim',
            'pill' => $pill3,
        ];

        // 4. Realisasi dan pengalihan
        if ($selesai[3]) {
            $pill4 = $pillSelesai;
            $ket4 = 'Semua realisasi masuk dan sisa sudah dialihkan.';
        } elseif ($sudahRealisasi < $jumlahJadwal || $jumlahJadwal === 0) {
            $pill4 = $status(3) === self::SEKARANG
                ? ['kelas' => 'warn', 'teks' => $angka($jumlahJadwal - $sudahRealisasi).' belum dikonfirmasi']
                : $pillBelum;
            $ket4 = 'Menunggu konfirmasi supir.';
        } else {
            $pill4 = [
                'kelas' => 'warn',
                'teks' => $angka((int) $sisaHariIni->sum('sisa_tersedia')).' tabung belum dialihkan',
            ];
            $ket4 = 'Sisa kuota hari ini harus dialihkan.';
        }

        $langkah[3] += [
            'status' => $status(3),
            'keterangan' => $ket4,
            'angka' => $angka($sudahRealisasi),
            'satuan' => '/ '.$angka($jumlahJadwal).' dikonfirmasi',
            'pill' => $pill4,
        ];

        return $langkah;
    }

    /**
     * Hal yang perlu ditindaklanjuti, urut merah → kuning → hijau.
     *
     * @param  Collection<int, array<string, mixed>>  $waGagal
     * @return list<array{warna: string, judul: string, keterangan: string, url: string, tautan: string}>
     */
    private function perhatian(Carbon $hari, Collection $waGagal, bool $saKeDepan): array
    {
        $tgl = $hari->toDateString();
        $angka = static fn (int $nilai): string => number_format($nilai, 0, ',', '.');
        $tanggalPendek = static fn (string $tanggal): string => Carbon::parse($tanggal)->locale('id')->translatedFormat('j M');
        $daftar = [];

        if ($waGagal->isNotEmpty()) {
            $area = Pangkalan::query()
                ->whereIn('kode_pangkalan', $waGagal->pluck('kode_pangkalan')->filter()->all())
                ->distinct()
                ->orderBy('area')
                ->pluck('area')
                ->implode(', ');

            $daftar[] = [
                'warna' => 'merah',
                'judul' => $angka($waGagal->count()).' notifikasi WA gagal terkirim',
                'keterangan' => 'Jadwal '.$tanggalPendek($tgl).($area !== '' ? ' · '.$area : ''),
                'url' => route('admin.jadwal.index', ['tanggal' => $tgl]),
                'tautan' => 'Kirim ulang',
            ];
        }

        $dari = $hari->copy()->subDays(self::HARI_KE_BELAKANG)->toDateString();
        $tanggalJadwal = DB::table('jadwal_rute')
            ->whereDate('tanggal', '>=', $dari)
            ->whereDate('tanggal', '<', $tgl)
            ->distinct()
            ->orderByDesc('tanggal')
            ->pluck('tanggal')
            ->map(static fn ($nilai): string => Carbon::parse((string) $nilai)->toDateString())
            ->unique()
            ->values();

        foreach ($tanggalJadwal as $tanggal) {
            $sisa = $this->pengalihan->daftarSisa($tanggal)
                ->filter(static fn (array $baris): bool => $baris['sisa_tersedia'] > 0)
                ->values();

            if ($sisa->isEmpty()) {
                continue;
            }

            $contoh = $sisa->take(2)
                ->map(static fn (array $baris): string => $baris['pangkalan']->kode_pangkalan.' sisa '.$angka($baris['sisa_tersedia']).' tabung')
                ->implode(' · ');
            if ($sisa->count() > 2) {
                $contoh .= ' · dan '.($sisa->count() - 2).' lainnya';
            }

            $daftar[] = [
                'warna' => 'kuning',
                'judul' => $angka($sisa->count()).' realisasi '.$tanggalPendek($tanggal).' belum dialihkan',
                'keterangan' => $contoh,
                'url' => route('admin.pengalihan.index', ['tanggal' => $tanggal]),
                'tautan' => 'Alihkan',
            ];
        }

        $belumKonfirmasi = JadwalRute::query()
            ->whereDate('tanggal', '>=', $dari)
            ->whereDate('tanggal', '<', $tgl)
            ->whereDoesntHave('realisasi')
            ->get(['tanggal'])
            ->groupBy(static fn (JadwalRute $jadwal): string => $jadwal->tanggal->toDateString())
            ->sortKeysDesc();

        foreach ($belumKonfirmasi as $tanggal => $baris) {
            $daftar[] = [
                'warna' => 'kuning',
                'judul' => $angka($baris->count()).' jadwal '.$tanggalPendek((string) $tanggal).' belum dikonfirmasi',
                'keterangan' => 'Realisasi dari supir belum masuk.',
                'url' => route('admin.realisasi.index', ['tanggal' => (string) $tanggal]),
                'tautan' => 'Buka',
            ];
        }

        if (! $saKeDepan) {
            $sampai = $hari->copy()->addDays(self::HARI_KE_DEPAN);
            $daftar[] = [
                'warna' => 'hijau',
                'judul' => 'SA untuk '.self::HARI_KE_DEPAN.' hari ke depan belum masuk',
                'keterangan' => 'Periode '.$tanggalPendek($hari->copy()->addDay()->toDateString()).'–'.$sampai->locale('id')->translatedFormat('j M Y'),
                'url' => route('admin.sa.create'),
                'tautan' => 'Input SA',
            ];
        }

        return array_slice($daftar, 0, self::MAKS_PERHATIAN);
    }
}
