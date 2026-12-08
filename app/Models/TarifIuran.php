<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TarifIuran extends Model
{
    protected $table = 'tarif_iuran';

    protected $guarded = [];

    public static function untukTahun(int $tahun): ?self
    {
        return static::where('tahun', $tahun)->first();
    }
}
