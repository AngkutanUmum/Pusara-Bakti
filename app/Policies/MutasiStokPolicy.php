<?php

namespace App\Policies;

use App\Models\MutasiStok;
use App\Models\User;

class MutasiStokPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, MutasiStok $model): bool
    {
        return true;
    }

    /** Mutasi dibuat lewat aksi Masuk/Keluar pada daftar bahan, tidak lewat form. */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, MutasiStok $model): bool
    {
        return false;
    }

    // Mutasi keluar milik kasus tercatat juga di kasus_item.jumlah_terpakai; menghapusnya di sini membuat stok menggelembung.
    public function delete(User $user, MutasiStok $model): bool
    {
        return $user->bisaHapus() && $model->kasus_id === null;
    }

    public function deleteAny(User $user): bool
    {
        return $user->bisaHapus();
    }

    public function restore(User $user, MutasiStok $model): bool
    {
        return $user->bisaHapus();
    }

    public function forceDelete(User $user, MutasiStok $model): bool
    {
        return $user->bisaHapus();
    }
}
