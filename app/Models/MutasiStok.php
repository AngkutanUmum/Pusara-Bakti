<?php

namespace App\Models;

use App\Enums\JenisMutasi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class MutasiStok extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'mutasi_stok';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jenis' => JenisMutasi::class];
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class);
    }

    public function kasTransaksi(): BelongsTo
    {
        return $this->belongsTo(KasTransaksi::class);
    }
}
