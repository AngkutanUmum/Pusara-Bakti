<?php

namespace App\Models;

use App\Enums\AkunKas;
use Illuminate\Database\Eloquent\Model;

class SaldoAwal extends Model
{
    protected $table = 'saldo_awal';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'akun' => AkunKas::class];
    }
}
