<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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

        Schema::create('pengaturan_persetujuan', function (Blueprint $t) {
            $t->id();
            $t->string('jenis')->unique();
            $t->boolean('wajib')->default(true);
            $t->unsignedBigInteger('batas_nominal')->default(0);
            $t->timestamps();
        });

        // insertOrIgnore: tidak menimpa nilai yang sudah diubah admin.
        foreach (['uang_duka', 'santunan', 'pengadaan', 'perbaikan', 'setoran_yayasan', 'koreksi_kas', 'pemutihan'] as $jenis) {
            DB::table('pengaturan_persetujuan')->insertOrIgnore([
                'jenis' => $jenis, 'wajib' => true, 'batas_nominal' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaturan_persetujuan');
        Schema::dropIfExists('persetujuan');
    }
};
