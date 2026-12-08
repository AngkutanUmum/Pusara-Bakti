<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // insertOrIgnore: tidak menimpa nilai yang sudah diubah admin.
        DB::table('pengaturan')->insertOrIgnore([
            'kunci' => 'batas_restock_jenazah',
            'nilai' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('pengaturan')->where('kunci', 'batas_restock_jenazah')->delete();
    }
};
