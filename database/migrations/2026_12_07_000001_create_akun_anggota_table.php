<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('akun_anggota', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anggota_id')->unique()->constrained('anggota');
            $t->string('no_wa', 20)->unique();
            $t->string('password');
            $t->string('status')->default('menunggu');
            $t->foreignId('disetujui_oleh')->nullable()->constrained('users');
            $t->timestamp('disetujui_pada')->nullable();
            $t->boolean('wajib_ganti_sandi')->default(false);
            $t->unsignedSmallInteger('percobaan_gagal')->default(0);
            $t->timestamp('terkunci_sampai')->nullable();
            $t->timestamp('login_terakhir')->nullable();
            $t->timestamp('minta_reset_pada')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('akun_anggota');
    }
};
