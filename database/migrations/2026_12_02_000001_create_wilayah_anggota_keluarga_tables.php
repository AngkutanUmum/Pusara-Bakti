<?php

use App\Enums\StatusAnggota;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wilayah', function (Blueprint $t) {
            $t->id();
            $t->string('rw');
            $t->string('rt')->nullable();
            $t->string('nama');
            $t->string('korwil_nama');
            $t->string('korwil_telepon')->nullable();
            $t->timestamps();
        });

        Schema::create('anggota', function (Blueprint $t) {
            $t->id();
            $t->string('nama');
            $t->foreignId('wilayah_id')->constrained('wilayah');
            $t->string('status')->default(StatusAnggota::Aktif->value);
            $t->unsignedSmallInteger('tahun_gabung')->nullable();
            $t->text('catatan')->nullable();
            $t->string('legacy_name')->nullable();
            $t->timestamps();
        });

        Schema::create('keluarga', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anggota_id')->constrained('anggota');
            $t->string('nama');
            $t->string('hubungan');
            $t->boolean('ditanggung')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keluarga');
        Schema::dropIfExists('anggota');
        Schema::dropIfExists('wilayah');
    }
};
