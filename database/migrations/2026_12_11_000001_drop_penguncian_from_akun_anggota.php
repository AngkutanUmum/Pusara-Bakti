<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Penguncian masuk anggota pindah ke RateLimiter (per nomor + IP); kolom penghitung di tabel tidak dipakai lagi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('akun_anggota', function (Blueprint $t) {
            $t->dropColumn(['percobaan_gagal', 'terkunci_sampai']);
        });
    }

    public function down(): void
    {
        Schema::table('akun_anggota', function (Blueprint $t) {
            $t->unsignedSmallInteger('percobaan_gagal')->default(0);
            $t->timestamp('terkunci_sampai')->nullable();
        });
    }
};
