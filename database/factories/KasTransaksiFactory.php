<?php

namespace Database\Factories;

use App\Enums\AkunKas;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<KasTransaksi> */
class KasTransaksiFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tanggal' => '2024-03-01',
            'kas_kategori_id' => fn () => KasKategori::firstOrCreate(['nama' => 'Lainnya'])->id,
            'uraian' => fake()->sentence(3),
            'masuk' => 0,
            'keluar' => 0,
            'akun' => AkunKas::Tunai,
        ];
    }
}
