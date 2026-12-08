<?php

namespace App\Models;

use App\Enums\StatusKasus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class KasusStatusLog extends Model
{
    protected $table = 'kasus_status_log';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => StatusKasus::class, 'waktu' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat status kasus tidak bisa diubah.'));
        static::deleting(fn () => throw new LogicException('Riwayat status kasus tidak bisa dihapus.'));
    }

    public function kasus(): BelongsTo
    {
        return $this->belongsTo(Kasus::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
