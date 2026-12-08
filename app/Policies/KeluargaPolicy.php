<?php

namespace App\Policies;

use App\Models\Keluarga;
use App\Models\User;

class KeluargaPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Keluarga $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->bisaUbah();
    }

    public function update(User $user, Keluarga $model): bool
    {
        return $user->bisaUbah();
    }

    public function delete(User $user, Keluarga $model): bool
    {
        return $user->bisaHapus();
    }

    public function deleteAny(User $user): bool
    {
        return $user->bisaHapus();
    }

    public function restore(User $user, Keluarga $model): bool
    {
        return $user->bisaHapus();
    }

    public function forceDelete(User $user, Keluarga $model): bool
    {
        return $user->bisaHapus();
    }
}
