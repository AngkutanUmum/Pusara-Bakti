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

    public function kartuKeluarga(): BelongsTo
    {
        return $this->belongsTo(KartuKeluarga::class);
    }

    public function tarif(): BelongsTo
    {
        return $this->belongsTo(TarifIuran::class, 'tahun', 'tahun');
    }

    /** Baris kas (kategori Iuran) yang melunasi tagihan ini. */
    public function kas(): HasMany
    {
        return $this->hasMany(KasTransaksi::class);
    }

    /** Nominal dihitung dari tarif tahun itu, tidak disimpan: tarif yang diubah ikut mengubah tagihan. */
    public function nominal(): int
    {
        return (int) $this->tarif?->nominal;
    }

    /** Diputihkan (persetujuan pimpinan): dianggap lunas tanpa uang masuk. */
    public function diputihkan(): bool
    {
        return $this->diputihkan_pada !== null;
    }

    /** Pakai `denganTerbayar()` bila sudah dimuat (daftar/tabel), agar tidak satu query per baris. */
    public function terbayar(): int
    {
        if (array_key_exists('kas_sum_masuk', $this->attributes)) {
            return (int) $this->attributes['kas_sum_masuk'];
        }

        return (int) $this->kas()->sum('masuk');
    }

    /** @param  Builder<Tagihan>  $query */
    public function scopeDenganTerbayar(Builder $query): void
    {
        $query->with('tarif')->withSum('kas', 'masuk');
    }

    public function sisa(): int
    {
        return $this->diputihkan() ? 0 : max(0, $this->nominal() - $this->terbayar());
    }

    public function lunas(): bool
    {
        return $this->diputihkan() || $this->terbayar() >= $this->nominal();
    }

    protected static function booted(): void
    {
        static::creating(function (self $t) {
            $t->kartu_keluarga_id ??= Anggota::whereKey($t->anggota_id)->value('kartu_keluarga_id');
        });
    }
}
