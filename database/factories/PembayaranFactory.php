<?php

namespace Database\Factories;

use App\Models\Pembayaran;
use App\Models\Tagihan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Pembayaran> */
class PembayaranFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tagihan_id' => Tagihan::factory(),
            'tanggal' => '2024-03-01',
            'iuran' => 115000,
            'infaq_yayasan' => 6000,
            'infaq_pb' => 4000,
            'dari_impor' => false,
        ];
    }
}
