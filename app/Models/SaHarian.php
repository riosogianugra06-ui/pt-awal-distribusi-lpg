<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaHarian extends Model
{
    protected $table = 'sa_harian';

    protected $primaryKey = 'id_sa_harian';

    protected $fillable = [
        'id_sa',
        'tanggal',
        'jumlah_tabung',
        'keterangan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'jumlah_tabung' => 'integer',
        ];
    }

    /** Surat alokasi yang memuat baris harian ini. */
    public function suratAlokasi(): BelongsTo
    {
        return $this->belongsTo(SuratAlokasi::class, 'id_sa', 'id_sa');
    }

    /** Kuota harian yang dibagi dari baris SA harian ini. */
    public function kuotaHarian(): HasMany
    {
        return $this->hasMany(KuotaHarian::class, 'id_sa_harian', 'id_sa_harian');
    }
}
