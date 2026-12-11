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
            $t->string('akun')->nullable(); // kosong hanya untuk hasil impor tanpa kolom Akun; form mewajibkan
            $t->string('kode_pembayaran')->nullable()->index(); // grup baris dari satu pembayaran iuran, mis. P-0412
            $t->foreignId('tagihan_id')->nullable()->constrained('tagihan');
            $t->unsignedBigInteger('infaq_yayasan')->nullable(); // rincian baris iuran: masuk = infaq_yayasan + infaq_pb
            $t->unsignedBigInteger('infaq_pb')->nullable();
            $t->foreignId('anggota_id')->nullable()->constrained('anggota'); // pembayar (kepala) atau penerima
            $t->boolean('dari_impor')->default(false);
            $t->timestamps();
            $t->softDeletes();

            $t->index('tanggal');
            $t->index(['akun', 'tanggal']);
            $t->index('tagihan_id');
            $t->index('anggota_id');
            $t->index('kas_kategori_id');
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
        Schema::dropIfExists('kas_transaksi');
        Schema::dropIfExists('kas_kategori');
    }
};
