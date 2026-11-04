<?php

namespace App\Services\Pengguna;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PenggunaService
{
    public function __construct(private AuditLogger $auditLogger)
    {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function buatAdmin(User $aktor, array $data): array
    {
        return DB::transaction(function () use ($aktor, $data) {
            $passwordSementara = Str::random(10);
            $user = User::create([
                'nama' => $data['nama'],
                'username' => strtolower($data['username']),
                'password' => $passwordSementara,
                'role' => 'admin',
                'no_telepon' => $data['no_telepon'] ?? null,
                'status' => $data['status'] ?? 'aktif',
            ]);

            $this->auditLogger->catat($aktor, 'users', $user->id_user, 'tambah', null, [
                'nama' => $user->nama,
                'username' => $user->username,
                'role' => $user->role,
                'status' => $user->status,
            ], $data['alasan'] ?? null);

            return ['user' => $user, 'password_sementara' => $passwordSementara];
        });
    }

    public function ubahStatus(User $aktor, User $pengguna, string $status, ?string $alasan = null): User
    {
        return DB::transaction(function () use ($aktor, $pengguna, $status, $alasan) {
            $lama = [
                'nama' => $pengguna->nama,
                'username' => $pengguna->username,
                'role' => $pengguna->role,
                'status' => $pengguna->status,
            ];
            $pengguna->status = $status;
            $pengguna->save();
            $this->auditLogger->catat($aktor, 'users', $pengguna->id_user, 'ubah', $lama, [
                'nama' => $pengguna->nama,
                'username' => $pengguna->username,
                'role' => $pengguna->role,
                'status' => $pengguna->status,
            ], $alasan);

            return $pengguna;
        });
    }

    public function resetKataSandi(User $aktor, User $pengguna, ?string $alasan = null): string
    {
        return DB::transaction(function () use ($aktor, $pengguna, $alasan) {
            $passwordSementara = Str::random(10);
            $lama = [
                'username' => $pengguna->username,
                'role' => $pengguna->role,
            ];
            $pengguna->password = $passwordSementara;
            $pengguna->save();
            $this->auditLogger->catat($aktor, 'users', $pengguna->id_user, 'ubah', $lama, [
                'username' => $pengguna->username,
                'role' => $pengguna->role,
                'reset_password' => true,
            ], $alasan ?? 'Reset kata sandi');

            return $passwordSementara;
        });
    }
}
