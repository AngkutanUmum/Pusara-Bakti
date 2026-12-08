<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kas_kategori', function (Blueprint $t) {
            $t->id();
            $t->string('nama')->unique();
            $t->string('jenis')->nullable(); // null = bisa masuk maupun keluar
            $t->timestamps();
        });

        Schema::create('kas_transaksi', function (Blueprint $t) {
            $t->id();
            $t->date('tanggal');
            $t->foreignId('kas_kategori_id')->constrained('kas_kategori');
            $t->string('uraian');
            $t->unsignedBigInteger('masuk')->default(0);
            $t->unsignedBigInteger('keluar')->default(0);
            $t->string('akun');
            $t->foreignId('pembayaran_id')->nullable()->constrained('pembayaran');
            $t->foreignId('anggota_id')->nullable()->constrained('anggota');
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('saldo_awal', function (Blueprint $t) {
            $t->id();
            $t->string('akun');
            $t->date('tanggal');
            $t->unsignedBigInteger('jumlah');
            $t->timestamps();
        });

        Schema::create('import_issue', function (Blueprint $t) {
            $t->id();
            $t->string('sheet');
            $t->unsignedInteger('baris')->nullable();
            $t->string('jenis');
            $t->text('pesan');
            $t->boolean('selesai')->default(false);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_issue');
        Schema::dropIfExists('saldo_awal');
        Schema::dropIfExists('kas_transaksi');
        Schema::dropIfExists('kas_kategori');
    }
};
