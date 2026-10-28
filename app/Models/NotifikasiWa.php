<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotifikasiWa extends Model
{
    protected $table = 'notifikasi_wa';

    protected $primaryKey = 'id_notif';

    protected $fillable = [
        'id_pangkalan',
        'jenis_notif',
        'pesan',
        'status_kirim',
        'waktu_kirim',
        'nomor_tujuan',
        'id_jadwal',
        'id_pengalihan',
        'percobaan',
        'id_pesan_gateway',
        'respons_gateway',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'waktu_kirim' => 'datetime',
            'percobaan' => 'integer',
        ];
    }

    /** Pangkalan penerima notifikasi ini. */
    public function pangkalan(): BelongsTo
    {
        return $this->belongsTo(Pangkalan::class, 'id_pangkalan', 'id_pangkalan');
    }

    /** Jadwal rute terkait (jenis_notif = jadwal). */
    public function jadwalRute(): BelongsTo
    {
        return $this->belongsTo(JadwalRute::class, 'id_jadwal', 'id_jadwal');
    }

    /** Pengalihan terkait (jenis_notif = tambahan_kuota). */
    public function pengalihan(): BelongsTo
    {
        return $this->belongsTo(Pengalihan::class, 'id_pengalihan', 'id_pengalihan');
    }
}
