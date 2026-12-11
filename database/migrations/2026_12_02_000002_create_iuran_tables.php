<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tarif_iuran', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('tahun')->unique();
            $t->unsignedBigInteger('nominal'); // per orang
            $t->unsignedBigInteger('infaq_yayasan'); // infaq PB = nominal - infaq_yayasan
            $t->timestamps();
        });

        // Satu baris per orang per tahun; nominal/terbayar/sisa dihitung dari tarif dan baris kas.
        Schema::create('tagihan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anggota_id')->constrained('anggota');
            $t->foreignId('kartu_keluarga_id')->constrained('kartu_keluarga'); // KK saat tagihan dibuat
            $t->unsignedSmallInteger('tahun');
            $t->timestamps();

            $t->unique(['anggota_id', 'tahun']);
            $t->index('kartu_keluarga_id'); // SQLite tidak membuat indeks FK sendiri
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagihan');
        Schema::dropIfExists('tarif_iuran');
    }
};
