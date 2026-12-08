<?php

namespace App\Policies;

use App\Models\Tagihan;
use App\Models\User;

class TagihanPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Tagihan $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->bisaUbah();
    }

    public function update(User $user, Tagihan $model): bool
    {
        return $user->bisaUbah();
    }

    public function delete(User $user, Tagihan $model): bool
    {
        return $user->bisaHapus();
    }

    public function deleteAny(User $user): bool
    {
        return $user->bisaHapus();
    }

    public function restore(User $user, Tagihan $model): bool
    {
        return $user->bisaHapus();
    }

    public function forceDelete(User $user, Tagihan $model): bool
    {
        return $user->bisaHapus();
    }
}
