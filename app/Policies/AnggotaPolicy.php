<?php

namespace App\Policies;

use App\Models\Anggota;
use App\Models\User;

class AnggotaPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Anggota $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->bisaUbah();
    }

    public function update(User $user, Anggota $model): bool
    {
        return $user->bisaUbah();
    }

    public function delete(User $user, Anggota $model): bool
    {
        return $user->bisaHapus();
    }

    public function deleteAny(User $user): bool
    {
        return $user->bisaHapus();
    }

    public function restore(User $user, Anggota $model): bool
    {
        return $user->bisaHapus();
    }

    public function forceDelete(User $user, Anggota $model): bool
    {
        return $user->bisaHapus();
    }
}
