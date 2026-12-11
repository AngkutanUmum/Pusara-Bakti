<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tagihan', function (Blueprint $t) {
            $t->timestamp('diputihkan_pada')->nullable();
            $t->foreignId('diputihkan_persetujuan_id')->nullable()->constrained('persetujuan'); // persetujuan pimpinan jenis pemutihan
        });
    }

    public function down(): void
    {
        Schema::table('tagihan', function (Blueprint $t) {
            $t->dropConstrainedForeignId('diputihkan_persetujuan_id');
            $t->dropColumn('diputihkan_pada');
        });
    }
};
