<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aset', function (Blueprint $t) {
            $t->id();
            $t->string('nama')->unique();
            $t->unsignedInteger('jumlah')->default(0);
            $t->unsignedInteger('jumlah_rusak')->default(0);
            $t->string('lokasi')->nullable();
            $t->date('tanggal_beli')->nullable();
            $t->unsignedBigInteger('harga_beli')->nullable();
            $t->boolean('lacak_kondisi')->default(true);
            $t->text('catatan')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('perbaikan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('aset_id')->constrained('aset');
            $t->date('tanggal');
            $t->string('uraian');
            $t->unsignedInteger('jumlah_unit')->default(1);
            $t->unsignedBigInteger('biaya')->default(0);
            $t->string('status');
            $t->foreignId('kas_transaksi_id')->nullable()->constrained('kas_transaksi');
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('pemakaian_aset', function (Blueprint $t) {
            $t->id();
            $t->foreignId('aset_id')->constrained('aset');
            $t->unsignedInteger('jumlah');
            $t->string('pemakai');
            $t->string('keperluan');
            $t->date('tanggal_mulai');
            $t->date('tanggal_kembali')->nullable();
            $t->text('catatan')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('bahan', function (Blueprint $t) {
            $t->id();
            $t->string('nama')->unique();
            $t->string('satuan')->nullable();
            $t->unsignedInteger('stok_minimum')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });

        Schema::create('mutasi_stok', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bahan_id')->constrained('bahan');
            $t->date('tanggal');
            $t->string('jenis');
            $t->unsignedInteger('jumlah');
            $t->unsignedBigInteger('harga_total')->nullable();
            $t->string('keterangan')->nullable();
            $t->foreignId('kas_transaksi_id')->nullable()->constrained('kas_transaksi');
            $t->timestamps();
            $t->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mutasi_stok');
        Schema::dropIfExists('bahan');
        Schema::dropIfExists('pemakaian_aset');
        Schema::dropIfExists('perbaikan');
        Schema::dropIfExists('aset');
    }
};
