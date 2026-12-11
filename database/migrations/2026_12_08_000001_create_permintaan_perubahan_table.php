<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permintaan_perubahan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anggota_id')->constrained('anggota');
            $t->string('jenis');
            $t->foreignId('target_anggota_id')->nullable()->constrained('anggota'); // kosong untuk tambah anggota
            $t->json('data')->nullable();
            $t->text('catatan')->nullable();
            $t->string('status')->default('menunggu');
            $t->foreignId('ditangani_oleh')->nullable()->constrained('users');
            $t->timestamp('ditangani_pada')->nullable();
            $t->text('catatan_penanganan')->nullable();
            $t->timestamps();

            $t->index(['anggota_id', 'status']);
            $t->index('target_anggota_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permintaan_perubahan');
    }
};
