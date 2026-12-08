<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class PemakaianAset extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'pemakaian_aset';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tanggal_mulai' => 'date', 'tanggal_kembali' => 'date'];
    }

    public function aset(): BelongsTo
    {
        return $this->belongsTo(Aset::class)->withTrashed();
    }

    public function kasus(): BelongsTo
    {
        return $this->belongsTo(Kasus::class);
    }
}
