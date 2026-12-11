<?php

namespace App\Policies;

use App\Models\KasTransaksi;
use App\Models\MutasiStok;
use App\Models\Perbaikan;
use App\Models\User;

class KasTransaksiPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, KasTransaksi $model): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->bisaKelolaKas();
    }

    // Baris pembayaran iuran (berkode) tidak diubah: dihapus utuh lalu dicatat ulang. Baris milik kasus tidak diubah di
    // menu Kas (mengubah kategorinya membuat kasus tampak belum dibayar): koreksinya, Admin menghapus baris
    // itu lalu mencatat ulang dari halaman kasus.
    public function update(User $user, KasTransaksi $model): bool
    {
        return $user->bisaKelolaKas() && $model->kode_pembayaran === null && $model->kasus_id === null;
    }

    // Baris kas turunan Perbaikan/Riwayat stok dihapus lewat menu asalnya (ikut menghapus kas).
    public function delete(User $user, KasTransaksi $model): bool
    {
        // Baris pembayaran iuran boleh dihapus: seluruh pembayarannya ikut terhapus (PembayaranService::hapus).
        return $user->bisaKelolaKas()
            && ! Perbaikan::where('kas_transaksi_id', $model->id)->exists()
            && ! MutasiStok::where('kas_transaksi_id', $model->id)->exists();
    }

    // Uang duka/santunan yang terhapus tidak boleh dipulihkan bila kasusnya sudah dibayar ulang (dua pembayaran).
    public function restore(User $user, KasTransaksi $model): bool
    {
        if (! $user->bisaKelolaKas()) {
            return false;
        }
        if ($model->kasus_id === null) {
            return true;
        }
        $nama = $model->kategori?->nama;

        return ! in_array($nama, ['Uang Duka', 'Santunan Tidak Mampu'], true)
            || ! KasTransaksi::where('kasus_id', $model->kasus_id)->whereKeyNot($model->id)
                ->whereHas('kategori', fn ($q) => $q->where('nama', $nama))->exists();
    }

    public function forceDelete(User $user, KasTransaksi $model): bool
    {
        return $user->bisaKelolaKas();
    }
}
