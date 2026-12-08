<?php

namespace App\Policies;

use App\Enums\StatusKasus;
use App\Models\Kasus;
use App\Models\User;

class KasusPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Kasus $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->bisaUbah();
    }

    public function update(User $user, Kasus $model): bool
    {
        // Kasus yang sudah ditutup tidak bisa diubah (service menolaknya juga).
        return $user->bisaUbah() && $model->status !== StatusKasus::Ditutup;
    }

    public function delete(User $user, Kasus $model): bool
    {
        return $user->bisaHapus();
    }

    public function deleteAny(User $user): bool
    {
        return $user->bisaHapus();
    }

    public function restore(User $user, Kasus $model): bool
    {
        return $user->bisaHapus();
    }

    public function forceDelete(User $user, Kasus $model): bool
    {
        return $user->bisaHapus();
    }
}
