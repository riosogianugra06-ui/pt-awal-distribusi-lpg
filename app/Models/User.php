<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $table = 'users';

    protected $primaryKey = 'id_user';

    protected $fillable = [
        'nama',
        'username',
        'password',
        'role',
        'no_telepon',
        'status',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }

    /** Armada yang dikemudikan user ini (role supir). */
    public function armada(): HasOne
    {
        return $this->hasOne(Armada::class, 'id_supir', 'id_user');
    }

    /** Surat alokasi yang diinput user ini (admin). */
    public function suratAlokasi(): HasMany
    {
        return $this->hasMany(SuratAlokasi::class, 'id_user', 'id_user');
    }

    /** Baris kuota_harian yang disimpan user ini (admin). */
    public function kuotaHarian(): HasMany
    {
        return $this->hasMany(KuotaHarian::class, 'id_user', 'id_user');
    }

    /** Realisasi yang dikonfirmasi/dikoreksi user ini. */
    public function realisasi(): HasMany
    {
        return $this->hasMany(Realisasi::class, 'id_user', 'id_user');
    }

    /** Pengalihan yang dicatat user ini (admin). */
    public function pengalihan(): HasMany
    {
        return $this->hasMany(Pengalihan::class, 'id_user', 'id_user');
    }

    /** Audit log yang dicatat atas nama user ini. */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'id_user', 'id_user');
    }

    public function jadwalRuteSebagaiSupir()
    {
        // not a direct relation defined; used via armada
    }
}

