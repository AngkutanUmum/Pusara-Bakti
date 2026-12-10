<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Kategori bawaan lama (Bensin, TPU, Ambulans, ...) kini dibuat pengguna sendiri: hapus yang belum pernah dipakai.
return new class extends Migration
{
    public function up(): void
    {
        $tetap = ['Iuran', 'Infaq', 'Biaya Pemakaman Non-Anggota', 'Setoran Yayasan', 'Uang Duka', 'Santunan Tidak Mampu',
            'Pengadaan', 'Perbaikan', 'Lainnya'];

        DB::table('kas_kategori')
            ->whereNotIn('nama', $tetap)
            ->whereNotExists(fn ($q) => $q->from('kas_transaksi')->whereColumn('kas_transaksi.kas_kategori_id', 'kas_kategori.id'))
            ->delete();
    }

    public function down(): void {}
};
