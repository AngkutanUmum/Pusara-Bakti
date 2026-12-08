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
            $t->unsignedBigInteger('total');
            $t->unsignedBigInteger('infaq_yayasan');
            $t->unsignedBigInteger('infaq_pb');
            $t->unsignedBigInteger('iuran');
            $t->timestamps();
        });

        Schema::create('tagihan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anggota_id')->constrained('anggota');
            $t->unsignedSmallInteger('tahun');
            $t->unsignedBigInteger('jumlah');
            $t->timestamps();
            $t->unique(['anggota_id', 'tahun']);
        });

        Schema::create('pembayaran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tagihan_id')->constrained('tagihan');
            $t->date('tanggal');
            $t->unsignedBigInteger('iuran')->default(0);
            $t->unsignedBigInteger('infaq_yayasan')->default(0);
            $t->unsignedBigInteger('infaq_pb')->default(0);
            $t->unsignedBigInteger('jumlah')->default(0);
            $t->boolean('dari_impor')->default(false);
            $t->unsignedSmallInteger('tahap')->nullable();
            $t->text('keterangan')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pembayaran');
        Schema::dropIfExists('tagihan');
        Schema::dropIfExists('tarif_iuran');
    }
};
