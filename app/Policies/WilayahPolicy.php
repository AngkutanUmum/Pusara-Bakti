<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Wilayah;

class WilayahPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Wilayah $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->bisaUbah();
    }

    public function update(User $user, Wilayah $model): bool
    {
        return $user->bisaUbah();
    }

    public function delete(User $user, Wilayah $model): bool
    {
        return $user->bisaHapus();
    }

    public function deleteAny(User $user): bool
    {
        return $user->bisaHapus();
    }

    public function restore(User $user, Wilayah $model): bool
    {
        return $user->bisaHapus();
    }

    public function forceDelete(User $user, Wilayah $model): bool
    {
        return $user->bisaHapus();
    }
}
