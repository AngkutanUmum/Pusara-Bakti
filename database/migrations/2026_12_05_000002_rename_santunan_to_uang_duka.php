<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Ganti nama pada barisnya agar kas lama (kas_kategori_id) ikut. Bila "Uang Duka" sudah ada, tidak diubah.
    public function up(): void
    {
        if (! DB::table('kas_kategori')->where('nama', 'Uang Duka')->exists()) {
            DB::table('kas_kategori')->where('nama', 'Santunan')->update(['nama' => 'Uang Duka']);
        }
    }

    public function down(): void
    {
        DB::table('kas_kategori')->where('nama', 'Uang Duka')->update(['nama' => 'Santunan']);
    }
};
