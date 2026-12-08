<?php

namespace App\Models;

use App\Enums\StatusKeluarga;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Keluarga extends Model
{
    use SoftDeletes;

    protected $table = 'keluarga';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['ditanggung' => 'boolean', 'status' => StatusKeluarga::class, 'tanggal_meninggal' => 'date'];
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }
}
