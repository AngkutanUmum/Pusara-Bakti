<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persetujuan', function (Blueprint $t) {
            $t->id();
            $t->string('jenis');
            $t->string('status')->default('menunggu');
            $t->unsignedBigInteger('jumlah');
            $t->text('uraian');
            $t->nullableMorphs('subjek'); // mis. kasus, anggota (pemutihan), kas_transaksi, aset/bahan (pengadaan/perbaikan)
            $t->unsignedInteger('jumlah_barang')->nullable(); // pengadaan: jumlah dibeli; perbaikan: jumlah unit
            $t->foreignId('diajukan_oleh')->constrained('users');
            $t->timestamp('diajukan_pada');
            $t->foreignId('diputuskan_oleh')->nullable()->constrained('users');
            $t->timestamp('diputuskan_pada')->nullable();
            $t->text('catatan_keputusan')->nullable();
            $t->timestamps();

            $t->index(['status', 'jenis']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('persetujuan');
    }
};
