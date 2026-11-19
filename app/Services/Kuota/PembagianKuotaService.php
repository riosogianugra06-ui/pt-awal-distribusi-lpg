<?php

namespace App\Services\Kuota;

use App\Models\KuotaHarian;
use App\Models\Pangkalan;
use App\Models\SaHarian;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Jadwal\JadwalRuteService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Logika bisnis Pembagian Kuota (US-04, docs/03-aturan-bisnis.md bagian 3).
 *
 * `pratinjau()` hanya membaca dan menghitung. `simpan()` selalu menghitung
 * ulang memakai KuotaRuleEngine yang sama, memvalidasi R6 dan alasan, lalu
 * menulis kuota_harian + audit log dalam satu transaksi.
 */
class PembagianKuotaService
{
    public function __construct(
        private KuotaRuleEngine $engine,
        private BatasPangkalanService $batas,
        private AuditLogger $auditLogger,
        private JadwalRuteService $jadwalRute,
        private IndeksBulananService $indeksBulanan,
    ) {}

    /**
     * Susun data tabel + ringkasan untuk halaman atau endpoint pratinjau.
     *
     * @param  array<int, int|string>  $idDicentang
     * @param  array<int|string, int|string|null>  $usulanManual
     */
    public function pratinjau(
        SaHarian $saHarian,
        array $idDicentang,
        array $usulanManual = [],
        ?string $alasan = null
    ): PratinjauPembagian {
        $saHarian->loadMissing('suratAlokasi');

        $dicentang = $this->normalisasiId($idDicentang);
        $manual = $this->normalisasiUsulan($usulanManual);
        $eksisting = $this->kuotaEksisting($saHarian);
        $daftar = $this->daftarPangkalan($eksisting);

        $mingguan = $this->mingguan($saHarian);
        $petaIndeks = $this->indeksBulanan->petaIndeks($daftar, $saHarian->tanggal);
        $hasil = null;
        $petaBaris = [];

        if ($dicentang !== []) {
            $hasil = $this->engine->hitungKuota($saHarian, $dicentang, $manual);
            foreach ($hasil->baris as $baris) {
                $petaBaris[$baris->id_pangkalan] = $baris;
            }
        }

        $jumlahSa = (int) $saHarian->jumlah_tabung;
        $jumlahManual = 0;
        $barisTampil = [];

        foreach ($daftar as $pangkalan) {
            $id = (int) $pangkalan->id_pangkalan;
            $kuotaLama = $eksisting->get($id);
            $dicentangBaris = in_array($id, $dicentang, true);
            $terkunci = $this->terkunci($kuotaLama);

            $jatah = $this->engine->jatahMingguan(
                $petaIndeks[$id] ?? null,
                $mingguan
            );
            $usulanAuto = $this->engine->usulanAwal($jatah, (int) $pangkalan->frekuensi_kirim);

            $barisEngine = $petaBaris[$id] ?? null;

            if ($barisEngine !== null) {
                $usulan = $barisEngine->usulan;
                $kuota = $barisEngine->kuota;
                $status = $barisEngine->status;
                $terpotong = $barisEngine->terpotong;
            } else {
                $usulan = null;
                $kuota = 0;
                $status = 'tidak_dicentang';
                $terpotong = 0;
            }

            $nilaiManual = $manual[$id] ?? null;
            $isManual = $dicentangBaris
                && ! $terkunci
                && $nilaiManual !== null
                && $nilaiManual !== $usulanAuto;

            if ($isManual) {
                $jumlahManual++;
            }

            $sisaBulanan = null;
            if ($status === 'dipotong_bulanan') {
                $sisaBulanan = max(
                    0,
                    (int) config('kuota.batas_bulanan', 2900)
                    - $this->batas->totalBulanBerjalan($id, $saHarian->tanggal)
                );
            }

            $barisTampil[] = [
                'id_pangkalan' => $id,
                'kode_pangkalan' => (string) $pangkalan->kode_pangkalan,
                'nama_pangkalan' => (string) $pangkalan->nama_pangkalan,
                'area' => (string) $pangkalan->area,
                'indeks' => $petaIndeks[$id] ?? null,
                'frekuensi_kirim' => (int) $pangkalan->frekuensi_kirim,
                'pangkalan_besar' => (bool) $pangkalan->pangkalan_besar,
                'jatah' => $jatah,
                'usulan_auto' => $usulanAuto,
                'usulan' => $usulan,
                'kuota' => $kuota,
                'status' => $status,
                'terpotong' => $terpotong,
                'sisa_bulanan' => $sisaBulanan,
                'dicentang' => $dicentangBaris,
                'manual' => $isManual,
                'terkunci' => $terkunci,
                'ada_jadwal' => $kuotaLama?->jadwalRute !== null,
                'ada_kuota' => $kuotaLama !== null,
                'kuota_lama' => $kuotaLama === null ? null : (int) $kuotaLama->kuota_tabung,
            ];
        }

        $totalKuota = $hasil?->total ?? 0;
        $totalTerpotong = $hasil?->terpotong ?? 0;
        $belumTerbagi = $jumlahSa - $totalKuota;
        $perluAlasan = $jumlahManual > 0 && trim((string) $alasan) === '';
        $bolehSimpan = ($hasil?->bolehSimpan ?? false) && ! $perluAlasan;

        return new PratinjauPembagian(
            $saHarian,
            $jumlahSa,
            $mingguan,
            $daftar->where('status', 'aktif')->count(),
            count($petaBaris),
            $barisTampil,
            $totalKuota,
            $totalTerpotong,
            $belumTerbagi,
            $bolehSimpan,
            $jumlahManual,
            $perluAlasan,
        );
    }

    /**
     * Hitung ulang di server lalu simpan seluruh perubahan dalam satu transaksi.
     *
     * @param  array<string, mixed>  $data  hasil PembagianKuotaRequest::validated()
     * @return array{
     *     tambah: int,
     *     ubah: int,
     *     hapus: int,
     *     jumlah: int,
     *     total: int,
     *     belum: int,
     *     rute_tambah: int,
     *     rute_hapus: int,
     *     belum_terjadwal: array<int, array<string, mixed>>,
     *     peringatan: array<int, string>
     * }
     *
     * @throws InvalidArgumentException bila aturan bisnis dilanggar
     */
    public function simpan(User $actor, SaHarian $saHarian, array $data): array
    {
        $dicentang = $this->normalisasiId($data['dicentang'] ?? []);
        $manual = $this->normalisasiUsulan($data['usulan'] ?? []);
        $alasan = trim((string) ($data['alasan'] ?? ''));

        if ($dicentang === []) {
            throw new InvalidArgumentException('Pilih minimal satu pangkalan.');
        }

        return DB::transaction(function () use ($actor, $saHarian, $dicentang, $manual, $alasan) {
            /** @var SaHarian $sa */
            $sa = SaHarian::query()
                ->with('suratAlokasi')
                ->whereKey($saHarian->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $sa->jumlah_tabung === 0) {
                throw new InvalidArgumentException(
                    'SA tanggal ini bernilai 0 (hari libur), tidak ada kuota yang dapat dibagi.'
                );
            }

            $eksisting = $this->kuotaEksisting($sa, true);
            $hasil = $this->engine->hitungKuota($sa, $dicentang, $manual);

            // Status `kosong` hanya untuk tampilan. Jangan pernah menyimpannya:
            // baris dengan indeks kosong wajib diisi usulan manual lebih dulu.
            $idKosong = array_values(array_map(
                static fn (KuotaBaris $baris) => $baris->id_pangkalan,
                array_filter($hasil->baris, static fn (KuotaBaris $baris) => $baris->status === 'kosong')
            ));

            if ($idKosong !== []) {
                throw new InvalidArgumentException($this->pesanUsulanKosong($idKosong));
            }

            if (! $hasil->bolehSimpan) {
                throw new InvalidArgumentException($this->pesanTidakBolehSimpan($hasil, $sa));
            }

            $mingguan = $this->mingguan($sa);
            $petaPangkalan = Pangkalan::query()
                ->whereIn('id_pangkalan', array_map(
                    static fn (KuotaBaris $baris) => $baris->id_pangkalan,
                    $hasil->baris
                ))
                ->get()
                ->keyBy('id_pangkalan');
            $petaIndeks = $this->indeksBulanan->petaIndeks($petaPangkalan, $sa->tanggal);

            $petaBaru = [];
            foreach ($hasil->baris as $baris) {
                $petaBaru[$baris->id_pangkalan] = $baris;
            }

            // Validasi baris terkunci dan baris yang tidak boleh dihapus.
            foreach ($eksisting as $id => $lama) {
                $id = (int) $id;
                $dicentangBaris = in_array($id, $dicentang, true);
                $baru = $petaBaru[$id] ?? null;
                $pangkalan = $petaPangkalan->get($id) ?? $lama->pangkalan;
                $kode = $pangkalan?->kode_pangkalan ?? ('#'.$id);

                if ($this->terkunci($lama)) {
                    $alasanKunci = $lama->jadwalRute?->realisasi !== null
                        ? 'realisasi'
                        : 'notifikasi WhatsApp terkirim';

                    if (! $dicentangBaris) {
                        throw new InvalidArgumentException(
                            'Kuota '.$kode.' sudah punya '.$alasanKunci.' sehingga tidak boleh dihapus dari pembagian.'
                        );
                    }

                    if ($baru === null || ! $this->samaDenganKuotaTersimpan($baru, $lama)) {
                        throw new InvalidArgumentException(
                            'Kuota '.$kode.' sudah punya '.$alasanKunci.' sehingga tidak boleh diubah.'
                        );
                    }

                    continue;
                }
            }

            // Tentukan usulan yang diubah admin (dibanding usulan otomatis R2).
            $idManual = [];
            foreach ($hasil->baris as $baris) {
                $id = $baris->id_pangkalan;
                if ($this->terkunci($eksisting->get($id))) {
                    continue;
                }

                $pangkalan = $petaPangkalan->get($id);
                $jatah = $this->engine->jatahMingguan(
                    $petaIndeks[$id] ?? null,
                    $mingguan
                );
                $usulanAuto = $this->engine->usulanAwal(
                    $jatah,
                    (int) ($pangkalan?->frekuensi_kirim ?? 1)
                );

                $nilai = $manual[$id] ?? null;
                if ($nilai !== null && $nilai !== $usulanAuto) {
                    $idManual[$id] = true;
                }
            }

            if ($idManual !== [] && $alasan === '') {
                throw new InvalidArgumentException(
                    'Alasan perubahan usulan wajib diisi karena ada usulan yang diubah admin.'
                );
            }

            $ringkasan = ['tambah' => 0, 'ubah' => 0, 'hapus' => 0, 'jumlah' => count($hasil->baris)];

            // Audit R3 dikumpulkan lalu ditulis setelah audit perubahan utama,
            // agar setiap baris melampaui_standar punya catatan tersendiri.
            $auditMelampaui = [];

            foreach ($hasil->baris as $baris) {
                $id = $baris->id_pangkalan;
                $lama = $eksisting->get($id);
                $dataLama = $lama === null ? null : $this->dataAuditDariKuota($lama);

                // Baris terkunci tidak ditulis ulang (isinya sudah tervalidasi sama)
                // dan tidak diaudit ulang.
                if ($this->terkunci($lama)) {
                    continue;
                }

                $isManual = isset($idManual[$id]);
                $atribut = [
                    'id_sa_harian' => (int) $sa->id_sa_harian,
                    'id_pangkalan' => $id,
                    'tanggal' => $sa->tanggal->format('Y-m-d'),
                    'usulan_awal' => $baris->usulan,
                    'kuota_tabung' => $baris->kuota,
                    'status_batas' => $baris->status,
                    'usulan_manual' => $isManual,
                    'alasan_ubah' => $isManual ? $alasan : null,
                    'id_user' => (int) $actor->id_user,
                ];

                $alasanAudit = $isManual ? $alasan : null;
                $dataBaru = $this->dataAudit($atribut);

                if ($lama === null) {
                    $baru = KuotaHarian::create($atribut);
                    $ringkasan['tambah']++;

                    $this->auditLogger->catat(
                        $actor,
                        'kuota_harian',
                        (int) $baru->id_kuota,
                        'tambah',
                        null,
                        $dataBaru,
                        $alasanAudit
                    );

                    if ($baris->status === 'melampaui_standar') {
                        $auditMelampaui[] = [
                            'id_record' => (int) $baru->id_kuota,
                            'data_lama' => null,
                            'data_baru' => $dataBaru,
                            'alasan' => $this->alasanMelampaui($baris, $sa),
                        ];
                    }

                    continue;
                }

                if ($dataLama === $dataBaru) {
                    continue;
                }

                $berubahKuotaAtauStatus = (int) $lama->kuota_tabung !== (int) $baris->kuota
                    || (string) $lama->status_batas !== $baris->status;

                $lama->fill($atribut);
                $lama->save();
                $ringkasan['ubah']++;

                $this->auditLogger->catat(
                    $actor,
                    'kuota_harian',
                    (int) $lama->id_kuota,
                    'ubah',
                    $dataLama,
                    $dataBaru,
                    $alasanAudit
                );

                if ($baris->status === 'melampaui_standar' && $berubahKuotaAtauStatus) {
                    $auditMelampaui[] = [
                        'id_record' => (int) $lama->id_kuota,
                        'data_lama' => $dataLama,
                        'data_baru' => $dataBaru,
                        'alasan' => $this->alasanMelampaui($baris, $sa),
                    ];
                }
            }

            foreach ($auditMelampaui as $catatan) {
                $this->auditLogger->catat(
                    $actor,
                    'kuota_harian',
                    (int) $catatan['id_record'],
                    'ubah',
                    $catatan['data_lama'],
                    $catatan['data_baru'],
                    $catatan['alasan']
                );
            }

            // Pangkalan tidak dicentang dianggap kuota 0: hapus baris lama yang aman.
            $ruteHapus = 0;

            foreach ($eksisting as $id => $lama) {
                $id = (int) $id;
                if (in_array($id, $dicentang, true) || $this->terkunci($lama)) {
                    continue;
                }

                // jadwal_rute memakai FK restrict; hapus dulu jadwal yang belum
                // terkunci agar kuota bisa dihapus. Urutan dirapikan oleh sync.
                if ($lama->jadwalRute !== null) {
                    $this->hapusJadwalKuotaDihapus($actor, $lama);
                    $ruteHapus++;
                }

                $dataLama = $this->dataAuditDariKuota($lama);
                $idKuota = (int) $lama->id_kuota;
                $lama->delete();
                $ringkasan['hapus']++;

                $this->auditLogger->catat(
                    $actor,
                    'kuota_harian',
                    $idKuota,
                    'hapus',
                    $dataLama,
                    null,
                    'Pangkalan tidak dicentang pada pembagian ulang.'
                );
            }

            // Rute dibentuk otomatis dari kuota yang baru tersimpan.
            $sinkron = $this->jadwalRute->sinkronkanDariKuota(
                $actor,
                $sa->tanggal->format('Y-m-d')
            );

            return [
                'tambah' => $ringkasan['tambah'],
                'ubah' => $ringkasan['ubah'],
                'hapus' => $ringkasan['hapus'],
                'jumlah' => $ringkasan['jumlah'],
                'total' => $hasil->total,
                'belum' => $hasil->belumTerbagi,
                'rute_tambah' => $sinkron['ditambahkan'],
                'rute_hapus' => $sinkron['dihapus'] + $ruteHapus,
                'belum_terjadwal' => $sinkron['belum_terjadwal'],
                'peringatan' => $sinkron['peringatan'],
            ];
        });
    }

    /**
     * Hapus jadwal milik kuota yang akan dihapus (belum punya realisasi/WA terkirim).
     */
    private function hapusJadwalKuotaDihapus(User $aktor, KuotaHarian $kuota): void
    {
        $jadwal = $kuota->jadwalRute;

        if ($jadwal === null) {
            return;
        }

        $dataLama = [
            'id_armada' => (int) $jadwal->id_armada,
            'id_kuota' => (int) $jadwal->id_kuota,
            'tanggal' => $jadwal->tanggal->format('Y-m-d'),
            'urutan_kunjungan' => (int) $jadwal->urutan_kunjungan,
        ];

        // notifikasi_wa memakai FK restrict; hapus dulu notifikasi yang
        // belum terkirim agar jadwal bisa dihapus.
        $jadwal->notifikasiWa()->delete();
        $idJadwal = (int) $jadwal->id_jadwal;
        $jadwal->delete();

        $this->auditLogger->catat(
            $aktor,
            'jadwal_rute',
            $idJadwal,
            'hapus',
            $dataLama,
            null,
            'Rute otomatis dari pembagian kuota'
        );
    }

    /**
     * @return Collection<int, KuotaHarian>
     */
    private function kuotaEksisting(SaHarian $saHarian, bool $kunci = false): Collection
    {
        $query = KuotaHarian::query()
            ->where('id_sa_harian', $saHarian->id_sa_harian)
            ->with(['pangkalan', 'jadwalRute.realisasi', 'jadwalRute.notifikasiWa']);

        if ($kunci) {
            $query->lockForUpdate();
        }

        return $query->get()->keyBy('id_pangkalan');
    }

    /**
     * Pangkalan aktif ditambah pangkalan yang sudah punya kuota pada tanggal ini
     * (agar baris lama tidak hilang diam-diam bila statusnya berubah nonaktif).
     *
     * @param  Collection<int, KuotaHarian>  $eksisting
     * @return Collection<int, Pangkalan>
     */
    private function daftarPangkalan(Collection $eksisting): Collection
    {
        $idEksisting = $eksisting->keys()->map(static fn ($id) => (int) $id)->all();

        return Pangkalan::query()
            ->where(function ($query) use ($idEksisting) {
                $query->where('status', 'aktif');
                if ($idEksisting !== []) {
                    $query->orWhereIn('id_pangkalan', $idEksisting);
                }
            })
            ->orderBy('kode_pangkalan')
            ->get();
    }

    private function mingguan(SaHarian $saHarian): int
    {
        return (int) SaHarian::query()
            ->where('id_sa', $saHarian->id_sa)
            ->sum('jumlah_tabung');
    }

    private function terkunci(?KuotaHarian $kuota): bool
    {
        if ($kuota === null || $kuota->jadwalRute === null) {
            return false;
        }

        if ($kuota->jadwalRute->realisasi !== null) {
            return true;
        }

        return $kuota->jadwalRute->notifikasiWa->contains(
            static fn ($notif) => $notif->status_kirim === 'terkirim'
        );
    }

    private function samaDenganKuotaTersimpan(KuotaBaris $baru, KuotaHarian $lama): bool
    {
        $usulanLama = $lama->usulan_awal === null ? null : (int) $lama->usulan_awal;

        return $baru->usulan === $usulanLama
            && (int) $baru->kuota === (int) $lama->kuota_tabung
            && $baru->status === $lama->status_batas;
    }

    private function pesanTidakBolehSimpan(KuotaHasil $hasil, SaHarian $saHarian): string
    {
        $idKosong = array_values(array_map(
            static fn (KuotaBaris $baris) => $baris->id_pangkalan,
            array_filter($hasil->baris, static fn (KuotaBaris $baris) => $baris->usulan === null)
        ));

        if ($idKosong !== []) {
            return $this->pesanUsulanKosong($idKosong);
        }

        $jumlahSa = (int) $saHarian->jumlah_tabung;
        if ($hasil->total > $jumlahSa) {
            return 'Pembagian ditolak: jumlah kuota ('.
                number_format($hasil->total, 0, ',', '.').
                ' tabung) melebihi SA tanggal ini ('.
                number_format($jumlahSa, 0, ',', '.').' tabung).';
        }

        return 'Pembagian belum dapat disimpan. Periksa kembali usulan dan total kuota.';
    }

    /**
     * Pesan untuk baris berstatus tampilan `kosong` (indeks belum ada dan
     * admin belum mengisi usulan manual).
     *
     * @param  array<int, int>  $idPangkalan
     */
    private function pesanUsulanKosong(array $idPangkalan): string
    {
        $kode = Pangkalan::query()
            ->whereIn('id_pangkalan', $idPangkalan)
            ->orderBy('kode_pangkalan')
            ->pluck('kode_pangkalan')
            ->all();

        return 'Pangkalan '.implode(', ', $kode).
            ' masih berstatus kosong (indeks belum ada). '.
            'Isi usulan manual sebelum menyimpan.';
    }

    private function alasanMelampaui(KuotaBaris $baris, SaHarian $saHarian): string
    {
        return sprintf(
            'R3: pangkalan besar melampaui batas standar (usulan %d, total bulan %d)',
            (int) $baris->usulan,
            $this->batas->totalBulanBerjalan($baris->id_pangkalan, $saHarian->tanggal)
        );
    }

    /**
     * @param  array<string, mixed>  $atribut
     * @return array<string, mixed>
     */
    private function dataAudit(array $atribut): array
    {
        return [
            'id_sa_harian' => (int) $atribut['id_sa_harian'],
            'id_pangkalan' => (int) $atribut['id_pangkalan'],
            'tanggal' => (string) $atribut['tanggal'],
            'usulan_awal' => $atribut['usulan_awal'] === null ? null : (int) $atribut['usulan_awal'],
            'kuota_tabung' => (int) $atribut['kuota_tabung'],
            'status_batas' => (string) $atribut['status_batas'],
            'usulan_manual' => (bool) $atribut['usulan_manual'],
            'alasan_ubah' => $atribut['alasan_ubah'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dataAuditDariKuota(KuotaHarian $kuota): array
    {
        return [
            'id_sa_harian' => (int) $kuota->id_sa_harian,
            'id_pangkalan' => (int) $kuota->id_pangkalan,
            'tanggal' => $kuota->tanggal->format('Y-m-d'),
            'usulan_awal' => $kuota->usulan_awal === null ? null : (int) $kuota->usulan_awal,
            'kuota_tabung' => (int) $kuota->kuota_tabung,
            'status_batas' => (string) $kuota->status_batas,
            'usulan_manual' => (bool) $kuota->usulan_manual,
            'alasan_ubah' => $kuota->alasan_ubah,
        ];
    }

    /**
     * @param  array<int, int|string>  $id
     * @return array<int, int>
     */
    private function normalisasiId(array $id): array
    {
        $hasil = [];
        foreach ($id as $nilai) {
            $n = (int) $nilai;
            if ($n > 0) {
                $hasil[$n] = $n;
            }
        }

        $hasil = array_values($hasil);
        sort($hasil);

        return $hasil;
    }

    /**
     * @param  array<int|string, int|string|null>  $usulan
     * @return array<int, int>
     */
    private function normalisasiUsulan(array $usulan): array
    {
        $hasil = [];
        foreach ($usulan as $id => $nilai) {
            if ($nilai === null || $nilai === '') {
                continue;
            }
            $hasil[(int) $id] = max(0, (int) $nilai);
        }

        return $hasil;
    }
}
