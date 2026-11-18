<?php

namespace App\Policies;

use App\Models\JadwalRute;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class JadwalRutePolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view the jadwal rute.
     */
    public function view(User $user, JadwalRute $jadwal): bool
    {
        // Supir hanya boleh melihat jadwal armada mereka sendiri untuk hari ini.
        if ($jadwal->armada === null) {
            return false;
        }

        return (int) $jadwal->armada->id_supir === (int) $user->id_user
            && $jadwal->tanggal->isToday();
    }

    /**
     * Supir hanya boleh mengonfirmasi jadwal armadanya sendiri pada hari ini
     * (docs/06-keamanan.md bagian 1).
     */
    public function konfirmasi(User $user, JadwalRute $jadwal): bool
    {
        return $this->view($user, $jadwal);
    }

    /**
     * Determine whether the user can update the jadwal rute.
     */
    public function update(User $user, JadwalRute $jadwal): bool
    {
        return $this->view($user, $jadwal);
    }

    /**
     * Determine whether the user can delete the jadwal rute.
     */
    public function delete(User $user, JadwalRute $jadwal): bool
    {
        return $this->view($user, $jadwal);
    }
}
