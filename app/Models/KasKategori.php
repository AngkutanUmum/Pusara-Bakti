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

    /** Cari kategori tanpa beda huruf besar/kecil dan spasi tepi: "uang duka " = "Uang Duka". */
    public static function cari(string $nama): ?self
    {
        return static::whereRaw('lower(nama) = ?', [mb_strtolower(trim($nama))])->first();
    }
}
