<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengambilanHistoris extends Model
{
    protected $table = 'pengambilan_historis';

    protected $fillable = [
        'id_pangkalan',
        'bulan',
        'jumlah_tabung',
        'id_user',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bulan' => 'date',
            'jumlah_tabung' => 'integer',
        ];
    }

    public function pangkalan(): BelongsTo
    {
        return $this->belongsTo(Pangkalan::class, 'id_pangkalan', 'id_pangkalan');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }
}
