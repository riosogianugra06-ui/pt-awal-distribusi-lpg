<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class KuotaHarian extends Model
{
    protected $table = 'kuota_harian';

    protected $primaryKey = 'id_kuota';

    protected $fillable = [
        'id_sa_harian',
        'id_pangkalan',
        'tanggal',
        'usulan_awal',
        'kuota_tabung',
        'status_batas',
        'usulan_manual',
        'alasan_ubah',
        'id_user',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'usulan_awal' => 'integer',
            'kuota_tabung' => 'integer',
            'usulan_manual' => 'boolean',
        ];
    }

    /** Baris SA harian yang dibagi menjadi kuota ini. */
    public function saHarian(): BelongsTo
    {
        return $this->belongsTo(SaHarian::class, 'id_sa_harian', 'id_sa_harian');
    }

    /** Pangkalan penerima kuota ini. */
    public function pangkalan(): BelongsTo
    {
        return $this->belongsTo(Pangkalan::class, 'id_pangkalan', 'id_pangkalan');
    }

    /** Admin yang menyimpan kuota ini. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    /** Jadwal rute yang menjadwalkan kuota ini. */
    public function jadwalRute(): HasOne
    {
        return $this->hasOne(JadwalRute::class, 'id_kuota', 'id_kuota');
    }
}
