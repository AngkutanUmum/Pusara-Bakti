<?php

namespace App\Models;

use App\Enums\StatusPerbaikan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class Perbaikan extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'perbaikan';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'status' => StatusPerbaikan::class];
    }

    protected static function booted(): void
    {
        static::creating(function (self $p) {
            if (Aset::find($p->aset_id)?->lacak_kondisi === false) {
                throw ValidationException::withMessages(['aset_id' => 'Kondisi aset ini tidak dilacak, jadi perbaikannya tidak bisa dicatat.']);
            }
        });

    }

    public function aset(): BelongsTo
    {
        return $this->belongsTo(Aset::class)->withTrashed();
    }

    public function kasTransaksi(): BelongsTo
    {
        return $this->belongsTo(KasTransaksi::class);
    }
}
