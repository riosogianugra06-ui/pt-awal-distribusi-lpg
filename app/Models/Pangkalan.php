<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pangkalan extends Model
{
    protected $table = 'pangkalan';

    protected $primaryKey = 'id_pangkalan';

    protected $fillable = [
        'kode_pangkalan',
        'nama_pangkalan',
        'alamat',
        'area',
        'no_wa',
        'kontrak_bulanan',
        'indeks',
        'frekuensi_kirim',
        'pangkalan_besar',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kontrak_bulanan' => 'integer',
            'indeks' => 'decimal:6',
            'frekuensi_kirim' => 'integer',
            'pangkalan_besar' => 'boolean',
        ];
    }

    /** Baris kuota_harian milik pangkalan ini. */
    public function kuotaHarian(): HasMany
    {
        return $this->hasMany(KuotaHarian::class, 'id_pangkalan', 'id_pangkalan');
    }

    /** Notifikasi WA yang diterima pangkalan ini. */
    public function notifikasiWa(): HasMany
    {
        return $this->hasMany(NotifikasiWa::class, 'id_pangkalan', 'id_pangkalan');
    }

    /** Pengalihan yang diterima pangkalan ini (sebagai tujuan). */
    public function pengalihanDiterima(): HasMany
    {
        return $this->hasMany(Pengalihan::class, 'id_pangkalan_tujuan', 'id_pangkalan');
    }

    /** Data pengambilan historis sebelum sistem dipakai. */
    public function pengambilanHistoris(): HasMany
    {
        return $this->hasMany(PengambilanHistoris::class, 'id_pangkalan', 'id_pangkalan');
    }

    /** Riwayat indeks otomatis per bulan. */
    public function indeksBulanan(): HasMany
    {
        return $this->hasMany(IndeksBulanan::class, 'id_pangkalan', 'id_pangkalan');
    }
}
