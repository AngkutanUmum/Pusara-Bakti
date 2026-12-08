<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akun yang anggotanya tidak lagi Aktif melepas nomornya (no_wa = null) saat nomor itu dipakai anggota lain,
 * mis. penerus KK. Indeks unik tetap; MySQL mengizinkan banyak NULL pada indeks unik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('akun_anggota', function (Blueprint $t) {
            $t->string('no_wa', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('akun_anggota', function (Blueprint $t) {
            $t->string('no_wa', 20)->nullable(false)->change();
        });
    }
};
