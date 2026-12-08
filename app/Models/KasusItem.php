<?php

namespace App\Models;

use App\Enums\SumberItem;
use App\Enums\TahapItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class KasusItem extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'kasus_item';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tahap' => TahapItem::class, 'sumber' => SumberItem::class];
    }

    public function kasus(): BelongsTo
    {
        return $this->belongsTo(Kasus::class);
    }

    public function aset(): BelongsTo
    {
        return $this->belongsTo(Aset::class)->withTrashed();
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class);
    }

    public function pemakaianAset(): BelongsTo
    {
        return $this->belongsTo(PemakaianAset::class)->withTrashed();
    }
}
