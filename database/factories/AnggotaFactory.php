<?php

namespace Database\Factories;

use App\Enums\StatusAnggota;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Anggota> */
class AnggotaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'kartu_keluarga_id' => KartuKeluarga::factory(),
            'nama' => fake()->name(),
            'jenis_kelamin' => fake()->randomElement(['L', 'P']),
            'hubungan' => 'kepala',
            'kawasan' => 'Duta Indah',
            'rw' => 15,
            'rt' => 1,
            'status_keanggotaan' => StatusAnggota::Aktif,
        ];
    }

    public function configure(): static
    {
        // KK yang belum punya kepala (dibuat factory ini) mendapat anggota ini sebagai kepala.
        return $this->afterCreating(function (Anggota $a) {
            KartuKeluarga::whereKey($a->kartu_keluarga_id)->whereNull('kepala_id')->update(['kepala_id' => $a->id]);
        });
    }

    public function tanggungan(Anggota $kepala, string $hubungan = 'istri'): static
    {
        return $this->state([
            'kartu_keluarga_id' => $kepala->kartu_keluarga_id,
            'hubungan' => $hubungan,
            'kawasan' => null,
            'rw' => null,
            'rt' => null,
        ]);
    }
}
