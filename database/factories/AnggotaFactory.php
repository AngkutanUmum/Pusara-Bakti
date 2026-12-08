<?php

namespace Database\Factories;

use App\Enums\StatusAnggota;
use App\Models\Anggota;
use App\Models\Wilayah;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Anggota> */
class AnggotaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nama' => fake()->name(),
            'wilayah_id' => Wilayah::factory(),
            'status' => StatusAnggota::Aktif,
        ];
    }
}
