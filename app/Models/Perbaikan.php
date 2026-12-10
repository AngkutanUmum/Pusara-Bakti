<?php

namespace App\Models;

use App\Enums\StatusPerbaikan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use LogicException;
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

        // Biaya sudah tercatat di kas: koreksi lewat menu Kas oleh Bendahara, bukan di sini.
        static::updating(function (self $p) {
            if ($p->isDirty('biaya') && $p->getOriginal('kas_transaksi_id') !== null) {
                throw new LogicException('Biaya yang sudah tercatat di kas tidak bisa diubah di sini. Koreksi lewat menu Kas.');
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
