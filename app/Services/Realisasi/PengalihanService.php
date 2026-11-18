<?php

namespace App\Services\Realisasi;

use App\Models\Pangkalan;
use App\Models\Pengalihan;
use App\Models\Realisasi;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Kuota\BatasPangkalanService;
use App\Services\WhatsApp\NotifikasiWaService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pengalihan sisa kuota (R8-R9, docs/03-aturan-bisnis.md bagian 6).
 *
 * Sisa tersedia selalu dihitung dari sisa_kuota realisasi dikurangi seluruh
 * pengalihan yang sudah dibuat dari realisasi itu. Pemeriksaan batas penerima
 * memakai BatasPangkalanService dan diulang di dalam transaksi.
 */
class PengalihanService
{
    public function __construct(
        private BatasPangkalanService $batas,
        private AuditLogger $auditLogger,
        private NotifikasiWaService $notifikasi,
    ) {}

    /**
     * Sisa yang masih dapat dialihkan dari satu realisasi.
     */
    public function sisaTersedia(Realisasi $realisasi): int
    {
        $sudah = (int) $realisasi->pengalihan()->sum('jumlah_dialihkan');

        return max(0, (int) $realisasi->sisa_kuota - $sudah);
    }

    /**
     * Pangkalan aktif yang dapat menjadi penerima pengalihan.
     *
     * @return Collection<int, Pangkalan>
     */
    public function pilihanPenerima(): Collection
    {
        return Pangkalan::query()
            ->where('status', 'aktif')
            ->orderBy('area')
            ->orderBy('kode_pangkalan')
            ->get();
    }

    /**
     * Daftar realisasi pada satu tanggal beserta sisa yang masih tersedia.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function daftarSisa(string $tanggal): Collection
    {
        $tgl = Carbon::parse($tanggal)->toDateString();

        return Realisasi::query()
            ->with([
                'jadwalRute.kuotaHarian.pangkalan',
                'jadwalRute.armada.supir',
                'pengalihan',
            ])
            ->whereHas('jadwalRute', static fn ($query) => $query->whereDate('tanggal', $tgl))
            ->get()
            ->map(function (Realisasi $realisasi) {
                $pangkalan = $realisasi->jadwalRute?->kuotaHarian?->pangkalan;
                $sudahDialihkan = (int) $realisasi->pengalihan->sum('jumlah_dialihkan');

                return [
                    'realisasi' => $realisasi,
                    'pangkalan' => $pangkalan,
                    'kuota' => (int) ($realisasi->jadwalRute?->kuotaHarian?->kuota_tabung ?? 0),
                    'terkirim' => (int) $realisasi->tabung_terkirim,
                    'sisa_kuota' => (int) $realisasi->sisa_kuota,
                    'sudah_dialihkan' => $sudahDialihkan,
                    'sisa_tersedia' => max(0, (int) $realisasi->sisa_kuota - $sudahDialihkan),
                ];
            })
            ->filter(static fn (array $baris) => $baris['pangkalan'] !== null)
            ->sortBy(static fn (array $baris) => (string) $baris['pangkalan']->kode_pangkalan)
            ->values();
    }

    /**
     * Riwayat pengalihan pada satu tanggal, terbaru lebih dulu.
     *
     * @return Collection<int, Pengalihan>
     */
    public function daftarPengalihan(string $tanggal): Collection
    {
        $tgl = Carbon::parse($tanggal)->toDateString();

        return Pengalihan::query()
            ->with([
                'realisasi.jadwalRute.kuotaHarian.pangkalan',
                'pangkalanTujuan',
                'notifikasiWa' => static fn ($query) => $query->orderByDesc('id_notif'),
            ])
            ->whereDate('tanggal', $tgl)
            ->orderByDesc('id_pengalihan')
            ->get();
    }

    /**
     * Cek batas harian dan bulanan penerima untuk sejumlah pengalihan.
     *
     * @return array<string, mixed>
     */
    public function cekBatas(Pangkalan $asal, Pangkalan $tujuan, string $tanggal, int $jumlah): array
    {
        $tgl = Carbon::parse($tanggal)->toDateString();
        $batasHarian = (int) config('kuota.batas_harian');
        $batasBulanan = (int) config('kuota.batas_bulanan');

        $harian = $this->batas->rincianHarian((int) $tujuan->id_pangkalan, $tgl);
        $totalHarian = $harian['sebelum'] + $jumlah;

        // M = seluruh kuota bulan berjalan (termasuk tanggal ini) + pengalihan
        // masuk bulan itu. totalBulanBerjalan() belum memasukkan kuota tanggal
        // ini, jadi kuota hari itu ditambahkan terpisah.
        $bulanSebelum = $this->batas->totalBulanBerjalan((int) $tujuan->id_pangkalan, $tgl)
            + $this->batas->kuotaHarian((int) $tujuan->id_pangkalan, $tgl);
        $totalBulan = $bulanSebelum + $jumlah;

        $amanHarian = $jumlah >= 1 && $totalHarian <= $batasHarian;
        $amanBulanan = $jumlah >= 1 && $totalBulan <= $batasBulanan;
        $besar = (bool) $tujuan->pangkalan_besar;
        $melampaui = ! $amanHarian || ! $amanBulanan;

        $teksHarian = 'Batas harian penerima '.($amanHarian ? 'aman' : 'terlampaui').
            ': '.$this->angka($harian['sebelum']).' + '.$this->angka($jumlah).
            ' = '.$this->angka($totalHarian).' '.($amanHarian ? 'dari' : 'melebihi').
            ' '.$this->angka($batasHarian);

        $teksBulanan = 'Batas bulanan penerima '.($amanBulanan ? 'aman' : 'terlampaui').
            ': '.$this->angka($bulanSebelum).' + '.$this->angka($jumlah).
            ' = '.$this->angka($totalBulan).' '.($amanBulanan ? 'dari' : 'melebihi').
            ' '.$this->angka($batasBulanan);

        if ((int) $asal->id_pangkalan === (int) $tujuan->id_pangkalan) {
            $label = 'Penerima tidak boleh sama dengan pangkalan asal.';
            $aman = false;
        } elseif ($jumlah < 1) {
            $label = 'Jumlah pengalihan minimal 1 tabung.';
            $aman = false;
        } elseif ($besar) {
            $aman = true;
            $label = $melampaui
                ? 'Pangkalan besar: melampaui batas standar (tidak dibatasi).'
                : 'Pangkalan besar: dikecualikan dari batas standar harian dan bulanan.';
        } else {
            $aman = $amanHarian && $amanBulanan;
            $label = match (true) {
                ! $amanHarian && ! $amanBulanan => 'Melampaui batas harian dan bulanan penerima.',
                ! $amanHarian => 'Melampaui batas harian penerima.',
                ! $amanBulanan => 'Melampaui batas bulanan penerima.',
                default => 'Batas harian dan bulanan penerima aman.',
            };
        }

        return [
            'aman' => $aman,
            'melampaui' => $melampaui,
            'pangkalan_besar' => $besar,
            'label' => $label,
            'pesan' => $label,
            'jumlah' => $jumlah,
            'harian' => [
                'kuota' => $harian['kuota'],
                'pengalihan_masuk' => $harian['pengalihan_masuk'],
                'sebelum' => $harian['sebelum'],
                'total' => $totalHarian,
                'batas' => $batasHarian,
                'aman' => $amanHarian,
                'melampaui' => ! $amanHarian,
                'teks' => $teksHarian,
            ],
            'bulanan' => [
                'sebelum' => $bulanSebelum,
                'total' => $totalBulan,
                'batas' => $batasBulanan,
                'aman' => $amanBulanan,
                'melampaui' => ! $amanBulanan,
                'teks' => $teksBulanan,
            ],
            'teks' => [$teksHarian, $teksBulanan],
        ];
    }

    /**
     * Simpan pengalihan, audit log, dan notifikasi WhatsApp.
     *
     * @throws InvalidArgumentException
     */
    public function simpan(
        User $admin,
        Realisasi $realisasi,
        Pangkalan $tujuan,
        int $jumlah,
        ?string $keterangan = null
    ): Pengalihan {
        return DB::transaction(function () use ($admin, $realisasi, $tujuan, $jumlah, $keterangan) {
            /** @var Realisasi $terkunci */
            $terkunci = Realisasi::query()
                ->whereKey($realisasi->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $terkunci->loadMissing(['jadwalRute.kuotaHarian.pangkalan', 'pengalihan']);

            $asal = $terkunci->jadwalRute?->kuotaHarian?->pangkalan;
            if ($asal === null) {
                throw new InvalidArgumentException('Pangkalan asal realisasi tidak ditemukan.');
            }

            /** @var Pangkalan $tujuanTerkunci */
            $tujuanTerkunci = Pangkalan::query()
                ->whereKey($tujuan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($tujuanTerkunci->status !== 'aktif') {
                throw new InvalidArgumentException('Pangkalan penerima harus berstatus aktif.');
            }

            if ((int) $tujuanTerkunci->id_pangkalan === (int) $asal->id_pangkalan) {
                throw new InvalidArgumentException('Penerima tidak boleh sama dengan pangkalan asal.');
            }

            if ($jumlah < 1) {
                throw new InvalidArgumentException('Jumlah pengalihan minimal 1 tabung.');
            }

            $sisa = $this->sisaTersedia($terkunci);
            if ($jumlah > $sisa) {
                throw new InvalidArgumentException(
                    'Jumlah pengalihan melebihi sisa yang tersedia ('.$sisa.' tabung).'
                );
            }

            $tanggal = $terkunci->jadwalRute->tanggal->toDateString();
            $cek = $this->cekBatas($asal, $tujuanTerkunci, $tanggal, $jumlah);

            if (! $cek['aman']) {
                throw new InvalidArgumentException($cek['label']);
            }

            $keterangan = is_string($keterangan) ? trim($keterangan) : '';
            $keterangan = $keterangan === '' ? null : $keterangan;

            $pengalihan = Pengalihan::create([
                'id_realisasi' => (int) $terkunci->id_realisasi,
                'id_pangkalan_tujuan' => (int) $tujuanTerkunci->id_pangkalan,
                'jumlah_dialihkan' => $jumlah,
                'tanggal' => $tanggal,
                'keterangan' => $keterangan,
                'id_user' => (int) $admin->id_user,
            ]);

            $alasan = $keterangan ?? 'Pengalihan sisa kuota';
            if ($cek['pangkalan_besar'] && $cek['melampaui']) {
                $alasan .= ' (pangkalan besar melampaui batas standar)';
            }

            $dataBaru = [
                'id_realisasi' => (int) $terkunci->id_realisasi,
                'id_pangkalan_tujuan' => (int) $tujuanTerkunci->id_pangkalan,
                'jumlah_dialihkan' => $jumlah,
                'tanggal' => $tanggal,
                'keterangan' => $keterangan,
                'id_user' => (int) $admin->id_user,
                'pangkalan_besar' => (bool) $tujuanTerkunci->pangkalan_besar,
                'melampaui_batas_standar' => (bool) ($cek['pangkalan_besar'] && $cek['melampaui']),
            ];

            $this->auditLogger->catat(
                $admin,
                'pengalihan',
                (int) $pengalihan->id_pengalihan,
                'tambah',
                null,
                $dataBaru,
                $alasan
            );

            // Baris notifikasi dibuat dalam transaksi yang sama; job baru
            // di-dispatch setelah commit oleh NotifikasiWaService.
            $this->notifikasi->kirimTambahanKuota($admin, $pengalihan);

            return $pengalihan;
        });
    }

    private function angka(int $nilai): string
    {
        return number_format($nilai, 0, ',', '.');
    }
}
