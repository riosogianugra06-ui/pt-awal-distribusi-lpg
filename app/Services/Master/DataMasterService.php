<?php

namespace App\Services\Master;

use App\Models\Armada;
use App\Models\Pangkalan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class DataMasterService
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanPangkalan(User $actor, array $data, ?Pangkalan $pangkalan = null): Pangkalan
    {
        return DB::transaction(function () use ($actor, $data, $pangkalan) {
            $isNew = $pangkalan === null;
            if ($isNew) {
                $pangkalan = new Pangkalan;
            }

            $lama = $isNew ? null : $pangkalan->getAttributes();

            $this->setPangkalanAttributes($pangkalan, $data);

            $perluAlasan = ! $isNew && $this->perluAlasanPangkalan($lama, $pangkalan);
            if ($perluAlasan && empty($data['alasan'])) {
                throw new \InvalidArgumentException('Alasan wajib diisi untuk perubahan penanda pangkalan besar.');
            }

            $pangkalan->save();

            $aksi = $isNew ? 'tambah' : 'ubah';
            $dataLamaAudit = $isNew ? null : $this->mapPangkalanAudit($lama);
            $dataBaruAudit = $this->mapPangkalanAudit($pangkalan->getAttributes());

            // Hanya catat jika ada perubahan relevan atau memang perubahan penting
            if (! $isNew) {
                $this->auditLogger->catat($actor, 'pangkalan', $pangkalan->id_pangkalan, $aksi, $dataLamaAudit, $dataBaruAudit, $data['alasan'] ?? null);
            } else {
                // catat penambahan juga sesuai kebutuhan audit untuk perubahan data master penting? tapi fokus pada perubahan spesifik
                $this->auditLogger->catat($actor, 'pangkalan', $pangkalan->id_pangkalan, $aksi, $dataLamaAudit, $dataBaruAudit, $data['alasan'] ?? null);
            }

            return $pangkalan;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function setPangkalanAttributes(Pangkalan $pangkalan, array $data): void
    {
        $pangkalan->kode_pangkalan = $data['kode_pangkalan'];
        $pangkalan->nama_pangkalan = $data['nama_pangkalan'];
        $pangkalan->alamat = $data['alamat'] ?? null;
        $pangkalan->area = $data['area'];
        $pangkalan->no_wa = $data['no_wa'];
        if (array_key_exists('kontrak_bulanan', $data)) {
            $pangkalan->kontrak_bulanan = $data['kontrak_bulanan'] === null ? null : (int) $data['kontrak_bulanan'];
        }
        // Frekuensi kirim hanya diisi saat Tambah. Setelah itu dihitung otomatis setiap
        // SA baru disimpan (FrekuensiService), jadi nilai dari form Ubah diabaikan.
        if (! $pangkalan->exists) {
            $pangkalan->frekuensi_kirim = (int) $data['frekuensi_kirim'];
        }
        if (array_key_exists('pangkalan_besar', $data)) {
            $pangkalan->pangkalan_besar = (bool) $data['pangkalan_besar'];
        }
        if (array_key_exists('status', $data)) {
            $pangkalan->status = $data['status'];
        }
    }

    /**
     * @param  array<string, mixed>|null  $lama
     */
    private function perluAlasanPangkalan(?array $lama, Pangkalan $baru): bool
    {
        if ($lama === null) {
            return false;
        }
        // Frekuensi kirim tidak lagi diubah lewat form, jadi hanya penanda besar yang wajib beralasan.
        $lamaPbBool = filter_var($lama['pangkalan_besar'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($lamaPbBool !== (bool) $baru->pangkalan_besar) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $attr
     * @return array<string, mixed>
     */
    private function mapPangkalanAudit(array $attr): array
    {
        return [
            'kode_pangkalan' => $attr['kode_pangkalan'] ?? null,
            'nama_pangkalan' => $attr['nama_pangkalan'] ?? null,
            'area' => $attr['area'] ?? null,
            'no_wa' => $attr['no_wa'] ?? null,
            'indeks' => $attr['indeks'] ?? null,
            'frekuensi_kirim' => isset($attr['frekuensi_kirim']) ? (int) $attr['frekuensi_kirim'] : null,
            'pangkalan_besar' => isset($attr['pangkalan_besar']) ? (bool) $attr['pangkalan_besar'] : null,
            'status' => $attr['status'] ?? null,
        ];
    }

    /**
     * Hapus pangkalan secara permanen beserta seluruh riwayat yang terkait.
     *
     * Kebijakan operasional: tombol Hapus pada Data Master harus benar-benar
     * menghapus baris pangkalan, bukan mengubah status menjadi nonaktif.
     * Karena semua tabel riwayat memakai FK `restrictOnDelete`, urutan hapus
     * wajib dari anak terdalam ke induk. Setiap baris yang terhapus dicatat
     * di audit log dengan aksi `hapus`.
     */
    public function hapusPangkalan(User $actor, Pangkalan $pangkalan, ?string $alasan = null): Pangkalan
    {
        return DB::transaction(function () use ($actor, $pangkalan, $alasan) {
            $alasan ??= 'Hapus permanen pangkalan';
            $idPangkalan = (int) $pangkalan->id_pangkalan;

            $idKuota = DB::table('kuota_harian')
                ->where('id_pangkalan', $idPangkalan)
                ->pluck('id_kuota')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $idJadwal = $idKuota === [] ? [] : DB::table('jadwal_rute')
                ->whereIn('id_kuota', $idKuota)
                ->pluck('id_jadwal')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $idRealisasi = $idJadwal === [] ? [] : DB::table('realisasi')
                ->whereIn('id_jadwal', $idJadwal)
                ->pluck('id_realisasi')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            // Pengalihan yang diterima pangkalan ini, ditambah pengalihan yang
            // berasal dari realisasi jadwal pangkalan ini (FK ke realisasi).
            $queryPengalihan = DB::table('pengalihan')->where('id_pangkalan_tujuan', $idPangkalan);
            if ($idRealisasi !== []) {
                $queryPengalihan->orWhereIn('id_realisasi', $idRealisasi);
            }
            $idPengalihan = $queryPengalihan
                ->pluck('id_pengalihan')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            // Notifikasi yang menunjuk pangkalan ini, jadwalnya, atau pengalihannya.
            $queryNotif = DB::table('notifikasi_wa')->where('id_pangkalan', $idPangkalan);
            if ($idJadwal !== []) {
                $queryNotif->orWhereIn('id_jadwal', $idJadwal);
            }
            if ($idPengalihan !== []) {
                $queryNotif->orWhereIn('id_pengalihan', $idPengalihan);
            }
            $idNotif = $queryNotif
                ->pluck('id_notif')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            // Urutan hapus mengikuti arah FK: notifikasi -> pengalihan ->
            // realisasi -> jadwal -> kuota -> indeks/pengambilan -> pangkalan.
            $this->hapusBarisDenganAudit($actor, 'notifikasi_wa', 'id_notif', $idNotif, $alasan);
            $this->hapusBarisDenganAudit($actor, 'pengalihan', 'id_pengalihan', $idPengalihan, $alasan);
            $this->hapusBarisDenganAudit($actor, 'realisasi', 'id_realisasi', $idRealisasi, $alasan);
            $this->hapusBarisDenganAudit($actor, 'jadwal_rute', 'id_jadwal', $idJadwal, $alasan);
            $this->hapusBarisDenganAudit($actor, 'kuota_harian', 'id_kuota', $idKuota, $alasan);

            $idIndeks = DB::table('indeks_bulanan')->where('id_pangkalan', $idPangkalan)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $idPengambilan = DB::table('pengambilan_historis')->where('id_pangkalan', $idPangkalan)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            $this->hapusBarisDenganAudit($actor, 'indeks_bulanan', 'id', $idIndeks, $alasan);
            $this->hapusBarisDenganAudit($actor, 'pengambilan_historis', 'id', $idPengambilan, $alasan);

            $lama = $pangkalan->getAttributes();
            $pangkalan->delete();
            $this->auditLogger->catat($actor, 'pangkalan', $idPangkalan, 'hapus', $this->mapPangkalanAudit($lama), null, $alasan);

            return $pangkalan;
        });
    }

    /**
     * Catat audit lalu hapus baris berdasarkan daftar id. Nama tabel dan kolom
     * kunci berasal dari konstanta internal, bukan input pengguna.
     *
     * @param  array<int, int>  $ids
     */
    private function hapusBarisDenganAudit(User $actor, string $tabel, string $kunci, array $ids, string $alasan): void
    {
        foreach (array_chunk($ids, 100) as $chunk) {
            $baris = DB::table($tabel)->whereIn($kunci, $chunk)->get();

            foreach ($baris as $row) {
                $dataLama = (array) $row;
                $id = (int) $dataLama[$kunci];
                unset($dataLama['created_at'], $dataLama['updated_at']);
                $this->auditLogger->catat($actor, $tabel, $id, 'hapus', $dataLama, null, $alasan);
            }

            DB::table($tabel)->whereIn($kunci, $chunk)->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanSupir(User $actor, array $data, ?User $supir = null): User
    {
        return DB::transaction(function () use ($actor, $data, $supir) {
            $isNew = $supir === null;
            if ($isNew) {
                $supir = new User;
                $supir->role = 'supir';
                $supir->status = $data['status'] ?? 'aktif';
            }

            $lama = $isNew ? null : $this->mapSupirAudit($supir);

            $supir->nama = $data['nama'];
            $supir->username = strtolower($data['username']);
            if (! empty($data['password'])) {
                $supir->password = $data['password'];
            }
            if (array_key_exists('no_telepon', $data)) {
                $supir->no_telepon = $data['no_telepon'] === '' ? null : $data['no_telepon'];
            }
            if (array_key_exists('status', $data)) {
                $supir->status = $data['status'];
            }
            $sandiDiganti = ! $isNew && ! empty($data['password']);
            $supir->save();

            if ($sandiDiganti || (! $isNew && $supir->status === 'nonaktif')) {
                // Sesi lama supir (mis. di HP yang hilang) harus berakhir setelah
                // kata sandinya diganti admin atau akunnya dinonaktifkan.
                DB::table('sessions')->where('user_id', $supir->id_user)->delete();
            }

            $aksi = $isNew ? 'tambah' : 'ubah';
            $baru = $this->mapSupirAudit($supir);
            $this->auditLogger->catat($actor, 'users', $supir->id_user, $aksi, $lama, $baru, $data['alasan'] ?? null);

            return $supir;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function mapSupirAudit(User $supir): array
    {
        return [
            'nama' => $supir->nama,
            'username' => $supir->username,
            'role' => $supir->role,
            'no_telepon' => $supir->no_telepon,
            'status' => $supir->status,
        ];
    }

    public function nonaktifkanSupir(User $actor, User $supir, ?string $alasan = null): User
    {
        return DB::transaction(function () use ($actor, $supir, $alasan) {
            $lama = $this->mapSupirAudit($supir);

            if ($this->supirPunyaRiwayat($supir)) {
                $supir->status = 'nonaktif';
                $supir->save();
                $this->auditLogger->catat($actor, 'users', $supir->id_user, 'ubah', $lama, $this->mapSupirAudit($supir), $alasan ?? 'Nonaktifkan (punya riwayat)');
                // cabut kaitan armada
                Armada::where('id_supir', $supir->id_user)->update(['id_supir' => null]);

                return $supir;
            }

            $supir->delete();
            $this->auditLogger->catat($actor, 'users', $supir->id_user, 'hapus', $lama, null, $alasan ?? 'Hapus permanen (tanpa riwayat)');

            return $supir;
        });
    }

    private function supirPunyaRiwayat(User $supir): bool
    {
        if ($supir->armada()->exists()) {
            return true;
        }
        if ($supir->realisasi()->exists()) {
            return true;
        }
        if ($this->jadwalRuteAsSupirExists($supir->id_user)) {
            return true;
        }

        return false;
    }

    private function jadwalRuteAsSupirExists(int $idSupir): bool
    {
        return DB::table('jadwal_rute')
            ->join('armada', 'armada.id_armada', '=', 'jadwal_rute.id_armada')
            ->where('armada.id_supir', $idSupir)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanArmada(User $actor, array $data, ?Armada $armada = null): Armada
    {
        return DB::transaction(function () use ($actor, $data, $armada) {
            $isNew = $armada === null;
            if ($isNew) {
                $armada = new Armada;
            }
            $lama = $isNew ? null : $armada->getAttributes();

            $armada->nama_armada = $data['nama_armada'];
            $armada->nopol = $data['nopol'];
            if (array_key_exists('area', $data) && $data['area'] !== null && $data['area'] !== '') {
                $armada->area = $data['area'];
            } else {
                $armada->area = null;
            }
            $armada->kapasitas = (int) $data['kapasitas'];
            if (array_key_exists('status', $data)) {
                $armada->status = $data['status'];
            }
            if (array_key_exists('id_supir', $data) && $data['id_supir'] !== null && $data['id_supir'] !== '') {
                $armada->id_supir = (int) $data['id_supir'];
            } else {
                $armada->id_supir = null;
            }
            $armada->save();

            $aksi = $isNew ? 'tambah' : 'ubah';
            $this->auditLogger->catat($actor, 'armada', $armada->id_armada, $aksi, $isNew ? null : $this->mapArmadaAudit($lama), $this->mapArmadaAudit($armada->getAttributes()), $data['alasan'] ?? null);

            return $armada;
        });
    }

    /**
     * @param  array<string, mixed>  $attr
     * @return array<string, mixed>
     */
    private function mapArmadaAudit(array $attr): array
    {
        return [
            'nama_armada' => $attr['nama_armada'] ?? null,
            'nopol' => $attr['nopol'] ?? null,
            'area' => $attr['area'] ?? null,
            'kapasitas' => isset($attr['kapasitas']) ? (int) $attr['kapasitas'] : null,
            'id_supir' => $attr['id_supir'] ?? null,
            'status' => $attr['status'] ?? null,
        ];
    }

    public function nonaktifkanArmada(User $actor, Armada $armada, ?string $alasan = null): Armada
    {
        return DB::transaction(function () use ($actor, $armada, $alasan) {
            $lama = $armada->getAttributes();

            if ($this->armadaPunyaRiwayat($armada)) {
                $armada->status = 'nonaktif';
                // Lepas kaitan supir sebelum menyimpan agar data_baru pada audit
                // sudah mencerminkan kondisi tersimpan.
                $armada->id_supir = null;
                $armada->save();
                $this->auditLogger->catat($actor, 'armada', $armada->id_armada, 'ubah', $this->mapArmadaAudit($lama), $this->mapArmadaAudit($armada->getAttributes()), $alasan ?? 'Nonaktifkan (punya riwayat)');

                return $armada;
            }

            $armada->delete();
            $this->auditLogger->catat($actor, 'armada', $armada->id_armada, 'hapus', $this->mapArmadaAudit($lama), null, $alasan ?? 'Hapus permanen (tanpa riwayat)');

            return $armada;
        });
    }

    private function armadaPunyaRiwayat(Armada $armada): bool
    {
        if ($armada->jadwalRute()->exists()) {
            return true;
        }

        return false;
    }
}
