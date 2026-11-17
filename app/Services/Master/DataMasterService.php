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
                throw new \InvalidArgumentException('Alasan wajib diisi untuk perubahan indeks, frekuensi kirim, atau penanda pangkalan besar.');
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
        if (array_key_exists('indeks', $data) && $data['indeks'] !== null && $data['indeks'] !== '') {
            // simpan sebagai string decimal untuk normalisasi konsisten
            $pangkalan->indeks = number_format((float) $data['indeks'], 6, '.', '');
        } elseif (array_key_exists('indeks', $data)) {
            $pangkalan->indeks = null;
        }
        $pangkalan->frekuensi_kirim = (int) $data['frekuensi_kirim'];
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
        $lamaIdx = $lama['indeks'] ?? null;
        $baruIdx = $baru->indeks;
        if ((string) $lamaIdx !== (string) $baruIdx) {
            return true;
        }
        if ((int) ($lama['frekuensi_kirim'] ?? 0) !== (int) $baru->frekuensi_kirim) {
            return true;
        }
        $lamaPb = ! empty($lama['pangkalan_besar']) && $lama['pangkalan_besar'] != 0 && $lama['pangkalan_besar'] !== false && $lama['pangkalan_besar'] !== '0' ? true : false;
        // handle different representations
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

    public function nonaktifkanPangkalan(User $actor, Pangkalan $pangkalan, ?string $alasan = null): Pangkalan
    {
        if ($this->pangkalanPunyaRiwayat($pangkalan)) {
            $lama = $pangkalan->getAttributes();
            $pangkalan->status = 'nonaktif';
            $pangkalan->save();
            $this->auditLogger->catat($actor, 'pangkalan', $pangkalan->id_pangkalan, 'ubah', $this->mapPangkalanAudit($lama), $this->mapPangkalanAudit($pangkalan->getAttributes()), $alasan ?? 'Nonaktifkan (punya riwayat)');

            return $pangkalan;
        }
        $pangkalan->delete();

        return $pangkalan;
    }

    private function pangkalanPunyaRiwayat(Pangkalan $pangkalan): bool
    {
        if ($pangkalan->kuotaHarian()->exists()) {
            return true;
        }
        if ($pangkalan->pengalihanDiterima()->exists()) {
            return true;
        }

        // juga cek relasi lain jika ada via notifikasi
        return false;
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
            $supir->save();

            $aksi = $isNew ? 'tambah' : 'ubah';
            $lama = $isNew ? null : null;
            $baru = [
                'nama' => $supir->nama,
                'username' => $supir->username,
                'role' => $supir->role,
                'no_telepon' => $supir->no_telepon,
                'status' => $supir->status,
            ];
            $this->auditLogger->catat($actor, 'users', $supir->id_user, $aksi, $lama, $baru, $data['alasan'] ?? null);

            return $supir;
        });
    }

    public function nonaktifkanSupir(User $actor, User $supir, ?string $alasan = null): User
    {
        if ($this->supirPunyaRiwayat($supir)) {
            $lama = [
                'nama' => $supir->nama,
                'username' => $supir->username,
                'role' => $supir->role,
                'status' => $supir->status,
            ];
            $supir->status = 'nonaktif';
            $supir->save();
            $this->auditLogger->catat($actor, 'users', $supir->id_user, 'ubah', $lama, [
                'nama' => $supir->nama,
                'username' => $supir->username,
                'role' => $supir->role,
                'status' => $supir->status,
            ], $alasan ?? 'Nonaktifkan (punya riwayat)');
            // cabut kaitan armada
            Armada::where('id_supir', $supir->id_user)->update(['id_supir' => null]);

            return $supir;
        }
        $supir->delete();

        return $supir;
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
        if ($this->armadaPunyaRiwayat($armada)) {
            $lama = $armada->getAttributes();
            $armada->status = 'nonaktif';
            $armada->save();
            $this->auditLogger->catat($actor, 'armada', $armada->id_armada, 'ubah', $this->mapArmadaAudit($lama), $this->mapArmadaAudit($armada->getAttributes()), $alasan ?? 'Nonaktifkan (punya riwayat)');
            $armada->id_supir = null;
            $armada->save();

            return $armada;
        }
        $armada->delete();

        return $armada;
    }

    private function armadaPunyaRiwayat(Armada $armada): bool
    {
        if ($armada->jadwalRute()->exists()) {
            return true;
        }

        return false;
    }
}
