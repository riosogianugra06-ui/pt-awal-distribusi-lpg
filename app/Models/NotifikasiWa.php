<?php

namespace App\Models;

use App\Services\WhatsApp\PesanTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotifikasiWa extends Model
{
    /**
     * Batas umur notifikasi `menunggu` sebelum admin boleh mengirim ulang
     * secara manual. Job normal selesai dalam hitungan detik sampai beberapa
     * menit (backoff 30 detik + 120 detik), jadi 10 menit aman.
     */
    public const MENIT_BATAS_MENUNGGU = 10;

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

    /**
     * Apakah notifikasi ini boleh dikirim ulang secara manual?
     *
     * - `gagal`: selalu boleh.
     * - `menunggu`: hanya bila sudah terlalu lama (worker antrean tidak jalan),
     *   agar klik berulang saat pesan masih diproses tidak membuat kiriman ganda.
     * - `terkirim`: tidak boleh.
     */
    public function bisaKirimUlang(): bool
    {
        if ($this->status_kirim === 'gagal') {
            return true;
        }

        if ($this->status_kirim !== 'menunggu') {
            return false;
        }

        $acuan = $this->updated_at ?? $this->created_at;

        return $acuan !== null
            && $acuan->lte(now()->subMinutes(self::MENIT_BATAS_MENUNGGU));
    }

    /**
     * Tautan wa.me dengan nomor tujuan dan pesan yang sudah terisi.
     *
     * Dipakai pada mode manual: admin membuka tautan lalu menekan Kirim sendiri.
     */
    public function tautanWhatsApp(): string
    {
        return PesanTemplate::tautanWhatsApp(
            (string) $this->nomor_tujuan,
            (string) $this->pesan
        );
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
