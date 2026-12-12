<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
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

    /** Pemakaian yang dibuat saat kasus berangkat dikelola lewat kasusnya, bukan menu Pemakaian aset. */
    public function milikKasus(): bool
    {
        return KasusItem::where('pemakaian_aset_id', $this->id)->exists();
    }

    /** Kasus pemakai, lewat kasus_item.pemakaian_aset_id (pemakaian di luar kasus: null). */
    public function kasus(): HasOneThrough
    {
        return $this->hasOneThrough(Kasus::class, KasusItem::class, 'pemakaian_aset_id', 'id', 'id', 'kasus_id');
    }
}
