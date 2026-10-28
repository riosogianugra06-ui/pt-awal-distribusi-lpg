<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Realisasi extends Model
{
    protected $table = 'realisasi';

    protected $primaryKey = 'id_realisasi';

    protected $fillable = [
        'id_jadwal',
        'tabung_terkirim',
        'sisa_kuota',
        'ttd_surat_jalan',
        'waktu_konfirmasi',
        'id_user',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tabung_terkirim' => 'integer',
            'sisa_kuota' => 'integer',
            'ttd_surat_jalan' => 'boolean',
            'waktu_konfirmasi' => 'datetime',
        ];
    }

    /** Jadwal rute yang dikonfirmasi oleh realisasi ini. */
    public function jadwalRute(): BelongsTo
    {
        return $this->belongsTo(JadwalRute::class, 'id_jadwal', 'id_jadwal');
    }

    /** Supir yang mengonfirmasi / admin yang mengoreksi realisasi ini. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    /** Pengalihan yang dipicu oleh sisa realisasi ini. */
    public function pengalihan(): HasMany
    {
        return $this->hasMany(Pengalihan::class, 'id_realisasi', 'id_realisasi');
    }
}
