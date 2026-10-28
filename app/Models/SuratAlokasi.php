<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SuratAlokasi extends Model
{
    protected $table = 'surat_alokasi';

    protected $primaryKey = 'id_sa';

    protected $fillable = [
        'nomor_sa',
        'jenis_sa',
        'periode_awal',
        'periode_akhir',
        'total_alokasi',
        'tanggal_terima',
        'id_user',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'periode_awal' => 'date',
            'periode_akhir' => 'date',
            'total_alokasi' => 'integer',
            'tanggal_terima' => 'date',
        ];
    }

    /** Admin yang menginput surat alokasi ini. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    /** Baris harian yang dimuat surat alokasi ini. */
    public function saHarian(): HasMany
    {
        return $this->hasMany(SaHarian::class, 'id_sa', 'id_sa');
    }
}
