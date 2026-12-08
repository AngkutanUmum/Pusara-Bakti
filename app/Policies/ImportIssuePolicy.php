<?php

namespace App\Policies;

use App\Models\ImportIssue;
use App\Models\User;

/** Isu impor memuat nama anggota, pembayaran dan kas: hanya admin/bendahara yang membaca dan menandai selesai. Isu tidak dibuat/dihapus manual. */
class ImportIssuePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->bisaKelolaKas();
    }

    public function view(User $user, ImportIssue $issue): bool
    {
        return $user->bisaKelolaKas();
    }

    public function update(User $user, ImportIssue $issue): bool
    {
        return $user->bisaKelolaKas();
    }
}
