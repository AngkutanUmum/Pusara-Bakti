<?php

use App\Enums\StatusAnggota;
use App\Enums\StatusEkonomi;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kartu_keluarga', function (Blueprint $t) {
            $t->id();
            $t->timestamps();
        });

        Schema::create('anggota', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kartu_keluarga_id')->constrained('kartu_keluarga');
            $t->string('nama');
            $t->string('jenis_kelamin', 1)->nullable(); // kosong hanya untuk hasil impor; form mewajibkan
            $t->string('hubungan');
            $t->string('no_wa', 20)->nullable()->unique();
            $t->text('alamat')->nullable();
            $t->string('kawasan')->nullable();
            $t->unsignedSmallInteger('rw')->nullable();
            $t->unsignedSmallInteger('rt')->nullable();
            $t->string('status_keanggotaan')->default(StatusAnggota::Aktif->value);
            $t->string('status_ekonomi')->default(StatusEkonomi::Biasa->value);
            $t->unsignedSmallInteger('tahun_gabung')->nullable();
            $t->date('tanggal_meninggal')->nullable();
            $t->text('catatan')->nullable();
            $t->string('legacy_name')->nullable();
            $t->string('nama_normal')->nullable()->index(); // kunci impor idempoten
            $t->timestamps();

            $t->index('kartu_keluarga_id'); // SQLite tidak membuat indeks FK sendiri
            $t->index(['kawasan', 'rw', 'rt']);
        });

        // Dibuat setelah anggota karena KK dan kepalanya saling merujuk; aplikasi selalu mengisinya.
        Schema::table('kartu_keluarga', function (Blueprint $t) {
            $t->foreignId('kepala_id')->nullable()->constrained('anggota');
            $t->index('kepala_id');
        });
    }

    public function down(): void
    {
        Schema::table('kartu_keluarga', function (Blueprint $t) {
            $t->dropIndex(['kepala_id']);
            $t->dropConstrainedForeignId('kepala_id');
        });
        Schema::dropIfExists('anggota');
        Schema::dropIfExists('kartu_keluarga');
    }
};
