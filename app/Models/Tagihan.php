<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class Tagihan extends Model implements AuditableContract
{
    use Auditable, HasFactory;

    protected $table = 'tagihan';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['diputihkan_pada' => 'datetime'];
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }

    public function pembayaran(): HasMany
    {
        return $this->hasMany(Pembayaran::class);
    }

    /** Diputihkan saat penutupan kasus almarhum tidak mampu: dianggap lunas tanpa uang masuk. */
    public function diputihkan(): bool
    {
        return $this->diputihkan_pada !== null;
    }

    /** Pakai `withSum('pembayaran', 'jumlah')` bila sudah dimuat (daftar/tabel), agar tidak satu query per baris. */
    public function terbayar(): int
    {
        if (array_key_exists('pembayaran_sum_jumlah', $this->attributes)) {
            return (int) $this->attributes['pembayaran_sum_jumlah'];
        }

        return (int) $this->pembayaran()->sum('jumlah');
    }

    /** @param  Builder<Tagihan>  $query */
    public function scopeDenganTerbayar(Builder $query): void
    {
        $query->withSum('pembayaran', 'jumlah');
    }

    public function sisa(): int
    {
        return $this->diputihkan() ? 0 : max(0, (int) $this->jumlah - $this->terbayar());
    }

    public function lunas(): bool
    {
        return $this->diputihkan() || $this->terbayar() >= (int) $this->jumlah;
    }
}
