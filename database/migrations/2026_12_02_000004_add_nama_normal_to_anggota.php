<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Kunci impor idempoten: nama hasil NameNormalizer, huruf kecil, spasi dirapikan.
    // Hanya diisi oleh importer (anggota buatan form tetap NULL, jadi tidak terkena unik).
    public function up(): void
    {
        Schema::table('anggota', function (Blueprint $t) {
            $t->string('nama_normal')->nullable()->index();
            $t->unique(['wilayah_id', 'nama_normal']);
        });
    }

    public function down(): void
    {
        Schema::table('anggota', function (Blueprint $t) {
            $t->dropUnique(['wilayah_id', 'nama_normal']);
            $t->dropIndex(['nama_normal']);
            $t->dropColumn('nama_normal');
        });
    }
};
