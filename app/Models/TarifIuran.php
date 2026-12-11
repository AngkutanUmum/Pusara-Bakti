<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TarifIuran extends Model
{
    protected $table = 'tarif_iuran';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['nominal' => 'integer', 'infaq_yayasan' => 'integer'];
    }

    public static function untukTahun(int $tahun): ?self
    {
        return static::where('tahun', $tahun)->first();
    }

    public function infaqPb(): int
    {
        return $this->nominal - $this->infaq_yayasan;
    }
}
