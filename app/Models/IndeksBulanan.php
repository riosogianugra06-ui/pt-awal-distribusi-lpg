<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IndeksBulanan extends Model
{
    protected $table = 'indeks_bulanan';

    protected $fillable = [
        'id_pangkalan',
        'bulan',
        'indeks',
        'pengambilan',
        'total_pengambilan',
        'periode_dari',
        'periode_sampai',
        'sumber_data',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bulan' => 'date',
            'indeks' => 'decimal:6',
            'pengambilan' => 'integer',
            'total_pengambilan' => 'integer',
            'periode_dari' => 'date',
            'periode_sampai' => 'date',
        ];
    }

    public function pangkalan(): BelongsTo
    {
        return $this->belongsTo(Pangkalan::class, 'id_pangkalan', 'id_pangkalan');
    }
}
