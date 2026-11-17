<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Armada extends Model
{
    protected $table = 'armada';

    protected $primaryKey = 'id_armada';

    protected $fillable = [
        'nama_armada',
        'nopol',
        'area',
        'kapasitas',
        'id_supir',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
        ];
    }

    /** Supir yang mengemudikan armada ini. */
    public function supir(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_supir', 'id_user');
    }

    /** Jadwal rute yang dijalankan armada ini. */
    public function jadwalRute(): HasMany
    {
        return $this->hasMany(JadwalRute::class, 'id_armada', 'id_armada');
    }
}
