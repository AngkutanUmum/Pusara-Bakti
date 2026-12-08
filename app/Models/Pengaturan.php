<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use OutOfBoundsException;

class Pengaturan extends Model
{
    protected $table = 'pengaturan';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['nilai' => 'integer'];
    }

    public static function nilai(string $kunci): int
    {
        $baris = static::where('kunci', $kunci)->first()
            ?? throw new OutOfBoundsException("Pengaturan \"{$kunci}\" tidak ada.");

        return (int) $baris->nilai;
    }
}
