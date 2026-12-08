<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jalur berkas bukti (foto/PDF) di disk local; kosong untuk baris lama dan hasil impor.
        Schema::table('kas_transaksi', fn (Blueprint $t) => $t->string('bukti')->nullable());
    }

    public function down(): void
    {
        Schema::table('kas_transaksi', fn (Blueprint $t) => $t->dropColumn('bukti'));
    }
};
