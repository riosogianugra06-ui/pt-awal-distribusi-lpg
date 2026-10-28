<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pengalihan extends Model
{
    protected $table = 'pengalihan';

    protected $primaryKey = 'id_pengalihan';

    protected $fillable = [
        'id_realisasi',
        'id_pangkalan_tujuan',
        'jumlah_dialihkan',
        'tanggal',
        'keterangan',
        'id_user',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jumlah_dialihkan' => 'integer',
            'tanggal' => 'date',
        ];
    }

    /** Realisasi sumber sisa kuota pengalihan ini. */
    public function realisasi(): BelongsTo
    {
        return $this->belongsTo(Realisasi::class, 'id_realisasi', 'id_realisasi');
    }

    /** Pangkalan tujuan pengalihan ini. */
    public function pangkalanTujuan(): BelongsTo
    {
        return $this->belongsTo(Pangkalan::class, 'id_pangkalan_tujuan', 'id_pangkalan');
    }

    /** Admin yang mencatat pengalihan ini. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    /** Notifikasi WA yang terkait pengalihan ini. */
    public function notifikasiWa(): HasMany
    {
        return $this->hasMany(NotifikasiWa::class, 'id_pengalihan', 'id_pengalihan');
    }
}
