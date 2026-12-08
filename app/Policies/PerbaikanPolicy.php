<?php

namespace App\Policies;

use App\Models\Perbaikan;
use App\Models\User;

class PerbaikanPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Perbaikan $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->bisaUbah();
    }

    public function update(User $user, Perbaikan $model): bool
    {
        return $user->bisaUbah();
    }

    public function delete(User $user, Perbaikan $model): bool
    {
        return $user->bisaHapus();
    }

    public function deleteAny(User $user): bool
    {
        return $user->bisaHapus();
    }

    public function restore(User $user, Perbaikan $model): bool
    {
        return $user->bisaHapus();
    }

    public function forceDelete(User $user, Perbaikan $model): bool
    {
        return $user->bisaHapus();
    }
}
