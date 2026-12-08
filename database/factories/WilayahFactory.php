<?php

namespace Database\Factories;

use App\Models\Wilayah;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Wilayah> */
class WilayahFactory extends Factory
{
    public function definition(): array
    {
        return [
            'rw' => (string) fake()->numberBetween(1, 12),
            'rt' => (string) fake()->numberBetween(1, 9),
            'nama' => fake()->streetName(),
            'korwil_nama' => fake()->name(),
            'korwil_telepon' => null,
        ];
    }
}
