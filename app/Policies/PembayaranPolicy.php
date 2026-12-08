<?php

namespace App\Policies;

use App\Models\Pembayaran;
use App\Models\User;

class PembayaranPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Pembayaran $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->bisaUbah();
    }

    public function update(User $user, Pembayaran $model): bool
    {
        return $user->bisaUbah();
    }

    public function delete(User $user, Pembayaran $model): bool
    {
        return $user->bisaHapus();
    }

    public function deleteAny(User $user): bool
    {
        return $user->bisaHapus();
    }

    public function restore(User $user, Pembayaran $model): bool
    {
        return $user->bisaHapus();
    }

    public function forceDelete(User $user, Pembayaran $model): bool
    {
        return $user->bisaHapus();
    }
}
