<?php

namespace Database\Factories;

use App\Models\Anggota;
use App\Models\Tagihan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Tagihan> */
class TagihanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'anggota_id' => Anggota::factory(),
            'tahun' => 2024,
            'jumlah' => 125000,
        ];
    }
}
