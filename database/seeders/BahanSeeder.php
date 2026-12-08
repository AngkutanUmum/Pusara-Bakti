<?php

namespace Database\Seeders;

use App\Models\Bahan;
use Illuminate\Database\Seeder;

class BahanSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Sabun', 'Dettol', 'Kamper', 'Kain kafan', 'Perlak', 'Sarung tangan', 'Gayung', 'Ember', 'Handuk', 'Kapas', 'Cotton bud', 'Masker', 'Gunting', 'Alas memandikan'] as $nama) {
            Bahan::firstOrCreate(['nama' => $nama], ['aktif' => true]);
        }
    }
}
