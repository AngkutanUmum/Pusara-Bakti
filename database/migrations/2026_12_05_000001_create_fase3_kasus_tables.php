<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaturan', function (Blueprint $t) {
            $t->id();
            $t->string('kunci')->unique();
            $t->unsignedBigInteger('nilai');
            $t->timestamps();
        });

        Schema::create('kasus', function (Blueprint $t) {
            $t->id();
            $t->string('nomor')->unique();
            $t->foreignId('almarhum_id')->nullable()->constrained('anggota'); // kosong = bukan anggota
            $t->string('nama_almarhum');
            $t->string('jenis_kelamin');
            $t->date('tanggal_meninggal');
            $t->date('tanggal_lapor');
            $t->string('pelapor_nama');
            $t->string('pelapor_kontak');
            $t->string('kawasan')->nullable();
            $t->unsignedSmallInteger('rw')->nullable();
            $t->unsignedSmallInteger('rt')->nullable();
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
            $t->string('status'); // waktu tiap status hanya di kasus_status_log
            $t->string('status_ekonomi');
            $t->unsignedBigInteger('uang_duka_nominal')->default(0);
            $t->unsignedBigInteger('biaya_non_anggota_nominal')->default(0);
            $t->unsignedBigInteger('santunan_nominal')->nullable();
            $t->text('catatan')->nullable();
            $t->timestamps();
            $t->softDeletes();

            $t->index('almarhum_id'); // SQLite tidak membuat indeks FK sendiri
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

        // Hanya barang yang jumlahnya diisi; tepat satu dari aset_id/bahan_id terisi.
        Schema::create('kasus_item', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kasus_id')->constrained('kasus');
            $t->foreignId('aset_id')->nullable()->constrained('aset');
            $t->foreignId('bahan_id')->nullable()->constrained('bahan');
            $t->string('sumber'); // gudang / pinjam_luar; pinjam luar tidak mengurangi stok
            $t->unsignedInteger('jumlah'); // disiapkan & dibawa
            $t->unsignedInteger('jumlah_terpakai')->nullable(); // bahan, diisi saat tutup kasus
            $t->unsignedInteger('jumlah_rusak')->nullable(); // aset, diisi saat tutup kasus
            $t->unsignedInteger('jumlah_hilang')->nullable(); // aset, diisi saat tutup kasus
            $t->foreignId('pemakaian_aset_id')->nullable()->constrained('pemakaian_aset');
            $t->timestamps();
            $t->softDeletes();

            $t->index('kasus_id');
            $t->index('aset_id');
            $t->index('bahan_id');
        });

        foreach (['kas_transaksi', 'mutasi_stok'] as $tabel) {
            Schema::table($tabel, function (Blueprint $t) {
                $t->foreignId('kasus_id')->nullable()->constrained('kasus');
                $t->index('kasus_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['kas_transaksi', 'mutasi_stok'] as $tabel) {
            Schema::table($tabel, function (Blueprint $t) {
                $t->dropIndex(['kasus_id']);
                $t->dropConstrainedForeignId('kasus_id');
            });
        }
        Schema::dropIfExists('kasus_item');
        Schema::dropIfExists('kasus_status_log');
        Schema::dropIfExists('kasus');
        Schema::dropIfExists('pengaturan');
    }
};
