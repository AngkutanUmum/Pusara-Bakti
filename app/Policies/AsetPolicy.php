<?php

namespace App\Policies;

use App\Models\Aset;
use App\Models\User;

class AsetPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Aset $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->bisaUbah();
    }

    public function update(User $user, Aset $model): bool
    {
        return $user->bisaUbah();
    }

    public function delete(User $user, Aset $model): bool
    {
        return $user->bisaHapus();
    }

    public function deleteAny(User $user): bool
    {
        return $user->bisaHapus();
    }

    public function restore(User $user, Aset $model): bool
    {
        return $user->bisaHapus();
    }

    public function forceDelete(User $user, Aset $model): bool
    {
        return $user->bisaHapus();
    }
}
