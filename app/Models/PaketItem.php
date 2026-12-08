<?php

namespace App\Models;

use App\Enums\TahapItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaketItem extends Model
{
    protected $table = 'paket_item';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tahap' => TahapItem::class, 'aktif' => 'boolean'];
    }

    public function aset(): BelongsTo
    {
        return $this->belongsTo(Aset::class)->withTrashed();
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(Bahan::class);
    }
}
