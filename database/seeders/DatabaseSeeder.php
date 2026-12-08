<?php

namespace Database\Seeders;

use App\Enums\Peran;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([TarifIuranSeeder::class, KasKategoriSeeder::class, BahanSeeder::class, PengaturanSeeder::class, PaketItemSeeder::class]);

        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (blank($email) || blank($password)) {
            $this->command?->warn('ADMIN_EMAIL / ADMIN_PASSWORD belum diisi; akun admin dilewati.');

            return;
        }

        // firstOrCreate: seed ulang tidak mereset sandi/peran admin yang sudah ada.
        User::firstOrCreate(
            ['email' => $email],
            ['name' => 'Admin Bendahara', 'password' => $password, 'peran' => Peran::AdminBendahara],
        );
    }
}
