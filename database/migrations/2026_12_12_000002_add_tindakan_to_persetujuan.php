<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Koreksi kas: 'ubah' atau 'hapus' — persetujuan hanya berlaku untuk tindakan yang disetujui Pimpinan.
        Schema::table('persetujuan', fn (Blueprint $t) => $t->string('tindakan', 10)->nullable());
    }

    public function down(): void
    {
        Schema::table('persetujuan', fn (Blueprint $t) => $t->dropColumn('tindakan'));
    }
};
