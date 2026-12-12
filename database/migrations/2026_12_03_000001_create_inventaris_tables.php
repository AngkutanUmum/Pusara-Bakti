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
            $t->boolean('lacak_kondisi')->default(true); // false mis. Ambulans: tanpa jumlah rusak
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
            $t->string('status'); // sedang_diperbaiki / selesai; semua rupiah di kas
            $t->foreignId('kas_transaksi_id')->nullable()->constrained('kas_transaksi'); // pengeluaran perbaikan, bila ada
            $t->timestamps();
            $t->softDeletes();

            $t->index('aset_id');
            $t->index('kas_transaksi_id');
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

            $t->index('aset_id');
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
            $t->string('keterangan')->nullable();
            $t->foreignId('kas_transaksi_id')->nullable()->constrained('kas_transaksi'); // belanja yang membeli bahan ini
            $t->timestamps();
            $t->softDeletes();

            $t->index('bahan_id');
            $t->index('kas_transaksi_id');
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
