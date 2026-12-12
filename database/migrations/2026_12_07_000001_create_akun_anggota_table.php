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
            $t->foreignId('anggota_id')->unique()->constrained('anggota'); // login memakai anggota.no_wa
            $t->string('password');
            $t->string('status')->default('menunggu');
            $t->boolean('wajib_ganti_sandi')->default(false);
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
