<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class JadwalRute extends Model
{
    protected $table = 'jadwal_rute';

    protected $primaryKey = 'id_jadwal';

    protected $fillable = [
        'id_armada',
        'id_kuota',
        'tanggal',
        'urutan_kunjungan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'urutan_kunjungan' => 'integer',
        ];
    }

    /** Armada yang menjalankan jadwal ini. */
    public function armada(): BelongsTo
    {
        return $this->belongsTo(Armada::class, 'id_armada', 'id_armada');
    }

    /** Kuota harian yang dijadwalkan. */
    public function kuotaHarian(): BelongsTo
    {
        return $this->belongsTo(KuotaHarian::class, 'id_kuota', 'id_kuota');
    }

    /** Realisasi konfirmasi dari jadwal ini. */
    public function realisasi(): HasOne
    {
        return $this->hasOne(Realisasi::class, 'id_jadwal', 'id_jadwal');
    }

    /** Notifikasi WA jenis jadwal yang terkait jadwal ini. */
    public function notifikasiWa(): HasMany
    {
        return $this->hasMany(NotifikasiWa::class, 'id_jadwal', 'id_jadwal');
    }
}
