<?php

namespace App\Models;

use App\Enums\JenisKas;
use Illuminate\Database\Eloquent\Model;

class KasKategori extends Model
{
    protected $table = 'kas_kategori';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['jenis' => JenisKas::class];
    }
}
