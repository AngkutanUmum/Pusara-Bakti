<?php

namespace Database\Seeders;

use App\Models\Pengaturan;
use Illuminate\Database\Seeder;

class PengaturanSeeder extends Seeder
{
    public function run(): void
    {
        // firstOrCreate: seed ulang tidak menimpa nilai yang sudah diubah admin.
        foreach (['uang_duka_tpu_rekanan' => 1100000, 'uang_duka_luar_tpu' => 1500000, 'biaya_non_anggota' => 1500000, 'batas_restock_jenazah' => 2] as $kunci => $nilai) {
            Pengaturan::firstOrCreate(['kunci' => $kunci], ['nilai' => $nilai]);
        }
    }
}
