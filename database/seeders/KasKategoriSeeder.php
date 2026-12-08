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
        $keluar = ['Honor', 'Setoran Yayasan', 'Uang Duka', 'Santunan Tidak Mampu', 'TPU', 'Ambulans', 'Angkut Peralatan', 'Pengadaan', 'Perbaikan', 'Laundry', 'Bensin', 'Administrasi', 'THR'];
        $keduanya = ['Pemindahan Antar Akun', 'Lainnya'];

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
