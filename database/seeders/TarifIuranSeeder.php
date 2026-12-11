<?php

namespace Database\Seeders;

use App\Models\TarifIuran;
use Illuminate\Database\Seeder;

class TarifIuranSeeder extends Seeder
{
    /** Tarif data latih; tarif asli diisi pengurus sebelum hosting. */
    public function run(): void
    {
        foreach (range(2017, 2027) as $tahun) {
            TarifIuran::updateOrCreate(['tahun' => $tahun], [
                'nominal' => $tahun >= 2019 ? 125000 : 100000,
                'infaq_yayasan' => 6000,
            ]);
        }
    }
}
