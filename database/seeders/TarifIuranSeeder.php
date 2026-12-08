<?php

namespace Database\Seeders;

use App\Models\TarifIuran;
use Illuminate\Database\Seeder;

class TarifIuranSeeder extends Seeder
{
    public function run(): void
    {
        foreach (range(2017, 2027) as $tahun) {
            $iuran = $tahun >= 2019 ? 115000 : 90000;

            TarifIuran::updateOrCreate(['tahun' => $tahun], [
                'iuran' => $iuran,
                'infaq_yayasan' => 6000,
                'infaq_pb' => 4000,
                'total' => $iuran + 10000,
            ]);
        }
    }
}
