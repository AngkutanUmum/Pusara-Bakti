<?php

namespace Database\Seeders;

use App\Enums\JenisKas;
use App\Models\KasKategori;
use Illuminate\Database\Seeder;

class KasKategoriSeeder extends Seeder
{
    public function run(): void
    {
        $masuk = ['Iuran', 'Infaq', 'Biaya Pemakaman Non-Anggota'];
        // Hanya kategori yang dipakai aturan aplikasi; sisanya dibuat pengguna sendiri dari form kas atau biaya kasus.
        $keluar = ['Setoran Yayasan', 'Uang Duka', 'Santunan Tidak Mampu', 'Pengadaan', 'Perbaikan'];
        // 'Pemindahan Antar Akun' tidak dibuat di sini: pemindahan saldo lama dan impor membuatnya sendiri bila perlu.
        $keduanya = ['Lainnya'];

        foreach ($masuk as $n) {
            KasKategori::updateOrCreate(['nama' => $n], ['jenis' => JenisKas::Masuk]);
        }
        foreach ($keluar as $n) {
            KasKategori::updateOrCreate(['nama' => $n], ['jenis' => JenisKas::Keluar]);
        }
        foreach ($keduanya as $n) {
            KasKategori::updateOrCreate(['nama' => $n], ['jenis' => null]);
        }
    }
}
