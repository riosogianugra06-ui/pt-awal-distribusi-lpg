<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Model baris rantai audit log (docs/04-database.md, docs/06-keamanan.md).
 *
 * Tabel ini hanya boleh ditambah (append-only): tidak punya `updated_at`,
 * dan setiap usaha update/delete pada record yang sudah tersimpan akan
 * melempar exception agar rantai HMAC-SHA256 tidak bisa diutak-atik.
 */
class AuditLog extends Model
{
    protected $table = 'audit_logs';

    protected $primaryKey = 'id_log';

    public const UPDATED_AT = null;

    protected $fillable = [
        'seq',
        'id_user',
        'tabel_terkait',
        'id_record',
        'aksi',
        'data_lama',
        'data_baru',
        'alasan',
        'waktu',
        'ip_address',
        'hash_sebelumnya',
        'hash_sha256',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'id_record' => 'integer',
            'data_lama' => 'array',
            'data_baru' => 'array',
            'waktu' => 'datetime',
        ];
    }

    /** Pengguna yang tercatat melakukan aksi ini. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    /**
     * Audit log tidak boleh diubah setelah tersimpan.
     *
     * @throws LogicException
     */
    protected function performUpdate(Builder $query)
    {
        throw new LogicException('Baris audit_logs tidak boleh diubah (append-only).');
    }

    /**
     * Audit log tidak boleh dihapus.
     *
     * @throws LogicException
     */
    public function delete()
    {
        throw new LogicException('Baris audit_logs tidak boleh dihapus (append-only).');
    }
}
