<?php

namespace App\Policies;

use App\Models\Bahan;
use App\Models\User;

class BahanPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Bahan $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->bisaUbah();
    }

    public function update(User $user, Bahan $model): bool
    {
        return $user->bisaUbah();
    }

    public function delete(User $user, Bahan $model): bool
    {
        return $user->bisaHapus();
    }

    public function deleteAny(User $user): bool
    {
        return $user->bisaHapus();
    }
}
