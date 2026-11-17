<?php

namespace App\Services\Jadwal;

use App\Models\Armada;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Penjadwalan rute harian (US-05, docs/07-antarmuka.md bagian 06).
 *
 * Satu kuota_harian hanya boleh memiliki satu jadwal_rute. Urutan kunjungan
 * selalu 1..N untuk satu armada pada satu tanggal.
 */
class JadwalRuteService
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Tanggal yang sudah memiliki kuota harian, terbaru lebih dulu.
     *
     * @return Collection<int, string>
     */
    public function tanggalTersedia(): Collection
    {
        return KuotaHarian::query()
            ->selectRaw('DATE(tanggal) as tanggal')
            ->distinct()
            ->orderByDesc('tanggal')
            ->pluck('tanggal')
            ->map(static fn ($tanggal) => Carbon::parse((string) $tanggal)->toDateString())
            ->unique()
            ->values();
    }

    /**
     * Rute satu armada pada satu tanggal, sudah berurutan.
     *
     * @return Collection<int, JadwalRute>
     */
    public function rute(string $tanggal, int $idArmada): Collection
    {
        return JadwalRute::query()
            ->with([
                'kuotaHarian.pangkalan',
                'realisasi',
                'notifikasiWa' => static fn ($query) => $query->orderByDesc('id_notif'),
            ])
            ->where('id_armada', $idArmada)
            ->whereDate('tanggal', $tanggal)
            ->orderBy('urutan_kunjungan')
            ->get();
    }

    /**
     * Kuota > 0 pada tanggal tersebut yang belum masuk rute mana pun.
     * Bila $area diisi, hanya kuota milik pangkalan di area itu yang tampil.
     *
     * @return Collection<int, KuotaHarian>
     */
    public function kuotaTersedia(string $tanggal, ?string $area = null): Collection
    {
        return KuotaHarian::query()
            ->with('pangkalan')
            ->whereDate('tanggal', $tanggal)
            ->where('kuota_tabung', '>', 0)
            ->whereDoesntHave('jadwalRute')
            ->when(
                $area !== null && $area !== '',
                static fn ($query) => $query->whereHas(
                    'pangkalan',
                    static fn ($pangkalan) => $pangkalan->where('area', $area)
                )
            )
            ->orderBy('id_pangkalan')
            ->get();
    }

    /**
     * Simpan urutan rute + kuota tambahan dalam satu transaksi.
     *
     * @param  array<int, int|string>|null  $kuotaTerurut  null = pertahankan urutan lama
     * @param  array<int, int|string>  $kuotaTambah
     * @return array{tambah: int, ubah: int, jumlah: int}
     */
    public function simpan(
        User $aktor,
        string $tanggal,
        int $idArmada,
        ?array $kuotaTerurut = null,
        array $kuotaTambah = []
    ): array {
        $tgl = Carbon::parse($tanggal)->toDateString();

        return DB::transaction(function () use ($aktor, $tgl, $idArmada, $kuotaTerurut, $kuotaTambah) {
            // Kunci armada sebagai mutex agar dua admin tidak menyusun rute
            // armada yang sama secara bersamaan.
            $armada = Armada::query()
                ->whereKey($idArmada)
                ->lockForUpdate()
                ->first();

            if ($armada === null) {
                throw new InvalidArgumentException('Armada yang dipilih tidak ditemukan.');
            }

            if ($armada->status !== 'aktif') {
                throw new InvalidArgumentException('Armada yang dipilih sedang nonaktif.');
            }

            $ruteLama = JadwalRute::query()
                ->where('id_armada', $idArmada)
                ->whereDate('tanggal', $tgl)
                ->orderBy('urutan_kunjungan')
                ->lockForUpdate()
                ->get()
                ->keyBy('id_kuota');

            $idRuteLama = $ruteLama
                ->keys()
                ->map(static fn ($id) => (int) $id)
                ->values()
                ->all();

            // `kuota` boleh berisi urutan lengkap (lama + baru). Bila tidak
            // dikirim, pertahankan urutan lama; penghapusan rute belum menjadi
            // bagian US-05 sehingga kuota lama tidak boleh hilang diam-diam.
            $diminta = $this->normalisasiId($kuotaTerurut ?? []);
            if ($diminta === [] && $idRuteLama !== []) {
                $diminta = $idRuteLama;
            }

            $tambah = $this->normalisasiId($kuotaTambah);

            if (array_intersect($diminta, $tambah) !== []) {
                throw new InvalidArgumentException('Kuota tidak boleh muncul dua kali dalam rute.');
            }

            if (array_diff($idRuteLama, $diminta) !== []) {
                throw new InvalidArgumentException(
                    'Daftar kuota pada rute tidak lengkap. Muat ulang halaman lalu coba lagi.'
                );
            }

            $semua = array_merge($diminta, $tambah);

            if ($semua === []) {
                throw new InvalidArgumentException('Pilih minimal satu kuota untuk dijadwalkan.');
            }

            $petaKuota = KuotaHarian::query()
                ->with('pangkalan')
                ->whereIn('id_kuota', $semua)
                ->lockForUpdate()
                ->get()
                ->keyBy('id_kuota');

            $this->validasiKuotaBaru(
                array_values(array_diff($semua, $idRuteLama)),
                $petaKuota,
                $tgl
            );

            $this->validasiAreaArmada($armada, $semua, $petaKuota);

            // Data lama harus diambil sebelum urutan sementara dipasang.
            $dataLama = $ruteLama
                ->mapWithKeys(fn (JadwalRute $jadwal) => [
                    (int) $jadwal->id_kuota => $this->dataJadwal($jadwal),
                ])
                ->all();

            // Pindahkan dulu ke urutan sementara agar pertukaran (mis. 1 <-> 2)
            // tidak menabrak unique(id_armada, tanggal, urutan_kunjungan).
            $sementara = 60000;
            foreach ($ruteLama as $jadwal) {
                $jadwal->forceFill(['urutan_kunjungan' => $sementara++])->save();
            }

            $ringkasan = ['tambah' => 0, 'ubah' => 0, 'jumlah' => count($semua)];

            foreach ($semua as $indeks => $idKuota) {
                $urutanBaru = $indeks + 1;
                $jadwal = $ruteLama->get($idKuota);

                if ($jadwal !== null) {
                    $lama = $dataLama[(int) $idKuota];

                    $jadwal->forceFill(['urutan_kunjungan' => $urutanBaru])->save();

                    if ((int) $lama['urutan_kunjungan'] !== $urutanBaru) {
                        $ringkasan['ubah']++;
                        $this->auditLogger->catat(
                            $aktor,
                            'jadwal_rute',
                            (int) $jadwal->id_jadwal,
                            'ubah',
                            $lama,
                            $this->dataJadwal($jadwal),
                            'Urutan kunjungan rute diubah.'
                        );
                    }

                    continue;
                }

                $kuota = $petaKuota->get($idKuota);
                $baru = JadwalRute::create([
                    'id_armada' => $idArmada,
                    'id_kuota' => (int) $idKuota,
                    'tanggal' => $tgl,
                    'urutan_kunjungan' => $urutanBaru,
                ]);

                $ringkasan['tambah']++;
                $this->auditLogger->catat(
                    $aktor,
                    'jadwal_rute',
                    (int) $baru->id_jadwal,
                    'tambah',
                    null,
                    $this->dataJadwal($baru),
                    'Kuota '.$kuota->pangkalan->kode_pangkalan.
                        ' ditambahkan ke rute '.$armada->nama_armada.'.'
                );
            }

            return $ringkasan;
        });
    }

    /**
     * Hapus satu jadwal lalu rapikan urutan sisa rute menjadi 1..N.
     *
     * Jadwal yang sudah punya realisasi atau notifikasi WhatsApp berstatus
     * `terkirim` tidak boleh dihapus.
     *
     * @return array{dihapus: int, dirapikan: int}
     */
    public function hapus(User $aktor, int $idJadwal): array
    {
        return DB::transaction(function () use ($aktor, $idJadwal) {
            $jadwal = JadwalRute::query()
                ->with('kuotaHarian.pangkalan')
                ->whereKey($idJadwal)
                ->lockForUpdate()
                ->first();

            if ($jadwal === null) {
                throw new InvalidArgumentException('Jadwal yang dipilih tidak ditemukan.');
            }

            $kode = $jadwal->kuotaHarian?->pangkalan?->kode_pangkalan
                ?? ('#'.$jadwal->id_kuota);

            if ($jadwal->realisasi()->lockForUpdate()->first() !== null) {
                throw new InvalidArgumentException(
                    'Jadwal '.$kode.' sudah punya realisasi sehingga tidak boleh dihapus.'
                );
            }

            $notifikasi = $jadwal->notifikasiWa()->lockForUpdate()->get();

            if ($notifikasi->contains(
                static fn ($notif) => $notif->status_kirim === 'terkirim'
            )) {
                throw new InvalidArgumentException(
                    'Jadwal '.$kode.' sudah mengirim WhatsApp sehingga tidak boleh dihapus.'
                );
            }

            $idArmada = (int) $jadwal->id_armada;
            $tanggal = $jadwal->tanggal->toDateString();

            // Kunci sisa rute sebelum menghapus agar urutan baru tidak bentrok
            // dengan penyimpanan lain pada armada/tanggal yang sama.
            $sisa = JadwalRute::query()
                ->where('id_armada', $idArmada)
                ->whereDate('tanggal', $tanggal)
                ->where('id_jadwal', '!=', $idJadwal)
                ->orderBy('urutan_kunjungan')
                ->lockForUpdate()
                ->get();

            $dataLama = $this->dataJadwal($jadwal);

            // notifikasi_wa memakai FK restrict; hapus dulu notifikasi yang
            // belum terkirim agar jadwal bisa dihapus.
            $jadwal->notifikasiWa()->delete();
            $jadwal->delete();

            $this->auditLogger->catat(
                $aktor,
                'jadwal_rute',
                $idJadwal,
                'hapus',
                $dataLama,
                null,
                'Jadwal dihapus dari rute; kuota kembali tersedia.'
            );

            $urutan = 1;
            $dirapikan = 0;

            foreach ($sisa as $baris) {
                if ((int) $baris->urutan_kunjungan !== $urutan) {
                    $lama = $this->dataJadwal($baris);
                    $baris->forceFill(['urutan_kunjungan' => $urutan])->save();
                    $dirapikan++;

                    $this->auditLogger->catat(
                        $aktor,
                        'jadwal_rute',
                        (int) $baris->id_jadwal,
                        'ubah',
                        $lama,
                        $this->dataJadwal($baris),
                        'Urutan disesuaikan setelah jadwal dihapus.'
                    );
                }

                $urutan++;
            }

            return ['dihapus' => 1, 'dirapikan' => $dirapikan];
        });
    }

    /**
     * Armada dengan area layanan hanya boleh mengangkut kuota pangkalan di area itu.
     * Armada tanpa area tetap boleh melayani semua area (perilaku lama).
     *
     * @param  array<int, int>  $idKuota
     * @param  Collection<int, KuotaHarian>  $petaKuota
     */
    private function validasiAreaArmada(Armada $armada, array $idKuota, Collection $petaKuota): void
    {
        $areaArmada = $armada->area;

        if ($areaArmada === null || $areaArmada === '') {
            return;
        }

        foreach ($idKuota as $id) {
            /** @var KuotaHarian|null $kuota */
            $kuota = $petaKuota->get($id);

            if ($kuota === null || $kuota->pangkalan === null) {
                continue;
            }

            $areaPangkalan = (string) $kuota->pangkalan->area;

            if ($areaPangkalan !== (string) $areaArmada) {
                throw new InvalidArgumentException(sprintf(
                    '%s berada di %s, sedangkan %s melayani %s.',
                    $kuota->pangkalan->kode_pangkalan,
                    $areaPangkalan === '' ? 'area tanpa nama' : $areaPangkalan,
                    $armada->nama_armada,
                    $areaArmada
                ));
            }
        }
    }

    /**
     * @param  array<int, int>  $tambah
     * @param  Collection<int, KuotaHarian>  $petaKuota
     */
    private function validasiKuotaBaru(array $tambah, Collection $petaKuota, string $tanggal): void
    {
        foreach ($tambah as $idKuota) {
            /** @var KuotaHarian|null $kuota */
            $kuota = $petaKuota->get($idKuota);

            if ($kuota === null) {
                throw new InvalidArgumentException('Kuota yang dipilih tidak ditemukan.');
            }

            if ($kuota->tanggal->toDateString() !== $tanggal) {
                throw new InvalidArgumentException(
                    'Kuota '.$kuota->pangkalan->kode_pangkalan.
                    ' bukan untuk tanggal yang sedang dijadwalkan.'
                );
            }

            if ((int) $kuota->kuota_tabung <= 0) {
                throw new InvalidArgumentException(
                    'Kuota 0 tidak bisa dijadwalkan (pangkalan '.
                    $kuota->pangkalan->kode_pangkalan.').'
                );
            }

            $sudahDijadwalkan = JadwalRute::query()
                ->where('id_kuota', $idKuota)
                ->lockForUpdate()
                ->exists();

            if ($sudahDijadwalkan) {
                throw new InvalidArgumentException(
                    'Kuota pangkalan '.$kuota->pangkalan->kode_pangkalan.
                    ' sudah masuk rute lain. Satu kuota hanya boleh punya satu jadwal.'
                );
            }
        }
    }

    /**
     * @param  array<int, int|string>  $nilai
     * @return array<int, int>
     */
    private function normalisasiId(array $nilai): array
    {
        $hasil = [];

        foreach ($nilai as $id) {
            $angka = (int) $id;

            if ($angka > 0 && ! in_array($angka, $hasil, true)) {
                $hasil[] = $angka;
            }
        }

        return $hasil;
    }

    /**
     * @return array{id_armada: int, id_kuota: int, tanggal: string, urutan_kunjungan: int}
     */
    private function dataJadwal(JadwalRute $jadwal): array
    {
        return [
            'id_armada' => (int) $jadwal->id_armada,
            'id_kuota' => (int) $jadwal->id_kuota,
            'tanggal' => $jadwal->tanggal->format('Y-m-d'),
            'urutan_kunjungan' => (int) $jadwal->urutan_kunjungan,
        ];
    }
}
