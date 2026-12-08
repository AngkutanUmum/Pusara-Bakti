<?php

namespace App\Policies;

use App\Models\PemakaianAset;
use App\Models\User;

class PemakaianAsetPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, PemakaianAset $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->bisaUbah();
    }

    // Pemakaian milik kasus dikelola dari halaman kasus (berangkat/penutupan), bukan di sini.
    public function update(User $user, PemakaianAset $model): bool
    {
        return $user->bisaUbah() && $model->kasus_id === null;
    }

    public function delete(User $user, PemakaianAset $model): bool
    {
        return $user->bisaHapus() && $model->kasus_id === null;
    }

    public function deleteAny(User $user): bool
    {
        return $user->bisaHapus();
    }

    public function restore(User $user, PemakaianAset $model): bool
    {
        return $user->bisaHapus();
    }

    public function forceDelete(User $user, PemakaianAset $model): bool
    {
        return $user->bisaHapus();
    }
}
