<?php

namespace App\Services\WhatsApp;

use App\Jobs\KirimNotifikasiWa;
use App\Models\JadwalRute;
use App\Models\NotifikasiWa;
use App\Models\Pengalihan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Membuat, mengirim ulang, dan membaca status notifikasi WhatsApp jadwal.
 *
 * Baris `notifikasi_wa` selalu dibuat di dalam transaksi. Job baru di-dispatch
 * setelah transaksi selesai, agar pesan tidak terkirim ketika penyimpanan
 * database dibatalkan (lihat docs/05-arsitektur.md).
 */
class NotifikasiWaService
{
    public function __construct(
        private AuditLogger $auditLogger,
        private PemicuAntreanWa $pemicuAntrean,
    ) {}

    /**
     * Buat notifikasi untuk jadwal yang belum punya notifikasi terkirim/menunggu.
     *
     * Bila kuota berubah setelah notifikasi terkirim, pangkalan itu ikut
     * dikirimi pesan baru. `$idArmada = null` berarti semua armada.
     *
     * @return array{jumlah: int, dilewati: int, peringatan: array<int, string>}
     */
    public function kirim(User $aktor, string $tanggal, ?int $idArmada = null): array
    {
        $tgl = Carbon::parse($tanggal)->toDateString();
        $dibuat = [];
        $dilewati = 0;
        $peringatan = [];

        DB::transaction(function () use ($aktor, $tgl, $idArmada, &$dibuat, &$dilewati, &$peringatan) {
            $query = JadwalRute::query()
                ->with([
                    'kuotaHarian.pangkalan',
                    'armada.supir',
                    'notifikasiWa' => static fn ($notif) => $notif->orderByDesc('id_notif'),
                ])
                ->whereDate('tanggal', $tgl);

            if ($idArmada !== null) {
                $query->where('id_armada', $idArmada);
            }

            // Kunci jadwal agar dua admin yang menekan tombol bersamaan tidak
            // membuat baris notifikasi ganda.
            $daftar = $query
                ->orderBy('id_armada')
                ->orderBy('urutan_kunjungan')
                ->lockForUpdate()
                ->get();

            foreach ($daftar as $jadwal) {
                /** @var NotifikasiWa|null $terakhir */
                $terakhir = $jadwal->notifikasiWa->first();

                if ($terakhir !== null && $terakhir->status_kirim === 'menunggu') {
                    $dilewati++;

                    continue;
                }

                if (
                    $terakhir !== null
                    && $terakhir->status_kirim === 'terkirim'
                    && ! $this->kuotaBerubahSetelah($jadwal, $terakhir)
                ) {
                    $dilewati++;

                    continue;
                }

                $pangkalan = $jadwal->kuotaHarian?->pangkalan;

                if ($pangkalan === null) {
                    $peringatan[] = 'Jadwal #'.$jadwal->id_jadwal.' tidak punya data pangkalan.';

                    continue;
                }

                $nomor = $this->nomor62((string) $pangkalan->no_wa);

                if ($nomor === '') {
                    $peringatan[] = 'Pangkalan '.$pangkalan->kode_pangkalan.
                        ' belum punya nomor WhatsApp sehingga dilewati.';

                    continue;
                }

                $notif = NotifikasiWa::create([
                    'id_pangkalan' => (int) $pangkalan->id_pangkalan,
                    'jenis_notif' => 'jadwal',
                    'pesan' => PesanTemplate::jadwalKirim($jadwal),
                    'status_kirim' => 'menunggu',
                    'waktu_kirim' => null,
                    'nomor_tujuan' => $nomor,
                    'id_jadwal' => (int) $jadwal->id_jadwal,
                    'id_pengalihan' => null,
                    'percobaan' => 0,
                    'id_pesan_gateway' => null,
                    'respons_gateway' => null,
                ]);

                $this->auditLogger->catat(
                    $aktor,
                    'notifikasi_wa',
                    (int) $notif->id_notif,
                    'tambah',
                    null,
                    $this->dataAudit($notif),
                    'Notifikasi WhatsApp jadwal dibuat.'
                );

                $dibuat[] = $notif;
            }
        });

        // Mode manual: baris tetap dibuat sebagai "menunggu" (artinya belum
        // dikirim), tetapi tidak ada job/gateway. Admin membuka wa.me dari
        // halaman antrian lalu menandai terkirim sendiri.
        if (! $this->modeManual()) {
            // Dispatch setelah commit, dengan jeda kumulatif: pesan pertama 2 detik,
            // pesan berikutnya ditambah 2-5 detik dari jadwal pesan sebelumnya.
            $waktuDasar = now();
            $jedaKumulatif = 2;

            foreach ($dibuat as $indeks => $notif) {
                if ($indeks > 0) {
                    $jedaKumulatif += random_int(2, 5);
                }

                KirimNotifikasiWa::dispatch((int) $notif->id_notif)
                    ->delay($waktuDasar->copy()->addSeconds($jedaKumulatif));
            }

            // Langsung jalankan worker agar status tidak tertahan di "menunggu"
            // ketika scheduler/cron belum berjalan. Notifikasi yang sudah menunggu
            // sebelumnya juga ikut diproses walau tidak ada baris baru.
            $tertunda = NotifikasiWa::query()
                ->where('status_kirim', 'menunggu')
                ->count();

            $this->picuAntrean(max(count($dibuat), $tertunda));
        }

        return [
            'jumlah' => count($dibuat),
            'dilewati' => $dilewati,
            'peringatan' => $peringatan,
        ];
    }

    /**
     * Kirim notifikasi untuk semua armada pada satu tanggal.
     *
     * @return array{jumlah: int, dilewati: int, peringatan: array<int, string>}
     */
    public function kirimSemua(User $aktor, string $tanggal): array
    {
        return $this->kirim($aktor, $tanggal, null);
    }

    /**
     * Buat notifikasi tambahan kuota untuk pangkalan penerima pengalihan.
     *
     * Baris dibuat di dalam transaksi pemanggil. Job baru di-dispatch setelah
     * transaksi commit agar pesan tidak terkirim bila penyimpanan dibatalkan.
     *
     * @throws InvalidArgumentException
     */
    public function kirimTambahanKuota(User $aktor, Pengalihan $pengalihan): NotifikasiWa
    {
        $notif = DB::transaction(function () use ($aktor, $pengalihan) {
            $pengalihan->loadMissing('pangkalanTujuan');

            $pangkalan = $pengalihan->pangkalanTujuan;
            if ($pangkalan === null) {
                throw new InvalidArgumentException('Pangkalan penerima pengalihan tidak ditemukan.');
            }

            $nomor = $this->nomor62((string) $pangkalan->no_wa);
            if ($nomor === '') {
                throw new InvalidArgumentException(
                    'Pangkalan '.$pangkalan->kode_pangkalan.' belum punya nomor WhatsApp.'
                );
            }

            $notif = NotifikasiWa::create([
                'id_pangkalan' => (int) $pangkalan->id_pangkalan,
                'jenis_notif' => 'tambahan_kuota',
                'pesan' => PesanTemplate::tambahanKuota($pengalihan),
                'status_kirim' => 'menunggu',
                'waktu_kirim' => null,
                'nomor_tujuan' => $nomor,
                'id_jadwal' => null,
                'id_pengalihan' => (int) $pengalihan->id_pengalihan,
                'percobaan' => 0,
                'id_pesan_gateway' => null,
                'respons_gateway' => null,
            ]);

            $this->auditLogger->catat(
                $aktor,
                'notifikasi_wa',
                (int) $notif->id_notif,
                'tambah',
                null,
                $this->dataAudit($notif),
                'Notifikasi WhatsApp tambahan kuota dibuat.'
            );

            return $notif;
        });

        if (! $this->modeManual()) {
            $this->dispatchSetelahCommit($notif);
            $this->picuAntrean(1);
        }

        return $notif;
    }

    /**
     * Apakah pengiriman memakai wa.me manual (tanpa gateway)?
     */
    public function modeManual(): bool
    {
        return (string) config('whatsapp.mode', 'manual') === 'manual';
    }

    /**
     * Data halaman Antrian WhatsApp untuk satu tanggal.
     *
     * Baris jadwal memakai notifikasi terakhir per jadwal (riwayat lama tidak
     * ditampilkan). Notifikasi tambahan kuota dari pengalihan tanggal itu ikut
     * ditampilkan pada bagian terpisah.
     *
     * @return array{
     *     perArmada: array<int, array{id_armada: int, nama_armada: string, supir: string|null, baris: array<int, array<string, mixed>>}>,
     *     tambahan: array<int, array<string, mixed>>,
     *     total: int,
     *     terkirim: int,
     *     belumDisiapkan: int
     * }
     */
    public function antrianTanggal(string $tanggal): array
    {
        $tgl = Carbon::parse($tanggal)->toDateString();

        $daftarJadwal = JadwalRute::query()
            ->with([
                'kuotaHarian.pangkalan',
                'armada.supir',
                'notifikasiWa' => static fn ($notif) => $notif->orderByDesc('id_notif'),
            ])
            ->whereDate('tanggal', $tgl)
            ->orderBy('id_armada')
            ->orderBy('urutan_kunjungan')
            ->get();

        $perArmada = [];
        $belumDisiapkan = 0;

        foreach ($daftarJadwal as $jadwal) {
            /** @var NotifikasiWa|null $notif */
            $notif = $jadwal->notifikasiWa->first();

            if ($notif === null) {
                $belumDisiapkan++;

                continue;
            }

            $armada = $jadwal->armada;
            $kunci = (int) ($armada?->id_armada ?? 0);

            $perArmada[$kunci] ??= [
                'id_armada' => $kunci,
                'nama_armada' => (string) ($armada?->nama_armada ?? 'Tanpa armada'),
                'supir' => $armada?->supir?->nama,
                'baris' => [],
            ];

            $kuota = $jadwal->kuotaHarian;
            $perArmada[$kunci]['baris'][] = $this->barisAntrian(
                $notif,
                (int) $jadwal->urutan_kunjungan,
                (int) ($kuota?->kuota_tabung ?? 0),
                $kuota?->pangkalan?->kode_pangkalan,
                $kuota?->pangkalan?->nama_pangkalan
            );
        }

        $tambahan = $this->antrianTambahan($tgl);

        $semua = collect($perArmada)->flatMap(static fn (array $grup) => $grup['baris'])
            ->concat($tambahan);

        return [
            'perArmada' => array_values($perArmada),
            'tambahan' => $tambahan,
            'total' => $semua->count(),
            'terkirim' => $semua
                ->filter(static fn (array $baris) => $baris['notif']->status_kirim === 'terkirim')
                ->count(),
            'belumDisiapkan' => $belumDisiapkan,
        ];
    }

    /**
     * Tandai satu notifikasi sebagai terkirim (pengiriman manual).
     *
     * Idempoten: baris yang sudah terkirim tidak diubah dan tidak diaudit ulang.
     */
    public function tandaiTerkirim(User $aktor, NotifikasiWa $notif): void
    {
        DB::transaction(function () use ($aktor, $notif) {
            /** @var NotifikasiWa $baris */
            $baris = NotifikasiWa::query()
                ->whereKey($notif->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($baris->status_kirim === 'terkirim') {
                return;
            }

            $lama = $this->dataAudit($baris);
            $baris->forceFill([
                'status_kirim' => 'terkirim',
                'waktu_kirim' => now(),
            ])->save();

            $this->auditLogger->catat(
                $aktor,
                'notifikasi_wa',
                (int) $baris->id_notif,
                'ubah',
                $lama,
                $this->dataAudit($baris),
                'Ditandai terkirim manual oleh admin.'
            );
        });
    }

    /**
     * Tandai semua notifikasi yang belum terkirim pada satu tanggal.
     *
     * @return int jumlah baris yang diubah
     */
    public function tandaiSemuaTerkirim(User $aktor, string $tanggal): int
    {
        $tgl = Carbon::parse($tanggal)->toDateString();
        $idJadwal = JadwalRute::query()->whereDate('tanggal', $tgl)->pluck('id_jadwal');

        // Hanya notifikasi terakhir per jadwal yang ditandai; riwayat lama dibiarkan.
        $notifJadwal = NotifikasiWa::query()
            ->whereIn('id_jadwal', $idJadwal)
            ->orderBy('id_notif')
            ->get()
            ->groupBy('id_jadwal')
            ->map(static fn ($grup) => $grup->last());

        $tambahan = NotifikasiWa::query()
            ->where('jenis_notif', 'tambahan_kuota')
            ->whereHas('pengalihan', static fn ($q) => $q->whereDate('tanggal', $tgl))
            ->orderBy('id_notif')
            ->get();

        $daftar = $notifJadwal->concat($tambahan)
            ->filter(static fn (NotifikasiWa $baris) => $baris->status_kirim !== 'terkirim');

        return DB::transaction(function () use ($aktor, $daftar) {
            $jumlah = 0;

            foreach ($daftar as $baris) {
                $this->tandaiTerkirim($aktor, $baris);
                $jumlah++;
            }

            return $jumlah;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function barisAntrian(
        NotifikasiWa $notif,
        int $urutan,
        int $kuota,
        ?string $kode,
        ?string $nama
    ): array {
        return [
            'notif' => $notif,
            'jenis' => (string) $notif->jenis_notif,
            'urutan' => $urutan,
            'kuota' => $kuota,
            'kode_pangkalan' => (string) ($kode ?? '-'),
            'nama_pangkalan' => (string) ($nama ?? '-'),
            'tautan' => $notif->tautanWhatsApp(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function antrianTambahan(string $tgl): array
    {
        return NotifikasiWa::query()
            ->with(['pengalihan.pangkalanTujuan'])
            ->where('jenis_notif', 'tambahan_kuota')
            ->whereHas('pengalihan', static fn ($q) => $q->whereDate('tanggal', $tgl))
            ->orderBy('id_notif')
            ->get()
            ->map(function (NotifikasiWa $notif): array {
                $pengalihan = $notif->pengalihan;
                $pangkalan = $pengalihan?->pangkalanTujuan;

                return $this->barisAntrian(
                    $notif,
                    0,
                    (int) ($pengalihan?->jumlah_dialihkan ?? 0),
                    $pangkalan?->kode_pangkalan,
                    $pangkalan?->nama_pangkalan
                );
            })
            ->all();
    }

    /**
     * Reset notifikasi gagal ke menunggu lalu dispatch ulang job yang sama.
     */
    public function kirimUlang(User $aktor, NotifikasiWa $notif): void
    {
        if ($this->modeManual()) {
            throw new InvalidArgumentException(
                'Mode WhatsApp manual: buka tautan WhatsApp lalu tekan Tandai terkirim.'
            );
        }

        DB::transaction(function () use ($aktor, $notif) {
            /** @var NotifikasiWa $baris */
            $baris = NotifikasiWa::query()
                ->whereKey($notif->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $baris->bisaKirimUlang()) {
                throw new InvalidArgumentException(
                    $baris->status_kirim === 'menunggu'
                        ? 'Notifikasi masih dalam antrean. Tunggu beberapa menit sebelum mengirim ulang.'
                        : 'Hanya notifikasi berstatus gagal atau menunggu terlalu lama yang bisa dikirim ulang.'
                );
            }

            $lama = $this->dataAudit($baris);

            // Baris `menunggu` yang basi dibiarkan berstatus menunggu; yang
            // penting percobaannya direset dan job diantrekan ulang.
            $baris->forceFill([
                'status_kirim' => 'menunggu',
                'waktu_kirim' => null,
                'percobaan' => 0,
                'id_pesan_gateway' => null,
                'respons_gateway' => null,
            ])->save();

            $this->auditLogger->catat(
                $aktor,
                'notifikasi_wa',
                (int) $baris->id_notif,
                'ubah',
                $lama,
                $this->dataAudit($baris),
                'Kirim ulang notifikasi WhatsApp.'
            );
        });

        KirimNotifikasiWa::dispatch((int) $notif->id_notif)
            ->delay(now()->addSeconds(2));

        $this->picuAntrean(1);
    }

    /**
     * Jalankan worker di latar belakang setelah notifikasi masuk antrean.
     *
     * Dipanggil setelah commit; bila masih di dalam transaksi, tunggu commit
     * dulu agar worker tidak mengambil job yang penyimpanannya dibatalkan.
     */
    private function picuAntrean(int $jumlahNotif): void
    {
        // Minimal satu: tombol kirim tetap memproses antrean lama yang tertahan.
        $jumlah = max(1, $jumlahNotif);

        // Beri waktu untuk jeda antar-pesan (2-5 detik per notifikasi).
        $detik = min(PemicuAntreanWa::DETIK_MAKSIMAL, 30 + ($jumlah * 6));
        $jalan = fn (): bool => $this->pemicuAntrean->jalankan($detik);

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($jalan);

            return;
        }

        $jalan();
    }

    /**
     * Status notifikasi untuk polling halaman jadwal.
     *
     * @return array<int, array<string, mixed>>
     */
    public function statusTanggal(string $tanggal, ?int $idArmada = null): array
    {
        $tgl = Carbon::parse($tanggal)->toDateString();

        $query = JadwalRute::query()
            ->with([
                'kuotaHarian.pangkalan',
                'notifikasiWa' => static fn ($notif) => $notif->orderByDesc('id_notif'),
            ])
            ->whereDate('tanggal', $tgl);

        if ($idArmada !== null) {
            $query->where('id_armada', $idArmada);
        }

        return $query
            ->orderBy('id_armada')
            ->orderBy('urutan_kunjungan')
            ->get()
            ->map(function (JadwalRute $jadwal) {
                /** @var NotifikasiWa|null $notif */
                $notif = $jadwal->notifikasiWa->first();

                return [
                    'id_jadwal' => (int) $jadwal->id_jadwal,
                    'kode_pangkalan' => (string) ($jadwal->kuotaHarian?->pangkalan?->kode_pangkalan ?? ''),
                    'id_notif' => $notif === null ? null : (int) $notif->id_notif,
                    'status_kirim' => $notif?->status_kirim,
                    'waktu_kirim' => $notif?->waktu_kirim?->toIso8601String(),
                    'percobaan' => $notif === null ? 0 : (int) $notif->percobaan,
                    'kuota_berubah' => $this->kuotaBerubahSetelah($jadwal, $notif),
                    'bisa_kirim_ulang' => $notif?->bisaKirimUlang() ?? false,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Apakah kuota berubah setelah notifikasi terakhir berstatus terkirim?
     */
    public function kuotaBerubahSetelah(JadwalRute $jadwal, ?NotifikasiWa $notif): bool
    {
        if ($notif === null || $notif->status_kirim !== 'terkirim' || $notif->waktu_kirim === null) {
            return false;
        }

        $kuota = $jadwal->kuotaHarian;

        if ($kuota === null || $kuota->updated_at === null) {
            return false;
        }

        return $kuota->updated_at->gt($notif->waktu_kirim);
    }

    /**
     * Normalisasi nomor ke format 62xxxxxxxxxx.
     */
    public function nomor62(string $nomor): string
    {
        $digit = preg_replace('/\D+/', '', $nomor) ?? '';

        if ($digit === '') {
            return '';
        }

        if (str_starts_with($digit, '0')) {
            $digit = '62'.substr($digit, 1);
        } elseif (! str_starts_with($digit, '62')) {
            $digit = '62'.$digit;
        }

        return mb_substr($digit, 0, 20);
    }

    /**
     * Dispatch job segera bila tidak ada transaksi, atau setelah commit bila ada.
     */
    private function dispatchSetelahCommit(NotifikasiWa $notif): void
    {
        $kirim = static function () use ($notif): void {
            KirimNotifikasiWa::dispatch((int) $notif->id_notif)
                ->delay(now()->addSeconds(2));
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($kirim);

            return;
        }

        $kirim();
    }

    /**
     * Data audit ringkas tanpa isi pesan dan tanpa token.
     *
     * @return array<string, mixed>
     */
    private function dataAudit(NotifikasiWa $notif): array
    {
        return [
            'id_pangkalan' => (int) $notif->id_pangkalan,
            'jenis_notif' => (string) $notif->jenis_notif,
            'id_jadwal' => $notif->id_jadwal === null ? null : (int) $notif->id_jadwal,
            'id_pengalihan' => $notif->id_pengalihan === null ? null : (int) $notif->id_pengalihan,
            'status_kirim' => (string) $notif->status_kirim,
            'nomor_tujuan' => (string) $notif->nomor_tujuan,
            'percobaan' => (int) $notif->percobaan,
        ];
    }
}
