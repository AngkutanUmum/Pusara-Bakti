<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kas_transaksi', function (Blueprint $t) {
            // Asal baris impor buku kas lama: "sheet!nomor baris". Kunci idempoten impor; null untuk input manual.
            $t->string('sumber')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('kas_transaksi', function (Blueprint $t) {
            $t->dropUnique(['sumber']);
            $t->dropColumn('sumber');
        });
    }
};
