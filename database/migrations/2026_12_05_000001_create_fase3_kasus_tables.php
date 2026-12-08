<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anggota', function (Blueprint $t) {
            $t->string('status_ekonomi')->default('biasa');
            $t->string('status_ekonomi_oleh')->nullable();
            $t->date('status_ekonomi_tanggal')->nullable();
            $t->date('tanggal_meninggal')->nullable();
            $t->foreignId('pewaris_dari_id')->nullable()->constrained('anggota');
        });

        Schema::table('keluarga', function (Blueprint $t) {
            $t->string('status')->default('aktif');
            $t->date('tanggal_meninggal')->nullable();
            $t->softDeletes();
        });

        Schema::create('pengaturan', function (Blueprint $t) {
            $t->id();
            $t->string('kunci')->unique();
            $t->unsignedBigInteger('nilai');
            $t->timestamps();
        });

        Schema::create('kasus', function (Blueprint $t) {
            $t->id();
            $t->string('nomor')->unique();
            $t->string('jenis_almarhum');
            $t->foreignId('anggota_id')->nullable()->constrained('anggota');
            $t->foreignId('keluarga_id')->nullable()->constrained('keluarga');
            $t->string('nama_almarhum');
            $t->string('jenis_kelamin');
            $t->date('tanggal_meninggal');
            $t->date('tanggal_lapor');
            $t->string('pelapor_nama');
            $t->string('pelapor_kontak');
            $t->foreignId('wilayah_id')->nullable()->constrained('wilayah');
            $t->string('alamat')->nullable();
            $t->string('lokasi_wafat');
            $t->boolean('butuh_ambulans')->default(false);
            $t->boolean('butuh_tandu')->default(false);
            $t->boolean('pb_memandikan')->default(true);
            $t->boolean('pb_mengkafani')->default(true);
            $t->string('lokasi_pemandian');
            $t->string('makam_jenis');
            $t->string('lokasi_makam');
            $t->dateTime('jadwal_pemakaman')->nullable();
            $t->string('status');
            $t->dateTime('waktu_dimakamkan')->nullable();
            $t->dateTime('ditutup_pada')->nullable();
            $t->string('status_ekonomi');
            $t->unsignedBigInteger('uang_duka_nominal')->default(0);
            $t->unsignedBigInteger('biaya_non_anggota_nominal')->default(0);
            $t->unsignedBigInteger('santunan_nominal')->nullable();
            $t->string('keputusan_tunggakan')->nullable();
            $t->text('catatan_tunggakan')->nullable();
            $t->text('catatan')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('kasus_status_log', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kasus_id')->constrained('kasus');
            $t->string('status');
            $t->dateTime('waktu');
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->text('catatan')->nullable();
            $t->timestamps();
        });

        Schema::create('kasus_item', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kasus_id')->constrained('kasus');
            $t->string('jenis');
            $t->foreignId('aset_id')->nullable()->constrained('aset');
            $t->foreignId('bahan_id')->nullable()->constrained('bahan');
            $t->string('tahap');
            $t->string('sumber');
            $t->unsignedInteger('jumlah_rencana')->default(0);
            $t->unsignedInteger('jumlah_dibawa')->default(0);
            $t->unsignedInteger('jumlah_terpakai')->nullable();
            $t->unsignedInteger('jumlah_baik')->nullable();
            $t->unsignedInteger('jumlah_rusak')->nullable();
            $t->unsignedInteger('jumlah_hilang')->nullable();
            $t->foreignId('pemakaian_aset_id')->nullable()->constrained('pemakaian_aset');
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('paket_item', function (Blueprint $t) {
            $t->id();
            $t->string('jenis');
            $t->foreignId('aset_id')->nullable()->constrained('aset');
            $t->foreignId('bahan_id')->nullable()->constrained('bahan');
            $t->string('tahap');
            $t->unsignedInteger('jumlah')->default(0);
            $t->unsignedInteger('jumlah_laki')->nullable();
            $t->unsignedInteger('jumlah_perempuan')->nullable();
            $t->boolean('aktif')->default(true);
            $t->timestamps();
        });

        foreach (['kas_transaksi', 'pemakaian_aset', 'mutasi_stok'] as $tabel) {
            Schema::table($tabel, fn (Blueprint $t) => $t->foreignId('kasus_id')->nullable()->constrained('kasus'));
        }
    }

    public function down(): void
    {
        foreach (['kas_transaksi', 'pemakaian_aset', 'mutasi_stok'] as $tabel) {
            Schema::table($tabel, function (Blueprint $t) {
                $t->dropConstrainedForeignId('kasus_id');
            });
        }
        Schema::dropIfExists('paket_item');
        Schema::dropIfExists('kasus_item');
        Schema::dropIfExists('kasus_status_log');
        Schema::dropIfExists('kasus');
        Schema::dropIfExists('pengaturan');
        Schema::table('keluarga', function (Blueprint $t) {
            $t->dropSoftDeletes();
            $t->dropColumn(['status', 'tanggal_meninggal']);
        });
        Schema::table('anggota', function (Blueprint $t) {
            $t->dropConstrainedForeignId('pewaris_dari_id');
            $t->dropColumn(['status_ekonomi', 'status_ekonomi_oleh', 'status_ekonomi_tanggal', 'tanggal_meninggal']);
        });
    }
};
